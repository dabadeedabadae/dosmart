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
.photos { margin-top: 12px; display: flex; gap: 8mm; flex-wrap: wrap; page-break-inside: avoid; }
.photos img { max-width: 85mm; max-height: 110mm; object-fit: contain; border: 1px solid #999; }
.foot { margin-top: 14px; font-size: 9.5pt; color: #333; border-top: 1px solid #999; padding-top: 4px; }
.no-print { margin: 12px auto; max-width: 180mm; font-family: sans-serif; }
@media print { .no-print { display: none; } }
</style>
</head>
<body>
<div class="no-print"><button onclick="window.print()">Печать</button></div>
<div class="sheet">
    <div class="head"><strong>DOSMART market · письмо {{ $letter->number() }}</strong><span>{{ $letter->created_at->timezone('Asia/Almaty')->format('d.m.Y') }}</span></div>
    <table class="meta">
        <tr><td>Кому:</td><td><strong>{{ $letter->prisoner->full_name }}</strong>, {{ $letter->prisoner->institution->name }}@if($letter->prisoner->squad), отряд {{ $letter->prisoner->squad }}@endif</td></tr>
        <tr><td>От кого:</td><td>{{ $letter->sender_name }}</td></tr>
    </table>
    <div class="body">{{ $letter->body }}</div>
    @if($letter->photos->isNotEmpty())
        <div class="photos">@foreach($letter->photos as $photo)<img src="{{ $photo->dataUri() }}" alt="Фото к письму">@endforeach</div>
    @endif
    <div class="foot">Письмо принято через сервис DOSMART market и доставлено DoSmart в учреждение для вручения адресату.</div>
</div>
</body>
</html>
