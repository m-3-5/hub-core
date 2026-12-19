@extends('guides.layout')

@section('title', __('Condizioni economiche'))
@section('description', __('Costi e trattenute di Hub Core, di Stripe e dei servizi di pagamento: cosa paghi, quando ricevi i soldi e cosa può cambiare.'))
@section('back_url', route('guides.index'))
@section('top', __('Condizioni'))

@php
    $fees = \M35\HubPayments\Support\StripeFees::class;
    $ex = $fees::example();
    $hb = config('services.hub_billing');
@endphp

@section('content')
<h1>{{ __('Condizioni economiche') }}</h1>
<p class="lead">{!! __('Qui spieghiamo in chiaro quanto costa usare Hub Core e vendere con i pagamenti. Le cifre dei servizi esterni sono <strong>indicative</strong>.') !!}</p>

@php $ppu = $hb['pay_per_use']; $eur = fn (int $c) => \App\Support\PayPerUse::euro($c);
    $stepsText = collect($ppu['steps'])->map(fn ($c, $from) => $from === 1 ? __(':prezzo l\'uno', ['prezzo' => $eur($c)]) : __('dal :n° pubblicato nello stesso mese :prezzo', ['n' => $from, 'prezzo' => $eur($c)]))->implode('; ');
@endphp
<h2>{{ __('1. Quanto costa Hub Core') }}</h2>
<ul>
    <li>{!! __('<strong>Nessun canone mensile obbligatorio:</strong> paghi solo quello che pubblichi.') !!}</li>
    <li>{!! __('<strong>Annunci:</strong> sempre gratis, per tutti.') !!}</li>
    <li>{!! __('<strong>Promo, prodotti e servizi:</strong> :primo. Si paga una volta sola: modificare o ripubblicare non costa.', ['primo' => e($stepsText)]) !!}</li>
    <li>{!! __('<strong>Con il sito web:</strong> i primi :primo promo, :secondo prodotti e :terzo servizi sono inclusi.', ['primo' => e($ppu['included_with_site']), 'secondo' => e($ppu['included_with_site']), 'terzo' => e($ppu['included_with_site'])]) !!}</li>
    <li>{!! __('<strong>Magazzino digitale:</strong> si accende con 1 € una volta sola (fino a 300 prodotti, si trovano nella ricerca del paese); ogni 500 prodotti in più 1 €; la vetrina pubblica 1 €. Modifiche, carico e scarico, file Excel o CSV e prenotazioni sempre gratis. Nei pacchetti Premium e Business 5.000 prodotti e vetrina inclusi. Chi aveva già prodotti prima del 13/12/2026 tiene gratis il magazzino con 500 prodotti.') !!}</li>
    <li>{!! __('<strong>Come paghi:</strong> con il <strong>credito prepagato</strong>. La prima volta ti regaliamo :primo di credito (una sola volta per titolare, anche se ha più attività: è una prova gratuita offerta da noi, non si converte in denaro). Poi ricarichi da :secondo in su con la carta, con bonifico o in contanti; il credito non scade.', ['primo' => e(\App\Support\PayPerUse::euro(\App\Support\PayPerUse::welcomeCents())), 'secondo' => e(\App\Support\PayPerUse::euro(\App\Support\PayPerUse::topUpMinCents()))]) !!}</li>
    <li>{!! __('<strong>Prezzi e credito:</strong> dal credito si scala esattamente il prezzo indicato, senza aggiunte: una cosa da 1 € scala 1 €.') !!}</li>
    <li>{!! __('<strong>Invito amico:</strong> in «Pagamenti» trovi il tuo link. Se un\'attività si registra dal tuo link, paga il sito e fa una ricarica vera, ricevi :n di credito (una volta per amico; non vale tra attività dello stesso titolare).', ['n' => e(\App\Support\PayPerUse::euro(\App\Support\Invito::premioCents()))]) !!}</li>
    <li>{!! __('<strong>Credito vinto ai giochi di piramide35.com:</strong> i primi :primo si usano subito; il resto si sblocca con la prima ricarica da :secondo in su.', ['primo' => e(\App\Support\PayPerUse::euro(\App\Support\PayPerUse::gameFreeCents())), 'secondo' => e(\App\Support\PayPerUse::euro(\App\Support\PayPerUse::topUpMinCents()))]) !!}</li>
    @if (\App\Support\Packages::enabled())
    <li><strong>{{ __('Pacchetti facoltativi:') }}</strong> @foreach (\App\Support\Packages::plans() as $plan){{ $plan['label'] }} {{ __(':prezzo al mese (:n promo, prodotti e servizi)', ['prezzo' => $eur($plan['cents']), 'n' => $plan['items']]) }}{{ $loop->last ? '.' : '; ' }}@endforeach {{ __('Un mese sono 30 giorni; oltre il numero incluso, :prezzo l\'uno. Si pagano solo con credito ricaricato (non in regalo né dei giochi), per 1, 3, 6 o 12 mesi. Si rinnovano da soli per la stessa durata se il credito ricaricato basta; puoi fermarli quando vuoi da «Pagamenti». Se cambi pacchetto, la parte non usata torna nel credito. Dopo la fine, per 30 giorni paghi al massimo :uscita a pubblicazione.', ['prezzo' => $eur(\App\Support\Packages::overCents()), 'uscita' => $eur(\App\Support\Packages::exitCents())]) }}</li>
    @endif
    <li>{!! __('<strong>Fido:</strong> finito il credito puoi andare avanti fino a :primo sotto zero; ti avvisiamo per email e lo saldi con la ricarica successiva. Non è disponibile finché hai credito dei giochi da sbloccare o se il credito in regalo è già stato usato con un\'altra attività e non hai ancora ricaricato.', ['primo' => e(\App\Support\PayPerUse::euro(\App\Support\PayPerUse::overdraftCents()))]) !!}</li>
    <li>{!! __('<strong>Carta salvata in passato:</strong> non si può più salvare una carta per pagare dopo. Chi l\'aveva fatto paga con quella carta solo ciò che aveva già pubblicato.') !!}</li>
    <li>{!! __('<strong>Ricevute:</strong> a ogni acquisto e ricarica ti mandiamo per email una ricevuta non fiscale. Se ti serve la fattura, chiedila a :primo.', ['primo' => e(config('company.email'))]) !!}</li>
    <li>{!! __('Chi ha già un abbonamento attivo lo mantiene alle sue condizioni. Dettagli nella pagina <a href=":primo">Prezzi</a>.', ['primo' => e(route('pricing.show'))]) !!}</li>
