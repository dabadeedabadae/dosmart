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

    public const DEFAULTS = [
        self::LETTER_SHEET => 300,
        self::LETTER_PHOTO => 150,
        self::LETTER_SEND => 500,
        self::LETTER_MAX_PHOTOS => 5,
        self::LETTER_CHARS_PER_SHEET => 3000,
    ];

    protected $primaryKey = 'key';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = ['key', 'value'];

    public static function get(string $key): ?string
    {
        return static::find($key)?->value ?? (isset(self::DEFAULTS[$key]) ? (string) self::DEFAULTS[$key] : null);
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
