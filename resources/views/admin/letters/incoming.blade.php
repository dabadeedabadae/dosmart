@extends('admin.layouts.app')
@include('admin.prisoners.styles')
@section('title', 'Новое письмо от осуждённого')
@section('content')
<div class="limits-page">
<header class="limits-hero">
    <div><span class="limits-kicker">Корреспонденция</span>
    <h1 class="page-title">Новое письмо от осуждённого</h1>
    <p>Сфотографируйте страницы письма. После сохранения появится сообщение со ссылкой для WhatsApp родственника — письмо откроется ему после оплаты.</p></div>
</header>
<section class="card limits-panel">
    <form method="POST" action="{{ route('admin.letters.incoming.store') }}" enctype="multipart/form-data" class="limits-form" id="incoming-form">@csrf
        <h2 style="margin-top:0">От кого</h2>
        <div class="form-group"><label>Учреждение
            <select class="form-control" name="institution_id" required><option value="">Выберите</option>@foreach($institutions as $institution)<option value="{{ $institution->id }}" @selected(old('institution_id') == $institution->id)>{{ $institution->name }}</option>@endforeach</select></label></div>
        <div class="form-group"><label>ФИО осуждённого (как в списке учреждения) <input class="form-control" name="prisoner_name" maxlength="255" value="{{ old('prisoner_name') }}" required></label></div>
        @if($candidates->isNotEmpty())
            <fieldset class="form-group"><legend>Кто именно?</legend>
                @foreach($candidates as $candidate)
                    <label class="limits-check"><input type="radio" name="prisoner_id" value="{{ $candidate['id'] }}" required> {{ $candidate['label'] }}</label>
                @endforeach
            </fieldset>
        @endif
        <h2>Кому</h2>
        <div class="form-group"><label>ФИО родственника (контактное лицо из заявления) <input class="form-control" name="relative_name" maxlength="255" value="{{ old('relative_name') }}" required></label></div>
        <div class="form-group"><label>WhatsApp родственника <input class="form-control" name="relative_phone" type="tel" placeholder="+7 705 621 8748" value="{{ old('relative_phone') }}" required></label></div>
        <h2>Письмо</h2>
        <div class="form-group"><label>Фото страниц письма (до {{ $rules['max_photos'] }}, по порядку) <input class="form-control" id="pages" name="pages[]" type="file" accept="image/*" multiple></label>
            <p class="limits-muted" id="pages-note">Каждую страницу — отдельным фото, ровно и при хорошем свете.</p></div>
        <div class="form-group"><label>Текст (необязательно — если письмо набрано) <textarea class="form-control" name="body" rows="6" maxlength="{{ $rules['chars_per_sheet'] * \App\Models\Letter::MAX_SHEETS }}">{{ old('body') }}</textarea></label></div>
        <p class="limits-muted">Цена для родственника: листы (по числу страниц, а без фото — по тексту) × {{ number_format($rules['sheet'], 0, ',', ' ') }} ₸ + отправка {{ number_format($rules['send'], 0, ',', ' ') }} ₸. Письмо на 1 странице — {{ number_format(\App\Models\Letter::quoteIncoming(0, 1, $rules)['total_minor'] / 100, 0, ',', ' ') }} ₸.</p>
        <input type="hidden" name="later" id="incoming-later" value="0">
        <button class="btn btn-primary" id="incoming-submit" value="0">Сохранить и получить ссылку</button>
        <button class="btn" id="incoming-later-submit" value="1">Сохранить, отправить потом (рассылкой)</button>
        <a class="btn" href="{{ route('admin.letters.index', ['direction' => 'from_prisoner']) }}">Отмена</a>
    </form>
</section>
</div>
@endsection
@push('scripts')
@php($maxPhotos = $rules['max_photos'])
<script>
(() => {
 const input = document.getElementById('pages'), note = document.getElementById('pages-note'), submit = document.getElementById('incoming-submit');
 const max = {{ (int) $maxPhotos }};
 // Сжимаем в браузере до 1600 px по длинной стороне, JPEG 0.8 — иначе 5 фото с телефона не пролезут в 20 МБ.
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
 input.addEventListener('change', async () => {
  if (input.files.length > max) { alert('Не больше ' + max + ' страниц.'); input.value = ''; return; }
  const later = document.getElementById('incoming-later-submit');
  submit.disabled = later.disabled = true; note.textContent = 'Готовим фото…';
  try {
   const files = await Promise.all(Array.from(input.files).map(shrink));
   const dt = new DataTransfer(); files.forEach((f) => dt.items.add(f)); input.files = dt.files;
  } catch (e) { /* отправим как есть */ }
  submit.disabled = later.disabled = false; note.textContent = 'Страниц: ' + input.files.length + '.';
 });
 document.getElementById('incoming-form').addEventListener('submit', (e) => {
  // Значение нажатой кнопки — в скрытое поле: выключенная кнопка своё значение не отправляет.
  document.getElementById('incoming-later').value = e.submitter && e.submitter.value === '1' ? '1' : '0';
  e.submitter && (e.submitter.disabled = true);
 });
})();
</script>
@endpush
