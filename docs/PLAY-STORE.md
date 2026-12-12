# inm35.it su Google Play — cosa c'è e cosa manca (08/12/2026)

Solo verifica: niente pubblicato, niente account creati, niente deploy.

## ⚠️ Piano rivisto il 12/12/2026: UNA sola app (decisione di Max)

Max non vuole due app. Su Google Play ci sarà **una sola app** per piramide35.com e inm35.it:

- **Parte da `https://piramide35.com/app`**, che avrà 3 porte: «Il mio paese», «Servizi M 3.5» e «Il mio hub» (che porta a `inm35.it/app`).
- **inm35.it è la seconda origine fidata** della stessa TWA: in Bubblewrap va in `additionalTrustedOrigins`. Così anche le pagine di inm35.it si aprono a tutto schermo, senza barra dell'indirizzo.
- **`/.well-known/assetlinks.json` va su TUTTI E DUE i domini** (piramide35.com e inm35.it), con lo stesso nome pacchetto e la stessa impronta SHA-256 della chiave di Play App Signing.
- **Le regole sui pagamenti valgono per tutta l'app**, quindi anche per piramide35.com: lì vanno nascosti, dentro l'app, i pagamenti di cose digitali.
- **Nome dell'app e nome pacchetto li decide Max.** Il pacchetto non si cambia più dopo la creazione in Play Console, quindi niente esempi come `it.inm35.app` finché Max non sceglie.
- **Niente in Play Console senza Max.**

**Cosa cambia nel codice di inm35.it.** Il riconoscimento dell'app (commit 4d50e59) si accende con `?app=android`. Ora l'app parte da piramide35.com, quindi:

- `startUrl` di Bubblewrap = `https://piramide35.com/app?app=android`;
- piramide35.com (repo piramide-app), quando è dentro l'app, deve aggiungere `?app=android` ai link verso inm35.it, a cominciare da «Il mio hub» → `https://inm35.it/app?app=android`. Senza questo, inm35.it non sa di essere nell'app e mostra le ricariche;
- piramide-app deve avere un riconoscimento simile (cookie di sessione e nascondere i pagamenti digitali, se ne ha).

Le righe qui sotto che parlano di «TWA che apre inm35.it» vanno lette con questo piano.

## Com'è oggi l'app

inm35.it è già una **PWA** (app installabile dal browser):

- `public/manifest.webmanifest` (copia in `manifest.json`): nome «Hub Core · inm35.it», `start_url` `/app?app=1`, `scope` `/`, `standalone`, verticale, colore `#6366f1`.
- Icone in `public/pwa/`: 192 e 512, normali e *maskable* (logo M 3.5 Piramide).
- `public/sw.js`: pagina «Sei offline» (`public/offline.html`), niente cache dei dati.
- Partial `resources/views/layouts/partials/pwa.blade.php` (niente manifest sulle pagine col marchio dei clienti) e tasto «Installa l'app» (`install-app.blade.php` + `public/js/hub-pwa.js`).
- **Non c'è** nessun progetto Android (TWA/Bubblewrap o Capacitor) e **non c'è** `public/.well-known/assetlinks.json`.

**Strada consigliata:** una **TWA** fatta con **Bubblewrap** (o PWABuilder, che usa Bubblewrap). L'app Android apre inm35.it a tutto schermo, senza barra del browser: il codice resta uno solo e ogni deploy su Plesk aggiorna anche l'app. Capacitor serve solo se un giorno vogliamo funzioni del telefono che il web non ha.

## Requisiti uno per uno

