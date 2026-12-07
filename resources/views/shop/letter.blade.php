@extends('shop.layout')
@section('title', 'Письмо близкому — Dosmart')
@section('body-class', 'checkout-page')
@php($tenge = fn (int $v) => number_format($v, 0, ',', ' ').' ₸')
@php($oneSheet = \App\Models\Letter::quote(1, 0, $rules)['total_minor'] / 100)
@section('content')
<div class="checkout-wrap">
<div class="checkout-heading"><span class="checkout-kicker">ПИСЬМО</span><h1>Письмо близкому</h1><p>Наберите текст или сфотографируйте письмо, написанное от руки, и оплатите через Kaspi. DoSmart напечатает его и доставит в учреждение. Регистрация не нужна. Лист — {{ $tenge($rules['sheet']) }}, фото — {{ $tenge($rules['photo']) }}, отправка — {{ $tenge($rules['send']) }}: письмо на 1 лист без фото — {{ $tenge($oneSheet) }}.</p></div>
@if(session('letter'))
<div class="checkout-section-note" role="status" style="margin-bottom:20px">
<strong>Письмо {{ session('letter')['number'] }} принято.</strong><br>
1. Оплатите {{ number_format(session('letter')['price'], 0, ',', ' ') }} ₸ через Kaspi @if($kaspiUrl)— <a href="{{ $kaspiUrl }}" target="_blank" rel="noopener">открыть Kaspi ↗</a>@endif.<br>
2. В комментарии к платежу укажите номер письма <strong>{{ session('letter')['number'] }}</strong>.<br>
3. Отправьте квитанцию в WhatsApp сотруднику. После проверки оплаты DoSmart напечатает письмо и доставит его в учреждение.
</div>
@endif
@if($errors->any())<div class="checkout-error" role="alert">@foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>@endif
<form class="checkout-form" id="letter-form" method="post" action="{{ route('letters.store') }}" enctype="multipart/form-data">@csrf
<div class="checkout-grid">
<section class="checkout-panel"><h2>Кому</h2>
<div class="form-group"><label class="form-label" for="prisoner_name">ФИО получателя полностью</label><input class="form-control" id="prisoner_name" name="prisoner_name" maxlength="255" value="{{ old('prisoner_name', $prefill['prisoner_name']) }}" required></div>
<div class="form-group"><label class="form-label" for="institution_id">Учреждение</label><select class="form-control" id="institution_id" name="institution_id" required><option value="">Выберите учреждение</option>@foreach($institutions as $institution)<option value="{{ $institution->id }}" @selected(old('institution_id', $prefill['institution_id']) == $institution->id)>{{ $institution->name }} · {{ $institution->city }}</option>@endforeach</select></div>
<h2>Письмо</h2>
<p class="checkout-note">Можно набрать текст, сфотографировать письмо, написанное от руки, или и то и другое.</p>
<div class="form-group"><label class="form-label" for="body">Напечатать текст <span class="checkout-note">(необязательно)</span></label><textarea class="form-control" id="body" name="body" rows="12" maxlength="{{ $rules['chars_per_sheet'] * \App\Models\Letter::MAX_SHEETS }}">{{ old('body') }}</textarea><p class="checkout-note" id="body-count"></p></div>
<div class="form-group"><label class="form-label" for="pages">Фото рукописного письма <span class="checkout-note">(страницы, необязательно)</span></label><input class="form-control" id="pages" name="pages[]" type="file" accept="image/*" multiple><p class="checkout-note" id="pages-note">Каждую страницу — отдельным фото, при хорошем свете. Напечатаем каждую страницу на отдельном листе.</p></div>
<h2>Фото для близкого</h2>
<div class="form-group"><label class="form-label" for="photos">Семейные фото и другие <span class="checkout-note">(необязательно)</span></label><input class="form-control" id="photos" name="photos[]" type="file" accept="image/*" multiple><p class="checkout-note" id="photos-note">Всего — не больше {{ $rules['max_photos'] }} фото вместе со страницами письма. JPG, PNG или WEBP.</p></div>
<h2>От кого</h2>
<div class="form-group"><label class="form-label" for="sender_name">Ваши ФИО</label><input class="form-control" id="sender_name" name="sender_name" maxlength="255" autocomplete="name" value="{{ old('sender_name') }}" required></div>
<div class="form-group"><label class="form-label" for="sender_phone">Ваш WhatsApp</label><input class="form-control" id="sender_phone" name="sender_phone" type="tel" inputmode="tel" placeholder="+7 705 621 8748" value="{{ old('sender_phone') }}" required></div>
</section>
<aside class="checkout-panel checkout-summary"><h2>Стоимость</h2>
<div class="checkout-section-note" id="letter-quote" aria-live="polite" style="margin-bottom:14px">
<div>Листов: <span data-q="sheets">0</span> × {{ $tenge($rules['sheet']) }}</div>
<div>Фото: <span data-q="photos">0</span> × {{ $tenge($rules['photo']) }}</div>
<div>Отправка: {{ $tenge($rules['send']) }}</div>
<div style="margin-top:6px"><strong>Итого: <span data-q="total">{{ $tenge($rules['send']) }}</span></strong></div>
</div>
<h2>Правила</h2>
<ol class="checkout-note" style="padding-left:18px;margin:0 0 12px">
<li>Цена: лист текста — {{ $tenge($rules['sheet']) }} (до {{ number_format($rules['chars_per_sheet'], 0, ',', ' ') }} знаков), страница рукописного письма — тоже {{ $tenge($rules['sheet']) }}, каждое фото — {{ $tenge($rules['photo']) }}, отправка — {{ $tenge($rules['send']) }}. Окончательную сумму покажем после отправки.</li>
<li>Текст — до {{ \App\Models\Letter::MAX_SHEETS }} листов, фото — не больше {{ $rules['max_photos'] }} всего.</li>
<li>DoSmart доставляет письмо в учреждение. По закону переписка осуждённых проходит через администрацию и может быть ею проверена.</li>
<li>Нельзя: угрозы, оскорбления, сведения о преступлениях, планы побега, шифр и тайнопись, телефоны и адреса третьих лиц, запрещённые изображения. Такое письмо не будет доставлено, оплата вернётся.</li>
<li>Сотрудник DoSmart видит текст письма только для печати. Храним письмо {{ \App\Models\Letter::KEEP_DAYS }} дней после доставки, потом удаляем текст и фото — остаются только номер, сумма и даты.</li>
<li>Обычно доставляем вместе с ближайшей доставкой посылок в это учреждение.</li>
<li>Один платёж — одно письмо. Номер письма укажите в комментарии Kaspi.</li>
</ol>
<label class="checkout-consent"><input type="checkbox" name="rules" value="1" required><span>С правилами согласен(на) и даю согласие на обработку моих ФИО, номера, текста и фото письма для печати и доставки в учреждение. <a href="{{ route('privacy') }}" target="_blank" rel="noopener">Подробнее</a></span></label>
<button class="btn btn-primary btn-block btn-lg" id="letter-submit">Отправить письмо</button>
<p class="checkout-note" id="letter-busy" hidden>Готовим фото…</p>
</aside></div></form></div>
@endsection
@section('scripts')
@php($jsRules = ['sheet' => $rules['sheet'], 'photo' => $rules['photo'], 'send' => $rules['send'], 'max' => $rules['max_photos'], 'chars' => $rules['chars_per_sheet']])
<script>
(() => {
 const R = @json($jsRules);
 const form = document.getElementById('letter-form'), body = document.getElementById('body'), count = document.getElementById('body-count');
 const pages = document.getElementById('pages'), photos = document.getElementById('photos');
 const submit = document.getElementById('letter-submit'), busy = document.getElementById('letter-busy');
 const money = (v) => v.toLocaleString('ru-RU').replace(/ /g, ' ') + ' ₸';
 const q = (k) => document.querySelector('[data-q="' + k + '"]');
 const update = () => {
  const chars = body.value.trim().length, textSheets = chars > 0 ? Math.ceil(chars / R.chars) : 0;
  const sheets = textSheets + pages.files.length, n = photos.files.length; // страница письма = лист
  q('sheets').textContent = sheets; q('photos').textContent = n;
  q('total').textContent = money(sheets * R.sheet + n * R.photo + R.send);
  count.textContent = chars ? chars + ' знаков — листов: ' + textSheets + ' (до ' + R.chars + ' знаков на лист).' : 'Текст можно не набирать, если прикладываете фото письма.';
 };
 // Сжимаем в браузере до 1600 px по длинной стороне, JPEG 0.8: ~300 КБ вместо 5 МБ.
 const shrink = (file) => new Promise((resolve) => {
  if (!file.type.startsWith('image/')) return resolve(file);
  const url = URL.createObjectURL(file), img = new Image();
  img.onload = () => {
   const k = Math.min(1, 1600 / Math.max(img.naturalWidth, img.naturalHeight));
   const c = document.createElement('canvas'); c.width = Math.round(img.naturalWidth * k); c.height = Math.round(img.naturalHeight * k);
   const ctx = c.getContext('2d'); ctx.fillStyle = '#fff'; ctx.fillRect(0, 0, c.width, c.height); ctx.drawImage(img, 0, 0, c.width, c.height);
   URL.revokeObjectURL(url);
   c.toBlob((blob) => {
    const usual = /^image\/(jpeg|png|webp)$/.test(file.type);
    resolve(blob && (!usual || blob.size < file.size) ? new File([blob], file.name.replace(/\.[^.]*$/, '') + '.jpg', {type: 'image/jpeg'}) : file);
   }, 'image/jpeg', 0.8);
  };
  img.onerror = () => { URL.revokeObjectURL(url); resolve(file); };
  img.src = url;
 });
 let working = 0;
 const onPick = async (input) => {
  if (pages.files.length + photos.files.length > R.max) {
   alert('Можно приложить не больше ' + R.max + ' фото вместе со страницами письма.'); input.value = ''; update(); return;
  }
  working++; submit.disabled = true; busy.hidden = false;
  try {
   const files = await Promise.all(Array.from(input.files).map(shrink));
   const dt = new DataTransfer(); files.forEach((f) => dt.items.add(f)); input.files = dt.files;
  } catch (e) { /* старый браузер — отправим как есть */ }
  working--; if (!working) { submit.disabled = false; busy.hidden = true; }
  update();
 };
 pages.addEventListener('change', () => onPick(pages)); photos.addEventListener('change', () => onPick(photos));
 body.addEventListener('input', update); update();
 form.addEventListener('submit', (e) => {
  if (!body.value.trim() && !pages.files.length) { e.preventDefault(); alert('Напишите текст или приложите фото письма.'); return; }
  e.submitter && (e.submitter.disabled = true);
 });
})();
</script>
@endsection
