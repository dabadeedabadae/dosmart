<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Letter;
use App\Models\Setting;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/** Письма родственников: сверка оплаты → печать → передача в администрацию учреждения. */
class LetterController extends Controller
{
    public function index(Request $request)
    {
        $status = $request->validate(['status' => 'nullable|in:'.implode(',', array_keys(Letter::STATUSES))])['status'] ?? 'new';
        $letters = Letter::with(['prisoner.institution'])->where('status', $status)
            ->orderBy('id', in_array($status, ['new', 'paid', 'printed'], true) ? 'asc' : 'desc')->paginate(30)->withQueryString();

        return response()->view('admin.letters.index', [
            'letters' => $letters, 'status' => $status, 'rules' => Setting::letterRules(),
            'counts' => Letter::selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status'),
        ])->header('Cache-Control', 'private, no-store');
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
        $this->move($letter, 'new', 'paid', fn () => [
            'payment_reference' => mb_strtoupper(trim($data['payment_reference'])), 'paid_at' => now(), 'handled_by' => $request->user()->id,
        ]);

        return back()->with('success', 'Письмо '.$letter->number().' оплачено — можно печатать.');
    }

    public function print(Letter $letter)
    {
        abort_if(in_array($letter->status, ['new', 'rejected'], true), 409, 'Сначала сверьте оплату.');

        return response()->view('admin.letters.print', ['letter' => $letter->load(['prisoner.institution', 'photos' => fn ($q) => $q->orderBy('id')])])
            ->header('Cache-Control', 'private, no-store');
    }

    public function printed(Request $request, Letter $letter)
    {
        $this->move($letter, 'paid', 'printed', fn () => ['printed_at' => now(), 'handled_by' => $request->user()->id]);

        return back()->with('success', 'Письмо '.$letter->number().' напечатано — доставьте в учреждение.');
    }

    public function delivered(Request $request, Letter $letter)
    {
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

        return back()->with('success', 'Письмо '.$letter->number().' отклонено.'.($letter->status === 'paid' ? ' Верните оплату отправителю.' : ''));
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
