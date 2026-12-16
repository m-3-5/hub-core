@extends('guides.layout')

{{-- Fase 2 (Max 16/12/2026): la pagina di un'attività non iscritta. Si apre solo col link firmato che manda Max; non va su Google. --}}
@section('title', 'Quanto ti cercano? — '.$a->nome)
@section('description', 'Quante persone cercano attività come la tua a '.$a->comune.': i numeri veri.')
@section('robots', 'noindex, nofollow')
@section('back_url', route('welcome'))
@section('top', 'Quanto ti cercano?')

@section('content')
<h1>{{ $a->nome }}</h1>
<p class="lead">{{ implode(' · ', array_filter([$a->categoria, $a->comune])) }}</p>

<div class="cards">
    @if ($d)
        <div class="card"><div class="ico">🔎</div><div>
            <b>{{ number_format($d['frasi'], 0, ',', '.') }} modi diversi di cercare {{ $d['bisogno'] }}</b>
            <span>Nella zona di {{ $d['paese'] }}, su Google: ognuno è cercato almeno 10 volte al mese. Per «{{ $d['parola'] }}» Google indica da {{ $d['fascia'] }} ricerche al mese.</span>
        </div></div>
        <div class="card"><div class="ico">💬</div><div>
            <b>Cosa scrivono</b>
            <span>{{ implode(' · ', $d['esempi']) }}</span>
        </div></div>
    @endif
    @if ($a->volte_trovata > 0)
        <div class="card"><div class="ico">📱</div><div>
            <b>Nell'app Piramide35 ti hanno trovato {{ $a->volte_trovata }} {{ $a->volte_trovata === 1 ? 'volta' : 'volte' }}</b>
            @if ($a->cose_cercate)<span>Cercavano: {{ implode(' · ', array_slice((array) $a->cose_cercate, 0, 5)) }}</span>@endif
        </div></div>
    @endif
    <div class="card"><div class="ico">📍</div><div>
        <b>Oggi chi ti cerca trova solo il nome</b>
        <span>Niente orari, prodotti, prezzi o sito. Con inm35.it compari con tutto, nell'app del paese e su Google.</span>
    </div></div>
</div>

<h2>Come farti trovare</h2>
<div class="cards">
    <a class="card" href="{{ route('site.start') }}"><div class="ico">🌐</div><div><b>Il sito lo fai tu: 1 €</b><span>Con l'IA, dal telefono, in pochi minuti. In regalo 15 € di credito.</span></div></a>
    <a class="card" href="{{ route('pricing.show') }}#sito-fatto-da-noi"><div class="ico">🛠️</div><div><b>Te lo facciamo noi: 50 € + IVA</b><span>Poi 50 € + IVA all'anno. 50 € di credito in regalo e 3 mesi di servizi gratis.</span></div></a>
    <a class="card" href="https://piramide35.com/servizi/sviluppo-cms" target="_blank" rel="noopener"><div class="ico">🏢</div><div><b>Sito tutto tuo, fuori da inm35.it: da 300 € + IVA</b><span>Con il tuo dominio. Lo fa M 3.5.</span></div></a>
</div>

<p><a class="btn-main" href="https://wa.me/393487564418?text={{ rawurlencode('Buongiorno, sono '.$a->nome.' di '.$a->comune.': vorrei farmi trovare su inm35.it.') }}" target="_blank" rel="noopener">💬 Scrivici su WhatsApp</a></p>
<p class="small">I numeri di Google vengono dallo Strumento parole chiave di Google Ads @if ($d)({{ $d['periodo'] }})@endif. Senza una campagna attiva Google dà fasce, non numeri precisi. I numeri dell'app sono le ricerche vere fatte su piramide35.com.</p>
@endsection
