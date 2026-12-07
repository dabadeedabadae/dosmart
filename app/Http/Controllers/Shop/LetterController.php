<?php

namespace App\Http\Controllers\Shop;

use App\Http\Controllers\Controller;
use App\Models\Institution;
use App\Models\Letter;
use App\Models\Prisoner;
use App\Models\Setting;
use App\Services\PrisonerAccounts;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Письмо близкому: родственник набирает текст и/или фотографирует рукописное письмо, оплачивает,
 * DoSmart печатает и передаёт в учреждение.
 */
class LetterController extends Controller
{
    public function form(Request $request)
    {
        return response()->view('shop.letter', [
            'institutions' => Institution::where('is_active', true)->orderBy('name')->get(),
            'rules' => Setting::letterRules(),
            'kaspiUrl' => config('pilot.kaspi_url'),
            // «Ответить» со страницы входящего письма подставляет учреждение и ФИО.
            'prefill' => [
                'institution_id' => (int) $request->query('institution_id') ?: null,
                'prisoner_name' => mb_substr((string) $request->query('prisoner_name'), 0, 255),
            ],
        ])->header('Cache-Control', 'no-store')->header('X-Robots-Tag', 'noindex');
    }

    public function store(Request $request, PrisonerAccounts $accounts)
    {
        $rules = Setting::letterRules();
        $max = $rules['max_photos'];
        $maxChars = $rules['chars_per_sheet'] * Letter::MAX_SHEETS;
        $request->merge([
            'sender_phone' => '+'.preg_replace('/\D/', '', (string) $request->input('sender_phone')),
            'body' => str_replace("\r\n", "\n", trim((string) $request->input('body'))),
        ]);
        $data = $request->validate([
            'institution_id' => 'required|integer',
            'prisoner_name' => 'required|string|min:3|max:255',
            'sender_name' => 'required|string|min:3|max:255',
            'sender_phone' => ['required', 'regex:/^\+7[0-9]{10}$/'],
            'body' => 'nullable|string|max:'.$maxChars,
            'pages' => 'nullable|array|max:'.$max,
            'pages.*' => 'file|mimes:jpg,jpeg,png,webp|max:5120',
            'photos' => 'nullable|array|max:'.$max,
            'photos.*' => 'file|mimes:jpg,jpeg,png,webp|max:5120',
            'rules' => 'accepted',
        ], [
            'sender_phone.regex' => 'Укажите номер WhatsApp в формате +7 705 621 8748.',
            'rules.accepted' => 'Подтвердите, что согласны с правилами.',
            'body.max' => 'Текст — не больше '.Letter::MAX_SHEETS.' листов ('.$maxChars.' знаков).',
            'pages.max' => 'Можно приложить не больше '.$max.' фото.',
            'photos.max' => 'Можно приложить не больше '.$max.' фото.',
            'pages.*.mimes' => 'Фото — в формате JPG, PNG или WEBP.',
            'photos.*.mimes' => 'Фото — в формате JPG, PNG или WEBP.',
            'pages.*.max' => 'Каждое фото — не больше 5 МБ.',
            'photos.*.max' => 'Каждое фото — не больше 5 МБ.',
        ]);
        $pages = $request->file('pages', []);
        $photos = $request->file('photos', []);
        if (($data['body'] ?? '') === '' && $pages === []) {
            throw ValidationException::withMessages(['body' => 'Напишите текст или приложите фото письма.']);
        }
        if (count($pages) + count($photos) > $max) {
            throw ValidationException::withMessages(['photos' => 'Можно приложить не больше '.$max.' фото вместе со страницами письма.']);
        }
        $institution = Institution::whereKey($data['institution_id'])->where('is_active', true)->first();
        $found = $institution ? $accounts->recipientByName($institution->id, $data['prisoner_name']) : collect();
        if ($found->count() !== 1) {
            throw ValidationException::withMessages(['prisoner_name' => $found->count() > 1
                ? 'В учреждении несколько человек с такими ФИО. Напишите нам в WhatsApp.'
                : 'Такого человека нет в списке учреждения. Проверьте ФИО — полностью, как в документах.']);
        }
        $body = $data['body'] ?? '';
        $quote = Letter::quoteFromRelative(Letter::chars($body), count($pages), count($photos), $rules);
        $letter = DB::transaction(function () use ($found, $data, $body, $quote, $pages, $photos) {
            $letter = Prisoner::findOrFail($found->first()->id)->letters()->create([
                'sender_name' => trim($data['sender_name']), 'sender_phone' => $data['sender_phone'], 'body' => $body,
                'sheets' => $quote['sheets'], 'photos_count' => $quote['photos'], 'price_minor' => $quote['total_minor'],
                'consented_at' => now(),
            ]);
            foreach ([['letter_page', $pages], ['photo', $photos]] as [$kind, $files]) {
                foreach ($files as $file) {
                    $letter->photos()->create(['kind' => $kind, 'mime' => $file->getMimeType(), 'data' => base64_encode($file->get())]);
                }
            }

            return $letter;
        });

        return redirect()->route('letters.form')->with('letter', ['number' => $letter->number(), 'price' => $letter->price_minor / 100]);
    }
}
