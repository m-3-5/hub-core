@extends('guides.layout')

{{-- Fase 2 (Max 16/12/2026): quanto si cerca nel paese, per tipo di attività. Numeri da config/domanda_paesi.php. --}}
@section('title', 'Quanto ti cercano a '.$p['nome'].'?')
@section('description', 'Cosa cerca la gente a '.$p['nome'].' su Google, tipo di attività per tipo: i numeri veri.')
@section('back_url', route('welcome'))
@section('top', 'Quanto ti cercano?')

@section('content')
<h1>Quanto ti cercano a {{ $p['nome'] }}?</h1>
<p class="lead">Quante frasi diverse si cercano su Google nella zona di {{ $p['nome'] }}, ognuna almeno 10 volte al mese.</p>

<div class="cards">
    @foreach ($gruppi as $g)
        <div class="card"><div class="ico">🔎</div><div>
            <b>{{ number_format($g['frasi'], 0, ',', '.') }} · {{ ucfirst($g['bisogno']) }}</b>
            <span>«{{ $g['parola'] }}»: da {{ $g['fascia'] }} ricerche al mese. Si scrive: {{ implode(' · ', array_slice($g['esempi'], 0, 3)) }}</span>
        </div></div>
    @endforeach
</div>

<h2>La tua attività c'è?</h2>
<p>Chi cerca nell'app del paese trova prima chi ha orari, prodotti e prezzi.</p>
<p><a class="btn-main" href="{{ route('site.start') }}">🌐 Fai il sito con 1 €</a> <a class="btn-ghost" href="{{ route('pricing.show') }}#sito-fatto-da-noi">🛠️ Te lo facciamo noi: 50 € + IVA</a></p>
<p class="small">Fonte: Google Ads, Strumento parole chiave ({{ $p['periodo'] }}). Senza una campagna attiva Google dà fasce, non numeri precisi.</p>
@endsection
