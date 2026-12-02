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
    <h2 style="margin-top:0">Цены писем</h2>
    <form method="POST" action="{{ route('admin.letters.price') }}" class="limits-form">@csrf @method('PATCH')
        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(170px,1fr));gap:10px">
            <div class="form-group"><label>1 лист текста, ₸ <input class="form-control" name="sheet" type="number" min="0" max="100000" value="{{ old('sheet', $rules['sheet']) }}" required></label></div>
            <div class="form-group"><label>1 фото, ₸ <input class="form-control" name="photo" type="number" min="0" max="100000" value="{{ old('photo', $rules['photo']) }}" required></label></div>
            <div class="form-group"><label>Отправка, ₸ <input class="form-control" name="send" type="number" min="0" max="100000" value="{{ old('send', $rules['send']) }}" required></label></div>
            <div class="form-group"><label>Фото в письме, не больше <input class="form-control" name="max_photos" type="number" min="1" max="10" value="{{ old('max_photos', $rules['max_photos']) }}" required></label></div>
            <div class="form-group"><label>Знаков на 1 лист <input class="form-control" name="chars_per_sheet" type="number" min="1" max="100000" value="{{ old('chars_per_sheet', $rules['chars_per_sheet']) }}" required></label></div>
        </div>
        <button class="btn btn-primary">Сохранить цены</button>
        <p class="limits-muted">Цена письма = листы × цена листа + фото × цена фото + отправка. Пример: 1 лист без фото — {{ number_format(\App\Models\Letter::quote(1, 0, $rules)['total_minor'] / 100, 0, ',', ' ') }} ₸. Новые цены действуют для новых писем, у созданных цена не меняется.</p>
    </form>
    @foreach(['sheet', 'photo', 'send', 'max_photos', 'chars_per_sheet'] as $field)
        @error($field)<p class="limits-warn">{{ $message }}</p>@enderror
    @endforeach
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
                <h3>{{ $letter->number() }} · {{ number_format($letter->price_minor / 100, 0, ',', ' ') }} ₸</h3>
                <p class="limits-muted">Листов: {{ $letter->sheets }} · фото: {{ $letter->photos_count }}</p>
                <p class="limits-muted">Кому: <a href="{{ route('admin.prisoners.show', $letter->prisoner) }}">{{ $letter->prisoner->full_name }}</a>, {{ $letter->prisoner->institution->name }}@if($letter->prisoner->squad), отряд {{ $letter->prisoner->squad }}@endif<br>
                От кого: <strong>{{ $letter->sender_name }}</strong>, {{ $letter->sender_phone }}<br>
                Создано {{ $letter->created_at->timezone('Asia/Almaty')->format('d.m.Y H:i') }}@if($letter->paid_at) · оплачено {{ $letter->paid_at->timezone('Asia/Almaty')->format('d.m.Y H:i') }} ({{ $letter->payment_reference }})@endif @if($letter->delivered_at) · доставлено {{ $letter->delivered_at->timezone('Asia/Almaty')->format('d.m.Y H:i') }}@endif</p>
                @if($letter->body !== '')<details><summary>Текст письма ({{ mb_strlen($letter->body) }} знаков)</summary><p style="white-space:pre-wrap">{{ $letter->body }}</p></details>@endif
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