</ul>

<h2>{{ __('2. Trattenute di Stripe sui pagamenti con carta') }}</h2>
<p>{!! __('Quando un cliente paga con carta, Stripe (il servizio che gestisce i pagamenti) applica una commissione. Può essere <strong>quella che indichiamo o diversa</strong>: la decide Stripe e può cambiare per tipo di carta, paese, metodo di pagamento e nel tempo.') !!}</p>
<table>
    <tr><th>{{ __('Voce') }}</th><th>{{ __('Indicazione') }}</th></tr>
    <tr><td>{{ __('Carte europee') }}</td><td>{{ __('indicativamente :primo', ['primo' => $fees::rateLabel()]) }}</td></tr>
    <tr><td>{{ __('Carte extra-UE, altre valute, altri metodi') }}</td><td>{{ __('possono costare di più') }}</td></tr>
    <tr><td>{{ __('Bonifici verso il tuo conto e gestione del conto Stripe collegato') }}</td><td>{{ __('possono esserci piccoli costi, visibili nella tua pagina Stripe') }}</td></tr>
</table>
<p>{!! __('Esempio: vendita da :primo € → trattenuta circa :secondo € → ricevi circa :terzo €. Le tariffe ufficiali sono su <a href="https://stripe.com/it/pricing" target="_blank" rel="noopener">stripe.com/it/pricing</a>. La trattenuta viene sottratta dall\'incasso e nel pannello vedi sempre l\'importo netto.', ['primo' => e($ex['amount']), 'secondo' => e($ex['fee']), 'terzo' => e($ex['net'])]) !!}</p>

