@extends('guides.layout')

@section('title', __('Cosa puoi fare con inm35.it'))
@section('description', __('Promo, prodotti, servizi, preventivi, sito web con l\'IA, annunci e pubblicazione da Facebook: tutto dal telefono, paghi solo quello che pubblichi col credito.'))
@section('back_url', route('welcome'))
@section('top', __('Cosa puoi fare'))

{{-- Solo le funzioni ATTIVE (config/hub.php «active» => true). Quando se ne accende una nuova, aggiungila qui e in guides/app.blade.php.
     Promemoria completo: docs/FUNZIONI-INM35.md --}}
@section('content')
<h1>{{ __('Cosa puoi fare con inm35.it') }}</h1>
<p class="lead">{{ __('Un\'app sola per far conoscere la tua attività. Dal telefono, in pochi minuti.') }}</p>

<p>{!! __('<a class="btn-main" href=":primo">📲 Scarica l\'app</a> <a class="btn-ghost" href=":secondo">📖 Guida passo passo</a>', ['primo' => e(route('app.index')), 'secondo' => e(route('guides.app'))]) !!}</p>
<p class="small">{{ __('Sul telefono apri il link e premi «Installa» (su iPhone: Condividi → «Aggiungi a Home»).') }}</p>

@php
    $features = [
        ['🎯', 'Promo', 'Volantino digitale con la sua pagina, da mandare su WhatsApp. L\'IA scrive il testo o disegna la grafica.', 'promo'],
        ['🛍️', 'Prodotti', 'La tua vetrina con prezzo e foto, anche nel tuo sito.', 'prodotti-servizi'],
        ['✂️', 'Servizi', 'Trattamenti, lavori, lezioni: prezzo, durata e link di pagamento.', 'prodotti-servizi'],
        ['🏷️', 'Magazzino digitale', 'I tuoi prodotti dal telefono: scorte, carico e scarico, codice a barre. Chi cerca nel paese su piramide35.com ti trova e prenota.', 'magazzino'],
        ['🧾', 'Preventivi', 'Scrivi l\'importo e mandi al cliente il link per pagare.', 'preventivi'],
        ['🌐', 'Sito web con l\'IA', 'Pronto in pochi minuti: servizi, marchi trattati, mappa, orari, WhatsApp.', 'sito'],
        ['🌍', 'Lingue, SEO e Google', 'Traduzioni, parole chiave, scheda per ChatGPT e Gemini, segnalazione a Google e Bing: 1 € l\'uno.', 'sito'],
        ['📌', 'Annunci', 'Vendo, cerco, lavoro, affitti: gratis per tutti, anche per i privati.', 'annunci'],
        ['📘', 'Pubblica da Facebook', 'Scrivi il post con #promo, #prodotto, #servizio… e va da solo su inm35.it e nel tuo sito.', 'facebook'],
        ['🛡️', 'Pagamenti protetti', 'Chi compra paga tramite inm35.it, tu ricevi i soldi dopo la consegna.', 'pagamenti'],
        ['💬', 'Chat con chi compra', 'Chi ti scrive da promo, annunci, prodotti o servizi: rispondi nella chat dell\'app. Avvisi per le truffe e tasto «Segnala un problema».', 'assistenza'],
    ];
@endphp

<div class="cards">
    @foreach ($features as [$ico, $title, $text, $anchor])
        <a class="card" href="{{ route('guides.app') }}#{{ $anchor }}">
            <span class="ico">{{ $ico }}</span>
            <div><b>{{ __($title) }}</b><span>{{ __($text) }}</span></div>
        </a>
    @endforeach
</div>

<h2>{{ __('Quanto costa') }}</h2>
<div class="box ok">
    <p>{!! __('📌 <strong>Annunci: gratis.</strong> 🎯 Promo, prodotti e servizi: <strong>1 € l\'uno</strong>, meno se ne pubblichi di più. 🌐 Sito: <strong>1 €</strong>.') !!}</p>
    <p>{!! __('🎁 La prima volta hai <strong>15 € di credito in regalo</strong>, una volta per titolare. Poi ricarichi da 5 € (carta, bonifico o contanti) o vinci credito ai giochi di <a href="https://piramide35.com" target="_blank" rel="noopener">piramide35.com</a>. Nessun canone mensile obbligatorio.') !!}</p>
    <p>{!! __('🤝 <strong>Invita un amico</strong>: dal tuo link, quando si fa il sito e ricarica, a te :n di credito.', ['n' => e(\App\Support\PayPerUse::euro(\App\Support\Invito::premioCents()))]) !!}</p>
    @if (\App\Support\Packages::enabled())<p>{!! __('⭐ Pubblichi tantissimo? Scegli un <strong>pacchetto</strong>: Base 9 €, Premium 19 €, Business 39 € al mese con credito ricaricato, con tante pubblicazioni incluse. Lo fermi quando vuoi.') !!}</p>@endif
    <p class="small">{!! __('<a href=":primo">Tutti i prezzi</a>', ['primo' => e(route('pricing.show'))]) !!}</p>
</div>

<h2>{{ __('In arrivo') }}</h2>
<p class="small">{{ __('🏛️ Ente digitale (Comune, Pro Loco, associazioni)') }} · {{ __('🛒 Negozio online completo · 📅 Agenda e prenotazioni · 🏠 Affitti per B&B · 🎁 Gift card · 💳 Card clienti') }}</p>

<h2>{{ __('Hai bisogno di aiuto?') }}</h2>
<p>{!! __('Ti rispondiamo noi, con l\'aiuto della nostra intelligenza artificiale: scrivi nella chat qui in basso a destra o a <a href="mailto::primo">:secondo</a>.', ['primo' => e(config('company.email')), 'secondo' => e(config('company.email'))]) !!}</p>
@endsection
