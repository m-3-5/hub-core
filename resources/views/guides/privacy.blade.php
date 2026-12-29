@extends('guides.layout')

@section('title', __('Privacy'))
@section('description', __('Come Hub Core (inm35.it) tratta i dati personali: account, accesso con Google, testi scritti con l\'IA, pagamenti, siti e promo pubblicati.'))
@section('back_url', route('guides.index'))
@section('top', 'Privacy')

@php $co = config('company'); @endphp

@section('content')
<h1>{{ __('Privacy') }}</h1>
<p class="lead">{{ __('Come trattiamo i tuoi dati quando usi Hub Core su inm35.it. In breve: solo quelli che servono, mai venduti, niente pubblicità che ti segue.') }}</p>

<h2>{{ __('1. Chi è il titolare') }}</h2>
<p>{!! __('<strong>:primo</strong> · P.IVA :secondo · :terzo, :quarto :quinto (:sesto) · email <a href="mailto::altro6">:altro7</a> · PEC :altro8.<br> Non abbiamo nominato un Responsabile della protezione dei dati (DPO), perché non è obbligatorio per la nostra attività: per ogni domanda scrivi ai recapiti qui sopra.', ['primo' => e($co['name']), 'secondo' => e($co['vat']), 'terzo' => e($co['seat']['street']), 'quarto' => e($co['seat']['zip']), 'quinto' => e($co['seat']['city']), 'sesto' => e($co['seat']['province']), 'altro6' => e($co['email']), 'altro7' => e($co['email']), 'altro8' => e($co['pec'])]) !!}</p>

<h2>{{ __('2. Quali dati trattiamo') }}</h2>
<ul>
    <li>{!! __('<strong>Registrazione e account:</strong> nome dell\'attività, tipo (azienda, ente, privato), il tuo nome, email, telefono se lo lasci, password (salvata solo in forma cifrata).') !!}</li>
    <li>{!! __('<strong>Accesso con Google:</strong> se scegli «Continua con Google» riceviamo da Google solo il tuo <strong>indirizzo email</strong> e la conferma che è verificato. Non riceviamo la password di Google, i contatti né altri dati del tuo account Google.') !!}</li>
    <li>{!! __('<strong>Contenuti che pubblichi:</strong> testi, foto, prezzi e contatti di promo, servizi, prodotti, annunci e del tuo sito. Sono pubblici per scelta tua.') !!}</li>
    <li>{!! __('<strong>Testi scritti o controllati con l\'IA:</strong> quando chiedi all\'IA di scrivere i testi del sito o di leggere una foto, e quando controlliamo che un contenuto sia serio prima di pubblicarlo, quei testi o foto vengono inviati a Google (Gemini) per essere elaborati.') !!}</li>
    <li>{!! __('<strong>Messaggi e richieste:</strong> quello che scrivi a noi o alle attività tramite i moduli e la chat.') !!}</li>
    <li id="chat">{!! __('<strong>Chat tra chi compra e chi vende:</strong> i messaggi che vi scrivete nella chat dell\'app, con data e ora. Un controllo automatico cerca le frasi tipiche delle truffe (pagare fuori, ricariche, codici, link strani). Le chat le leggiamo <strong>solo</strong> se una delle due parti le segnala o se scatta un avviso di truffa; ogni nostra lettura resta registrata.') !!}</li>
    <li id="segnalazioni">{!! __('<strong>Segnalazioni:</strong> se segnali un annuncio, una promo o un sito ci arrivano il motivo, quello che scrivi e, solo se la lasci, la tua email per risponderti. Nella chat puoi anche <strong>bloccare</strong> l\'altra persona: nessuno dei due può più scrivere.') !!}</li>
    <li id="assistente">{!! __('<strong>Assistente IA delle attività (Max Junior):</strong> solo per le attività il cui titolare lo attiva e ci dà il suo consenso scritto. L\'assistente funziona sul servizio Muse di Meta: legge i messaggi che i clienti mandano a quell\'attività, con il <strong>solo nome di battesimo</strong> del cliente (mai email né telefono), e i testi del suo sito e delle sue promo, e prepara bozze di risposte, promo e testi. <strong>Nessuna risposta e nessuna pubblicazione partono senza il sì di una persona</strong>; ogni lettura e ogni azione resta registrata.') !!}</li>
    <li>{!! __('<strong>Pagamenti:</strong> carta, IBAN e dati di pagamento li inserisci tu sulle pagine sicure di Stripe. Noi non vediamo il numero completo della carta: teniamo solo identificativi tecnici e l\'esito dei pagamenti.') !!}</li>
    <li>{!! __('<strong>Dati tecnici:</strong> indirizzo IP, data e ora delle richieste e cookie tecnici indispensabili (per restare collegato), nei registri del server per sicurezza e antispam.') !!}</li>