<h2>{{ __('3. Pagamenti protetti Hub Core') }}</h2>
<ul>
    <li>{{ __('Il cliente paga tramite Hub Core; i soldi sono trattenuti fino alla consegna.') }}</li>
    <li>{!! __('Il venditore li riceve quando il cliente preme «Ho ricevuto tutto», oppure dopo <strong>7 giorni</strong> senza segnalazioni: il rilascio è automatico (controllo ogni ora).') !!}</li>
    <li>{!! __('Prima di pagare, <strong>il compratore accetta le «<a href=":primo">condizioni di acquisto protetto</a>»</strong> (le stesse che leggi qui in sintesi): sa che i soldi sono custoditi da Hub Core, come confermare la ricezione e come segnalare un problema. Registriamo versione, data e indirizzo IP della sua accettazione.', ['primo' => e(route('terms.buyer'))]) !!}</li>
    <li>{{ __('Se il cliente segnala un problema il pagamento si ferma finché non è risolto; il venditore e il team Hub Core vengono avvisati subito per email.') }}</li>
    <li>{!! __('<strong>Cosa ricevi:</strong> l\'importo pagato meno la commissione effettiva di Stripe sul pagamento e l\'eventuale commissione Hub Core, calcolati al momento del rilascio sui valori reali di Stripe (non sulla stima). L\'importo è accreditato sul tuo conto Stripe collegato e Stripe lo bonifica al tuo IBAN con i suoi tempi (di solito pochi giorni lavorativi).') !!}</li>
    <li>{!! __('<strong>Commissione Hub Core sui pagamenti protetti:</strong> :primo per ogni vendita, a carico dell\'attività e <em>senza cambiare il prezzo pagato dal cliente</em>. Si trattiene al momento del rilascio dei soldi. Esempio: vendita da 50 € → :secondo a Hub Core, più la commissione di Stripe.', ['primo' => e(\M35\HubPayments\Support\TenantCommission::protectedRateLabel()), 'secondo' => e(\App\Support\PayPerUse::euro(\M35\HubPayments\Support\TenantCommission::protectedCents(5000)))]) !!}</li>
    <li>{!! __('<strong>Vendita diretta sul tuo conto Stripe:</strong> i soldi arrivano subito a te e Hub Core non trattiene niente; rimborsi, contestazioni e verifiche li gestisci tu con Stripe (nessuna protezione Hub Core).') !!}</li>
</ul>

<h2>{{ __('4. Chi sopporta i costi (da leggere con attenzione)') }}</h2>
<p>{!! __('Hub Core non anticipa e non sopporta alcun costo delle vendite fatte dalle attività. <strong>Tutti i costi generati dalle tue vendite sono a tuo carico</strong> e vengono scalati dai tuoi incassi:') !!}</p>
<ul>
    <li>{!! __('<strong>Commissioni di Stripe</strong> su ogni pagamento (voce 2), anche quando la tariffa applicata è diversa da quella indicativa.') !!}</li>
    <li>{!! __('<strong>Rimborsi:</strong> se un cliente ha diritto al rimborso (merce non consegnata o non conforme, annullamento, recesso o altro motivo), gli rimborsiamo l\'intero importo pagato. La commissione di Stripe di norma non viene restituita: resta a tuo carico, e il rimborso viene scalato dai tuoi incassi.') !!}</li>
    <li>{!! __('<strong>Contestazioni con la carta (chargeback):</strong> se la banca del cliente apre una contestazione il rilascio si ferma automaticamente; se la perdi, l\'importo contestato e il costo che Stripe applica a ogni contestazione sono a tuo carico. Ti chiederemo i documenti per difenderti (prova di consegna, comunicazioni con il cliente).') !!}</li>
    <li>{!! __('<strong>Recupero delle somme:</strong> se un rimborso o una contestazione arriva dopo che i soldi ti sono già stati accreditati, autorizzi Hub Core a recuperarli annullando il trasferimento, trattenendoli dai tuoi incassi successivi e, se non bastano, a chiederti di restituirli entro 15 giorni. Fino al saldo possiamo sospendere i pagamenti protetti.') !!}</li>
    <li>{!! __('<strong>Segnalazioni e blocchi:</strong> se un cliente segnala un problema, il pagamento resta fermo finché non è risolto. Ti impegni a collaborare e a rispondere al cliente e al team Hub Core in modo tempestivo (entro 3 giorni lavorativi). Se la segnalazione è fondata e non viene risolta, il cliente viene rimborsato e il rimborso è a tuo carico.') !!}</li>
    <li>{!! __('<strong>Obblighi di consegna:</strong> consegni o eroghi quanto venduto nei tempi indicati nella tua pagina, e rispetti garanzia legale, diritto di recesso e informazioni al consumatore. Premere «Ho ricevuto tutto» o il passare dei giorni non ti esonera da questi obblighi.') !!}</li>
    <li>{!! __('<strong>Uso corretto:</strong> puoi usare i pagamenti protetti solo per vendere beni e servizi leciti, tuoi, descritti in modo veritiero. Possiamo sospendere i pagamenti protetti e trattenere le somme in caso di sospetta frode o uso scorretto.') !!}</li>
    <li>{!! __('<strong>Nessuna sorpresa per il cliente:</strong> il prezzo che vede il cliente è quello che hai impostato; non gli aggiungiamo commissioni.') !!}</li>
