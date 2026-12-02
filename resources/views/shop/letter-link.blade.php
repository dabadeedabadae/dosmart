@extends('shop.layout')
@section('title', 'Письмо — Dosmart')
@section('body-class', 'checkout-page')
@section('content')
<div class="checkout-wrap">
<div class="checkout-heading"><span class="checkout-kicker">ПИСЬМО {{ $letter->number() }}</span>
<h1>Письмо от {{ $letter->prisoner->full_name }}</h1>
<p>{{ $letter->prisoner->institution->name }} · {{ $letter->created_at->timezone('Asia/Almaty')->format('d.m.Y') }}</p></div>
@if(! $paid)
<section class="checkout-panel">
<h2>Стоимость — {{ number_format($letter->price_minor / 100, 0, ',', ' ') }} ₸</h2>
<p>Письмо откроется на этой странице после оплаты.</p>
<ol class="checkout-note" style="padding-left:18px">
<li>Оплатите {{ number_format($letter->price_minor / 100, 0, ',', ' ') }} ₸ через Kaspi @if($kaspiUrl)— <a href="{{ $kaspiUrl }}" target="_blank" rel="noopener noreferrer">открыть Kaspi ↗</a>@endif.</li>
<li>В комментарии к платежу укажите номер письма <strong>{{ $letter->number() }}</strong>.</li>
<li>Отправьте квитанцию в WhatsApp сотруднику DoSmart, который прислал вам эту ссылку.</li>
<li>После проверки оплаты обновите эту страницу — письмо будет здесь.</li>
</ol>
<p class="checkout-note">Не пересылайте ссылку посторонним: по ней можно прочитать письмо. Письмо храним {{ \App\Models\Letter::KEEP_DAYS }} дней после оплаты.</p>
</section>
@else
<section class="checkout-panel">
@if($letter->purged_at)
<p>Письмо удалено: мы храним письма {{ \App\Models\Letter::KEEP_DAYS }} дней после оплаты.</p>
@endif
@if($letter->body !== '')
<div style="white-space:pre-wrap;word-wrap:break-word;font-size:17px;line-height:1.55;margin-bottom:18px">{{ $letter->body }}</div>
@endif
@foreach($letter->photos as $i => $photo)
<p class="checkout-note" style="margin:14px 0 6px">{{ $photo->kind === 'letter_page' ? 'Страница '.($i + 1) : 'Фото' }}</p>
<a href="{{ route('letters.link.photo', [$token, $photo->id]) }}" target="_blank" rel="noopener noreferrer"><img src="{{ route('letters.link.photo', [$token, $photo->id]) }}" alt="{{ $photo->kind === 'letter_page' ? 'Страница письма '.($i + 1) : 'Фото' }}" loading="lazy" style="display:block;max-width:100%;height:auto;border:1px solid #ddd;border-radius:8px"></a>
@endforeach
@unless($letter->purged_at)<p class="checkout-note" style="margin-top:16px">Письмо храним {{ \App\Models\Letter::KEEP_DAYS }} дней после оплаты — сохраните фото, если хотите оставить его себе.</p>@endunless
</section>
@endif
<p style="margin-top:20px"><a class="btn btn-primary btn-lg" href="{{ route('letters.form', ['institution_id' => $letter->prisoner->institution_id, 'prisoner_name' => $letter->prisoner->full_name]) }}">Ответить</a></p>
</div>
@endsection
