@extends('guides.layout')

@section('title', __('Come si usa inm35.it'))
@section('description', __('Guida passo passo: installare l\'app, creare promo, prodotti, servizi e preventivi, fare il sito con l\'IA, pubblicare annunci, collegare Facebook, ricaricare il credito.'))
@section('back_url', route('guides.features'))
@section('top', __('Guida all\'app'))

{{-- Tieni allineato con il codice: ogni passo qui deve corrispondere a un tasto vero dell'app.
     Promemoria completo per chi modifica il codice: docs/FUNZIONI-INM35.md --}}
@section('content')
<h1>{{ __('Come si usa inm35.it') }}</h1>
<p class="lead">{{ __('Tutto dal telefono. Tocca una voce per saltare lì.') }}</p>

<div class="cards">
    <a class="card" href="#installa"><span class="ico">📲</span><div>{!! __('<b>Installa l\'app</b>') !!}</div></a>
    <a class="card" href="#promo"><span class="ico">🎯</span><div>{!! __('<b>Crea una promo</b>') !!}</div></a>
    <a class="card" href="#prodotti-servizi"><span class="ico">🛍️</span><div>{!! __('<b>Prodotti e servizi</b>') !!}</div></a>
    <a class="card" href="#preventivi"><span class="ico">🧾</span><div>{!! __('<b>Preventivi</b>') !!}</div></a>
    <a class="card" href="#sito"><span class="ico">🌐</span><div>{!! __('<b>Il tuo sito con l\'IA</b>') !!}</div></a>
    <a class="card" href="#sito-tuo"><span class="ico">🔗</span><div>{!! __('<b>Hai già un sito? Lo colleghiamo</b>') !!}</div></a>
    <a class="card" href="#annunci"><span class="ico">📌</span><div>{!! __('<b>Annunci</b>') !!}</div></a>
    <a class="card" href="#facebook"><span class="ico">📘</span><div>{!! __('<b>Pubblica da Facebook</b>') !!}</div></a>
    <a class="card" href="#credito"><span class="ico">💶</span><div>{!! __('<b>Credito e ricariche</b>') !!}</div></a>
    <a class="card" href="#pagamenti"><span class="ico">🛡️</span><div>{!! __('<b>Ricevere i soldi</b>') !!}</div></a>
    <a class="card" href="#assistenza"><span class="ico">💬</span><div>{!! __('<b>Messaggi e aiuto</b>') !!}</div></a>
</div>

<h2 id="installa">{{ __('📲 Installa l\'app') }}</h2>
<ol>
    <li>{!! __('Apri <a href=":primo">inm35.it/app</a> dal telefono.', ['primo' => e(route('app.index'))]) !!}</li>
    <li>{!! __('<strong>Android:</strong> premi «Installa». <strong>iPhone:</strong> tocca Condividi, poi «Aggiungi a Home».') !!}</li>
    <li>{{ __('Entra con email e password, con il link che ti mandiamo per email o con Google.') }}</li>
</ol>

<h2 id="promo">{{ __('🎯 Crea una promo') }}</h2>
<ol>
    <li>{!! __('Nell\'app tocca <strong>«Crea promo»</strong>.') !!}</li>
    <li>{!! __('Scegli: <strong>📷 Carica una foto</strong> (l\'IA ti propone titolo e testo) oppure <strong>✨ Crea tu la grafica</strong> (la disegna l\'IA).') !!}</li>
    <li>{!! __('Controlla <strong>titolo</strong>, <strong>descrizione</strong> e la <strong>scadenza</strong>.') !!}</li>
    <li>{!! __('Nel riepilogo leggi quanto costa (gratis se è incluso col sito, altrimenti 1 € dal credito) e premi <strong>«Pubblica»</strong>.') !!}</li>
</ol>
<details class="box"><summary>{!! __('<b>Scopri di più</b>') !!}</summary>
    <p>{{ __('La promo ha la sua pagina da mandare su WhatsApp e compare nelle «Offerte» del tuo sito. Dalla pagina della promo puoi creare anche un video e le immagini per i social. Modificarla dopo non costa. Puoi salvarla come bozza e pubblicarla più tardi.') }}</p>
</details>

<h2 id="prodotti-servizi">{{ __('🛍️ Prodotti e servizi') }}</h2>
<ol>
    <li>{!! __('Tocca <strong>«Prodotti»</strong> o <strong>«Servizi»</strong>, poi aggiungi.') !!}</li>
    <li>{!! __('Foto (o grafica dell\'IA), nome, due righe e <strong>prezzo</strong>. Per i servizi anche <strong>quanto dura</strong>.') !!}</li>
    <li>{!! __('Se vuoi, mettilo <strong>«In promo»</strong> fino a una data: l\'etichetta sparisce da sola.') !!}</li>
    <li>{!! __('Lascia acceso <strong>«Mostralo sul tuo sito e su inm35.it»</strong> e pubblica: 1 €.') !!}</li>
