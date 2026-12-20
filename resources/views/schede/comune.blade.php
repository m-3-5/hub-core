@extends('guides.layout')

{{-- Schede pubbliche (Max 19/12/2026): le attività del paese trovate sul web e sulla mappa libera, da verificare. --}}
@section('title', __('Attività a :comune: negozi, artigiani e servizi', ['comune' => $comune]))
@section('description', __(':n attività a :comune: negozi, artigiani e servizi con indirizzo, telefono e mappa.', ['n' => $totale, 'comune' => $comune]))
{{-- Dati per Google (Max 20/12/2026): l'elenco delle schede del paese --}}
@push('head')<script type="application/ld+json">{!! \App\Support\SchedaGoogle::json(\App\Support\SchedaGoogle::perPaese($comune, $gruppi->flatten(1))) !!}</script>@endpush
@unless ($indicizza) @section('robots', 'noindex, follow') @endunless
@section('back_url', route('welcome'))
@section('top', $comune)

@section('content')
<style>
    .sc-gruppo { margin: 22px 0 8px; font-size: 1.1rem; }
    .sc-lista { display: grid; gap: 8px; }
    .sc-voce { display: block; background: #fff; border: 1px solid var(--line); border-radius: 16px; padding: 12px 14px; text-decoration: none; color: inherit; min-height: 48px; }
    .sc-voce b { display: block; }
    .sc-voce span { color: var(--muted); font-size: .9rem; }
    .sc-avviso { background: #fef9c3; border-radius: 14px; padding: 12px 14px; margin: 12px 0; font-size: .92rem; }
    .sc-ok { background: #dcfce7; border-radius: 14px; padding: 12px 14px; margin: 12px 0; }
</style>

<h1>{{ __('Attività a :comune', ['comune' => $comune]) }}</h1>
<p class="lead">{{ __(':n attività trovate su fonti pubbliche.', ['n' => $totale]) }}</p>

@if (session('tolta'))
    <div class="sc-ok">{{ __('Fatto: «:nome» non compare più. Grazie per avercelo detto.', ['nome' => session('tolta')]) }}</div>
@endif

<div class="sc-avviso">{{ __('Dati presi da fonti pubbliche (siti, social, mappe) e non ancora verificati: prima di andare, chiama. Sei il titolare? Apri la tua scheda: puoi prenderla e farti il sito, oppure toglierla.') }}</div>

<p><a class="btn-main" href="{{ route('site.start', ['ref' => 'campagna-scheda']) }}">🌐 {{ __('La tua attività non c\'è? Crea il sito') }}</a></p>

@foreach ($gruppi as $categoria => $voci)
    <h2 class="sc-gruppo">{{ $categoria }}</h2>
    <div class="sc-lista">
        @foreach ($voci as $a)
            <a class="sc-voce" href="{{ $a->urlPubblico() }}">
                <b>{{ $a->nome }}</b>
                @if ($a->indirizzo)<span>{{ $a->indirizzo }}</span>@endif
            </a>
        @endforeach
    </div>
@endforeach

<p class="small" style="margin-top:22px">{{ __('Fonti: OpenStreetMap (© OpenStreetMap contributors, ODbL) e pagine pubbliche delle attività. Raccolta di inm35.it.') }} <a href="{{ route('privacy') }}#schede">{{ __('Privacy') }}</a></p>
@endsection
