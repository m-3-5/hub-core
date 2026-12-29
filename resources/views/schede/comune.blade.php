@extends('guides.layout')

{{-- Pagina del paese (Max 20/12/2026): niente elenco, solo «Cosa cerchi a …?». Le schede escono quando qualcuno le cerca; Google le vede una per una. --}}
@section('title', __('Cerca attività a :comune', ['comune' => $comune]))
@section('description', __('Cerca negozi, artigiani e servizi a :comune: indirizzo, telefono e mappa.', ['comune' => $comune]))
@section('robots', 'noindex, follow')
@section('back_url', route('welcome'))
@section('top', $comune)

@section('content')
<style>
    .sc-cerca { display: flex; gap: 8px; margin: 14px 0; }
    .sc-cerca input { flex: 1; min-height: 48px; border: 1px solid var(--line); border-radius: 14px; padding: 10px 14px; font: inherit; background: #fff; }
    .sc-cerca button { min-height: 48px; border: 0; border-radius: 14px; padding: 0 18px; font: inherit; font-weight: 800; color: #fff; background: linear-gradient(135deg, var(--accent), var(--accent2)); cursor: pointer; }
    .sc-lista { display: grid; gap: 8px; margin: 12px 0; }
    .sc-voce { display: block; background: #fff; border: 1px solid var(--line); border-radius: 16px; padding: 12px 14px; text-decoration: none; color: inherit; min-height: 48px; }
    .sc-voce b { display: block; }
    .sc-voce span { color: var(--muted); font-size: .9rem; }
    .sc-avviso { background: #fef9c3; border-radius: 14px; padding: 12px 14px; margin: 12px 0; font-size: .92rem; }
    .sc-ok { background: #dcfce7; border-radius: 14px; padding: 12px 14px; margin: 12px 0; }
</style>

<h1>{{ __('Cosa cerchi a :comune?', ['comune' => $comune]) }}</h1>

@if (session('tolta'))
    <div class="sc-ok">{{ __('Fatto: «:nome» non compare più. Grazie per avercelo detto.', ['nome' => session('tolta')]) }}</div>
@endif

<form class="sc-cerca" method="GET" action="{{ url()->current() }}" role="search">
    <input type="search" name="q" value="{{ $q }}" maxlength="80" placeholder="{{ __('pizza, farmacia, idraulico…') }}" aria-label="{{ __('Cosa cerchi?') }}">
    <button type="submit">{{ __('Cerca') }}</button>
</form>

@if ($q !== '')
    @if ($avviso ?? null)<p class="small" style="background:#fef9c3;color:#854d0e;border-radius:12px;padding:10px 12px;font-weight:700">ℹ️ {{ $avviso }}</p>@endif
    @if ($corretta)<p class="small">{{ __('Forse cercavi «:parola»: ecco cosa abbiamo trovato.', ['parola' => $corretta]) }}</p>@endif
    @if ($trovate->isEmpty())
        <p>{{ __('Nessuna attività trovata per «:q».', ['q' => $q]) }} <a href="{{ route('search', ['q' => $q, 'paese' => $comune]) }}">{{ __('Cerca anche tra le attività iscritte e gli annunci') }}</a></p>
    @else
        <div class="sc-lista">
            @foreach ($trovate as $a)
                <a class="sc-voce" href="{{ $a->urlPubblico() }}">
                    <b>{{ $a->nome }}</b>
                    <span>{{ implode(' · ', array_filter([$a->categoria, $a->indirizzo])) }}</span>
                    @include('schede.partials.aperto', ['stato' => $stati[$a->id] ?? null])
                </a>
            @endforeach
        </div>
    @endif
    <div class="sc-avviso">{{ __('Dati presi da fonti pubbliche (siti, social, mappe) e non ancora verificati: prima di andare, chiama. Sei il titolare? Apri la tua scheda: puoi prenderla e farti il sito, oppure toglierla.') }}</div>
@endif

<p><a class="btn-main" href="{{ route('site.start', ['ref' => 'campagna-scheda']) }}">🌐 {{ __('La tua attività non c\'è? Crea il sito') }}</a></p>

<p class="small" style="margin-top:22px"><a href="{{ route('privacy') }}#schede">{{ __('Privacy') }}</a></p>
@endsection
