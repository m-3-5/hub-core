@php $fees = \M35\HubPayments\Support\StripeFees::class; $ex = $fees::example(); @endphp
<h2>{{ __('Come funziona') }}</h2>
<ol>
    <li>{!! __('Il cliente trova il tuo prodotto o servizio su inm35.it e <strong>paga tramite Hub Core</strong>.') !!}</li>
    <li>{!! __('Il pagamento resta <strong>al sicuro</strong> mentre tu consegni.') !!}</li>
    <li>{!! __('Quando il cliente conferma «Ho ricevuto», oppure dopo <strong>7 giorni</strong> senza problemi, i soldi vanno sul tuo conto.') !!}</li>
    <li>{{ __('Se qualcosa non va, il cliente può segnalarlo: il pagamento si ferma e ci pensiamo noi, con il rimborso se serve.') }}</li>
</ol>

<div class="box ok">
    <b>{{ __('Perché conviene a te') }}</b>
    <p>{!! __('Sai che il cliente ha già pagato <em>prima</em> di consegnare. Niente più «ti pago dopo» e niente rischio di non essere pagato.') !!}</p>
</div>

<h2>{{ __('Come si attiva (5 minuti)') }}</h2>
<ol>
    <li>{!! __('Entra nella tua area e apri <strong>Servizi</strong> o <strong>Prodotti</strong>.') !!}</li>
    <li>{!! __('Premi <strong>«Collega i pagamenti protetti»</strong>.') !!}</li>
    <li>{!! __('Si apre la procedura di <strong>Stripe</strong>, il nostro partner per i pagamenti: inserisci i dati dell\'attività (o i tuoi, se sei un privato), un documento d\'identità e dove vuoi ricevere i soldi (IBAN o carta di debito).') !!}</li>
    <li>{{ __('Quando Stripe ha verificato tutto, in Hub Core compare «Collegato».') }}</li>
</ol>

<h2>{{ __('Cosa ti serve') }}</h2>
<ul>
    <li>{{ __('Un documento d\'identità valido e il codice fiscale.') }}</li>
    <li>{!! __('Un <strong>IBAN</strong> intestato a te o alla tua attività (un conto corrente, una carta con IBAN o un conto online vanno bene: vedi la guida su <a href=":primo">carte e conti online</a>).', ['primo' => e(route('guides.show', 'carte-e-conti-online'))]) !!}</li>
    <li>{{ __('Se hai partita IVA, i dati dell\'attività.') }}</li>
</ul>

<h2>{{ __('Quanto costa') }}</h2>
<p>{!! __('Stripe trattiene una commissione su ogni pagamento con carta: indicativamente <strong>:primo</strong> (di più per carte extra-UE). Esempio: su :secondo € la trattenuta è circa :terzo € e ricevi circa <strong>:quarto €</strong>. Le tariffe possono essere diverse da queste: vedi le <a href=":quinto">condizioni economiche</a>.', ['primo' => e($fees::rateLabel()), 'secondo' => e($ex['amount']), 'terzo' => e($ex['fee']), 'quarto' => e($ex['net']), 'quinto' => e(route('terms.economic'))]) !!}</p>

<h2>{{ __('E se voglio anche vendere direttamente?') }}</h2>
<p>{!! __('Puoi: sul tuo sito continui a incassare con il tuo conto, come ti spiegano le guide su <a href=":primo">Stripe</a>, <a href=":secondo">PayPal</a> e <a href=":terzo">bonifico</a>. In quel caso la protezione di Hub Core non c\'è: ricordati di conservare ricevute e conversazioni.', ['primo' => e(route('guides.show', 'stripe')), 'secondo' => e(route('guides.show', 'paypal')), 'terzo' => e(route('guides.show', 'bonifico'))]) !!}</p>

<a class="btn-main" href="{{ route('registration.create') }}">{{ __('Inizia gratis') }}</a>
