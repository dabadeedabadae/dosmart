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

/** Письмо близкому: родственник пишет на сайте и оплачивает, DoSmart печатает и передаёт в учреждение. */
class LetterController extends Controller
{
    public function form()
    {
        return response()->view('shop.letter', [
            'institutions' => Institution::where('is_active', true)->orderBy('name')->get(),
            'price' => Setting::letterPriceTenge(),
            'kaspiUrl' => config('pilot.kaspi_url'),
        ])->header('Cache-Control', 'no-store')->header('X-Robots-Tag', 'noindex');
    }

    public function store(Request $request, PrisonerAccounts $accounts)
    {
        $request->merge(['sender_phone' => '+'.preg_replace('/\D/', '', (string) $request->input('sender_phone'))]);
        $data = $request->validate([
            'institution_id' => 'required|integer',
            'prisoner_name' => 'required|string|min:3|max:255',
            'sender_name' => 'required|string|min:3|max:255',
            'sender_phone' => ['required', 'regex:/^\+7[0-9]{10}$/'],
            'body' => 'required|string|min:10|max:'.Letter::MAX_CHARS,
            'photos' => 'nullable|array|max:'.Letter::MAX_PHOTOS,
            'photos.*' => 'file|mimes:jpg,jpeg,png,webp|max:5120',
            'rules' => 'accepted',
        ], [
            'sender_phone.regex' => 'Укажите номер WhatsApp в формате +7 705 621 8748.',
            'rules.accepted' => 'Подтвердите, что согласны с правилами.',
            'body.max' => 'Письмо — не больше одной страницы ('.Letter::MAX_CHARS.' знаков).',
            'body.required' => 'Напишите текст письма.',
            'photos.max' => 'Можно приложить не больше '.Letter::MAX_PHOTOS.' фото.',
            'photos.*.mimes' => 'Фото — в формате JPG, PNG или WEBP.',
            'photos.*.max' => 'Каждое фото — не больше 5 МБ.',
        ]);
        $institution = Institution::whereKey($data['institution_id'])->where('is_active', true)->first();
        $found = $institution ? $accounts->recipientByName($institution->id, $data['prisoner_name']) : collect();
        if ($found->count() !== 1) {
            throw ValidationException::withMessages(['prisoner_name' => $found->count() > 1
                ? 'В учреждении несколько человек с такими ФИО. Напишите нам в WhatsApp.'
                : 'Такого человека нет в списке учреждения. Проверьте ФИО — полностью, как в документах.']);
        }
        $letter = DB::transaction(function () use ($found, $data, $request) {
            $letter = Prisoner::findOrFail($found->first()->id)->letters()->create([
                'sender_name' => trim($data['sender_name']), 'sender_phone' => $data['sender_phone'],
                'body' => trim($data['body']), 'price_minor' => Setting::letterPriceTenge() * 100, 'consented_at' => now(),
            ]);
            foreach ($request->file('photos', []) as $photo) {
                $letter->photos()->create(['mime' => $photo->getMimeType(), 'data' => base64_encode($photo->get())]);
            }

            return $letter;
        });

        return redirect()->route('letters.form')->with('letter', ['number' => $letter->number(), 'price' => $letter->price_minor / 100]);
    }
}
