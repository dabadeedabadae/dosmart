@extends('shop.layout')
@section('title', 'Письмо близкому — Dosmart')
@section('body-class', 'checkout-page')
@section('content')
<div class="checkout-wrap">
<div class="checkout-heading"><span class="checkout-kicker">ПИСЬМО</span><h1>Письмо близкому</h1><p>Напишите письмо и оплатите {{ number_format($price, 0, ',', ' ') }} ₸ через Kaspi. DoSmart напечатает его и доставит в учреждение. Регистрация не нужна.</p></div>
@if(session('letter'))
<div class="checkout-section-note" role="status" style="margin-bottom:20px">
<strong>Письмо {{ session('letter')['number'] }} принято.</strong><br>
1. Оплатите {{ number_format(session('letter')['price'], 0, ',', ' ') }} ₸ через Kaspi @if($kaspiUrl)— <a href="{{ $kaspiUrl }}" target="_blank" rel="noopener">открыть Kaspi ↗</a>@endif.<br>
2. В комментарии к платежу укажите номер письма <strong>{{ session('letter')['number'] }}</strong>.<br>
3. Отправьте квитанцию в WhatsApp сотруднику. После проверки оплаты DoSmart напечатает письмо и доставит его в учреждение.
</div>
@endif
@if($errors->any())<div class="checkout-error" role="alert">@foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>@endif
<form class="checkout-form" method="post" action="{{ route('letters.store') }}" enctype="multipart/form-data">@csrf
<div class="checkout-grid">
<section class="checkout-panel"><h2>Кому</h2>
<div class="form-group"><label class="form-label" for="prisoner_name">ФИО получателя полностью</label><input class="form-control" id="prisoner_name" name="prisoner_name" maxlength="255" value="{{ old('prisoner_name') }}" required></div>
<div class="form-group"><label class="form-label" for="institution_id">Учреждение</label><select class="form-control" id="institution_id" name="institution_id" required><option value="">Выберите учреждение</option>@foreach($institutions as $institution)<option value="{{ $institution->id }}" @selected(old('institution_id') == $institution->id)>{{ $institution->name }} · {{ $institution->city }}</option>@endforeach</select></div>
<h2>Письмо</h2>
<div class="form-group"><label class="form-label" for="body">Текст письма</label><textarea class="form-control" id="body" name="body" rows="14" maxlength="{{ \App\Models\Letter::MAX_CHARS }}" required>{{ old('body') }}</textarea><p class="checkout-note" id="body-count">До {{ \App\Models\Letter::MAX_CHARS }} знаков — одна страница A4.</p></div>
<div class="form-group"><label class="form-label" for="photos">Фото (необязательно, до {{ \App\Models\Letter::MAX_PHOTOS }})</label><input class="form-control" id="photos" name="photos[]" type="file" accept="image/jpeg,image/png,image/webp" multiple><p class="checkout-note">JPG, PNG или WEBP, каждое до 5 МБ. Фото напечатаем вместе с письмом.</p></div>
<h2>От кого</h2>
<div class="form-group"><label class="form-label" for="sender_name">Ваши ФИО</label><input class="form-control" id="sender_name" name="sender_name" maxlength="255" autocomplete="name" value="{{ old('sender_name') }}" required></div>
<div class="form-group"><label class="form-label" for="sender_phone">Ваш WhatsApp</label><input class="form-control" id="sender_phone" name="sender_phone" type="tel" inputmode="tel" placeholder="+7 705 621 8748" value="{{ old('sender_phone') }}" required></div>
</section>
<aside class="checkout-panel checkout-summary"><h2>Правила</h2>
<ol class="checkout-note" style="padding-left:18px;margin:0 0 12px">
<li>Стоимость — {{ number_format($price, 0, ',', ' ') }} ₸ за письмо: печать и доставка в учреждение.</li>
<li>Письмо — до одной страницы A4 и до {{ \App\Models\Letter::MAX_PHOTOS }} фото.</li>
<li>DoSmart доставляет письмо в учреждение. По закону переписка осуждённых проходит через администрацию и может быть ею проверена.</li>
<li>Нельзя: угрозы, оскорбления, сведения о преступлениях, планы побега, шифр и тайнопись, телефоны и адреса третьих лиц, запрещённые изображения. Такое письмо не будет доставлено, оплата вернётся.</li>
<li>Сотрудник DoSmart видит текст письма только для печати. Мы не храним письмо дольше, чем нужно для отчёта перед учреждением.</li>
<li>Обычно доставляем вместе с ближайшей доставкой посылок в это учреждение.</li>
<li>Один платёж — одно письмо. Номер письма укажите в комментарии Kaspi.</li>
</ol>
<label class="checkout-consent"><input type="checkbox" name="rules" value="1" required><span>С правилами согласен(на) и даю согласие на обработку моих ФИО, номера и текста письма для печати и доставки в учреждение. <a href="{{ route('privacy') }}" target="_blank" rel="noopener">Подробнее</a></span></label>
<button class="btn btn-primary btn-block btn-lg">Отправить письмо</button>
</aside></div></form></div>
@endsection
@section('scripts')
<script>
(() => {
 const body = document.getElementById('body'), count = document.getElementById('body-count'), max = {{ \App\Models\Letter::MAX_CHARS }};
 const photos = document.getElementById('photos');
 const update = () => { count.textContent = body.value.length + ' из ' + max + ' знаков — одна страница A4.'; };
 body.addEventListener('input', update); update();
 photos.addEventListener('change', () => { if (photos.files.length > {{ \App\Models\Letter::MAX_PHOTOS }}) { alert('Можно приложить не больше {{ \App\Models\Letter::MAX_PHOTOS }} фото.'); photos.value = ''; } });
 body.form.addEventListener('submit', (e) => { e.submitter && (e.submitter.disabled = true); });
})();
</script>
@endsection