| # | Requisito | C'è già? | Cosa manca | Chi |
|---|-----------|----------|------------|-----|
| 1 | **Pacchetto Android + firma** | No | Progetto TWA con Bubblewrap (nome pacchetto: **lo decide Max**, vedi il piano del 12/12), file `.aab` firmato. Usare **Play App Signing**: Google tiene la chiave di firma, noi solo la chiave di caricamento (keystore + password **fuori dal repo**, in un posto sicuro). | Codice (io) + Max sceglie dove tenere il keystore |
| 2 | **Digital Asset Links** (`/.well-known/assetlinks.json`) | No | **Su tutti e due i domini** (piramide35.com e inm35.it). File con nome pacchetto e impronta SHA-256 **della chiave di Play App Signing** (si copia da Play Console → Integrità app). Senza, la TWA mostra la barra dell'indirizzo. Controllare che Plesk/nginx serva `/.well-known/` (c'è già per Let's Encrypt). | Codice, dopo che Max ha creato l'app in Play Console |
| 3 | **Target API recente** | — | Oggi le app nuove devono puntare ad **Android 16 (API 36)**. Bubblewrap aggiornato lo fa da solo: va solo usata l'ultima versione. | Codice |
| 4 | **Icona 512×512 + grafica in evidenza 1024×500** | Icona sì (`public/pwa/icon-512.png`) | Grafica 1024×500 (logo + frase corta, niente testo piccolo). Icona Play: 512×512 PNG 32 bit, max 1 MB — controllare che quella attuale vada bene. | Max sceglie la grafica (io posso prepararla) |
| 5 | **Screenshot** | No | Almeno 2 (meglio 4–8) dal telefono: home app, crea sito, promo, annunci, chat. Formato 9:16. | Max dal telefono, o io da browser con dati finti |
| 6 | **Informativa privacy pubblica** | Sì: `https://inm35.it/privacy` (con `#chat` e `#eliminazione`) | Aggiungere una riga «App Android»: stessi dati del sito, nessun dato in più dal telefono (la TWA non legge contatti, posizione ecc.). | Codice (testo) + Max approva |
| 7 | **Elimina account nell'app** | Sì: Profilo → «⚙️ Account» (`admin.account.show`), online dall'08/12/2026, 30 giorni per annullare | Niente. | — |
| 8 | **Elimina account via link web** (chiesto da Google nella scheda Data safety) | Quasi: `/privacy#eliminazione` spiega, ma la pagina vera chiede di entrare | Pagina pubblica semplice, es. `/elimina-account`: passi («entra → Profilo → Account → Elimina») + modulo/email per chi non riesce a entrare, e cosa resta (fatture 10 anni). Controllare anche i **privati senza attività** (es. annunci): devono poter chiedere l'eliminazione. | Codice |
| 9 | **Modulo Data safety** | No | Da compilare in Play Console. Dati raccolti: nome, email, telefono, indirizzo attività, foto, messaggi chat, cronologia acquisti; pagamenti via Stripe (carte **non** passano da noi); login Google; IA Gemini per i testi; crittografia in transito sì; eliminazione sì. Io preparo le risposte, Max le incolla. | Io preparo la bozza, Max compila |
| 10 | **Classificazione dei contenuti** (questionario IARC) | No | Questionario in Play Console: app business/annunci, contenuti degli utenti **sì**, chat tra utenti **sì**, acquisti **sì**. | Max (5 minuti, io posso dire le risposte) |
| 11 | **Account sviluppatore (25 $ una volta)** | **Sì, ma limitato** (visto l'08/12/2026): account «Organizzazione» a nome di Antonio Massimo Castronuovo, ID 8035509811592479668, rimosso da Google Play il 24/10/2024 perché le verifiche non erano state completate. Si sblocca con «Completa la verifica dell'account» (Stato dell'account → Dettagli). | **Consiglio: account «Organizzazione» a nome M 3.5 S.R.L.** Serve il numero **D-U-N-S** (gratis, qualche giorno) e la verifica dell'identità. Vantaggio: niente test obbligatorio dei 12 tester. | Max a mano |
| 12 | **Test chiuso 12 tester × 14 giorni** | — | Obbligatorio **solo** per account **personali** nuovi. Con l'account Organizzazione non serve (un test interno con 3–5 persone è comunque utile). | Max (se sceglie account personale: trovare 12 persone con Android) |
| 13 | **Pagamenti** | ✅ Max ha scelto la strada 1 (09/12): nell'app Android niente pagamenti digitali | Fatto nel codice: vedi sotto «Come funziona nell'app». | Fatto |
| 14 | **Contenuti degli utenti (UGC)** | In parte: chat con «🚩 Segnala un problema», avvisi truffa, `/admin/segnalazioni`, controllo IA sui contenuti degli ospiti, annunci privati approvati da Max | **Fatto e ONLINE dal 09/12/2026 (b304633):** «🚩 Segnala» su annunci, promo e siti (`/segnala`, arriva a Max e in `/admin/segnalazioni`) e «🚫 Blocca questa chat». Manca ancora: una pagina pubblica di **regole d'uso** (cosa non si può pubblicare) con link dall'app. | Codice |

## Pagamenti: cosa dice Google Play

- **Va bene Stripe** (senza Google) per: **beni fisici** e **servizi fuori dall'app** (prodotti, servizi, preventivi, pagamenti protetti tra chi compra e chi vende, Stripe Connect). Restano come sono.
- **Problema:** il **credito a consumo** e i **pacchetti Base/Premium/Business** pagano cose **digitali usate nell'app** (pubblicare promo, sito con l'IA, lingue, servizi del sito). Per Google sono «contenuti digitali»: dentro un'app scaricata da Play andrebbero pagati con **Google Play Billing** (commissione 15% fino a 1 M$ l'anno).
- In **Europa (EEA)** Google permette, con il programma DMA, **fatturazione alternativa** o **link a un'offerta esterna** (pagina web), con commissioni ridotte ma da registrare e segnalare a Google. Le regole e le percentuali sono cambiate nel 2026: vanno lette in Play Console prima di scegliere.

Tre strade, dalla più semplice:

