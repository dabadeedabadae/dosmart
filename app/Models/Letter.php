<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Письмо родственника осуждённому: оплата → печать → передача в администрацию учреждения. */
class Letter extends Model
{
    public const STATUSES = [
        'new' => 'Ждёт оплаты', 'paid' => 'Оплачено — напечатать', 'printed' => 'Напечатано — доставить',
        'delivered' => 'Доставлено в учреждение', 'rejected' => 'Отклонено',
    ];

    /** Одна страница A4. */
    public const MAX_CHARS = 3000;

    public const MAX_PHOTOS = 2;

    protected $fillable = ['sender_name', 'sender_phone', 'body', 'price_minor', 'consented_at'];

    protected $casts = ['price_minor' => 'integer', 'paid_at' => 'datetime', 'printed_at' => 'datetime',
        'delivered_at' => 'datetime', 'consented_at' => 'datetime'];

    public function number(): string
    {
        return 'П-'.$this->id;
    }

    public function prisoner()
    {
        return $this->belongsTo(Prisoner::class);
    }

    public function photos()
    {
        return $this->hasMany(LetterPhoto::class);
    }
}
