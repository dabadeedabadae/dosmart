<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Настройки, которые меняют в админке (цены писем и т. п.). */
class Setting extends Model
{
    public const LETTER_SHEET = 'letter_sheet_tenge';

    public const LETTER_PHOTO = 'letter_photo_tenge';

    public const LETTER_SEND = 'letter_send_tenge';

    public const LETTER_MAX_PHOTOS = 'letter_max_photos';

    public const LETTER_CHARS_PER_SHEET = 'letter_chars_per_sheet';

    /** Приём заявок на пополнение: 1 — открыт, 0 — форма видна, но кнопка неактивна и сервер заявку не примет. */
    public const TOPUP_OPEN = 'topup_open';

    /** Реквизиты продавца для публичной оферты (наименование, БИН, адрес, контакты) — вписываются в админке. */
    public const SELLER_DETAILS = 'seller_details';

    /** Редакция оферты: меняйте дату, когда меняется текст resources/views/shop/offer.blade.php. */
    public const OFFER_VERSION = '2026-12-07';

    public const TOPUP_CLOSED_MESSAGE = 'Приём заявок временно недоступен. Попробуйте позже.';

    public const DEFAULTS = [
        self::LETTER_SHEET => 300,
        self::LETTER_PHOTO => 150,
        self::LETTER_SEND => 500,
        self::LETTER_MAX_PHOTOS => 5,
        self::LETTER_CHARS_PER_SHEET => 3000,
        self::TOPUP_OPEN => 0,
    ];

    protected $primaryKey = 'key';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = ['key', 'value'];

    public static function get(string $key): ?string
    {
        return static::find($key)?->value ?? (isset(self::DEFAULTS[$key]) ? (string) self::DEFAULTS[$key] : null);
    }

    public static function sellerDetails(): string
    {
        $own = trim((string) static::find(self::SELLER_DETAILS)?->value);
        if ($own !== '') return $own;
        // Иначе — те же реквизиты, что на странице «О продавце» (настройки сервера).
        $s = (array) config('consumer.seller');
        $lines = array_filter([
            $s['name'] ?? null,
            $s['registration'] ?? null,
            filled($s['address_ru'] ?? null) ? 'Адрес: '.$s['address_ru'] : null,
            filled($s['phone'] ?? null) ? 'Телефон: '.$s['phone'] : null,
            filled($s['email'] ?? null) ? 'E-mail: '.$s['email'] : null,
        ], fn ($v) => is_string($v) && trim($v) !== '');
        return count($lines) >= 2 ? implode("\n", array_map('trim', $lines)) : '';
    }

    public static function topUpOpen(): bool
    {
        return static::get(self::TOPUP_OPEN) === '1';
    }

    /** Отказ, если приём заявок на пополнение закрыт. */
    public static function assertTopUpOpen(string $field = 'amount'): void
    {
        if (! self::topUpOpen()) {
            throw \Illuminate\Validation\ValidationException::withMessages([$field => self::TOPUP_CLOSED_MESSAGE]);
        }
    }

    public static function put(string $key, string $value): void
    {
        static::updateOrCreate(['key' => $key], ['value' => $value]);
    }

    /**
     * Цены и правила писем одним запросом.
     *
     * @return array{sheet:int, photo:int, send:int, max_photos:int, chars_per_sheet:int}
     */
    public static function letterRules(): array
    {
        $stored = static::whereIn('key', array_keys(self::DEFAULTS))->pluck('value', 'key');
        $value = fn (string $key) => (int) ($stored[$key] ?? self::DEFAULTS[$key]);

        return [
            'sheet' => $value(self::LETTER_SHEET),
            'photo' => $value(self::LETTER_PHOTO),
            'send' => $value(self::LETTER_SEND),
            'max_photos' => max(1, $value(self::LETTER_MAX_PHOTOS)),
            'chars_per_sheet' => max(1, $value(self::LETTER_CHARS_PER_SHEET)),
        ];
    }
}
