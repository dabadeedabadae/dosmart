<?php

namespace App\Services;

use App\Models\VoiceMessage;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Отправка голосового в Сойлефон: POST {url}/api/integrations/dosmart/voice (multipart, Bearer-секрет).
 * Сойлефон находит родственника по телефону и кладёт голосовое в контакт «DoSmart».
 */
class SoilephoneVoice
{
    public function configured(): bool
    {
        return (string) config('services.soilephone.url') !== '' && strlen((string) config('services.soilephone.voice_secret')) >= 32;
    }

    /** Возвращает итоговый статус. Не бросает исключений: ошибка сети — статус failed, повторим позже. */
    public function deliver(VoiceMessage $voice): string
    {
        if ($voice->status === 'delivered' || $voice->status === 'no_soilephone' || ! $voice->audio) {
            return $voice->status;
        }
        if (! $this->configured()) {
            return $voice->status; // остаётся new, отправим, когда подключат
        }
        $voice->increment('attempts');
        try {
            $response = Http::withToken((string) config('services.soilephone.voice_secret'))
                ->acceptJson()->timeout(15)->connectTimeout(5)
                ->attach('audio', base64_decode($voice->audio), 'voice-'.$voice->id.'.m4a', ['Content-Type' => 'audio/mp4'])
                ->post(rtrim((string) config('services.soilephone.url'), '/').'/api/integrations/dosmart/voice', [
                    'dosmart_id' => 'dosmart-voice-'.$voice->id,
                    'phone' => preg_replace('/\D/', '', $voice->relative_phone),
                    'sender_name' => $voice->prisoner_name,
                    'institution' => $voice->order?->institution_name,
                    'duration' => $voice->duration_sec,
                ]);
            $status = $response->json('status');
            if ($response->successful() && $status === 'delivered') {
                $voice->forceFill(['status' => 'delivered', 'delivered_at' => now(), 'audio' => null, 'last_error' => null,
                    'soilephone_message_id' => $response->json('message_id')])->save();
            } elseif ($response->status() === 404 && $status === 'no_soilephone') {
                $voice->forceFill(['status' => 'no_soilephone', 'audio' => null, 'last_error' => null])->save();
            } else {
                $voice->forceFill(['status' => 'failed', 'last_error' => 'HTTP '.$response->status()])->save();
            }
        } catch (Throwable $e) {
            Log::warning('Сойлефон: голосовое не отправлено', ['voice' => $voice->id, 'error' => $e->getMessage()]);
            $voice->forceFill(['status' => 'failed', 'last_error' => mb_substr($e->getMessage(), 0, 250)])->save();
        }

        return $voice->status;
    }

    /** Повтор для недоставленных: планировщик каждые 5 минут. Старше суток не пробуем. */
    public function retryPending(): int
    {
        $count = 0;
        VoiceMessage::whereIn('status', ['new', 'failed'])->whereNotNull('audio')
            ->where('attempts', '<', VoiceMessage::MAX_ATTEMPTS)->where('created_at', '>=', now()->subDay())
            ->orderBy('id')->limit(50)->get()
            ->each(function (VoiceMessage $voice) use (&$count) {
                $this->deliver($voice);
                $count++;
            });

        return $count;
    }
}