</ul>
@if (\App\Support\Misure::attive())
<p>{{ __('Su inm35.it usiamo cookie di misura degli annunci (Google Ads e Facebook) solo se li accetti dal banner.') }}</p>
@else
<p>{{ __('Non usiamo cookie di profilazione né strumenti di pubblicità che ti seguono.') }}</p>
@endif

<h2>{{ __('3. Perché e con quale base giuridica') }}</h2>
<ul>
    <li>{{ __('Darti il servizio che hai chiesto (account, pubblicazioni, sito, pagamenti, assistenza): art. 6.1.b GDPR.') }}</li>
    <li>{{ __('Obblighi contabili e fiscali: art. 6.1.c GDPR.') }}</li>
    <li>{{ __('Sicurezza, blocco di spam e contenuti vietati, recupero di somme dovute: nostro legittimo interesse, art. 6.1.f GDPR.') }}</li>
    <li>{{ __('Prevenire e scoprire truffe tra chi compra e chi vende (controllo automatico delle chat e lettura delle chat segnalate o sospette): nostro legittimo interesse e quello degli utenti a comprare e vendere sicuri, art. 6.1.f GDPR. Puoi sempre usare telefono o email al posto della chat.') }}</li>
    <li>{{ __('Assistente IA delle attività (Max Junior): per conto dell\'attività che lo attiva, per rispondere prima ai suoi clienti; serve il consenso scritto del titolare dell\'attività: art. 6.1.b e 6.1.f GDPR. Se scrivi a un\'attività e non vuoi che passi dall\'assistente, chiedile di risponderti di persona o usa telefono o email.') }}</li>
</ul>
<p>{{ __('Non facciamo marketing senza un tuo consenso separato e non prendiamo decisioni automatiche che ti riguardano: il controllo dell\'IA può solo fermare una pubblicazione, e puoi sempre scriverci.') }}</p>

<h2>{{ __('4. Per quanto tempo') }}</h2>
<ul>
    <li>{{ __('Account e contenuti: finché usi Hub Core; i siti di chi non paga o non usa vengono tolti dopo un avviso. Se elimini l\'account, 30 giorni dopo cancelliamo tutto.') }}</li>
    <li>{{ __('Richieste e messaggi: al massimo 24 mesi dall\'ultimo contatto, salvo contratto.') }}</li>
    <li>{{ __('Chat tra chi compra e chi vende: 12 mesi dall\'ultimo messaggio; quelle segnalate, finché la segnalazione non è chiusa e, se serve, per difendere i diritti.') }}</li>
    <li>{{ __('Segnalazioni di annunci, promo e siti: 12 mesi dalla chiusura della segnalazione.') }}</li>
    <li>{{ __('Registro di quello che legge e fa l\'assistente IA delle attività: 12 mesi, poi si cancella da solo.') }}</li>
    <li>{{ __('Fatture e documenti contabili: 10 anni, come vuole la legge.') }}</li>
    <li>{{ __('Registri tecnici: di norma non oltre 12 mesi.') }}</li>
</ul>

<h2>{{ __('5. A chi li comunichiamo') }}</h2>
<p>{{ __('I tuoi dati non vengono mai venduti. Li trattano i collaboratori autorizzati di :primo e, per la loro parte:', ['primo' => $co['name']]) }}</p>
<ul>
    <li>{{ __('Google (accesso con Google; IA Gemini per scrivere e controllare i testi);') }}</li>
    <li>{{ __('Stripe Payments Europe, Ltd. (pagamenti);') }}</li>
    <li>{{ __('Meta Platforms Ireland Ltd. (solo se colleghi la tua pagina Facebook);') }}</li>
    <li>{{ __('Meta Platforms (servizio Muse), solo per le attività che attivano l\'assistente IA Max Junior;') }}</li>
    <li>{{ __('fornitori di hosting, server e posta elettronica del sito;') }}</li>
    <li>{{ __('commercialista e consulenti, per gli obblighi fiscali;') }}</li>
    <li>{{ __('chi compra o vende con te, per i messaggi che gli scrivi in chat;') }}</li>
    <li>{{ __('autorità pubbliche, quando la legge lo richiede.') }}</li>
