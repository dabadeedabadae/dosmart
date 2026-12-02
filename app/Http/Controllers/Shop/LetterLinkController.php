<?php

namespace App\Http\Controllers\Shop;

use App\Http\Controllers\Controller;
use App\Models\Letter;
use App\Models\LetterPhoto;

/**
 * Письмо от осуждённого для родственника по секретной ссылке /l/{token}.
 * До оплаты — только от кого, когда и сколько стоит. Ни текста, ни фото, ни их количества.
 */
class LetterLinkController extends Controller
{
    private const HEADERS = ['Cache-Control' => 'private, no-store', 'X-Robots-Tag' => 'noindex, nofollow', 'Referrer-Policy' => 'no-referrer'];

    public function show(string $token)
    {
        $letter = $this->letter($token);
        $paid = $letter->status === 'paid';
        if ($paid) {
            $letter->load(['photos' => fn ($q) => $q->select(['id', 'letter_id', 'kind'])->orderBy('id')]);
        }

        return response()->view('shop.letter-link', [
            'letter' => $letter, 'token' => $token, 'paid' => $paid, 'kaspiUrl' => config('pilot.kaspi_url'),
        ])->withHeaders(self::HEADERS);
    }

    /** Фото каждый раз проверяет ссылку, оплату и то, что фото из этого письма. */
    public function photo(string $token, int $photo)
    {
        $letter = $this->letter($token);
        abort_unless($letter->status === 'paid', 404);
        $file = LetterPhoto::where('letter_id', $letter->id)->whereKey($photo)->firstOrFail();
        $bytes = base64_decode($file->data, true);
        abort_if($bytes === false, 404);

        return response($bytes, 200, self::HEADERS + [
            'Content-Type' => in_array($file->mime, ['image/jpeg', 'image/png', 'image/webp'], true) ? $file->mime : 'application/octet-stream',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Disposition' => 'inline; filename="letter-'.$letter->id.'-'.$file->id.'.'.(['image/png' => 'png', 'image/webp' => 'webp'][$file->mime] ?? 'jpg').'"',
        ]);
    }

    private function letter(string $token): Letter
    {
        $letter = Letter::byToken($token);
        abort_if(! $letter || $letter->status === 'rejected', 404);

        return $letter->loadMissing('prisoner.institution');
    }
}
