@extends('layouts.admin')

@section('title', __('Attività clienti'))

@section('content')
@php $C = \App\Http\Controllers\Admin\ActivityLogController::class; @endphp
<div class="card">
    <h1 style="margin:0 0 6px">{{ __('Registro attività') }}</h1>
    <p style="color:#5d5a78;margin:0 0 14px">{{ __('Cosa scrivono i clienti e cosa esce fuori. Email e telefoni sono coperti.') }}</p>

    <form method="GET" class="rg-filtri">
        <select name="tenant" aria-label="{{ __('Attività') }}"><option value="">{{ __('Tutte le attività') }}</option>@foreach ($attivita as $a)<option value="{{ $a->slug }}" @selected(($f['tenant'] ?? '') === $a->slug)>{{ $a->name }}</option>@endforeach</select>
        <select name="tipo" aria-label="{{ __('Tipo') }}"><option value="">{{ __('Tutti i tipi') }}</option>@foreach ($tipi as $t)<option value="{{ $t }}" @selected(($f['tipo'] ?? '') === $t)>{{ str_replace('_', ' ', $t) }}</option>@endforeach</select>
        <select name="esito" aria-label="{{ __('Esito') }}"><option value="">{{ __('Ogni esito') }}</option><option value="ok" @selected(($f['esito'] ?? '') === 'ok')>✅ {{ __('Riuscite') }}</option><option value="errore" @selected(($f['esito'] ?? '') === 'errore')>⚠️ {{ __('Con errore') }}</option></select>
        <input type="date" name="dal" value="{{ $f['dal'] ?? '' }}" aria-label="{{ __('Dal') }}">
        <input type="date" name="al" value="{{ $f['al'] ?? '' }}" aria-label="{{ __('Al') }}">
        <input type="search" name="q" value="{{ $f['q'] ?? '' }}" placeholder="{{ __('Cerca una parola') }}">
        <button class="btn btn-primary">{{ __('Filtra') }}</button>
        @if (array_filter($f))<a class="btn btn-secondary" href="{{ route('admin.activity.index') }}">{{ __('Togli filtri') }}</a>@endif
    </form>

    <p class="ad-muted">{{ trans_choice(':n movimento|:n movimenti', $logs->count(), ['n' => $logs->count()]) }}</p>

    @forelse ($logs as $log)
        @php $err = $C::errore($log); @endphp
        <article class="rg-item {{ $err ? 'is-err' : '' }}">
            <header>
                <b>{{ $log->tenant?->name ?? '—' }}</b>
                <span class="rg-tipo">{{ str_replace('_', ' ', $log->event) }}</span>
                @if ($err)<span class="rg-err">⚠️ {{ __('Errore') }}</span>@endif
                <time>{{ $log->created_at->timezone('Europe/Rome')->format('d/m/Y H:i') }}</time>
            </header>
            <div class="rg-cols">
                <div><small>{{ __('Cosa ha scritto/fatto') }}</small>
                    <dl>@forelse ($C::leggibile($log->input) as $k => $v)<div><dt>{{ $k }}</dt><dd>{{ $v }}</dd></div>@empty<dd class="ad-muted">—</dd>@endforelse</dl></div>
                <div><small>{{ __('Cosa è uscito') }}</small>
                    <dl>@forelse ($C::leggibile($log->output) as $k => $v)<div><dt>{{ $k }}</dt><dd>{{ $v }}</dd></div>@empty<dd class="ad-muted">—</dd>@endforelse</dl></div>
            </div>
        </article>
    @empty
        <p style="color:#666">{{ __('Nessuna attività con questi filtri.') }}</p>
    @endforelse
</div>
@endsection