1. **Nell'app Android niente ricariche e niente pacchetti** (si vedono saldo e movimenti, ma non i tasti «Ricarica» / «Compra pacchetto» né link per farlo). Si ricarica dal sito nel browser. In codice: riconoscere la TWA (es. `?app=android` nello `start_url` o l'header `Referer: android-app://…`) e nascondere quei tasti. **Consigliata per partire.**
   **Come funziona nell'app (fatto 09/12):** la TWA parte da `https://piramide35.com/app?app=android` (lo `startUrl` di Bubblewrap) e i link di piramide35.com verso inm35.it portano `?app=android` (vedi il piano del 12/12). `RicordaAppAndroid` salva il cookie di sessione `inm35_app=android` e un piccolo script lo toglie se la stessa persona apre il sito nel Chrome normale (il cookie è condiviso con Chrome). Nell'app:
   - nella pagina Pagamenti (`/carta`) spariscono ricarica, pacchetti, «Salva la carta», bonifico e rinnovo del pacchetto; nella pagina Abbonamento non ci sono più i tasti per attivarlo;
   - ogni rimando a una pagina `*.stripe.com` viene fermato con «Non disponibile nell'app». Fanno eccezione le vendite di cose vere (`classifieds.buy`, l'elenco in `AndroidApp::ALLOWED_PAYMENT_ROUTES`);
   - restano saldo, movimenti e **buoni dei giochi** (credito vinto, non comprato: si può usare). Nessun testo dice di andare a ricaricare sul sito, perché Google non lo permette fuori dai programmi EEA;
   - test: `tests/Feature/AndroidAppPaymentsTest.php`.
2. Programma EEA «offerte esterne»: tasto che apre la pagina di ricarica sul web, con l'avviso di Google e la commissione ridotta.
3. Google Play Billing per le ricariche (Digital Goods API nella TWA): più lavoro e 15% a Google.

## Prova dell'app (09/12/2026)

Copia locale con lo stesso codice di inm35.it (commit `0309430`, controllato: `/privacy` online ha già `#chat` e `#eliminazione`). Database vuoto, email solo nel registro, nessun pagamento. Schermo da telefono 375×812.

- **Pagine pubbliche (34):** tutte rispondono, niente fuori dallo schermo, nessuna immagine rotta. `/entra/link` dà 403 senza firma (giusto).
- **Registrazione a passi** (Azienda → Promo → nome → email → telefono → riepilogo) → email di conferma → «Imposta la password» → entrata: funziona.
- **Pagine del cliente (28):** tutte a posto, tranne:
  - **Pagamenti (`/carta`)**: le schede dei pacchetti uscivano dallo schermo di 11 px. **Corretto** (`pk-grid` a una colonna `minmax(0,1fr)`); tradotte anche le parole «mese/mesi» nella scelta dei mesi.
  - `/admin`, `/admin/leads` ecc. danno 403 al cliente: sono pagine solo per Max, va bene.
- **Elimina account:** Profilo → «⚙️ Account» → spunta → «Elimina account» → «Tutto è offline, il 07/01/2027 cancelliamo» → «Annulla l'eliminazione» → tutto torna come prima. Funziona.
- **Da sistemare prima di Play:**
  - ~~la frase in fondo alla registrazione non ha il link a `/privacy`~~ → **fatto** (link «Leggi la privacy»);
  - ~~niente «Segnala» su annunci, promo e siti, niente «Blocca» nella chat~~ → **fatto e ONLINE** dal 09/12 (b304633, vedi punto 14).
- Non provati qui: pagamenti con carta (Stripe), testi con l'IA (niente chiavi nella copia di prova), chat tra due persone (coperta dai test automatici).

## Prossimi passi (in ordine)

1. **Max:** completare la verifica dell'account Play Console che c'è già (Organizzazione, limitato dal 24/10/2024): documenti e, se lo chiede, numero D-U-N-S.
2. ~~Max: scegliere la strada per i pagamenti~~ → scelta la 1, fatta nel codice il 09/12.
3. **Codice:** UNA TWA con Bubblewrap (`startUrl` = `https://piramide35.com/app?app=android`, `additionalTrustedOrigins` = inm35.it), `assetlinks.json` su tutti e due i domini, `?app=android` nei link di piramide35.com verso inm35.it, pagina pubblica `/elimina-account`, pagina «Regole d'uso», riga «App Android» nella privacy. («Segnala» e «Blocca»: fatti.)
4. **Max + io:** screenshot, grafica 1024×500, Data safety e questionario dei contenuti.
5. **Max:** test interno con 3–5 persone, poi invio in produzione.

## Fonti (controllate l'08/12/2026)

- Target API: <https://support.google.com/googleplay/android-developer/answer/11926878>
- Test 12 tester / 14 giorni (solo account personali creati dopo il 13/11/2023): <https://support.google.com/googleplay/android-developer/answer/14151465>
- Pagamenti EEA (fatturazione alternativa, offerte esterne): <https://support.google.com/googleplay/android-developer/answer/12348241>, <https://support.google.com/googleplay/android-developer/answer/14372887>
