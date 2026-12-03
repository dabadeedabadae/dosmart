<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Institution;
use App\Models\Letter;
use App\Models\Prisoner;
use App\Models\Setting;
use App\Services\PaymentReferences;
use App\Services\PrisonerAccounts;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Письма. Родственников осуждённым: сверка оплаты → печать → передача в учреждение.
 * От осуждённых: сотрудник фотографирует письмо → ссылка родственнику в WhatsApp → сверка оплаты открывает письмо.
 */
class LetterController extends Controller
{
    public function index(Request $request)
    {
        $direction = $request->validate(['direction' => 'nullable|in:'.implode(',', array_keys(Letter::DIRECTIONS))])['direction'] ?? 'to_prisoner';
        $statuses = $direction === 'from_prisoner' ? Letter::INCOMING_STATUSES : Letter::STATUSES;
        $status = $request->validate(['status' => 'nullable|in:'.implode(',', array_keys($statuses))])['status'] ?? 'new';
        $letters = Letter::with(['prisoner.institution'])->where('direction', $direction)->where('status', $status)
            ->orderBy('id', in_array($status, ['new', 'paid', 'printed'], true) && $direction === 'to_prisoner' ? 'asc' : 'desc')
            ->paginate(30)->withQueryString();

        return response()->view('admin.letters.index', [
            'letters' => $letters, 'status' => $status, 'statuses' => $statuses, 'direction' => $direction, 'rules' => Setting::letterRules(),
            'counts' => Letter::where('direction', $direction)->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status'),
            'directionCounts' => Letter::where('status', 'new')->selectRaw('direction, count(*) as total')->groupBy('direction')->pluck('total', 'direction'),
            'waitingSend' => Letter::where('direction', 'from_prisoner')->where('status', 'new')->whereNull('link_sent_at')->count(),
        ])->header('Cache-Control', 'private, no-store');
    }

