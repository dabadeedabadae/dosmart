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

    /** Больше 10 листов набранного текста не принимаем. */
    public const MAX_SHEETS = 10;

    protected $fillable = ['sender_name', 'sender_phone', 'body', 'sheets', 'photos_count', 'price_minor', 'consented_at'];

    protected $casts = ['price_minor' => 'integer', 'sheets' => 'integer', 'photos_count' => 'integer',
        'paid_at' => 'datetime', 'printed_at' => 'datetime', 'delivered_at' => 'datetime', 'consented_at' => 'datetime'];

    /**
     * Цена письма: листы × цена листа + фото × цена фото + отправка. Одна формула для сайта, админки и тестов.
     * Листов = ceil(знаков / знаков на лист); без текста — 0. Фото страниц рукописного письма — тоже фото.
     *
     * @param  array{sheet:int, photo:int, send:int, chars_per_sheet:int}|null  $rules
     * @return array{sheets:int, photos:int, sheet_minor:int, photo_minor:int, send_minor:int, total_minor:int}
     */
    public static function quote(int $chars, int $photos, ?array $rules = null): array
    {
        $rules ??= Setting::letterRules();
        $sheets = $chars > 0 ? (int) ceil($chars / $rules['chars_per_sheet']) : 0;
        $photos = max(0, $photos);
        $sheetMinor = $sheets * $rules['sheet'] * 100;
        $photoMinor = $photos * $rules['photo'] * 100;
        $sendMinor = $rules['send'] * 100;

        return [
            'sheets' => $sheets, 'photos' => $photos, 'sheet_minor' => $sheetMinor, 'photo_minor' => $photoMinor,
            'send_minor' => $sendMinor, 'total_minor' => $sheetMinor + $photoMinor + $sendMinor,
        ];
    }

    /** Знаки текста так же, как считает браузер (переводы строк — по одному знаку). */
    public static function chars(?string $body): int
    {
        return mb_strlen(str_replace("\r\n", "\n", trim((string) $body)));
    }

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