</ul>
<p>{{ __('Accettando queste condizioni prima di collegare i pagamenti protetti, confermi di averle lette e capite. Registriamo data, versione (:primo) e utente che accetta. Se le condizioni cambiano in modo rilevante ti avvisiamo con almeno 30 giorni di anticipo e ti chiediamo di accettare di nuovo.', ['primo' => \M35\HubPayments\Support\SellerTerms::VERSION]) }}</p>

<h2>{{ __('5. Se vendi come privato con un annuncio') }}</h2>
<ul>
    <li>{!! __('Anche i privati possono vendere <strong>oggetti</strong> con un annuncio e il pulsante «Compra con pagamento protetto»: valgono le stesse regole di questa pagina (pagamento custodito, rilascio dopo la conferma o i :primo giorni, costi a tuo carico).', ['primo' => e(\M35\HubPayments\Support\ProtectedCheckout::holdDays())]) !!}</li>
    <li>{!! __('<strong>Cosa si può vendere:</strong> oggetti leciti, tuoi, descritti in modo veritiero. Sono vietati armi, droghe, farmaci, animali vivi, prodotti contraffatti o rubati, contenuti per adulti e tutto ciò che la legge vieta di vendere. Non è possibile vendere immobili con il pagamento protetto (restano i contatti diretti).') !!}</li>
    <li>{!! __('<strong>Vendita occasionale:</strong> vendere di tanto in tanto oggetti usati è un\'attività non professionale. Se vendi in modo continuativo o a scopo di guadagno, o oltre le soglie fissate dalla legge, devi aprire una partita IVA e rispettare gli obblighi fiscali: la valutazione e la responsabilità sono tue (per dubbi, rivolgiti a un commercialista).') !!}</li>
    <li>{!! __('<strong>Verifica dell\'identità:</strong> per ricevere i soldi Stripe ti chiede documento e IBAN. Le piattaforme possono essere obbligate a comunicare all\'Agenzia delle Entrate i dati dei venditori e dei loro incassi: ci impegniamo a farlo quando richiesto.') !!}</li>
    <li>{!! __('<strong>Consegna:</strong> concordi tu con l\'acquirente ritiro o spedizione. Prima della conferma o della scadenza dei giorni non ricevi i soldi, quindi spedisci con tracciamento e conserva la prova di consegna.') !!}</li>
    <li>{!! __('<strong>Tutela dell\'acquirente:</strong> poiché vendi come privato non si applicano garanzia legale e recesso da consumatore, ma l\'acquirente è protetto dal pagamento custodito: se non riceve l\'oggetto o è diverso da come descritto, viene rimborsato a tuo carico.') !!}</li>
</ul>

<h2>{{ __('6. Vendite dirette (fuori da Hub Core)') }}</h2>
<p>{!! __('Puoi anche incassare sul tuo sito con il tuo conto Stripe, con PayPal o con bonifico, come spiegato nelle <a href=":primo">guide</a>. In quel caso i costi sono quelli del servizio che scegli, la protezione di Hub Core non c\'è e rimborsi, contestazioni e ricevute sono a tuo carico.', ['primo' => e(route('guides.index'))]) !!}</p>

<h2>{{ __('7. Servizi di terzi') }}</h2>
<p>{{ __('PayPal, banche, conti online e carte hanno le loro tariffe e condizioni, che non dipendono da noi e possono cambiare: controlla sempre il sito ufficiale.') }}</p>

<h2>{{ __('8. Tasse, fatture e obblighi di vendita') }}</h2>
<p>{{ __('Le tasse, le fatture, le ricevute e gli obblighi verso i consumatori (informazioni sul prodotto, garanzia legale, diritto di recesso di 14 giorni nelle vendite a distanza quando previsto) restano di tua responsabilità: per dubbi rivolgiti a un commercialista. Per le piattaforme come Hub Core può esserci l\'obbligo di comunicare all\'Agenzia delle Entrate i dati dei venditori e dei loro incassi: ci impegniamo a farlo quando richiesto.') }}</p>

<p class="small">{{ __('Versione :primo. Per domande chiedi a Max o scrivici su WhatsApp.', ['primo' => \M35\HubPayments\Support\SellerTerms::VERSION]) }}</p>
@endsection
