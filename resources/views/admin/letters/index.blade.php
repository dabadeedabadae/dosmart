@extends('admin.layouts.app')
@include('admin.prisoners.styles')
@section('title', 'Письма')
@section('content')
<div class="limits-page">
<header class="limits-hero">
    <div><span class="limits-kicker">Корреспонденция</span>
    <h1 class="page-title">Письма родственников</h1>
    <p>Родственник пишет письмо на сайте и платит через Kaspi с номером письма в комментарии. Сверьте оплату, напечатайте и доставьте в учреждение.</p></div>
</header>
<section class="card limits-panel" style="margin-bottom:16px">
    <form method="POST" action="{{ route('admin.letters.price') }}" class="limits-form" style="max-width:420px">@csrf @method('PATCH')
        <div class="form-group"><label>Цена письма, ₸ <input class="form-control" name="price" type="number" min="0" max="100000" value="{{ $price }}" required></label></div>
        <button class="btn btn-primary">Сохранить цену</button>
        <p class="limits-muted">Новая цена действует для новых писем.</p>
    </form>
    @error('price')<p class="limits-warn">{{ $message }}</p>@enderror
</section>
<nav class="limits-tabs" aria-label="Статус">
    @foreach(\App\Models\Letter::STATUSES as $key => $label)
        <a class="limits-tab @if($status === $key) is-active @endif" href="{{ route('admin.letters.index', ['status' => $key]) }}">{{ $label }} <span>{{ $counts[$key] ?? 0 }}</span></a>
    @endforeach
</nav>
<section class="card limits-panel">
    @if($errors->any())<div class="limits-warn">@foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>@endif
    @forelse($letters as $letter)
        <article class="limits-request">
            <div>
                <h3>{{ $letter->number() }} · {{ number_format($letter->price_minor / 100, 0, ',', ' ') }} ₸@if($letter->photos_count) · фото: {{ $letter->photos_count }}@endif</h3>
                <p class="limits-muted">Кому: <a href="{{ route('admin.prisoners.show', $letter->prisoner) }}">{{ $letter->prisoner->full_name }}</a>, {{ $letter->prisoner->institution->name }}@if($letter->prisoner->squad), отряд {{ $letter->prisoner->squad }}@endif<br>
                От кого: <strong>{{ $letter->sender_name }}</strong>, {{ $letter->sender_phone }}<br>
                Создано {{ $letter->created_at->timezone('Asia/Almaty')->format('d.m.Y H:i') }}@if($letter->paid_at) · оплачено {{ $letter->paid_at->timezone('Asia/Almaty')->format('d.m.Y H:i') }} ({{ $letter->payment_reference }})@endif @if($letter->delivered_at) · доставлено {{ $letter->delivered_at->timezone('Asia/Almaty')->format('d.m.Y H:i') }}@endif</p>
                <details><summary>Текст письма ({{ mb_strlen($letter->body) }} знаков)</summary><p style="white-space:pre-wrap">{{ $letter->body }}</p></details>
                @if($letter->status === 'rejected')<p class="limits-muted">Причина отказа: {{ $letter->reject_reason }}</p>@endif
            </div>
            <div>
                @if($letter->status === 'new')
                    <form method="POST" action="{{ route('admin.letters.pay', $letter) }}" class="limits-form">@csrf
                        <div class="form-group"><label>№ платежа Kaspi <input class="form-control" name="payment_reference" maxlength="100" required></label></div>
                        <label class="limits-check"><input type="checkbox" name="payment_verified" value="1" required> Оплата {{ number_format($letter->price_minor / 100, 0, ',', ' ') }} ₸ сверена в Kaspi Pay</label>
                        <button class="btn btn-primary">Оплата сверена</button>
                    </form>
                @elseif($letter->status === 'paid')
                    <a class="btn btn-primary" href="{{ route('admin.letters.print', $letter) }}" target="_blank" rel="noopener">Печать</a>
                    <form method="POST" action="{{ route('admin.letters.printed', $letter) }}" class="limits-form">@csrf<button class="btn">Отметить: напечатано</button></form>
                @elseif($letter->status === 'printed')
                    <form method="POST" action="{{ route('admin.letters.delivered', $letter) }}" class="limits-form">@csrf<button class="btn btn-primary">Доставлено в учреждение</button></form>
                    <a class="btn" href="{{ route('admin.letters.print', $letter) }}" target="_blank" rel="noopener">Печать ещё раз</a>
                @elseif($letter->status === 'delivered')
                    <a class="btn" href="{{ route('admin.letters.print', $letter) }}" target="_blank" rel="noopener">Открыть письмо</a>
                @endif
                @if(in_array($letter->status, ['new', 'paid'], true))
                    <details class="limits-more"><summary>Отклонить</summary>
                        <form method="POST" action="{{ route('admin.letters.reject', $letter) }}" class="limits-form">@csrf
                            <div class="form-group"><label>Причина <input class="form-control" name="reason" maxlength="255" required placeholder="Оплата не поступила"></label></div>
                            <button class="btn btn-danger-soft">Отклонить письмо</button>
                        </form>
                    </details>
                @endif
            </div>
        </article>
    @empty
        <p class="limits-empty">Писем нет.</p>
    @endforelse
    {{ $letters->links() }}
</section>
</div>
@endsection