</ol>
<p class="small">{{ __('Con il sito fatto su inm35.it hai 3 promo, 3 prodotti e 3 servizi inclusi.') }}</p>

<h2 id="magazzino">{{ __('🏷️ Magazzino digitale') }}</h2>
<ol>
    <li>{!! __('Tocca <strong>«Magazzino»</strong>, poi <strong>«Accendi a 1 €»</strong> (una volta sola, fino a 300 prodotti; ogni 500 in più 1 €).') !!}</li>
    <li>{!! __('Aggiungi i prodotti: a mano, col <strong>codice a barre</strong> o da un file Excel o CSV del tuo gestionale.') !!}</li>
    <li>{{ __('Segna i pezzi che entrano ed escono: le scorte si aggiornano da sole.') }}</li>
    <li>{!! __('Lascia acceso <strong>«Si trova nella ricerca»</strong>: chi cerca nel tuo paese su <a href="https://piramide35.com/app/cerca" target="_blank" rel="noopener">piramide35.com</a> ti trova e può prenotare.') !!}</li>
    <li>{{ __('Le prenotazioni arrivano nell\'app: confermi, proponi un\'altra cosa o scrivi al cliente.') }}</li>
</ol>
<p class="small">{!! __('<a href=":primo">Guida completa al Magazzino</a>', ['primo' => e(route('magazzino.guida'))]) !!}</p>

<h2 id="preventivi">{{ __('🧾 Preventivi') }}</h2>
<ol>
    <li>{!! __('Tocca <strong>«Preventivi»</strong>.') !!}</li>
    <li>{!! __('Scrivi <strong>cosa</strong> e <strong>quanto</strong>.') !!}</li>
    <li>{!! __('Mandi al cliente il <strong>link per pagare</strong>.') !!}</li>
</ol>
<p class="small">{!! __('Per incassare serve aver scelto come ricevere i soldi: vedi <a href="#pagamenti">Ricevere i soldi</a>.') !!}</p>

<h2 id="sito">{{ __('🌐 Il tuo sito con l\'IA') }}</h2>
<ol>
    <li>{!! __('Nell\'app apri <strong>«Sito web»</strong> (o vai su <a href=":primo">inm35.it/crea-sito</a>).', ['primo' => e(route('site.start'))]) !!}</li>
    <li>{!! __('Descrivi la tua attività in due righe: l\'IA scrive i testi. Oppure tocca <strong>«Preferisco scrivere io»</strong>.') !!}</li>
    <li>{!! __('Passa le schermate: frase in prima pagina, <strong>«Cosa offri?»</strong> (servizi e <strong>marchi trattati</strong>, uno per riga), chi siete, pulsante, telefono, foto e logo, indirizzo e orari, social.') !!}</li>
    <li>{!! __('Premi <strong>«Metti online»</strong>: 1 €, una volta sola.') !!}</li>
</ol>
<details class="box"><summary>{!! __('<b>Scopri di più</b>') !!}</summary>
    <ul>
        <li>{!! __('<strong>Cambiare il sito:</strong> «✨ Rifallo con l\'IA» e ripassi i passi; quello che hai scritto resta. Modificare non costa.') !!}</li>
        <li>{!! __('<strong>Disegno in alto:</strong> l\'IA crea un disegno a tema; «Fai un altro disegno» se non ti piace (gratis).') !!}</li>
        <li>{!! __('<strong>Online o offline:</strong> «Metti offline» lo nasconde a tutti tranne a te; «Rimetti online» quando vuoi.') !!}</li>
        <li>{!! __('<strong>Servizi in più, 1 € ciascuno, una volta sola</strong> (nel riepilogo del sito):') !!}
            <ul>
                <li>{!! __('🌍 <strong>Lingue</strong>: inglese, tedesco, francese, spagnolo… tradotte dall\'IA, si aggiornano gratis se cambi il sito;') !!}</li>
                <li>{!! __('🔎 <strong>SEO e parole chiave</strong>: l\'IA sceglie le ricerche che fa la gente e scrive titolo e descrizione per Google;') !!}</li>
                <li>{!! __('🤖 <strong>Fatti trovare dall\'IA</strong>: una scheda chiara per ChatGPT, Gemini e gli altri assistenti;') !!}</li>
                <li>{!! __('📡 <strong>Indicizza il sito</strong>: entra nella mappa di inm35.it letta da Google e viene segnalato subito a Bing.') !!}</li>
            </ul>
        </li>
        <li>{{ __('Nel sito compaiono da sole le tue promo, prodotti e servizi, e i post di Facebook con #novita, #evento, #blog, #lavori.') }}</li>
    </ul>
