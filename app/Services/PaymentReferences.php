<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Один платёж Kaspi засчитывается один раз — во всех таблицах сразу: письма, пополнения счёта, заказы.
 * Номера сравниваем без учёта регистра и пробелов: «kaspi 55» и «KASPI55» — один платёж.
 *
 * Проверяем только полные номера (от MIN_LENGTH знаков). На 02.12.2026 в заказах сотрудники пишут последние
 * 4 цифры (одни и те же 4 цифры у постоянного плательщика — до 12 заказов), и проверка коротких номеров
 * остановила бы подтверждение оплаты. Когда начнут вписывать полный номер платежа, защита заработает сама.
 */
class PaymentReferences
{
    public const MIN_LENGTH = 6;

    private const PLACES = [
        'letters' => ['payment_reference', 'письма'],
        'prisoner_transfers' => ['payment_reference', 'пополнения авансового счёта'],
        'orders' => ['kaspi_transaction_id', 'заказа'],
    ];

    public static function normalize(string $reference): string
    {
        return mb_strtoupper((string) preg_replace('/\s+/u', '', $reference));
    }

    /**
     * @param  array{0:string, 1:int}|null  $except  [таблица, id] — запись, которой номер присваивается сейчас
     *
     * @throws ValidationException
     */
    public function assertUnused(string $reference, ?array $except = null, string $field = 'payment_reference'): void
    {
        $normalized = self::normalize($reference);
        if ($normalized === '') {
            throw ValidationException::withMessages([$field => 'Укажите номер платежа Kaspi.']);
        }
        if (mb_strlen($normalized) < self::MIN_LENGTH) {
            return;
        }
        foreach (self::PLACES as $table => [$column, $label]) {
            $found = DB::table($table)->whereNotNull($column)
                ->whereRaw("upper(replace($column, ' ', '')) = ?", [$normalized])
                ->when($except && $except[0] === $table, fn ($q) => $q->where('id', '!=', $except[1]))
                ->exists();
            if ($found) {
                throw ValidationException::withMessages([$field => 'Этот платёж Kaspi уже засчитан для '.$label.'. Один платёж — одна услуга.']);
            }
        }
    }
}
