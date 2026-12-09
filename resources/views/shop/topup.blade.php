@extends('shop.layout')
@section('title', 'Внести аванс за заказы — Dosmart')
@section('body-class', 'checkout-page')
@section('content')
<div class="checkout-wrap">
<div class="checkout-heading"><span class="checkout-kicker">АВАНС ЗА ЗАКАЗЫ</span><h1>Внести аванс (предоплату) за заказы</h1><p>Вы вносите предоплату за товары DoSmart. Ваш близкий заказывает их на планшете, а стоимость заказов списывается из вашего аванса. Оставьте заявку, оплатите через Kaspi — сотрудник DoSmart проверит поступление и зачислит деньги. Регистрация не нужна.</p></div>
@if(session('topup'))
<div class="checkout-section-note" role="status" style="margin-bottom:20px">
<strong>Заявка {{ session('topup')['number'] }} на {{ number_format(session('topup')['amount'], 0, ',', ' ') }} ₸ принята.</strong><br>
1. Оплатите {{ number_format(session('topup')['amount'], 0, ',', ' ') }} ₸ через Kaspi @if($kaspiUrl)— <a href="{{ $kaspiUrl }}" target="_blank" rel="noopener">открыть Kaspi ↗</a>@endif.<br>
2. В комментарии к платежу укажите номер заявки <strong>{{ session('topup')['number'] }}</strong>.<br>
3. Отправьте квитанцию в WhatsApp сотруднику. Деньги зачислим после проверки, обычно в часы работы магазина (17:00–21:00).
</div>
@endif
@if($errors->any())<div class="checkout-error" role="alert">@foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>@endif
<form id="topup-form" class="checkout-form" method="post" action="{{ route('topup.store') }}">@csrf
<div class="checkout-grid">
<section class="checkout-panel"><h2>Для кого заказы</h2>
<div class="form-group"><label class="form-label" for="prisoner_name">ФИО получателя полностью</label><input class="form-control" id="prisoner_name" name="prisoner_name" maxlength="255" value="{{ old('prisoner_name') }}" required></div>
<div class="form-group"><label class="form-label" for="institution_id">Учреждение</label><select class="form-control" id="institution_id" name="institution_id" required><option value="">Выберите учреждение</option>@foreach($institutions as $institution)<option value="{{ $institution->id }}" @selected(old('institution_id') == $institution->id)>{{ $institution->name }} · {{ $institution->city }}</option>@endforeach</select></div>
<p class="checkout-note" id="topup-limit" role="status" hidden></p>
<div class="form-group"><label class="form-label" for="amount">Сумма, ₸</label><input class="form-control" id="amount" name="amount" type="number" inputmode="numeric" min="500" step="1" value="{{ old('amount') }}" required></div>
<h2>Отправитель</h2>
<div class="form-group"><label class="form-label" for="sender_name">Ваши ФИО</label><input class="form-control" id="sender_name" name="sender_name" maxlength="255" autocomplete="name" value="{{ old('sender_name') }}" required></div>
<div class="form-group"><label class="form-label" for="sender_phone">Ваш WhatsApp</label><input class="form-control" id="sender_phone" name="sender_phone" type="tel" inputmode="tel" placeholder="+7 705 621 8748" value="{{ old('sender_phone') }}" required></div>
</section>
<aside class="checkout-panel checkout-summary"><h2>Условия</h2>
<ol class="checkout-note" style="padding-left:18px;margin:0 0 12px">
<li>Аванс — это предоплата за товары DoSmart по <a href="{{ route('offer') }}" target="_blank" rel="noopener">публичной оферте</a>. Его плательщик — вы.</li>
<li>Из аванса оплачиваются только заказы товаров DoSmart, которые ваш близкий оформляет на планшете, и только в пределах месячной нормы покупок по условиям содержания (ст. 105 УИК РК). Неиспользованный аванс остаётся за вами и переходит на следующие месяцы.</li>
<li>В учреждениях, где действуют ограничения ст. 108 УИК РК, — не чаще {{ $perMonth }} раз в месяц и не больше {{ $cap }} МРП в месяц на одного получателя. Сайт не даст оформить больше.</li>
<li>Аванс учитывается после проверки поступления сотрудником DoSmart, обычно в часы работы магазина.</li>
<li>Неиспользованный аванс возвращается только вам как плательщику, на ту же карту, с которой он был внесён, — по заявлению в WhatsApp.</li>
<li>Если аванс нельзя принять (превышен лимит, данные не совпадают), он возвращается вам на ту же карту.</li>
<li>Ваши ФИО и телефон попадут в реестр, который получает учреждение.</li>
<li>Один платёж — одна заявка. Номер заявки обязательно укажите в комментарии Kaspi.</li>
</ol>
<label class="checkout-consent"><input type="checkbox" name="rules" value="1" required><span>С условиями согласен(на) и даю согласие на обработку моих ФИО и номера для учёта аванса и связи. <a href="{{ route('privacy') }}" target="_blank" rel="noopener">Подробнее</a></span></label>
<label class="checkout-consent"><input type="checkbox" name="offer" value="1" required @checked(old('offer'))><span>Я принимаю условия <a href="{{ route('offer') }}" target="_blank" rel="noopener">публичной оферты</a> (договор розничной купли-продажи с предоплатой).</span></label>
<button class="btn btn-primary btn-block btn-lg" id="topup-submit" @unless($open) disabled data-closed="1" @endunless>Оставить заявку</button>
@unless($open)<p class="checkout-note" style="margin-top:8px">{{ \App\Models\Setting::TOPUP_CLOSED_MESSAGE }}</p>@endunless
</aside></div></form></div>
@endsection
@section('scripts')
<script>
(() => {
 const form = document.getElementById('topup-form');
 const out = document.getElementById('topup-limit');
 const submit = document.getElementById('topup-submit');
 const tenge = (minor) => new Intl.NumberFormat('ru-RU').format(Math.round(minor / 100)) + ' ₸';
 let revision = 0, timer = null, room = null;
 const closed = submit.dataset.closed === '1';
 const show = (text, blocked) => { out.hidden = !text; out.textContent = text; out.classList.toggle('checkout-error', !!blocked); submit.disabled = closed || !!blocked; };
 const verdict = () => {
  if (!room) return;
  const amount = Math.round((parseFloat(form.elements.amount.value) || 0) * 100);
  if (room.count_left === 0) return show('В этом месяце уже внесено 2 аванса — больше по закону нельзя.', true);
  const left = room.amount_left_minor === null ? '' : ' на сумму до ' + tenge(room.amount_left_minor);
  if (room.amount_left_minor !== null && amount > room.amount_left_minor) return show('Можно внести не больше ' + tenge(room.amount_left_minor) + ' в этом месяце.', true);
  show('В этом месяце можно внести аванс ещё ' + room.count_left + ' раз' + (room.count_left === 1 ? '' : 'а') + left + '.', false);
 };
 const check = async () => {
  const name = form.elements.prisoner_name.value.trim(), institution = form.elements.institution_id.value, current = ++revision;
  room = null;
  if (name.split(/\s+/).length < 2 || !institution) { show('', false); return; }
  try {
   const r = await fetch(@json(route('topup.check', [], false)), {method: 'POST', headers: {'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': form.elements._token.value}, body: JSON.stringify({institution_id: institution, prisoner_name: name})});
   if (current !== revision || !r.ok) { if (current === revision) show('', false); return; }
   const data = await r.json();
   if (!data.found) { show(data.namesakes ? 'В учреждении несколько человек с такими ФИО. Напишите нам в WhatsApp.' : 'Такого человека нет в списке учреждения. Проверьте ФИО — полностью, как в документах.', true); return; }
   room = data; verdict();
  } catch (e) { if (current === revision) show('', false); }
 };
 form.elements.prisoner_name.addEventListener('input', () => { clearTimeout(timer); timer = setTimeout(check, 500); });
 form.elements.institution_id.addEventListener('change', check);
 form.elements.amount.addEventListener('input', verdict);
 form.addEventListener('submit', () => { submit.disabled = true; });
 check();
})();
</script>
@endsection
