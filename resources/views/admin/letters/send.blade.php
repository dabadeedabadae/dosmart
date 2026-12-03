@extends('admin.layouts.app')
@include('admin.prisoners.styles')
@section('title', 'Рассылка писем')
@section('content')
<div class="limits-page">
<header class="limits-hero">
    <div><span class="limits-kicker">Письма от осуждённых</span>
    <h1 class="page-title">Рассылка родственникам</h1>
    <p>Письма, по которым ещё не отправили ссылку. Отправляйте по группе из {{ \App\Models\Letter::SEND_GROUP }} писем: нажмите «Отправить группу», затем откройте WhatsApp по каждому письму и нажмите «Отправить» в WhatsApp.</p></div>
</header>
<p style="display:flex;gap:8px;flex-wrap:wrap;margin-bottom:12px">
    <a class="btn" href="{{ route('admin.letters.index', ['direction' => 'from_prisoner']) }}">← Все письма от осуждённых</a>
    <a class="btn btn-primary" href="{{ route('admin.letters.incoming.create') }}">Новое письмо от осуждённого</a>
</p>
@if($errors->any())<div class="limits-warn">@foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>@endif

@if($sent)
    <section class="card limits-panel" id="sent-links" style="margin-bottom:16px;border:2px solid var(--primary, #2563eb)">
        <h2 style="margin-top:0">Отправьте сообщения: {{ count($sent) }}</h2>
        <p class="limits-muted">Ссылки показываются только сейчас. Если потеряете — у письма в списке нажмите «Новая ссылка», старая перестанет работать.</p>
        @foreach($sent as $i => $item)
            <article class="limits-request" data-sent-item>
                <div>
                    <h3>{{ $item['number'] }} → {{ $item['relative'] }}, {{ $item['phone'] }}</h3>
                    <textarea class="form-control" id="sent-text-{{ $i }}" rows="3" readonly>{{ $item['text'] }}</textarea>
                </div>
                <div style="display:flex;flex-direction:column;gap:6px">
                    <a class="btn btn-primary" href="{{ $item['wa'] }}" target="_blank" rel="noopener noreferrer" data-wa>Открыть WhatsApp</a>
                    <button type="button" class="btn" data-copy="sent-text-{{ $i }}">Скопировать</button>
                </div>
            </article>
        @endforeach
    </section>
@endif

<section class="card limits-panel">
    <h2 style="margin-top:0">Ждут отправки: {{ $waiting }}</h2>
    @forelse($groups as $g => $group)
        <article class="limits-request">
            <div>
                <h3>Группа {{ $g + 1 }} · писем: {{ $group->count() }}</h3>
                <ul class="limits-muted" style="margin:0;padding-left:18px">
                    @foreach($group as $letter)
                        <li>{{ $letter->number() }} · {{ $letter->prisoner->full_name }} ({{ $letter->prisoner->institution->name }}) → <strong>{{ $letter->relative_name }}</strong>, {{ $letter->relative_phone }} · {{ number_format($letter->price_minor / 100, 0, ',', ' ') }} ₸</li>
                    @endforeach
                </ul>
            </div>
            <div>
                <form method="POST" action="{{ route('admin.letters.send.store') }}" class="limits-form" data-send-group>@csrf
                    @foreach($group as $letter)<input type="hidden" name="ids[]" value="{{ $letter->id }}">@endforeach
                    <button class="btn btn-primary">Отправить группу {{ $g + 1 }}</button>
                </form>
            </div>
        </article>
    @empty
        <p class="limits-empty">Все ссылки отправлены. Новые письма сохраняйте кнопкой «Сохранить, отправить потом».</p>
    @endforelse
    @if($waiting > $groups->flatten()->count())
        <p class="limits-muted">Показаны первые {{ $groups->flatten()->count() }}. Остальные появятся, когда отправите эти.</p>
    @endif
</section>
</div>
@endsection
@push('scripts')
<script>
(() => {
 // Отмечаем, по какому письму WhatsApp уже открывали, чтобы не отправить дважды и не пропустить.
 document.querySelectorAll('[data-wa]').forEach((a) => a.addEventListener('click', () => {
  a.textContent = 'WhatsApp открыт ✓'; a.classList.remove('btn-primary');
  a.closest('[data-sent-item]').style.opacity = '0.6';
 }));
 document.querySelectorAll('[data-copy]').forEach((b) => b.addEventListener('click', () => {
  navigator.clipboard.writeText(document.getElementById(b.dataset.copy).value).then(() => { b.textContent = 'Скопировано'; });
 }));
 document.querySelectorAll('[data-send-group]').forEach((f) => f.addEventListener('submit', () => {
  f.querySelector('button').disabled = true;
 }));
})();
</script>
@endpush
