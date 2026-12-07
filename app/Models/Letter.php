<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * Письмо. to_prisoner — родственник пишет на сайте: оплата → печать → передача в учреждение.
 * from_prisoner — сотрудник фотографирует бумажное письмо осуждённого: родственник платит и читает по ссылке /l/{token}.
 */
class Letter extends Model
{
    public const STATUSES = [
        'new' => 'Ждёт оплаты', 'paid' => 'Оплачено — напечатать', 'printed' => 'Напечатано — доставить',
        'delivered' => 'Доставлено в учреждение', 'rejected' => 'Отклонено',
    ];

    public const DIRECTIONS = ['to_prisoner' => 'Родственников осуждённым', 'from_prisoner' => 'От осуждённых'];

    /** Статусы писем от осуждённых: оплачено — значит, открыто родственнику. */
    public const INCOMING_STATUSES = ['new' => 'Ждёт оплаты', 'paid' => 'Оплачено — открыто', 'rejected' => 'Отклонено'];

    /** Сколько дней храним текст и фото: после доставки (to_prisoner) или оплаты (from_prisoner). */
    public const KEEP_DAYS = 90;

    /** Больше 10 листов набранного текста не принимаем. */
    public const MAX_SHEETS = 10;

    protected $fillable = ['direction', 'sender_name', 'sender_phone', 'relative_name', 'relative_phone',
        'body', 'sheets', 'photos_count', 'price_minor', 'consented_at'];

    protected $hidden = ['access_token_hash'];

    protected $casts = ['price_minor' => 'integer', 'sheets' => 'integer', 'photos_count' => 'integer',
        'paid_at' => 'datetime', 'printed_at' => 'datetime', 'delivered_at' => 'datetime', 'consented_at' => 'datetime',
        'purged_at' => 'datetime', 'link_sent_at' => 'datetime'];

    /** Рассылка писем от осуждённых — группами по столько писем (последняя — сколько осталось). */
    public const SEND_GROUP = 5;

    /**
     * Удаляет текст и фото писем старше срока хранения. Номер, суммы, даты, ФИО остаются для отчёта.
     * Возвращает число очищенных писем.
     */
    public static function purgeExpired(): int
    {
        $before = now()->subDays(self::KEEP_DAYS);
        $count = 0;
        static::whereNull('purged_at')
            ->where(fn ($q) => $q->where(fn ($q) => $q->where('direction', 'to_prisoner')->where('status', 'delivered')->where('delivered_at', '<=', $before))
                ->orWhere(fn ($q) => $q->where('direction', 'from_prisoner')->where('status', 'paid')->where('paid_at', '<=', $before)))
            ->chunkById(100, function ($letters) use (&$count) {
                foreach ($letters as $letter) {
                    \Illuminate\Support\Facades\DB::transaction(function () use ($letter) {
                        $letter->photos()->delete();
                        $letter->forceFill(['body' => '', 'purged_at' => now()])->save();
                    });
                    $count++;
                }
            });

        return $count;
    }

    /**
     * Цена письма: листы × цена листа + фото × цена фото + отправка. Одна формула для сайта, админки и тестов.
     * Листов = ceil(знаков / знаков на лист); без текста — 0. Фото страниц рукописного письма — тоже фото.
     *
     * $sheets задаётся явно для письма от осуждённого: там лист — это сфотографированная страница.
     *
     * @param  array{sheet:int, photo:int, send:int, chars_per_sheet:int}|null  $rules
     * @return array{sheets:int, photos:int, sheet_minor:int, photo_minor:int, send_minor:int, total_minor:int}
     */
    public static function quote(int $chars, int $photos, ?array $rules = null, ?int $sheets = null): array
    {
        $rules ??= Setting::letterRules();
        $sheets ??= $chars > 0 ? (int) ceil($chars / $rules['chars_per_sheet']) : 0;
        $photos = max(0, $photos);
        $sheetMinor = $sheets * $rules['sheet'] * 100;
        $photoMinor = $photos * $rules['photo'] * 100;
        $sendMinor = $rules['send'] * 100;

        return [
            'sheets' => $sheets, 'photos' => $photos, 'sheet_minor' => $sheetMinor, 'photo_minor' => $photoMinor,
            'send_minor' => $sendMinor, 'total_minor' => $sheetMinor + $photoMinor + $sendMinor,
        ];
    }

    /**
     * Письмо от родственника: страница рукописного письма — это лист (как лист текста), а не фото.
     * Листы = листы текста + страницы письма; фото — только семейные и другие фото.
     */
    public static function quoteFromRelative(int $chars, int $pages, int $photos, ?array $rules = null): array
    {
        $rules ??= Setting::letterRules();
        $textSheets = $chars > 0 ? (int) ceil($chars / $rules['chars_per_sheet']) : 0;

        return self::quote($chars, $photos, $rules, $textSheets + max(0, $pages));
    }

    /** Знаки текста так же, как считает браузер (переводы строк — по одному знаку). */
    public static function chars(?string $body): int
    {
        return mb_strlen(str_replace("\r\n", "\n", trim((string) $body)));
    }

    /**
     * Письмо от осуждённого: листы — по числу сфотографированных страниц, а если страниц нет — по набранному тексту.
     * Страницы — это листы письма, а не «фото», поэтому 1 страница = лист + отправка = 800 ₸ по умолчанию.
     */
    public static function quoteIncoming(int $chars, int $pages, ?array $rules = null): array
    {
        $rules ??= Setting::letterRules();
        $sheets = $pages > 0 ? $pages : ($chars > 0 ? (int) ceil($chars / $rules['chars_per_sheet']) : 0);

        return self::quote($chars, 0, $rules, $sheets);
    }

    public static function hashToken(string $token): string
    {
        return hash('sha256', $token);
    }

    /** Новая секретная ссылка: старая перестаёт работать. Токен возвращается один раз и в базе не хранится. */
    public function issueAccessToken(): string
    {
        $token = Str::random(48);
        $this->forceFill(['access_token_hash' => self::hashToken($token), 'link_sent_at' => now()])->save();

        return $token;
    }

    public static function byToken(string $token): ?self
    {
        if (! preg_match('/^[A-Za-z0-9]{40,64}$/', $token)) {
            return null;
        }

        return static::where('direction', 'from_prisoner')->where('access_token_hash', self::hashToken($token))->first();
    }

    public function isIncoming(): bool
    {
        return $this->direction === 'from_prisoner';
    }

    public static function link(string $token): string
    {
        return rtrim((string) config('app.url'), '/').'/l/'.$token;
    }

    /** Текст для WhatsApp родственнику: от кого письмо, сколько стоит, как оплатить, ссылка. */
    public function whatsAppText(string $token): string
    {
        $sum = number_format($this->price_minor / 100, 0, ',', ' ');

        return 'Здравствуйте! Вам письмо от '.$this->prisoner->full_name.' ('.$this->prisoner->institution->name.'), № '.$this->number().'. '
            .'Чтобы прочитать, оплатите '.$sum.' ₸ через Kaspi с номером '.$this->number().' в комментарии и пришлите квитанцию. '
            .'Ссылка: '.self::link($token);
    }

    public function whatsAppUrl(string $token): string
    {
        return 'https://wa.me/'.preg_replace('/\D/', '', (string) $this->relative_phone).'?text='.rawurlencode($this->whatsAppText($token));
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