    /** Форма «Новое письмо от осуждённого». */
    public function incomingForm(Request $request)
    {
        return response()->view('admin.letters.incoming', [
            'institutions' => Institution::where('is_active', true)->orderBy('name')->get(),
            'rules' => Setting::letterRules(),
            'candidates' => collect(session('candidates', [])),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function incomingStore(Request $request, PrisonerAccounts $accounts)
    {
        $rules = Setting::letterRules();
        $max = $rules['max_photos'];
        $maxChars = $rules['chars_per_sheet'] * Letter::MAX_SHEETS;
        $request->merge([
            'relative_phone' => '+'.preg_replace('/\D/', '', (string) $request->input('relative_phone')),
            'body' => str_replace("\r\n", "\n", trim((string) $request->input('body'))),
        ]);
        $data = $request->validate([
            'institution_id' => 'required|integer',
            'prisoner_name' => 'required|string|min:3|max:255',
            'prisoner_id' => 'nullable|integer',
            'relative_name' => 'required|string|min:3|max:255',
            'relative_phone' => ['required', 'regex:/^\+7[0-9]{10}$/'],
            'body' => 'nullable|string|max:'.$maxChars,
            'pages' => 'nullable|array|max:'.$max,
            'pages.*' => 'file|mimes:jpg,jpeg,png,webp|max:5120',
        ], [
            'relative_phone.regex' => 'WhatsApp родственника — в формате +7 705 621 8748.',
            'pages.max' => 'Не больше '.$max.' страниц.',
            'pages.*.mimes' => 'Фото — в формате JPG, PNG или WEBP.',
            'pages.*.max' => 'Каждое фото — не больше 5 МБ.',
        ]);
        $pages = $request->file('pages', []);
        if (($data['body'] ?? '') === '' && $pages === []) {
            throw ValidationException::withMessages(['pages' => 'Приложите фото страниц письма или наберите текст.']);
        }
        $institution = Institution::whereKey($data['institution_id'])->where('is_active', true)->first();
        abort_unless($institution, 422, 'Учреждение не найдено.');
        $found = $accounts->recipientByName($institution->id, $data['prisoner_name']);
        if (! empty($data['prisoner_id'])) {
            $found = $found->where('id', (int) $data['prisoner_id'])->values();
        }
        if ($found->isEmpty()) {
            throw ValidationException::withMessages(['prisoner_name' => 'Такого человека нет в списке учреждения. Проверьте ФИО.']);
        }
        if ($found->count() > 1) {
            // Тёзки: показываем карточки, сотрудник выбирает нужную. Фото придётся выбрать заново.
            $candidates = Prisoner::whereIn('id', $found->pluck('id'))->get(['id', 'full_name', 'squad', 'birth_date'])
                ->map(fn (Prisoner $p) => ['id' => $p->id, 'label' => $p->full_name.($p->squad ? ', отряд '.$p->squad : '')
                    .($p->birth_date ? ', '.$p->birth_date->format('d.m.Y') : '')])->all();

            return back()->withInput($request->except('pages'))->with('candidates', $candidates)
                ->withErrors(['prisoner_id' => 'Несколько человек с такими ФИО — выберите нужного и приложите фото ещё раз.']);
        }
        $body = $data['body'] ?? '';
        $quote = Letter::quoteIncoming(Letter::chars($body), count($pages), $rules);
        $later = $request->boolean('later');
        [$letter, $token] = DB::transaction(function () use ($found, $data, $body, $quote, $pages, $later) {
            $letter = Prisoner::findOrFail($found->first()->id)->letters()->create([
                'direction' => 'from_prisoner', 'sender_name' => '', 'sender_phone' => '',
                'relative_name' => trim($data['relative_name']), 'relative_phone' => $data['relative_phone'],
                'body' => $body, 'sheets' => $quote['sheets'], 'photos_count' => count($pages),
                'price_minor' => $quote['total_minor'], 'consented_at' => now(),
            ]);
            $letter->forceFill(['handled_by' => auth()->id()]);
            foreach ($pages as $file) {
                $letter->photos()->create(['kind' => 'letter_page', 'mime' => $file->getMimeType(), 'data' => base64_encode($file->get())]);
            }

            if ($later) {
                $letter->save();

                return [$letter, null];
            }

            return [$letter, $letter->issueAccessToken()];
        });
        if ($token === null) {
            return redirect()->route('admin.letters.send')
                ->with('success', 'Письмо '.$letter->number().' сохранено и ждёт рассылки.');
        }

        return $this->withLink($letter, $token, 'Письмо '.$letter->number().' создано. Отправьте родственнику сообщение — ссылка показывается один раз.');
    }

    /** Новая ссылка, если старую потеряли: старая перестаёт работать. */
    public function newLink(Letter $letter)
    {
        abort_unless($letter->isIncoming() && $letter->status !== 'rejected', 404);

        return $this->withLink($letter, $letter->issueAccessToken(), 'Новая ссылка для '.$letter->number().'. Старая больше не работает.');
    }

    /** Рассылка: письма без отправленной ссылки, по группам из SEND_GROUP (последняя — сколько осталось). */
    public function sendForm()
    {
        $query = Letter::where('direction', 'from_prisoner')->where('status', 'new')->whereNull('link_sent_at');
        $waiting = (clone $query)->count();
        $letters = $query->with('prisoner.institution')->orderBy('id')->limit(Letter::SEND_GROUP * 40)->get();

        return response()->view('admin.letters.send', [
            'groups' => $letters->chunk(Letter::SEND_GROUP)->values(), 'waiting' => $waiting, 'sent' => session('sent_links', []),
        ])->header('Cache-Control', 'private, no-store');
    }

    /** Выдаёт ссылки сразу на группу писем и показывает готовые сообщения для WhatsApp. */
    public function send(Request $request)
    {
        $ids = $request->validate([
            'ids' => 'required|array|min:1|max:'.Letter::SEND_GROUP,
            'ids.*' => 'integer|distinct',
        ])['ids'];
        $sent = DB::transaction(function () use ($ids) {
            // Под блокировкой берём только те, что ещё ждут: если коллега уже отправил группу, второй раз не выдаём.
            $letters = Letter::whereIn('id', $ids)->where('direction', 'from_prisoner')->where('status', 'new')
                ->whereNull('link_sent_at')->orderBy('id')->lockForUpdate()->get();

            return $letters->map(function (Letter $letter) {
                $token = $letter->issueAccessToken();
                $letter->load('prisoner.institution');

                return ['number' => $letter->number(), 'relative' => $letter->relative_name, 'phone' => $letter->relative_phone,
                    'text' => $letter->whatsAppText($token), 'wa' => $letter->whatsAppUrl($token)];
            })->all();
        });
        if ($sent === []) {
            return redirect()->route('admin.letters.send')->withErrors(['ids' => 'Эту группу уже отправили. Обновите страницу.']);
        }

        return redirect()->route('admin.letters.send')->with('sent_links', $sent)
            ->with('success', 'Ссылки готовы: '.count($sent).'. Откройте WhatsApp по каждой и отправьте сообщение.');
    }

    private function withLink(Letter $letter, string $token, string $message)
    {
        $letter->load('prisoner.institution');

        return redirect()->route('admin.letters.index', ['direction' => 'from_prisoner', 'status' => $letter->status])
            ->with('success', $message)
            ->with('incoming_link', ['number' => $letter->number(), 'link' => Letter::link($token),
                'text' => $letter->whatsAppText($token), 'wa' => $letter->whatsAppUrl($token)]);
    }

    public function price(Request $request)
    {
        $money = 'required|integer|min:0|max:100000';
        $data = $request->validate([
            'sheet' => $money, 'photo' => $money, 'send' => $money,
            'max_photos' => 'required|integer|min:1|max:10',
            'chars_per_sheet' => 'required|integer|min:1|max:100000',
        ]);
        foreach ([Setting::LETTER_SHEET => 'sheet', Setting::LETTER_PHOTO => 'photo', Setting::LETTER_SEND => 'send',
            Setting::LETTER_MAX_PHOTOS => 'max_photos', Setting::LETTER_CHARS_PER_SHEET => 'chars_per_sheet'] as $key => $field) {
            Setting::put($key, (string) $data[$field]);
        }
        $tenge = fn (int $v) => number_format($v, 0, ',', ' ').' ₸';

        return back()->with('success', 'Цены писем: лист '.$tenge($data['sheet']).', фото '.$tenge($data['photo'])
            .', отправка '.$tenge($data['send']).'. Действуют для новых писем.');
    }

    public function pay(Request $request, Letter $letter)
    {
        $data = $request->validate(['payment_reference' => 'required|string|max:100', 'payment_verified' => 'accepted']);
        app(PaymentReferences::class)->assertUnused($data['payment_reference'], ['letters', $letter->id]);
        $this->move($letter, 'new', 'paid', fn () => [
            'payment_reference' => PaymentReferences::normalize($data['payment_reference']), 'paid_at' => now(), 'handled_by' => $request->user()->id,
        ]);

        return back()->with('success', 'Письмо '.$letter->number().($letter->isIncoming() ? ' оплачено — родственник видит его по ссылке.' : ' оплачено — можно печатать.'));
    }

    public function print(Letter $letter)
    {
        // Письмо от осуждённого сотрудник сам фотографировал — смотреть можно всегда; письмо родственника — после оплаты.
        abort_if(! $letter->isIncoming() && in_array($letter->status, ['new', 'rejected'], true), 409, 'Сначала сверьте оплату.');

        return response()->view('admin.letters.print', ['letter' => $letter->load(['prisoner.institution', 'photos' => fn ($q) => $q->orderBy('id')])])
            ->header('Cache-Control', 'private, no-store');
    }

    public function printed(Request $request, Letter $letter)
    {
        abort_if($letter->isIncoming(), 404);
        $this->move($letter, 'paid', 'printed', fn () => ['printed_at' => now(), 'handled_by' => $request->user()->id]);

        return back()->with('success', 'Письмо '.$letter->number().' напечатано — доставьте в учреждение.');
    }

    public function delivered(Request $request, Letter $letter)
    {
        abort_if($letter->isIncoming(), 404);
        $this->move($letter, 'printed', 'delivered', fn () => ['delivered_at' => now(), 'handled_by' => $request->user()->id]);

        return back()->with('success', 'Письмо '.$letter->number().' доставлено в учреждение.');
    }

    public function reject(Request $request, Letter $letter)
    {
        $data = $request->validate(['reason' => 'required|string|max:255']);
        $updated = Letter::whereKey($letter->id)->whereIn('status', ['new', 'paid'])->update([
            'status' => 'rejected', 'reject_reason' => $data['reason'], 'handled_by' => $request->user()->id, 'updated_at' => now(),
        ]);
        abort_unless($updated, 409, 'Письмо уже обработано.');

        return back()->with('success', 'Письмо '.$letter->number().' отклонено.'.($letter->status === 'paid' ? ' Верните оплату '.($letter->isIncoming() ? 'родственнику.' : 'отправителю.') : ''));
    }

    private function move(Letter $letter, string $from, string $to, callable $fields): void
    {
        try {
            $updated = Letter::whereKey($letter->id)->where('status', $from)->update(['status' => $to, 'updated_at' => now()] + $fields());
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['payment_reference' => 'Этот платёж уже использован.']);
        }
        abort_unless($updated, 409, 'Письмо уже обработано.');
    }
}
