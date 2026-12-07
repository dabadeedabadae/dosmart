<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Голосовое осуждённого родственнику через Сойлефон. Одно на заказ. */
class VoiceMessage extends Model
{
    public const MAX_SECONDS = 30;

    public const MAX_BYTES = 1_500_000;

    /** Голосовое можно записать в течение 2 часов после заявки. */
    public const WINDOW_MINUTES = 120;

    /** Сколько раз пробуем доставить, если Сойлефон не ответил. */
    public const MAX_ATTEMPTS = 12;

    public const STATUS_LABELS = [
        'new' => 'ждёт отправки',
        'delivered' => 'доставлено в Сойлефон',
        'no_soilephone' => 'у родственника нет Сойлефона',
        'failed' => 'не доставлено',
    ];

    protected $fillable = ['order_id', 'institution_id', 'prisoner_name', 'relative_phone', 'duration_sec', 'size_bytes', 'audio'];

    protected $attributes = ['status' => 'new', 'attempts' => 0];

    protected $hidden = ['audio'];

    protected $casts = ['delivered_at' => 'datetime', 'duration_sec' => 'integer', 'size_bytes' => 'integer', 'attempts' => 'integer'];

    public function order()
    {
        return $this->belongsTo(Order::class);
    }

    public function statusLabel(): string
    {
        return self::STATUS_LABELS[$this->status] ?? $this->status;
    }

    /** Ключ, который планшет получает вместе с номером заявки. Без отдельной колонки: HMAC от id заказа. */
    public static function tokenFor(Order $order): string
    {
        return hash_hmac('sha256', 'order-voice:'.$order->id, (string) config('app.key'));
    }
}