</details>

<h2 id="sito-tuo">{{ __('🔗 Hai già il tuo sito? Lo colleghiamo a inm35.it') }}</h2>
<ul>
    <li>{!! __('Il collegamento lo fa lo staff di inm35.it, una volta sola: <strong>scrivici</strong> da «Messaggi». Il tuo sito resta com\'è, con la sua grafica e il suo indirizzo.') !!}</li>
    <li>{!! __('Da quel momento nel tuo sito compaiono da sole le <strong>promo</strong> (anche in un riquadro che si apre in home), i <strong>servizi</strong> e i <strong>prodotti</strong>, e i post di Facebook con #novita, #evento, #blog, #lavori.') !!}</li>
    <li>{!! __('Pubblichi come sempre, dall\'app o da Facebook: il sito si aggiorna in pochi secondi. Se cancelli una promo o scade, sparisce anche dal sito.') !!}</li>
    <li>{!! __('I costi sono gli stessi dell\'app: promo, prodotti e servizi a pagamento, novità, eventi, articoli e lavori gratis.') !!}</li>
</ul>

<h2 id="annunci">{{ __('📌 Annunci') }}</h2>
<ul>
    <li>{!! __('<strong>Attività:</strong> nell\'app tocca <strong>«Annunci»</strong> e pubblica. Gratis.') !!}</li>
    <li>{!! __('<strong>Privati:</strong> vai su <a href=":primo">inm35.it/annunci/nuovo</a> (Vendo, Cerco, Lavoro), scrivi l\'annuncio e conferma dal link che ti arriva per email. Lo controlliamo noi, resta online 3 mesi (ti avvisiamo prima della scadenza per rinnovarlo). Gratis.', ['primo' => e(route('classifieds.private.create'))]) !!}</li>
</ul>

<h2 id="facebook">{{ __('📘 Pubblica da Facebook') }}</h2>
<ol>
    <li>{!! __('Nell\'app apri <strong>«Facebook»</strong> e premi <strong>«Collega Facebook»</strong>.') !!}</li>
    <li>{{ __('Scegli la pagina della tua attività.') }}</li>
    <li>{!! __('Scrivi i post come sempre, con un hashtag: <strong>#promo</strong>, <strong>#prodotto</strong>, <strong>#servizio</strong> (1 €) oppure <strong>#novita</strong>, <strong>#evento</strong>, <strong>#blog</strong>, <strong>#lavori</strong> (gratis).') !!}</li>
</ol>
<p>{!! __('<a class="btn-ghost" href=":primo">Guida completa agli hashtag</a>', ['primo' => e(route('guides.facebook'))]) !!}</p>

