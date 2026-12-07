<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\VoiceMessage;
use App\Services\SoilephoneVoice;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Голосовое родственнику с планшета: после заявки осуждённый записывает до 30 секунд («оплати заказ»).
 * Телефон и ФИО берём из заявки, планшет их не передаёт. Одно голосовое на заявку.
 */
class VoiceMessageController extends Controller
{
    private const MESSAGES = [
        'delivered' => 'Голосовое отправлено родственнику в Сойлефон.',
        'no_soilephone' => 'У родственника нет приложения Сойлефон — голосовое не доставлено.',
        'new' => 'Голосовое сохранено и будет отправлено родственнику.',
        'failed' => 'Голосовое сохранено. Отправим родственнику, как только появится связь.',
    ];

    public function store(Request $request, SoilephoneVoice $soilephone)
    {
        $data = $request->validate([
            'order_number' => 'required|string|max:64',
            'voice_token' => 'required|string|size:64',
            'duration' => 'required|integer|min:1|max:'.(VoiceMessage::MAX_SECONDS + 1),
            'audio' => 'required|string|max:'.(int) ceil(VoiceMessage::MAX_BYTES * 4 / 3 + 4),
        ]);
        $order = Order::where('order_number', $data['order_number'])->first();
        abort_unless($order && hash_equals(VoiceMessage::tokenFor($order), $data['voice_token']), 404, 'Заявка не найдена.');
        $institution = $request->attributes->get('prisoner_terminal_institution');
        abort_if($institution && (int) $order->institution_id !== (int) $institution, 404, 'Заявка не найдена.');
        abort_if($order->created_at->lt(now()->subMinutes(VoiceMessage::WINDOW_MINUTES)), 410, 'Время для голосового по этой заявке истекло.');
        abort_if($order->contact_phone === '' || $order->contact_phone === null, 422, 'В заявке нет телефона родственника.');

        $audio = base64_decode($data['audio'], true);
        // m4a/mp4: на 4-м байте «ftyp».
        if ($audio === false || strlen($audio) < 100 || strlen($audio) > VoiceMessage::MAX_BYTES || substr($audio, 4, 4) !== 'ftyp') {
            throw ValidationException::withMessages(['audio' => 'Запись не получилась. Запишите голосовое ещё раз.']);
        }

        try {
            $voice = VoiceMessage::create([
                'order_id' => $order->id, 'institution_id' => $order->institution_id,
                'prisoner_name' => $order->prisoner_name, 'relative_phone' => $order->contact_phone,
                'duration_sec' => min((int) $data['duration'], VoiceMessage::MAX_SECONDS), 'size_bytes' => strlen($audio),
                'audio' => base64_encode($audio),
            ]);
        } catch (QueryException) {
            abort(409, 'Голосовое по этой заявке уже отправлено.');
        }
        $status = $soilephone->deliver($voice->setRelation('order', $order));

        return response()->json(['status' => $status, 'message' => self::MESSAGES[$status] ?? self::MESSAGES['failed']], 201)
            ->header('Cache-Control', 'no-store');
    }
}
