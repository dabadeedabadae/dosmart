@extends('admin.layouts.app')
@include('admin.prisoners.styles')
@section('title', 'Рассылка писем')
@section('content')
<div class="limits-page">
<h1 class="page-title">Рассылка писем родственникам</h1>
<p style="display:flex;gap:8px;flex-wrap:wrap;margin:8px 0 16px">
    <a class="btn btn-primary" href="{{ route('admin.letters.incoming.create') }}">+ Новое письмо</a>
    <a class="btn" href="{{ route('admin.letters.index', ['direction' => 'from_prisoner']) }}">Все письма</a>
</p>
@if($errors->any())<div class="limits-warn">@foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>@endif

@if($sent)
    <section class="card limits-panel" style="margin-bottom:16px;border:2px solid var(--primary, #2563eb)">
        <h2 style="margin-top:0">Нажмите WhatsApp у каждого</h2>
        @foreach($sent as $item)
            <p style="display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap" data-sent-item>
                <span><strong>{{ $item['number'] }}</strong> → {{ $item['relative'] }}, {{ $item['phone'] }}</span>
                <a class="btn btn-primary" href="{{ $item['wa'] }}" target="_blank" rel="noopener noreferrer" data-wa>WhatsApp</a>
            </p>
        @endforeach
    </section>
@endif

<section class="card limits-panel">
    <h2 style="margin-top:0">Ждут отправки: {{ $waiting }}</h2>
    @forelse($groups as $g => $group)
        <article class="limits-request">
            <div>
                <h3>Группа {{ $g + 1 }} · писем: {{ $group->count() }}</h3>
                <p class="limits-muted">@foreach($group as $letter){{ $letter->number() }} → {{ $letter->relative_name }}@if(! $loop->last), @endif @endforeach</p>
            </div>
            <form method="POST" action="{{ route('admin.letters.send.store') }}" data-send-group>@csrf
                @foreach($group as $letter)<input type="hidden" name="ids[]" value="{{ $letter->id }}">@endforeach
                <button class="btn btn-primary">Отправить</button>
            </form>
        </article>
    @empty
        <p class="limits-empty">Все письма отправлены.</p>
    @endforelse
</section>
</div>
@endsection
@push('scripts')
<script>
(() => {
 document.querySelectorAll('[data-wa]').forEach((a) => a.addEventListener('click', () => {
  a.textContent = 'Отправлено ✓'; a.classList.remove('btn-primary'); a.closest('[data-sent-item]').style.opacity = '0.6';
 }));
 document.querySelectorAll('[data-send-group]').forEach((f) => f.addEventListener('submit', () => { f.querySelector('button').disabled = true; }));
})();
</script>
@endpush