<h2 id="credito">{{ __('💶 Credito e ricariche') }}</h2>
<ul>
    <li>{!! __('🎁 La prima volta: <strong>15 € di credito in regalo</strong>, una volta per titolare. Ogni cosa a 1 € si scala da lì.') !!}</li>
    <li>{!! __('👀 Il tuo credito lo vedi <strong>in alto nella home</strong>, con quante promo, prodotti e servizi hai ancora gratis col sito. Toccalo per lo storico e la ricarica.') !!}</li>
    <li>{!! __('💳 <strong>Ricarica</strong> da 5 € in «Pagamenti»: con la carta (pagina sicura di Stripe), con bonifico o in contanti.') !!}</li>
    <li>{!! __('🎮 <strong>Buoni dei giochi</strong> di <a href="https://piramide35.com" target="_blank" rel="noopener">piramide35.com</a>: scrivi il codice in «Pagamenti» → «Hai un codice buono?». I primi :primo li usi subito, il resto dopo la prima ricarica da 5 €.', ['primo' => e(\App\Support\PayPerUse::euro(\App\Support\PayPerUse::gameFreeCents()))]) !!}</li>
    <li>{{ __('⏳ Credito finito? Puoi andare avanti fino a 5 € e saldi con la prossima ricarica (non se hai credito dei giochi da sbloccare).') }}</li>
    <li>{!! __('⭐ <strong>Pacchetti</strong>, facoltativi, per chi pubblica tanto (in «Pagamenti»), pagati con soldi ricaricati (non col regalo o i buoni dei giochi):') !!}
        <ul>
            @foreach (\App\Support\Packages::plans() as $plan)
                <li>{{ $plan['stars'] }} <strong>{{ $plan['label'] }}</strong> {{ __(':prezzo al mese: :n pubblicazioni al mese incluse', ['prezzo' => \App\Support\PayPerUse::euro($plan['cents']), 'n' => $plan['items']]) }}{{ $plan['addons'] ? __(', SEO, IA e Google/Bing') : '' }}{{ $plan['langs'] >= 99 ? __(', tutte le lingue') : ($plan['langs'] > 0 ? __(', :n lingue', ['n' => $plan['langs']]) : '') }}{{ ! empty($plan['vetrina']) ? __(', vetrina del magazzino') : '' }}{{ $plan['done_for_you'] ? __(', lo facciamo noi') : '' }}.</li>
            @endforeach
        </ul>
        {{ __('Per 3, 6 o 12 mesi costano meno (−10%, −15%, −20%). Oltre il tetto: :primo l\'una. Si rinnovano da soli; «Non rinnovare» quando vuoi. Dopo, per un mese paghi :secondo a pubblicazione, poi 1 €.', ['primo' => \App\Support\PayPerUse::euro(\App\Support\Packages::overCents()), 'secondo' => \App\Support\PayPerUse::euro(\App\Support\Packages::exitCents())]) }}</li>
    <li>{!! __('🛠️ <strong>Sito fatto da noi</strong> (in «Pagamenti»): :prezzo + IVA, poi :prezzo + IVA all\'anno, anche a rate con Klarna o Scalapay. Ti regaliamo :regalo di credito e per :mesi mesi tutti i servizi sono gratis. Dopo il sito resta online; il resto si paga col credito.', ['prezzo' => e(\App\Support\PayPerUse::euro(\App\Support\SitoFattoDaNoi::nettoCents())), 'regalo' => e(\App\Support\PayPerUse::euro(\App\Support\SitoFattoDaNoi::regaloCents())), 'mesi' => \App\Support\SitoFattoDaNoi::mesiGratis()]) !!}</li>
    <li>{!! __('🤝 <strong>Invita un amico</strong> (in «Pagamenti»): manda il tuo link su WhatsApp. Quando l\'amico si fa il sito e fa la prima ricarica, ricevi :n di credito.', ['n' => e(\App\Support\PayPerUse::euro(\App\Support\Invito::premioCents()))]) !!}</li>
    <li>{{ __('Nessun canone mensile obbligatorio: se un mese non pubblichi niente, non paghi niente.') }}</li>
    <li>{{ __('🧾 A ogni acquisto e ricarica ti arriva la ricevuta per email.') }}</li>
</ul>
<p class="small">{!! __('<a href=":primo">Tutti i prezzi</a>', ['primo' => e(route('pricing.show'))]) !!}</p>

<h2 id="pagamenti">{{ __('🛡️ Ricevere i soldi dai tuoi clienti') }}</h2>
<p>{!! __('Con i <strong>pagamenti protetti</strong> chi compra paga tramite inm35.it e tu ricevi i soldi dopo la consegna. Oppure incassi tu direttamente (Stripe, PayPal, bonifico).') !!}</p>
<p>{!! __('<a class="btn-ghost" href=":primo">Guide: come ricevere i soldi</a>', ['primo' => e(route('guides.index'))]) !!}</p>

<h2 id="assistenza">{{ __('💬 Messaggi e aiuto') }}</h2>
<ul>
    <li>{!! __('Chi ti scrive da una promo, un annuncio, un prodotto o un servizio: lo trovi nell\'app in <strong>«Messaggi»</strong> e ti arriva anche per email. Premi <strong>«💬 Rispondi in chat»</strong>.') !!}</li>
    <li>{!! __('Telefono ed email restano liberi, ma la chat è <strong>consigliata</strong>: se qualcosa va storto, premi <strong>«🚩 Segnala un problema»</strong> e noi leggiamo la chat per capire chi ha ragione.') !!}</li>
    <li>{!! __('Se un messaggio chiede di pagare fuori, ricariche, codici SMS o ha link strani, compare un <strong>avviso giallo</strong>. Le altre chat non le leggiamo.') !!}</li>
    <li>{!! __('Hai un dubbio? Ti rispondiamo noi, con l\'aiuto della nostra intelligenza artificiale: chat qui in basso a destra o <a href="mailto::primo">:secondo</a>.', ['primo' => e(config('company.email')), 'secondo' => e(config('company.email'))]) !!}</li>
</ul>

<h2 id="account">{{ __('⚙️ Spegni il sito o elimina l\'account') }}</h2>
<ul>
    <li>{!! __('Vai in <strong>Profilo → «⚙️ Account»</strong>.') !!}</li>
    <li>{!! __('<strong>«Spegni il sito»</strong>: nessuno lo vede, resta salvato e lo riaccendi quando vuoi.') !!}</li>
    <li>{!! __('<strong>«Elimina account»</strong>: tutto va offline subito e dopo 30 giorni cancelliamo tutto. Prima puoi annullare.') !!}</li>
</ul>
@endsection
