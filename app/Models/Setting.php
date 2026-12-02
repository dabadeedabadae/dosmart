<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Настройки, которые меняют в админке (например, цена письма). */
class Setting extends Model
{
    public const LETTER_PRICE = 'letter_price_tenge';

    public const DEFAULTS = [self::LETTER_PRICE => 500];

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

    public static function letterPriceTenge(): int
    {
        return (int) static::get(self::LETTER_PRICE);
    }
}