</ul>
<p>{{ __('Alcuni fornitori (come Google, Stripe e Meta) possono trattare dati fuori dallo Spazio economico europeo, con le garanzie previste dal GDPR (ad esempio le clausole contrattuali standard della Commissione europea).') }}</p>

<h2>{{ __('6. I tuoi diritti') }}</h2>
<p>{!! __('Puoi chiedere in ogni momento di vedere, correggere, cancellare o portare via i tuoi dati, limitarne l\'uso o opporti (articoli 15-22 GDPR). Scrivi a <a href="mailto::primo">:secondo</a> o via PEC a :terzo. Puoi anche fare reclamo al Garante per la protezione dei dati personali (<a href="https://www.garanteprivacy.it" target="_blank" rel="noopener">garanteprivacy.it</a>).', ['primo' => e($co['email']), 'secondo' => e($co['email']), 'terzo' => e($co['pec'])]) !!}</p>

<h3 id="eliminazione">{{ __('Spegnere il sito o eliminare l\'account') }}</h3>
<ul>
    <li>{{ __('«Spegni il sito» (Profilo → Account): il sito non si vede più, resta salvato e lo riaccendi quando vuoi.') }}</li>
    <li>{{ __('«Elimina account»: sito, promo, annunci e prodotti vanno offline subito. Dopo 30 giorni cancelliamo per sempre dati, foto, testi e chat. Prima di allora puoi annullare.') }}</li>
    <li>{{ __('Teniamo solo i dati di fatture e ricevute per 10 anni, come chiede la legge. Una chat segnalata resta finché la segnalazione non è chiusa.') }}</li>
    <li>{{ __('Prima di eliminare devono chiudersi i pagamenti protetti in corso e va pagato il credito già usato.') }}</li>
</ul>
<p><a href="{{ route('account.delete.info') }}">{{ __('Come eliminare l\'account, passo per passo') }} →</a></p>

<h2 id="facebook">{{ __('6-bis. Collegamento a Facebook e cancellazione dei dati') }}</h2>
<p>{{ __('Se scegli «Collega Facebook», riceviamo da Facebook (Meta) solo quello che serve a trasformare i tuoi post in promo, prodotti, servizi, novità ed eventi del tuo sito o foto della galleria:') }}</p>
<ul>
    <li>{!! __('il nome e l\'identificativo della <strong>pagina</strong> che scegli, e un codice di accesso a quella pagina (salvato cifrato);') !!}</li>
    <li>{!! __('il <strong>testo, la foto e il link dei post</strong> di quella pagina che contengono uno degli hashtag che usiamo (#promo o quelli che scegli, #prodotto, #servizio, #novita, #evento, #blog, #lavori).') !!}</li>
</ul>
<p>{{ __('Non leggiamo il tuo profilo personale, i messaggi, gli amici né le pagine che non scegli, e non pubblichiamo niente su Facebook al posto tuo. Quello che nasce dai post (promo, prodotti, servizi, novità, foto) resta su Hub Core finché non lo cancelli.') }}</p>
<p>{!! __('<strong>Come cancellare i dati di Facebook:</strong> premi «Scollega la pagina» nella sezione Facebook di Hub Core (il codice di accesso viene cancellato subito), oppure rimuovi l\'app «Hub Core» dalle impostazioni di Facebook (Impostazioni → App e siti web). Per cancellare anche quello che è nato dai post, eliminalo dal pannello (Promo, Prodotti, Servizi, Sito web) o scrivici a <a href="mailto::primo">:secondo</a>: lo facciamo entro 30 giorni.', ['primo' => e($co['email']), 'secondo' => e($co['email'])]) !!}</p>

<h2 id="schede">{{ __('6-ter. Schede delle attività trovate su fonti pubbliche') }}</h2>
<p>{{ __('Nelle pagine «Attività a…» mostriamo negozi, artigiani e servizi di un paese anche se non sono iscritti a Hub Core, come fanno gli elenchi delle attività sul web. Usiamo solo dati di lavoro già pubblici: nome dell\'attività, tipo, indirizzo, telefono, sito o pagina social. Le fonti sono OpenStreetMap, le pagine pubbliche dell\'attività e gli elenchi pubblici delle imprese, indicate su ogni scheda con la data. Non usiamo foto né recensioni altrui e non mandiamo pubblicità.') }}</p>
<p>{{ __('Lo facciamo per legittimo interesse: aiutare chi cerca un\'attività nel suo paese. Chiunque può togliere una scheda con il tasto «Toglila»: esce subito dalle pagine e dalle ricerche. Il titolare può anche prenderla e creare il suo sito.') }}</p>
<p>{{ __('Chi preme «Sei il titolare?» ci lascia nome e cellulare e ci autorizza a chiamarlo o scrivergli, anche su WhatsApp, solo per verificare che è davvero il titolare. Li vede solo M 3.5 e non li mostriamo sulla scheda. Se la richiesta viene rifiutata, li cancelliamo.') }}</p>

