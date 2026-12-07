<!doctype html>
<html lang="ru">
<head>
<meta charset="utf-8">
<title>Письмо {{ $letter->number() }}</title>
<style>
@page { size: A4; margin: 15mm; }
body { font-family: "Times New Roman", serif; font-size: 13pt; line-height: 1.45; color: #000; margin: 0; }
.sheet { max-width: 180mm; margin: 0 auto; }
.head { display: flex; justify-content: space-between; border-bottom: 1px solid #000; padding-bottom: 6px; margin-bottom: 10px; font-size: 10.5pt; }
.meta { margin: 0 0 12px; font-size: 11.5pt; }
.meta td { padding: 1px 10px 1px 0; vertical-align: top; }
.body { white-space: pre-wrap; word-wrap: break-word; }
.foot { margin-top: 14px; font-size: 9.5pt; color: #333; border-top: 1px solid #999; padding-top: 4px; }
.label { font-size: 9.5pt; color: #333; margin: 0 0 2mm; }
/* Страница рукописного письма — на отдельном листе во всю страницу (A4 минус поля 15 мм). */
.page { break-before: page; page-break-before: always; height: 262mm; display: flex; flex-direction: column; align-items: center; }
.page img { flex: 1; min-height: 0; max-width: 180mm; width: auto; object-fit: contain; }
/* Обычные фото — по 2 на лист. */
.photos { break-before: page; page-break-before: always; display: flex; flex-direction: column; align-items: center; gap: 6mm; }
.photos img { max-width: 180mm; max-height: 122mm; object-fit: contain; border: 1px solid #999; }
.no-print { margin: 12px auto; max-width: 180mm; font-family: sans-serif; }
@media screen { .page, .photos { border-top: 2px dashed #bbb; margin: 8mm auto; padding-top: 6mm; max-width: 180mm; height: auto; } .page img { max-height: 250mm; } }
@media print { .no-print { display: none; } }
</style>
</head>
<body>
@php($pages = $letter->photos->where('kind', 'letter_page')->values())
@php($photos = $letter->photos->where('kind', '!=', 'letter_page')->values())
<div class="no-print"><button onclick="window.print()">Печать</button> Листов к оплате: {{ $letter->sheets }}, страниц письма (фото): {{ $pages->count() }}, фото: {{ $photos->count() }}.</div>
<div class="sheet">
    <div class="head"><strong>DOSMART market · письмо {{ $letter->number() }}</strong><span>{{ $letter->created_at->timezone('Asia/Almaty')->format('d.m.Y') }}</span></div>
    <table class="meta">
        @if($letter->isIncoming())
        <tr><td>От кого:</td><td><strong>{{ $letter->prisoner->full_name }}</strong>, {{ $letter->prisoner->institution->name }}@if($letter->prisoner->squad), отряд {{ $letter->prisoner->squad }}@endif</td></tr>
        <tr><td>Кому:</td><td>{{ $letter->relative_name }}, {{ $letter->relative_phone }}</td></tr>
        @else
        <tr><td>Кому:</td><td><strong>{{ $letter->prisoner->full_name }}</strong>, {{ $letter->prisoner->institution->name }}@if($letter->prisoner->squad), отряд {{ $letter->prisoner->squad }}@endif</td></tr>
        <tr><td>От кого:</td><td>{{ $letter->sender_name }}</td></tr>
        @endif
    </table>
    @if($letter->purged_at)
        <p><strong>Текст и фото удалены по сроку хранения {{ $letter->purged_at->timezone('Asia/Almaty')->format('d.m.Y') }}.</strong></p>
    @elseif($letter->body !== '')
        <div class="body">{{ $letter->body }}</div>
    @else
        <p>Письмо написано от руки. Страниц письма: {{ $pages->count() }} — на следующих листах.</p>
    @endif
    <div class="foot">
        @if($letter->isIncoming())
            Письмо осуждённого передано через сервис DOSMART market. Статус: {{ \App\Models\Letter::INCOMING_STATUSES[$letter->status] ?? $letter->status }}.
        @else
            Письмо принято через сервис DOSMART market и доставлено DoSmart в учреждение для вручения адресату.
        @endif
    </div>
</div>
@foreach($pages as $i => $page)
    <div class="page"><p class="label">{{ $letter->number() }} · страница письма {{ $i + 1 }} из {{ $pages->count() }}</p><img src="{{ $page->dataUri() }}" alt="Страница письма {{ $i + 1 }}"></div>
@endforeach
@foreach($photos->chunk(2) as $pair)
    <div class="photos"><p class="label">{{ $letter->number() }} · фото для: {{ $letter->prisoner->full_name }}</p>@foreach($pair as $photo)<img src="{{ $photo->dataUri() }}" alt="Фото к письму">@endforeach</div>
@endforeach
</body>
</html>