<h2 id="cookie">{{ __('7. Cookie') }}</h2>
@if (\App\Support\Misure::attive())
<p>{!! __('Sui siti, le promo e le pagine dei clienti usiamo <strong>solo cookie tecnici</strong>. Su inm35.it, oltre a quelli tecnici, usiamo <strong>cookie di misura degli annunci</strong>, ma solo se premi «Accetta» nel banner: prima di allora la pagina non contatta né Google né Facebook.') !!}</p>
<ul>
    @if (\App\Support\Misure::googleAdsId())<li>{!! __('<strong>Google Ads</strong> (Google Ireland): ci dice quante persone arrivate da un nostro annuncio si iscrivono, creano il sito o chiedono la loro scheda. Cookie _gcl_… e simili, fino a 90 giorni.') !!}</li>@endif
    @if (\App\Support\Misure::pixelId())<li>{!! __('<strong>Pixel di Facebook</strong> (Meta Platforms Ireland): la stessa misura per gli annunci su Facebook e Instagram. Cookie _fbp, fino a 90 giorni.') !!}</li>@endif
    <li>{!! __('<strong>:primo</strong>: ricorda se hai accettato o rifiutato, per 6 mesi.', ['primo' => e(\App\Support\Misure::COOKIE)]) !!}</li>
</ul>
<p>{{ __('Mandiamo solo il nome di quello che è successo (iscrizione, sito online, scheda chiesta), mai il tuo nome, la tua email o il tuo telefono.') }}</p>
<p><a href="#cookie" data-cambia-consenso>{{ __('Cambia le scelte sui cookie') }}</a></p>
@else
<p>{!! __('Su inm35.it e sui siti, le promo e le pagine dei clienti usiamo <strong>solo cookie tecnici</strong>, quelli che servono a far funzionare le pagine. Per questo non ti chiediamo il consenso con un banner, come prevedono le linee guida del Garante.') !!}</p>
@endif
<ul>
    <li>{!! __('<strong>:primo</strong> e <strong>XSRF-TOKEN</strong>: tengono aperto il tuo accesso e proteggono i moduli. Si cancellano quando esci o dopo qualche ora.', ['primo' => e(config('session.cookie'))]) !!}</li>
    <li>{!! __('<strong>remember_web_…</strong>: solo se scegli «Ricordami» all\'accesso, per non dover rientrare ogni volta.') !!}</li>
    <li>{!! __('<strong>Memoria del browser</strong> (localStorage): piccole preferenze, ad esempio se hai già chiuso l\'avviso «Installa l\'app». Resta sul tuo telefono o computer e non ci viene inviata.') !!}</li>
</ul>
@unless (\App\Support\Misure::attive())
<p>{{ __('Non usiamo statistiche, pixel pubblicitari né cookie di profilazione. I caratteri delle pagine sono ospitati sul nostro server, quindi aprendo una pagina il tuo browser non contatta Google.') }}</p>
@endunless
<p>{!! __('<strong>Servizi esterni solo se li apri tu:</strong> la mappa di Google nei siti si carica solo quando premi «Mostra la mappa»; le pagine di pagamento sono di Stripe; i tasti «Condividi» aprono WhatsApp, Facebook o gli altri social. Da quel momento valgono i cookie e le regole privacy di quei servizi.') !!}</p>
<p>{{ __('Puoi cancellare i cookie quando vuoi dalle impostazioni del browser. Senza i cookie tecnici, però, non riesci a restare collegato.') }}</p>

<h2>{{ __('8. Modifiche') }}</h2>
<p>{!! __('Aggiorniamo questa pagina quando il servizio cambia. Ultimo aggiornamento: 18 dicembre 2026. Vedi anche le <a href=":primo">Condizioni economiche</a>.', ['primo' => e(route('terms.economic'))]) !!}</p>
<p style="color:#6b6b7b;font-size:.9rem">{{ __('Informativa scritta in buona fede su come il sito funziona oggi. Non sostituisce una consulenza legale: per esigenze specifiche rivolgiti a un consulente privacy.') }}</p>
@endsection
