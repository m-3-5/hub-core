# Funzioni di inm35.it: promemoria per chi lavora sul codice (persone e IA)

Aggiornato l'11/12/2026. Leggilo **prima** di cambiare una funzione per i clienti. Per il contesto generale (tenant, deploy, decisioni) leggi `docs/CONTESTO-PROGETTO.md`. Per lo stato del progetto leggi `docs/STATO-PROGETTO.md`.

## Regola d'oro: le guide pubbliche seguono il codice

Quando cambi, aggiungi o accendi una funzione per i clienti, aggiorna **nello stesso commit**:

| Pagina | File | Cosa contiene |
|---|---|---|
| `/cosa-puoi-fare` | `resources/views/guides/features.blade.php` | Le funzioni **attive**, una riga ciascuna, più «In arrivo» |
| `/guida/app` | `resources/views/guides/app.blade.php` | Passo passo, con i **nomi veri dei tasti** dell'app |
| `/guida/facebook` | `resources/views/guides/facebook.blade.php` | Collegamento della pagina Facebook e hashtag |
| `/condizioni-economiche` | `resources/views/guides/economic-terms.blade.php` | **Testo che fa fede**: prezzi, credito, fido, pacchetti |
| `/prezzi` | `resources/views/pricing.blade.php` | Prezzi e come si paga |
| Max in chat | prompt in `app/Http/Controllers/MaxChatController.php` | Le stesse regole, scritte per l'IA. Dentro ci sono i prezzi scritti a mano, come i prezzi e i tetti dei pacchetti: aggiornali se cambi la config |
| Questo file | `docs/FUNZIONI-INM35.md` | Promemoria per chi lavora sul codice |

Le pagine pubbliche sono anche in `SitemapController` e in `LlmsController` (llms.txt). Stile delle pagine:
- poco testo e icone;
- «Scopri di più» a scomparsa;
- grafica da app sul telefono.

Sono richieste di Max, salvate in memoria.

## Funzioni attive (config `hub.modules`, `active => true`)

| Funzione | Nell'app | Codice principale | Note |
|---|---|---|---|
| Promo | «Crea promo» | `PromoController`, `Admin/WizardController` (route `admin.wizard.show`, kind `promo`) | Foto (l'IA propone i testi) o grafica disegnata dall'IA. Pagina pubblica `/p/{tenant}/{slug}`. Video e pacchetto immagini |
| Prodotti | «Prodotti» | `packages/hub-payments`, wizard kind `product` | Prezzo obbligatorio, etichetta «In promo» fino a una data, «Mostralo sul tuo sito» |
| Servizi | «Servizi» | `packages/hub-payments`, wizard kind `service` | Come i prodotti, più la durata |
| Magazzino digitale | «Magazzino» (`/magazzino/{tenant}`), guida `/magazzino-guida` | `MagazzinoController`, `PrenotazioneController`, `AiutoMagazzino` | Scorte, codice a barre, import da file. «Si trova nella ricerca» (campo `trovabile`): lo trova la ricerca nel paese su piramide35.com, che prenota. Nella home, nel menu («Magazzino») e nel piede. **Prezzi (Max 12/12/2026, `App\Support\Magazzino`, voci `mag_attiva`, `mag_piu`, `mag_vetrina` a `magazzino_cents` = 1 €):** si accende con 1 € una volta (tasto «Accendi a 1 €», oppure da solo al primo prodotto o file caricato, anche dalla scheda): fino a 300 prodotti; «＋ 500 prodotti» 1 € una volta (il tasto compare oltre l'80%); vetrina pubblica `/vetrina/{tenant}` 1 € una volta (o la accende Max). Modifiche, carico/scarico, Excel/CSV e prenotazioni gratis. Pacchetti Premium e Business (chiavi `magazzino` e `vetrina` dei piani) e vecchio livello Premium: 5.000 prodotti e vetrina inclusi. Chi aveva prodotti prima del 13/12/2026 (`VECCHI_FINO_AL`) resta acceso gratis con 500. Credito spento o staff: acceso con 500, come prima. La vetrina del magazzino non è la vetrina del sito (Prodotti e Servizi). **Scheda trovata (13/12/2026, `RicercaLocale`):** l'API manda anche `prezzo` (prodotto del magazzino o servizio) e `link` (sito suo → sito IA online → vetrina con prodotti); su piramide35 il nome è cliccabile. Anche `inm35.it/cerca` ha il campo «Paese» e mostra «Nei negozi di …» |
| Ricerca fuori dall'app e profili nascosti (13/12/2026, Max) | API `cerca` e `avvisami` per piramide35 | `RicercaWeb`, `AttivitaTrovata` (tabella `attivita_trovate`), `RicercaLocaleController::avvisami` | Se nell'app non c'è niente: prima i profili nascosti già trovati nel paese (gratis); 2° gradino la mappa libera OpenStreetMap, prima il paese poi i dintorni 15 km (`zona` paese/dintorni/web; i dintorni si caricano dopo la prima risposta; una chiamata ogni 15 giorni, gratis); a Gemini si chiede di escludere negozi solo online, marketplace e catene. Comando `php artisan ricerca:popola Senise Noepoli --dintorni` riempie i profili nascosti dalla mappa (gratis). **13/12 sera:** magazzino generico `config/catalogo_generico.php` (`CatalogoGenerico`: tipo, macro, reparti → parole; «tachipirina» trova la farmacia, risposta con `reparto` e `mappa` «Portami lì»); profili con `email` (mai pubblica, per l'invito futuro), `tipo`, `categoria_chiave`, `lat`/`lon`; scheda di Max `/admin/attivita-trovate` (per paese e tipo, «offline · non pubblica», ✅ Esiste / ❌ Non esiste, Excel), 3° gradino Gemini con la ricerca Google (`google_search`), risposta salvata 15 giorni e tetto al giorno `HUB_RICERCA_GEMINI_AL_GIORNO` (30). Le attività trovate diventano **profili nascosti** (mai pubblici, si arricchiscono a ogni ricerca; stato nascosta/esiste/non_esiste/attivata) e escono a piramide35 in `trovate` «da verificare», con `google` (riquadro «Ricerche Google» da mostrare). Interruttori `HUB_RICERCA_WEB`, `HUB_RICERCA_GEMINI`. `avvisami` attacca l'email a una richiesta delle ultime 24 ore. Anche `promo` + `scade` nei risultati. Prossimi: feedback del cliente, messaggio all'azienda, profilo attivato **«Aperto ora» (15/12/2026, `App\Support\Orari`):** «aperto», «adesso», «di turno», «orari», «h24» non sono cose da cercare ma un ordine: prima chi è aperto adesso (ora italiana), poi chi non ha orari, in fondo chi è chiuso; nessuno si toglie. Ogni risultato (`attivita` e `trovate`) ha `aperto` (true/false/null) e `orario` («Aperto ora · chiude alle 20:00», «Chiuso ora · apre alle 16:30», «Orari non indicati»); la risposta ha `aperto_ora`. Orari dalla mappa (`opening_hours`, circa 1 attività su 10) e dall'orario del sito per le iscritte. Con `lat`/`lon` anche nei paesi il più vicino prima e `distanza`. Parole nuove dai dati Google di Senise: pellet/legna (tipi `firewood`, `fireplace`, `agrarian`, `gas`), patronato/CAF (`union`), ospedale (`hospital`) |
| Preventivi | «Preventivi» | `hub-payments` QuoteController | Importo libero con link di pagamento |
| Sito con l'IA | «Sito web», `/crea-sito` | `packages/hub-sitebuilder` (SiteBuilderController, SiteContent, show.blade.php) | Vedi la sezione sotto |
| Annunci | «Annunci» (attività); `/annunci/nuovo` (privati) | `ClassifiedAdController`, `PrivateAdController`, `ClassifiedReviewController` | Gratis. I privati confermano con un link via email; li controlla Max; durano 3 mesi, avviso 7 giorni prima con «Rinnova» |
| Facebook | «Facebook» | `FacebookController`, `Services/FacebookPages.php`, `Services/FacebookSections.php` | Vedi la sezione sotto |
| Pagamenti protetti | «Pagamenti protetti» | `hub-payments`, Stripe Connect | Paga Hub Core (carta o Klarna, se attivo sul conto Stripe di M 3.5); il venditore riceve dopo la conferma o dopo 7 giorni, meno Stripe e la **trattenuta Hub Core 3% + 0,30 €** (Max 08/12/2026, `hub-payments.protected.commission_*`). Vale per chi ha accettato le condizioni `SellerTerms::VERSION` 2026-12-08; chi aveva accettato la versione 2026-10-15 (`STILL_VALID`) vende come prima a 0 finché non accetta la nuova. Una commissione messa a mano in `/admin/commissioni` vale al posto di questa. La vendita diretta sul conto Stripe del cliente non ha trattenuta |
| Messaggi clienti | «Messaggi» | `customerTickets` (da promo e annunci) | Arrivano anche per email |
| «Scrivi a Max» | ticket verso Max | `Admin/TicketController` | Solo dal cliente a Max: la risposta resta salvata ma **non** parte un'email |

**Privati e sito (Max 01/12/2026):** il sito con l'IA è aperto anche ai privati (1 € dal credito, testi in prima persona); prodotti, servizi e preventivi restano di aziende ed enti.

**Natale:** slitta di Babbo Natale (una volta per visita), neve leggera e cappello dal 1° dicembre al 6 gennaio, solo sulle nostre pagine (`App\SupportNatale`, `layouts/partials/natale`); si spegne con `HUB_NATALE=false`. Mai su siti, promo e prodotti dei clienti.

**Anteprima e «Chiedi modifiche a Max» (Max 01/12/2026):** la prima volta il sito si salva come anteprima (`draft`, la vede solo il titolare) e si paga solo con «Metti online». Con «Chiedi modifiche a Max» passa a `with_max`: arriva un ticket, non si pubblica finché Max non preme «Ho finito» (il cliente riceve l'email) o il cliente ci ripensa. Codice: `SiteReviewController`. Se il superadmin mette offline un sito è un blocco (`blocked_at`): il titolare non può riaprirlo. Tre contenuti rifiutati in 24 ore: stop e ticket a Max (`SiteGuard`).

**Figure pronte:** `resources/site-art/{settore}/` (svg, webp, png, jpg): basta aggiungere un file nella cartella. Le sceglie `SiteArtLibrary` dalle parole del sito, senza IA, e colora gli SVG (segnaposto #c00001…#c00005).

**Mai un modulo (`<form>`) dentro un altro nella pagina del sito:** i browser perdono i campi. Si usa `form="id"` con i moduli in fondo alla pagina (c'è un test).

Funzioni in arrivo (`active => false`): Vendi (negozio completo), Agenda, Affitti, Gift card, Card clienti. **Non** presentarle come attive nelle guide.

## Soldi: si paga solo col credito (`app/Support/PayPerUse.php`)

**Decisione di Max del 28/11/2026:** i pagamenti arrivano solo dalle ricariche del credito.

**Prezzi** (config `services.hub_billing.pay_per_use`):
- annunci gratis;
- promo, prodotti e servizi: 1 € l'uno; nello stesso mese dal 6° 0,80 €, dal 21° 0,50 €;
- sito, ogni lingua del sito, ogni opzione del sito: 1 €;
- chi ha il sito ha 3 promo, 3 prodotti e 3 servizi inclusi (`included_with_site`);
- si paga una volta per ogni oggetto: modificare non costa.

**Il credito si vede sempre (report di test 12/12/2026):**
- in alto nella **home dell'app** il riquadro «Il tuo credito: X €» (`AppController::credit`), con quante promo, prodotti e servizi restano gratis col sito, oppure «Ricarica per continuare a pubblicare» sotto 1 €; porta a «Pagamenti»;
- nel **riepilogo della creazione guidata** (promo, prodotti, servizi) il costo prima di pubblicare (`App\Support\PublishCost`): «Gratis: incluso col sito (ne hai ancora N)», «Costa 1 €, dal tuo credito · dopo: X €» oppure «Credito finito» con il tasto per ricaricare;
- niente riquadri per abbonati, staff, ospiti o con il credito spento.

**Ordine in `charge()`:**
1. credito **spendibile** (`spendableCents`);
2. carta salvata: solo se `card_enabled`, che è **spenta** di base (`HUB_PPU_CARD=false`);
3. fido fino a `overdraft_cents` (5 €), che si salda con la ricarica;
4. altrimenti `false`: l'oggetto resta da pubblicare (vedi `PendingPublication`).

**Credito:**
- benvenuto di 15 € una volta per titolare: stesso account o telefono, staff escluso (`ownerAlreadyGifted`, `welcome_denied_at`); agli ospiti solo dopo la registrazione;
- fido (`overdraftFor`): zero con credito dei giochi bloccato, o se il regalo è stato negato e non c'è una ricarica vera;
- ricariche da 5 € in su: carta su Stripe Checkout (`CreditTopUp`), oppure bonifico o contanti segnati da Max in «Pagamenti» (`manualTopUp`);
- per ogni acquisto e ricarica parte una ricevuta non fiscale al cliente e a Max (`CreditNotices`).

**Credito dei giochi di piramide35.com:**
- **Codici:** buoni `M35G-…` firmati con HMAC (`app/Support/GameVoucher.php`, pagina `/buono`, `GIOCO_BUONI_SEGRETO`). Si riscattano al massimo 3 buoni al mese, ognuno fino a 5 €.
- **Spendibili subito:** fino a `game_free_cents` (3 €, `HUB_PPU_GAME_FREE_CENTS`).
- **Il resto è bloccato** (`gameLockedCents`) finché l'attività non fa una ricarica vera di almeno `topup_min_cents`. Contano carta, bonifico e contanti; non contano i «regali» segnati da Max.
- Dopo quella ricarica si sblocca tutto, per sempre.
- Il bloccato si calcola dai movimenti (`reason = voucher`), non da un campo salvato.

**Carta «paghi dopo 30 giorni»:**
- Il codice c'è ancora: `CardSetup`, `hub:bill-usage`, e i test la accendono in `phpunit.xml`.
- Le voci già `pending` vengono comunque addebitate.
- Per riaccenderla basta `HUB_PPU_CARD=true`, poi si riaggiornano le guide.

**Pacchetti facoltativi Base / Premium / Business** (Max, 28/11/2026). Codice in `App\Support\Packages`, configurazione in `services.hub_billing.pay_per_use.premium`.

| | Base | Premium | Business |
|---|---|---|---|
| Prezzo al mese | 9 € | 19 € | 39 € |
| Promo + prodotti + servizi al mese | 15 | 50 | 150 |
| Sito | incluso | incluso | incluso |
| SEO, «Fatti trovare dall'IA», «Indicizza» | — | inclusi | inclusi |
| Lingue del sito | — | 2 | tutte |
| «Lo facciamo noi» e assistenza prioritaria | — | — | sì |
| Magazzino: prodotti caricabili | 300 (+500 a 1 €) | 5.000 | 5.000 |
| Vetrina pubblica del magazzino (`/vetrina/{tenant}`) | 1 € una volta | inclusa | inclusa |

- **Pagamento:** solo con soldi ricaricati (`PayPerUse::rechargedCents`, `Packages::buy`), mai col regalo o coi buoni dei giochi, per 1, 3, 6 o 12 mesi, con sconto del 0, 10, 15 o 20% (prezzo arrotondato ai 10 centesimi).
- **Tetto mensile:** il «mese» dura 30 giorni dall'acquisto (`periodStart`). Oltre il tetto si paga `over_cents` (0,50 €).
- **Movimenti:** quelli dentro il pacchetto hanno `reason = premium` e contano per il tetto. Le lingue si contano dall'inizio del pacchetto (`started_at`).
- **Allungare:** stesso pacchetto, i mesi si aggiungono in coda.
- **Cambiare pacchetto:** la parte non usata del vecchio torna nel credito come movimento `premium_refund`.
- **Rinnovo:** `hub:renew-premium` ogni giorno alle 08:30, stesso pacchetto e stessi mesi, finché `renew` è vero e c'è credito. Il cliente lo ferma o lo riprende in «Pagamenti».
- **Uscita:** per `exit_days` (30) giorni si paga `exit_cents` (0,80 €), poi il prezzo normale.
- **Stato salvato** in `settings.ppu_premium`: `plan`, `months`, `paid_cents`, `bought_at`, `until`, `renew`, `started_at`, `ended_at`.
- **Non è un abbonamento obbligatorio.** Max: «non si pagherà mai un euro al mese». Nelle guide va scritto sempre così: se un mese non pubblichi niente, non paghi niente.
- **Menu:** dal 28/11 la voce «Abbonamento» non c'è più; si usa solo «Pagamenti» (`admin.credit.show`). Il vecchio abbonamento Stripe (`admin.billing.show`) resta solo per chi lo aveva già.
- **Non in vendita (Max, 30/11/2026):** volantini con l'IA a pagamento e «In evidenza» non esistono ancora: non metterli in pacchetti o Prezzi finché non funzionano. Tolti anche dal modulo avanzato delle promo.

**Servizi in più del sito** (`SiteAddons`, `SiteTranslations`). Costano 1 € l'uno, una volta sola; nei pacchetti Premium e Business sono inclusi.

| Servizio | Cosa fa |
|---|---|
| Lingue | Traduzione con l'IA. Si ritraduce gratis quando il sito cambia |
| SEO | Titolo, descrizione, parole chiave e testo alternativo delle foto, scritti dall'IA. Si riscrive gratis quando il sito cambia |
| «Fatti trovare dall'IA» | `llms.txt` del sito e dati strutturati |
| «Indicizza» | Il sito entra nella sitemap di inm35.it (che Google legge da Search Console) e viene segnalato con IndexNow a Bing e agli altri motori |

Sono tutti nelle guide (`/guida/app#sito`) e nei prezzi.

**Abbonamenti vecchi:** chi ha un abbonamento attivo e lo staff non pagano (`exempt`).

**IVA e credito (Max, 30/11/2026):** il credito si gestisce senza IVA: 15 € in regalo sono una prova gratuita (niente fattura), il sito scala 1 € tondo. Non scrivere «IVA esclusa» per le cose pagate col credito.

**Fattura elettronica:** la ricevuta è non fiscale. Max è stato avvisato.

## Sito fatto da noi: 50 € + IVA (Max 14/12/2026)

Regole di Max che valgono **solo** per questo pagamento (`App\Support\SitoFattoDaNoi`, config `services.sito_noi`, stato in `settings.sito_noi`):
1. Sito su inm35.it fatto da noi: **50 € + IVA una volta, poi 50 € + IVA ogni anno** (rinnovo a fine anno). Si paga 61 € IVA 22% compresa (`HUB_SITO_NOI_CENTS`, `HUB_SITO_NOI_IVA`).
2. Col **primo** pagamento: **50 € di credito in regalo** (`PayPerUse::topUp` metodo `regalo`, non conta come ricarica per i pacchetti), in più dei 15 € di benvenuto. Coi rinnovi niente regalo.
3. **Primi 3 mesi: tutti i servizi gratis**, sito compreso (`PayPerUse::exempt` → `SitoFattoDaNoi::gratis`, vale anche per il magazzino).
4. **Dopo i 3 mesi** il sito resta online e si rinnova a 50 € + IVA a fine anno; i servizi si pagano col credito come per tutti.
5. Pagina di Stripe senza metodi forzati: **carta, Klarna, Scalapay** (quelli attivi sul conto). Le cose da 1 € restano col credito.

Dove: app → «Pagamenti» → «Il sito te lo facciamo noi» (`/admin/tenants/{tenant}/sito-fatto-da-noi`), FAQ «E se il sito me lo fate voi?» in `/prezzi#sito-fatto-da-noi`, riga in `/crea-sito`, guida app, Max IA. Pagamento confermato dal ritorno e dal webhook (`metadata.sito_noi`), una volta sola per sessione. Email: a Max (`SitoNoiPagatoNotification`, c'è un sito da fare + fattura), al cliente (benvenuto/rinnovato). `hub:sito-noi-rinnovi` ogni giorno alle 9:30: promemoria a 30 e 7 giorni e alla scadenza (anche a Max); il sito non si spegne da solo. Max può segnare bonifico/contanti dalla stessa pagina.

## Agenda di M 3.5: appuntamenti con Max (18/12/2026)

- Pagina pubblica `/appuntamento` (it, en, fr): il cliente sceglie giorno e ora e lascia nome, email, telefono, attività e un messaggio. Orari decisi da Max: **dal lunedì al sabato, dalle 17 alle 20, un'ora ciascuno; domenica chiuso**; prenotabile da 12 ore a 21 giorni prima (`config/agenda.php`, si cambiano con `HUB_AGENDA_*`).
- La richiesta resta **da confermare** e quell'ora non la prende nessun altro. Al massimo 3 richieste in attesa per email. Campo nascosto contro i robot.
- Email a Max (`LEADS_MONITOR_EMAIL`) con il link firmato (60 giorni) a `/appuntamento/{id}/gestisci`: **Confermo / Non posso** con un messaggio facoltativo. Al cliente, nella sua lingua: «richiesta ricevuta», poi «confermato» con il tasto «Aggiungi al calendario» (Google Calendar) oppure «non disponibile» con il link per scegliere un altro orario. Max l'ha approvato il 18/12/2026.
- Calendario di Max: link segreto `/agenda/{HUB_AGENDA_ICS_TOKEN}.ics` da aggiungere in Google Calendar (Altri calendari → Da URL), iPhone o Outlook. Mostra confermati e «(da confermare)». Senza `HUB_AGENDA_ICS_TOKEN` nel .env il link è spento. Google aggiorna i calendari da URL ogni qualche ora: per averlo subito c'è anche «Aggiungi al mio Google Calendar» nella pagina dell'appuntamento.
- Oggi è solo per M 3.5. Dopo: agenda per tutte le aziende (modulo `agenda` in `config/hub.php`, oggi spento) e collegamento a Google Calendar in due direzioni (serve l'approvazione di Google).
- **Festività (19/12/2026):** niente appuntamenti nei giorni di festa nazionale (`agenda.feste`, `HUB_AGENDA_FESTE`, formato `MM-GG` separati da virgola) e a Pasquetta (`HUB_AGENDA_PASQUETTA`). `Agenda::festa()`.
- Codice: `App\Support\Agenda`, `AppuntamentoController`, modello `Appuntamento`, viste `resources/views/appuntamento/`, test `AgendaTest`.

## Invito amico: 5 € a chi invita (Max 14/12/2026)
- Ogni attività ha un codice di 6 caratteri e un link `/crea-sito?invito=CODICE` (`App\Support\Invito`). In «Pagamenti» c'è il riquadro «Invita un amico» con «Manda su WhatsApp» e «Copia il link».
- Chi apre il link viene ricordato (sessione + cookie 30 giorni, middleware `RicordaInvito`); l'attività che nasce in quella visita salva `settings.invito.da` (evento `created` di `Tenant`; non per le schede create da Max).
- Il premio (`invite_cents`, 500) arriva **una volta sola** a chi ha invitato quando l'amico ha **pagato il sito** (voce `site` a pagamento) **e** ha fatto **una ricarica vera** (`hasRealTopUp`: non il benvenuto, non i buoni dei giochi, non i «regali»). Controllo dopo il pagamento del sito e dopo ogni ricarica (`Invito::forsePremia`).
- Niente premio se è lo stesso titolare: stesso account, stessa email o stesso telefono. Il premio è un «regalo»: non conta come ricarica per i pacchetti. Ricevuta per email come le altre.

## Quanto ti cercano? e messaggi alle aziende (fase 2, Max 16/12/2026)
- `/quanto-ti-cercano/{paese}`: quanto si cerca su Google nel paese, per tipo di attività. Numeri veri in `config/domanda_paesi.php` (oggi solo Senise, da `piramide-app/docs/ricerche/senise.md`). Nella sitemap e in llms.txt.
- `/quanto-ti-cercano/a/{id}`: la pagina di un'attività non iscritta (`AttivitaTrovata`), **solo col link firmato**, `noindex`. Mostra i numeri del paese, le volte che l'app l'ha trovata e le offerte (1 €, 50 € + IVA, da 300 € + IVA).
- In «Attività trovate» ogni attività ha «📣 Contatta»: messaggio pronto con i numeri veri e il link, tasti WhatsApp (solo cellulari), Chiama (fissi), Facebook e Instagram (ricerca o pagina nota), «Copia il messaggio». **Li manda Max a mano**: da qui non parte niente (`App\Support\QuantoTiCercano`).
- Un paese nuovo: si aggiunge in `config/domanda_paesi.php` dopo la sua ricerca (stessi gruppi e chiavi).

## Schede pubbliche delle attività (Max 19/12/2026)
- **Mai in elenco (Max 20/12/2026):** le schede si vedono solo quando qualcuno le cerca (nell'app, su piramide35 e in `/attivita/{paese}?q=…`) e su Google una per una, dalla sitemap. `/attivita/{paese}` è solo «Cosa cerchi a …?» con i risultati (al massimo 20), sempre noindex e fuori dalla sitemap; in home non ci sono più i link «Attività per paese».
- **Ricerca tollerante (Max 20/12/2026, `App\Support\Correttore`, `RicercaWeb::schedePubbliche`):** la pagina del paese, `/cerca` (col campo Paese: sezione «Altre attività a …» con le schede, al massimo 8) e l'API di piramide35 cercano con lo stesso punteggio: nome, categoria, servizi e il tipo («pane» → panificio, «tachipirina» → farmacia). Se con le parole scritte non esce niente, il Correttore sistema gli errori di battitura senza IA («farmacai» → farmacia, «idraulco» → idraulico, «hotle» → hotel) con le parole dei tipi, dei sinonimi e delle attività, schede e magazzini del paese, e la pagina dice «Forse cercavi «…»»; l'API manda `corretta`. Test: `RicercaTolleranteTest`.
- `/attivita/{paese}` (ricerca nel paese) e `/attivita/{paese}/{id-nome}` (scheda): le attività trovate (`AttivitaTrovata`) non ancora iscritte, come gli elenchi delle attività sul web. `SchedePubblicheController`, viste `resources/views/schede/`.
- Solo i paesi in `HUB_SCHEDE_COMUNI` (dal 20/12/2026 di base Senise e gli 11 paesi intorno: Chiaromonte, Noepoli, Roccanova, Colobraro, San Giorgio Lucano, Sant'Arcangelo, Francavilla in Sinni, Castronuovo di Sant'Andrea, Fardella, Teana, Episcopia; dal 21/12/2026 anche Maratea, Matera, Castrovillari e Corigliano-Rossano (`/attivita/corigliano-rossano`); se il `.env` ha la voce, vale quella). L'indirizzo del paese è il nome senza apostrofi e spazi: `/attivita/santarcangelo`, `/attivita/san-giorgio-lucano`. **Le schede (non la pagina del paese) sono aperte a Google e nella sitemap dal 19/12/2026** (Max); `HUB_SCHEDE_INDICIZZA=false` le rinasconde (noindex e fuori dalla sitemap).
- **Per Google (20/12/2026):** ogni scheda ha i dati strutturati schema.org (tipo di attività dalla categoria, indirizzo, telefono, posizione, social, briciole di pane), titolo «Nome a Paese: indirizzo e telefono» e descrizione con i dati veri; Solo dati già visibili nella pagina, mai email, voti o orari inventati (`App\Support\SchedaGoogle`).
- Ogni scheda: «Da verificare»/«Verificata», fonte con data, «Portami lì», nessuna email, foto o recensione.
- **Riquadro «Sei il titolare?» (Max 21/12/2026):** «Vuoi creare un sito web gratis?» (il sito costa 1 € e si paga coi 15 € in regalo, numeri da `services.hub_billing.pay_per_use`), tasto «Crea il sito web gratis» e i tasti dei servizi che paga col regalo: Promo, Prodotti, Servizi (3 inclusi col sito), Magazzino digitale (1 €), Annunci (gratis), Fatti trovare su Google (1 €). Tutti mandano a «Prendila» (`vuole` = quale tasto, scritto nell'avviso a Max) e aprono il sito veloce già compilato: si parte sempre dal sito. Righe in privacy, sezione `#schede` (6-ter).
- **«Sei il titolare? Prendila»** porta al sito veloce (`ref=campagna-scheda`) già compilato con nome, paese, indirizzo e telefono; Max riceve un avviso.
- **Verifica del titolare (Max 27/12/2026, `App\Support\VerificaTitolare`, tabella `richieste_titolare`):** quando chi ha premuto «Prendila» finisce la registrazione (`QuickSiteController::publish`; se è già dentro con la sua attività, subito da «Prendila») si apre una richiesta. La scheda **non passa da sola**: passa con il **codice WhatsApp** giusto (6 cifre, 30 minuti, 5 tentativi, mandato al cellulare **della scheda**, cioè dell'elenco, mai a un numero scritto da chi si registra) oppure con **«Approva»** di Max. A Max arriva sempre l'avviso per email e, se c'è CallMeBot, su WhatsApp, con il link `/admin/titolari/{id}` (solo super admin): dati della scheda, numero da chiamare, chi si è registrato, «Approva / Rifiuta». Approvata: la scheda prende `tenant_id`, esce dalle schede libere e la sua pagina porta al sito dell'attività; al titolare arriva l'email «La scheda ora è tua». Rifiutata: resta libera, nessuna email. Nel messaggio WhatsApp a Max (servizio esterno CallMeBot) solo nome della scheda, paese e link: mai email o telefono di chi si registra.
  - **Sito nascosto finché non è confermato:** chi ha preso una scheda prepara e cambia il suo sito, ma nessuno lo vede (`Tenant::isWaitingOwnerCheck`, controllato in `GeneratedSite::isLive`) finché c'è una richiesta in attesa o rifiutata e nessuna approvata. Pagina «Il tuo sito è pronto!» al posto di «È online». Max può approvare anche dopo aver rifiutato.
  - **Chi chiede lascia nome, cellulare e permesso (caso DRAM, Max 27/12/2026):** nel riquadro «Sei il titolare?» della scheda prima dei tasti ci sono **Nome e cognome**, **Il tuo cellulare** e la casella obbligatoria «Autorizzo M 3.5 a chiamarmi o scrivermi (anche su WhatsApp)…». Niente richieste anonime. Al tasto (`VerificaTitolare::alTocco`) la richiesta si salva con data, scheda, tasti premuti (`vuole`), nome, cellulare e `consenso_at`; più tocchi della stessa persona sulla stessa scheda = una richiesta e un'email. A Max: email con chi è e, se c'è CallMeBot, WhatsApp con solo scheda e link. Poi la pagina «Richiesta inviata» (`/scheda/{id}/richiesta`) con **💬 Scrivici su WhatsApp** (apre il WhatsApp di chi chiede verso il numero di Max `LANDING_WHATSAPP`, messaggio già scritto: funziona anche senza CallMeBot) e **🌐 Intanto crea il tuo sito** (`/scheda/{id}/crea-sito`, sito veloce compilato). Quando finisce la registrazione la stessa richiesta prende l'attività e a Max arriva la seconda email. Max vede le richieste in «Sei il titolare?» (tessera nel pannello), in Attività trovate (riga arancione, bollino «pubblica · libera») e in Avvisi; nella richiesta: 📞 Chiama la scheda, 📱/💬 chiama o WhatsApp a chi ha chiesto, ✉️ email, ✅ Collega la scheda (dopo la registrazione), ❌ Rifiuta (cancella nome e cellulare, come dice la privacy 6-ter).
  - **WhatsApp a Max:** `CALLMEBOT_PHONE` e `CALLMEBOT_APIKEY` nel `.env` (Max attiva CallMeBot dal suo telefono e scrive lui la chiave). Senza, arriva solo l'email.
  - **Codice al titolare:** spento finché non c'è WhatsApp di Meta (`WHATSAPP_CLOUD_TOKEN`, `WHATSAPP_CLOUD_PHONE_ID`, modello «authentication» `WHATSAPP_CLOUD_TEMPLATE_CODICE`, di base `codice_verifica`, lingua `it`). Solo ai cellulari italiani (3…): ai numeri fissi niente codice, decide Max dopo una telefonata.
- **«Toglila»**: chiunque, senza domande. Stato `rimossa` (`AttivitaTrovata::FUORI`): sparisce subito da schede, ricerche e «Quanto ti cercano?», e resta tolta anche se una ricerca la ritrova. Max riceve un avviso. Non si cancella niente.
- Dati: `database/data/schede/{paese}.json` (115 attività di Senise da pagine pubbliche e schede delle imprese, con fonte; quelle che Max conosce senza una pagina da citare hanno `"fonte": "segnalata"` e si vedono «Segnalata a inm35.it», raccolte il 19/12/2026; mai dati di bilancio) caricati con `php artisan schede:importa senise` (si può ripetere, niente doppioni). Più quelle della mappa: `php artisan ricerca:popola Senise`.
- **Elenchi di aziende di Max (20/12/2026):** `php artisan schede:da-elenco {file.csv ...} [--file=nome] [--salta=senise]` pulisce i CSV (separatore «;») e scrive `database/data/schede/{paese}.json`: tiene solo le attività attive con almeno un telefono, una via o un sito, toglie persone senza insegna e professionisti (avvocati, notai, «Dott.»), unisce i doppioni (stessa P.IVA, sito o nome; stesso telefono solo con una parola del nome in comune) e non scrive mai fatturato, email, PEC o partita IVA (`App\Support\ElencoAziende`). Fonte: il sito dell'attività, altrimenti «segnalata». Fatti: 11 paesi (79 schede) e `senise-elenco.json` (184 in più a Senise; M 3.5 tolta a mano perché è già un'attività di inm35.it); il 21/12/2026 Maratea (28) e Matera (25) dal file `maratea, matera ,/00_riepilogo_maratea_matera.csv` (315 senza contatti lasciate fuori). La categoria si sceglie dal nome, poi da «cosa fa», solo alla fine dagli hashtag (sono di settore e spesso sbagliati). **Anche senza contatti (Max 21/12/2026):** con `--anche-senza-contatti` entrano anche le attività senza telefono, via o sito (il titolare li aggiunge prendendo la scheda): file `{paese}-altre.json` per Senise e gli 11 paesi (`--salta=senise,senise-elenco`: più file separati da virgola), Maratea e Matera interi (elenco aggiornato da Max il 21/12: 144 e 815 schede), Castrovillari (510, `castrovillari/03_castrovillari.csv`) e Corigliano-Rossano (805, `corigliano rossano/04_corigliano_rossano.csv`). **27/12/2026:** Potenza (991, da `aziende_tutte_completo.zip`: `05_potenza.csv` + aggiornamenti) e le nuove di Matera (10), Corigliano-Rossano (15), Castrovillari (3) e Maratea (6) nei file `{paese}-aggiornamento.json` (`--salta={paese} --file={paese}-aggiornamento`). Bordeaux (3.084, Francia) **non ancora**: niente telefoni né siti, quasi solo grandi società, serve il francese. Restano fuori chiuse, persone senza insegna, professionisti e nomi generici («Alimentari», «Cartoleria»); M 3.5 tolta a mano. Le insegne corte valgono solo come parola intera («Bar», «Villa», «Spa»: non «Barletta», «Villani», «Spagnuolo»). Se «cosa fa» è il testo del settore (elenco di possibilità con «o»), la categoria viene dal nome o dal settore.
- `php artisan schede:importa --tutti` carica tutti i file; una voce già presente nel paese con il nome scritto diverso («Farmacia Dott. Mele» / «Farmacia Mele») o lo stesso telefono completa quella scheda invece di farne un'altra.
- **Ricerche vere di Senise (nota di Junior 28/12/2026, test `RicercheVereSeniseTest`):** le schede sono in italiano, quindi la frase si cerca prima tradotta (`RicercaLingue::inItaliano`: «pizza takeaway» → «pizzeria asporto», «new olive oil» → «olio nuovo», «crusco peppers» → «peperoni cruschi», «pharmacy on duty» → «farmacia di turno»), poi com'è scritta; parole nuove in `config/ricerca_lingue/{en,fr,es,de}.php`. Sigle coi puntini come una parola («Dram» trova D.R.A.M., `RicercaLocale::senzaPuntiniSigle`). Se la migliore ha la parola nel nome o nella categoria, via quelle che somigliano appena (`RicercaWeb::soloBuone`). La ricerca per piramide35 guarda tutte le schede del paese (prima solo 300). **Risposta onesta** (`Orari::avviso`, campo `avviso` dell'API e riquadro giallo su `/attivita/{paese}`): «di turno» per le farmacie → non conosciamo il turno, chiama; «aperto ora» senza orari → chiama prima di andare. **Contatore giusto:** una ricerca che trova solo schede conta come trovata (`RichiestaRicerca::haRisultato`, `senzaRisultato`) nel pannello, nella classifica e nel riassunto della sera. In «Classifica ricerche» il riquadro **«Senza risultato, per significato»** mette insieme le stesse richieste in modi o lingue diverse, con i paesi. Alcuni risultati strani venivano dai dati degli elenchi (il Consorzio del Peperone in «Supermercato», «olio extravergine» fra le parole di un gommista e di un'officina, macellerie e tabaccherie senza tipo): **correzioni di Max** in `database/data/schede-correzioni.json` (per paese: `nome`, `categoria`, `categoria_chiave` — null = senza tipo —, `togli` = parole da levare dai prodotti, `perche`). `php artisan schede:correggi` (anche `--prova`) le applica alle schede già caricate e si ripete senza danni; partono da sole anche alla fine di ogni `schede:importa`. Prima correzione 29/12/2026: 13 schede di Senise.
- **Banner dei cookie e conversioni Google Ads / Pixel (29/12/2026, test `BannerCookieTest`, `docs/PIANO-CAMPAGNE.md` passo 2):** spenti finché non ci sono `HUB_GOOGLE_ADS_ID` / `HUB_META_PIXEL_ID` nel `.env`. Con i codici: banner Accetta/Rifiuta su inm35.it (non sui siti/promo/annunci dei clienti), codici caricati solo dopo «Accetta», conversioni iscrizione / sito online / scheda chiesta (`Misure::segna`) mandate alla pagina dopo; privacy che si aggiorna da sola.
- **Modifiche di chi ha preso una scheda — strada C (29/12/2026, test `ModificheTitolareTest`, `App\Support\ModificheTitolare`):** vale solo per le attività con una `RichiestaTitolare` approvata. Ogni salvataggio da creazione guidata, «Completa il tuo sito» e link segreto si confronta con prima (per percorsi: `answers.tagline`, `answers.info.address`, `tenant.phone`…) e si salva in `modifiche_titolare` con chi (nome, email, cellulare chiamato da Max), prima e dopo. Foto, testi, orari, prodotti vanno online da soli (`automatica`); nome, telefono, indirizzo, sedi, P.IVA e social aspettano Max (`in_attesa`, il sito resta com'era) se non sono uguali alla scheda o al cellulare verificato. Protezioni: 1) primi 30 giorni dalla presa tutto aspetta Max; 2) storico con **Annulla** (rimette solo quei pezzi; le foto vecchie non si cancellano più dal disco); 3) tasto «Avvisa il numero di prima» (wa.me col messaggio pronto, lo manda Max) quando cambia un dato importante; 4) link «Non è la sua attività?» in fondo al sito → `/attivita/scheda/{id}/segnala-titolare` (nome, cellulare, permesso): con una segnalazione aperta tutto aspetta Max, «È vera» toglie la scheda (richiesta `revocata`, sito nascosto, modifiche in attesa rifiutate); 5) si modifica solo con l'email confermata. Pannello **✏️ Modifiche titolari** (`/admin/modifiche`): segnalazioni, in attesa, storico; email a Max e WhatsApp CallMeBot per quelle in attesa; email al titolare quando Max accetta o rifiuta.
- **Conteggio campagne (29/12/2026, test `CampagneTest`, piano in `docs/PIANO-CAMPAGNE.md`):** chi arriva da un link di campagna (`?ref=google-…|facebook-…|instagram-…|locandina-…|volantino-…|campagna-…`, oppure `utm_source` + `utm_campaign`) viene contato una volta (`visite_campagne`, solo numeri per giorno, niente robot) e ricordato in sessione (middleware `RicordaCampagna`, `App\Support\Campagne`): l'iscrizione prende quella campagna se il link della registrazione non ne ha una, «Sei il titolare?» la salva in `richieste_titolare.campagna`, «Crea il sito» dalla scheda la porta con sé (prima sempre «campagna-scheda»). Pannello **📣 Campagne** (`/admin/campagne`): visite, iscritti (con %), siti online, schede chieste e prese per 7/30/90/365 giorni, e come scrivere i link. Niente cookie di pubblicità, quindi niente banner; le conversioni per Google Ads e il banner sono il passo 2 del piano.
- **Orari delle schede (29/12/2026, test `OrariSchedeTest`):** colonna `orari` di `attivita_trovate`, scritta in italiano come negli elenchi («Lun-Ven 9:00-13:00, 15:30-19:00; Sab 9:00-13:00; Dom chiuso», «Tutti i giorni …», «h24»). `Orari::leggi` la capisce **solo se si capisce tutta** (altrimenti «orari non indicati»: un orario a metà direbbe «chiuso» a chi è aperto); `AttivitaTrovata::registra` la salva solo così. Sulla scheda: 🕒 orari + «🟢 Aperto ora · chiude alle …» / «🔴 Chiuso ora · apre alle …»; su `/attivita/{paese}` lo stesso sotto ogni risultato e, per «aperto ora», prima chi è aperto, poi chi non si sa, poi chi è chiuso; nell'API per piramide35 `aperto`/`orario` vengono dalla scheda (prima solo dalla mappa). Gli elenchi CSV possono avere le colonne `Orari`, `Latitudine`, `Longitudine` (`schede:da-elenco`). Una voce che porta solo orari o posto (senza tipo, telefono, via, sito, social o servizi) completa una scheda e **non ne crea una nuova** (29/12/2026: ne erano nate 6 vuote, tolte con la migrazione `togli_schede_vuote_orari`). Primi dati: `senise-orari.json` (col telefono per riconoscere le schede con un altro nome) (orari di 98 schede di Senise già caricate, posto di 140) e i file `*-aggiunte.json` (attività nuove dagli elenchi arricchiti di Max). Le insegne riconosciute negli elenchi ora comprendono anche «Brico…», «Bottega…», «Cinema…», «…beauty», «Da Zio…» e la forma «Insegna di Nome Cognome» (almeno due parole prima del «di»). **Elenchi dalla mappa** (ricerche di Max con Gravity, 29/12/2026): colonna `Insegna` = si (il nome è già l'insegna; restano fuori solo i nomi che sembrano persone, `ElencoAziende::sembraPersona`) e colonna `Fonte` (la pagina da cui viene la riga: la mappa libera OpenStreetMap va citata). Caricati così 549 posti in 26 paesi nuovi (Policoro, Bernalda, Pisticci, Lauria, Lagonegro, Marsicovetere…) e in più a Matera (279), Potenza (124), Corigliano-Rossano, Castrovillari e Maratea (`*-gravity.json`); tenute fuori le righe copiate da elenchi di aziende online (aziende.virgilio.it), musei, uffici pubblici, chiese.
- Voce `servizi` (gli hashtag degli elenchi di Max): entrano nella ricerca come prodotti «da confermare». Orari, foto, email e cellulari degli elenchi non si importano; niente persone senza insegna (avvocati, notai, dentisti, nomi e cognomi).
- **Mai pubblicate:** `config('hub.schede_pubbliche.mai')` (oggi l'Avv. Teresa De Fina, su sua richiesta): la scheda nasce già «rimossa» da qualunque ricerca arrivi.
- Mai: copiare Google Maps o Facebook in massa, foto o recensioni altrui, email di pubblicità senza consenso.
- Test: `tests/Feature/SchedePubblicheTest.php`, `tests/Feature/SchedeElenchiTest.php`.

## Bozza del sito per chi dice sì (fase 4, Max 16/12/2026)
- In «Attività trovate», tasto «🌐 Ha detto sì: prepara la bozza del sito» (solo Max): nasce un'attività ospite con il sito in bozza (testi dell'IA come il sito veloce, figura a tema, nome, telefono e indirizzo della mappa). Non è online e non è nella ricerca (niente comune finché non è presa). Costa una chiamata all'IA, come un sito veloce (`App\Support\BozzaSito`).
- Poi «👀 Vedi la bozza», «📋 Copia il link per il titolare» e «💬 Manda su WhatsApp»: il link privato `/bozza/{slug}` è firmato e scade dopo 30 giorni. Il titolare lo apre, vede il suo sito e lo prende con Google o col codice email (stesso percorso del sito veloce): solo allora va online. **Il link lo manda Max.**
- Quando il titolare l'ha presa, l'attività trovata diventa sua (`tenant_id`) e in elenco esce «✅ Iscritta».

## Facebook

- **App Meta:** «Hub Core», pubblicata. Webhook sul campo `feed` all'indirizzo `/api/facebook/webhook` (`routes/api.php`), Graph API v27.0.
- **Collegamento:** il cliente apre «Facebook» nell'app, poi «Collega Facebook», poi sceglie la pagina. Si leggono solo i post; su Facebook non si pubblica niente.
- **#promo** (più gli hashtag in più scelti dal cliente): `FacebookPages::handlePost` crea una promo. Serve una foto. Costa 1 €.
- **Altri hashtag** (`FacebookSections::TAGS`), con questa priorità:

| Hashtag | Cosa crea | Prezzo |
|---|---|---|
| #prodotto | prodotto | 1 €, con il prezzo scritto nel testo |
| #servizio, #servizi, #nuovoservizio | servizio | 1 € |
| #evento | «Novità ed eventi» del sito, con la data se c'è | gratis |
| #novita, #news | «Novità ed eventi» del sito | gratis |
| #blog | articolo | gratis |
| #lavori, #galleria | galleria del sito | gratis |

- Le novità e i lavori stanno in `answers.news` / `answers.facebook_works` del sito; se ne tengono al massimo 12.
- **Clienti con un sito esterno** (senza sito IA, es. D-Technology; Max 11/12/2026): novità, eventi, blog e lavori vanno nella tabella `tenant_feed_items` (12 novità + 12 lavori, le foto vecchie si cancellano). Ogni sito li legge da `GET /api/v1/{tenant}/news` e `GET /api/v1/{tenant}/works` (pubbliche come le promo; con il sito IA leggono `answers.news` e `answers.media.photos`). Quando cambiano, l'hub manda l'avviso `news.sync` **solo** all'indirizzo del tenant (`hub:site-sync`).
- **Va online da solo** se `PayPerUse::canPay` e se il controllo dei contenuti passa. Altrimenti resta «da completare» nel pannello.
- **Beauty of Image** ha un sistema suo in beauty-app: la guida vale per tutti gli altri clienti.

## Siti esterni collegati all'hub (Beauty, D-Technology, i prossimi)

Il sito del cliente resta suo; i contenuti (promo, servizi, prodotti, novità, lavori) stanno nel tenant su inm35.it.

- **Lettura (pubblica):** `/api/v1/{tenant}/promos`, `/services`, `/products`, `/news`, `/works`. Il sito tiene una copia per 15 minuti.
- **Avvisi al sito:** `php artisan hub:site-sync {tenant} https://sito/… --generate-secret --auto --test`. Eventi `promo.published`, `promos.sync`, `service.published`, `services.sync`, `news.sync`, `site.ping`, firmati `X-Hub-Signature: sha256=HMAC(corpo, segreto del tenant)`.
- **Ogni cliente ha i suoi segreti.** Gli avvisi a un indirizzo di tenant si firmano col suo segreto; senza segreto proprio non parte niente (tranne i tenant di Beauty, che usano ancora `HUB_WEBHOOK_SECRET`).
- **Vecchi indirizzi globali del `.env`** (`HUB_WEBHOOK_URL`, `HUB_SERVICES_WEBHOOK_URL`): sono del sito di Beauty e ricevono solo gli avvisi dei tenant in `HUB_WEBHOOK_TENANTS` (di base `beauty-of-image`). Prima arrivavano gli avvisi di tutti i clienti.
- **Chiave del ponte** (chiamate firmate: cassa, preventivi, staff, bozze promo; ingresso dei titolari `/auth/wp-bridge`): `php artisan hub:bridge-secret {tenant} --generate` (`App\Support\TenantBridge`, cifrata in `tenants.settings.bridge`). Con la chiave propria vale solo quella; dal ponte di un tenant con chiave propria non entra mai un super admin. Senza chiave propria vale `HUB_BRIDGE_SECRET` (Beauty).
- Le chiavi si mostrano una volta sola nel terminale del server: non vanno in chat, email o GitHub.

## Sito con l'IA (`packages/hub-sitebuilder`)

**Lingua del sito (Max 18/12/2026, l'app è per tutto il mondo; `SiteTranslations::forNewSite`).** L'IA scrive il sito nella lingua di chi lo crea, salvata in `answers.lingua`. Vale sia nella creazione guidata sia nel percorso veloce `/crea-sito` dei QR, che prima faceva sempre l'italiano. Ordine:
1. la lingua scelta nel modulo;
2. la lingua scelta su inm35.it (`?lingua=`, account, tasti IT · EN · FR);
3. la prima lingua del browser, se le pagine di inm35.it non ce l'hanno ma l'IA sì (tedesco, spagnolo);
4. una lingua che non abbiamo (es. polacco): Max riceve l'email «[Lingue] … lingua non disponibile» (una al giorno per lingua, con il paese del browser) e il sito si fa nella prossima lingua del browser che abbiamo, altrimenti in inglese;
5. altrimenti la lingua delle pagine.
Nel percorso veloce, sotto «Cosa fai?», si legge «L'IA scrive il sito in …». Un'anteprima riscritta in un'altra lingua prende la nuova; un sito online tiene la sua. L'italiano (e le altre lingue) si aggiunge dopo, 1 € + IVA a lingua.

**Creazione guidata** (`resources/views/admin/wizard.blade.php`), questi passi in ordine:
1. describe (l'IA scrive);
2. tagline;
3. services (con il riquadro facoltativo **«Marchi trattati»** → `answers.brands`);
4. about;
5. cta;
6. phone;
7. photos;
8. where;
9. social;
10. review → «Metti online».

**Salvataggio:**
- `SiteContent::answers()` pulisce i dati.
- `SiteContent::save()` tiene le chiavi che il link segreto non manda: `extras`, `info`, `media`, `brands`.
- Tiene sempre `i18n`, `addons`, `news`, `facebook_works`, `offline_at`.

**Gli altri tasti:**
- **Disegno in alto:** SVG semplice fatto da Gemini (`SiteBuilderHeroGenerator::illustration`), tasto «Fai un altro disegno», comando `hub:site-art`.
- **Online/offline:** `answers.offline_at`; offline lo vede solo il titolare.
- **Lingue e opzioni** (SEO, IA, indicizza): 1 € ciascuna.

**Pagina pubblica** (`resources/views/public/show.blade.php`):
- l'alto della pagina sceglie da solo tra art, bg, split e brand;
- i marchi sono sotto i servizi;
- le novità di Facebook hanno la loro sezione;
- og:image e favicon vengono dal sito, mai da Hub Core.

**Percorso veloce dal QR dei manifesti (Max 07/12/2026)** — `QuickSiteController`, viste `resources/views/quick-site/`, test `QuickSiteTest`:
- Si attiva solo con `/crea-sito?ref=` che comincia con `locandina-`, `volantino-`, `facebook-`, `instagram-`, `google-` o `campagna-` (`QuickSiteController::isPosterRef`), es. `?ref=facebook-gennaio`. In 3 lingue (it/en/fr, tasti IT · EN · FR in alto, oppure `&lingua=en` nel link della campagna); l'email del codice parte nella lingua della pagina. Gli altri `ref` (es. `piramide35`) vanno alla registrazione a passi come prima. Chi è già registrato con un'attività va dritto al suo sito.
- **1 · Le domande, una per schermata (dal 08/12, versione completa chiesta da Max)**: nome → cosa fai + paese → telefono + indirizzo → giorni e orari (per «Aperto ora») → **logo obbligatorio** (anche foto dell'insegna o del biglietto da visita) + foto facoltative → P.IVA, Facebook, Instagram. Le facoltative hanno il tasto «Salta». Foto rimpicciolite sul telefono prima dell'invio. Un solo `POST /sito-veloce` (multipart): l'IA scrive i testi (`SiteCopyWriter`), `SiteContent::storeMedia/info` salva logo, foto, orari, social e P.IVA, `SiteGuard` controlla testi e immagini nuove (se non risponde non si va avanti, i file nuovi si cancellano), il sito prende **il colore del logo** (`SiteContent::logoColor` → `primary_color`), figura pronta (`SiteArtLibrary`) con **il logo sopra** (`.hero-logo` in `public/show`), salvato come anteprima `draft`. Prima scrive l'IA, poi nasce l'ospite: se l'IA non risponde non resta niente nel database (il logo va scelto di nuovo: si riapre quel passo). «Riscrivi» tiene logo, foto e dati già dati.
- **Sito in regola (tutti i siti IA)**: in fondo P.IVA, «Privacy» e «Cookie» portano a `/site/{slug}/privacy` (`SiteController::privacy`, vista `public/privacy`): titolare = l'attività (nome, indirizzo, P.IVA, telefono), M 3.5 S.R.L. come chi ospita, solo cookie tecnici, mappa/social solo se li tocchi. Avviso cookie piccolo una volta sola (non dentro l'anteprima dell'app).
- L'ospite è un'attività `azienda` con utente `@guest.hub-core.local` e `settings.quick_site` (descrizione e paese). **Comune e `cosa_facciamo` si scrivono nell'attività solo dopo la registrazione**, così gli ospiti non finiscono nella ricerca del comune.
- **2 · Anteprima** `/sito-veloce/anteprima`: il sito vero in un iframe, tasto fisso «Pubblicalo gratis: registrati» con sotto «costa 1 €, lo paghi con i 15 € in regalo».
- **3 · Registrazione**: «Continua con Google» (passa da `GoogleLoginController::claimGuest` → `GuestClaimController::afterClaim`, che vede `guest_claim.site`) oppure email + **codice di 6 cifre** (`QuickSiteCodeNotification`, 30 minuti, 5 tentativi, nessuna password). Se l'email ha già un account, l'attività passa a quell'account.
- **4 · Online**: `QuickSiteController::publish` scala 1 € (`PayPerUse::charge`, il regalo di 15 € arriva qui). Se il titolare ha già avuto il regalo con un'altra attività: pagina del credito e il sito va online da solo dopo la ricarica. Parte l'email con il link segreto per modificarlo. Pagina `/sito-veloce/fatto`: link, Apri, Condividi su WhatsApp, Copia, credito rimasto, WhatsApp assistenza 348 756 4418.
- Il `ref` resta in `tenants.settings.source`: si contano gli arrivi per manifesto.

### «Completa il tuo sito» (dal 08/12/2026, chiesto da Max)

Dopo la pubblicazione: niente domande in più prima, tutto si aggiunge dopo. Lista di tasti grandi con ✓ quando la cosa è fatta (`SiteCompletion::items`, vista `hub-sitebuilder::complete._list`) in tre posti: pagina `/sito-veloce/fatto`, scheda del sito nell'app (riepilogo di `admin.sitebuilder.show`) e pagina del link segreto per email (`/sito/modifica/{token}`). Pagina propria nell'app: `/admin/tenants/{tenant}/sito/completa`. Codice: `SiteCompleteController`, viste `packages/hub-sitebuilder/resources/views/complete/`.

| Tasto | Cosa fa | ✓ quando | Costo |
|---|---|---|---|
| 📷 Foto e logo | aggiunge o toglie foto (max 6), cambia il logo; logo nuovo → colori del sito e figura in alto rifatti | c'è almeno una foto | gratis |
| 🕒 Orari e indirizzo | solo orari, note sugli orari e indirizzo | orari e indirizzo ci sono | gratis |
| 🏷️ Marchi che tratti | nomi + logo facoltativo per marchio (max 12 loghi, `answers.brand_logos` chiave = nome in minuscolo); sul sito i loghi al posto delle etichette | almeno un marchio | gratis |
| 🛒 Prodotti e servizi | scelta Prodotto / Servizio → creazione guidata (`admin.wizard.show`); spiega i due modi di farsi pagare e porta a «Come vuoi ricevere i soldi?» (`admin.payout.setup`) | almeno uno sul sito | prezzo vero di `PayPerUse::priceCents` («Incluso col sito (ne restano 3)» o «1 € quando lo pubblichi») |
| 🎁 Promo | creazione guidata delle promo | una promo attiva | come sopra |
| ✋ Chiedi a Max | ticket `site-changes` (`SiteReviewController::sendToMax`); il sito online resta online | — | gratis |

- Foto, orari e marchi **non** ripassano dall'IA che scrive i testi: si salvano solo quei dati (`answers.media`, `answers.info`, `answers.brands`/`brand_logos`, `tenants.address`). `SiteGuard` controlla solo le cose nuove (foto e loghi nuovi, nomi di marchi nuovi, indirizzo o note cambiati); i rifiuti contano per il blocco dei 3 in 24 ore. Se il controllo non risponde non si salva.
- Dal link segreto: foto, orari, marchi e Chiedi a Max; prodotti e promo portano all'app (si pagano col credito, serve entrare).
- **Orari giorno per giorno**: spunta «Stesso orario tutti i giorni» (accesa all'inizio) in tutti e tre i moduli (percorso dal QR, creazione guidata, Completa), partial `hub-sitebuilder::partials.hours`. Tolta la spunta: una riga per giorno (`same_hours=0`, `week[1..7][open|open1|close1|open2|close2]`). Se i giorni aperti hanno tutti gli stessi orari si salva la forma semplice `{days, ranges}`, altrimenti c'è anche `week` (`SiteContent::schedule/weekly/scheduleText`); «Aperto ora», dati per Google e riassunto leggono tutte e due le forme.

## Aiuto ai clienti

- Max risponde con l'aiuto dell'IA. Nelle guide si scrive: «ti rispondiamo noi, con l'aiuto della nostra intelligenza artificiale».
- La chat pubblica è `partials/max-public-chat` (home e guide). La guida IA *dentro* l'app non c'è ancora.
- Non esiste un ticket aperto da Max verso il cliente: per scrivere per primo si usa l'email.

## Chat tra chi compra e chi vende (08/12/2026)

Per **tutte** le vendite (annunci, promo, prodotti, servizi; privati e attività, pagamento protetto o diretto). Serve a Max per capire chi truffa.

- **Contatti liberi:** telefono, WhatsApp ed email restano visibili. La chat è *consigliata*, non obbligatoria.
- **Dove nasce:** il modulo contatti di annunci e promo e il tasto «💬 Scrivi in chat (consigliato)» di prodotti e servizi (`/chat/nuova/{tenant}?servizio=|annuncio=|promo=`). Tutto passa da `App\Support\BuyerChat::start()`.
- **Dati:** ogni `CustomerTicket` («Messaggi clienti») è una chat; i messaggi sono in `customer_ticket_messages` (sender: cliente, venditore, max).
- **Cliente:** entra con il link segreto `/chat/{chat_token}` che riceve per email, senza password. Senza email non c'è chat: il venditore lo chiama.
- **Venditore:** risponde da «Messaggi» → «💬 Rispondi in chat» (`admin.customer-tickets.show`).
- **«🚩 Segnala un problema»:** c'è per tutti e due e manda un'email a Max (super admin, oppure `LEADS_MONITOR_EMAIL`).
- **Avvisi automatici:** `App\Support\ScamCheck` cerca pagare fuori, ricariche e cripto, codici OTP/SMS, dati della carta o dei documenti, anticipi al corriere e link strani. Il messaggio parte lo stesso; chi lo riceve vede un riquadro giallo. La chat diventa «sospetta» e Max riceve un'email, senza il testo dei messaggi.
- **Max:** vede in `/admin/segnalazioni` solo le chat segnalate o sospette. Ogni apertura resta scritta in `customer_ticket_accesses`, anche quando entra dal pannello dell'attività. Da lì può scrivere a tutti e due (firma «M 3.5 (Max)») e chiudere la segnalazione.
- **Privacy:** `/privacy#chat` (scopo antifrode, legittimo interesse art. 6.1.f, 12 mesi) e la privacy dei siti IA (`#chat`). `hub:pulisci-chat` cancella ogni notte le chat ferme da 12 mesi, tranne le segnalazioni aperte.
- **«🚫 Blocca questa chat»** (09/12/2026, per Google Play): c'è per tutti e due (`chat.block`, `admin.customer-tickets.block`, `BuyerChat::toggleBlock`). Dopo il blocco nessuno dei due può scrivere (solo Max); sblocca solo chi ha bloccato. Colonne `blocked_at`, `blocked_by` in `customer_tickets`.
- **«🚩 Segnala» su annunci, promo e siti** (09/12/2026, per Google Play): link in fondo all'annuncio, alla promo (anche stile agenzia) e nel footer dei siti IA → `/segnala?tipo=annuncio|promo|sito&id=…` (`ContentReportController`). Chiunque può segnalare, anche senza account: motivo (truffa, falso, offensivo, vietato, altro), testo ed email facoltativi. Salvata in `content_reports`, email a Max (`ContentReportNotification`), elenco in cima a `/admin/segnalazioni` con «Apri» e «Chiudi». Il contenuto lo toglie Max a mano. `hub:pulisci-chat` cancella le segnalazioni chiuse da 12 mesi. Privacy: `/privacy#segnalazioni`.
- **Attenzione:** le email del *primo* contatto di promo e annunci vanno ancora in copia nascosta a `LEADS_MONITOR_EMAIL` (com'era prima). I messaggi seguenti della chat no. Max ha deciso di lasciarla (08/12/2026).
- **Prenotazioni del magazzino:** hanno ancora la loro chat (`prenotazione_messaggi`), senza avvisi automatici.

## Spegni il sito ed Elimina account (08/12/2026, chiesto da Max)

Pagina **Profilo → «⚙️ Account»** (`admin.account.show`, `App\Http\Controllers\Admin\AccountController`). Tasti grandi, una conferma per ogni azione.

- **«Spegni il sito»:** usa il tasto che c'era già (`admin.sitebuilder.visibility`, `answers.offline_at`). Il sito non si vede, resta salvato e si riaccende quando si vuole.
- **«Elimina account»** (`App\Support\AccountClosure`): serve la spunta «Ho capito».
  - Subito: sito offline, promo e annunci in bozza, prodotti e servizi archiviati. Cosa era online resta scritto in `tenants.closing_snapshot`. L'abbonamento Stripe si ferma alla fine del periodo pagato. Email al titolare con la data.
  - Per 30 giorni (`tenants.delete_after`) si può annullare dalla stessa pagina: torna online solo quello che era online prima.
  - Dopo 30 giorni, `hub:chiudi-account` (ogni notte alle 04:30) cancella attività, sito, foto (`sites/`, `promos/`, `ads/`, `brand/`, `magazzino/`), chat e utenti che non hanno altre attività. Ultima email al titolare.
  - Restano solo i dati di fatture e ricevute in `closed_accounts` per 10 anni (vendite pagate, addebiti, ricariche, numeri Stripe), poi si cancellano anche quelli.
  - Una chat segnalata o sospetta ancora aperta fa aspettare l'eliminazione finché Max non la chiude.
- **Blocchi:** non si può eliminare con un pagamento protetto in corso (`held`/`frozen`), credito negativo, addebiti o pubblicazioni ancora da pagare.
- **Mentre è in eliminazione** il tasto «Riaccendi il sito» è bloccato.
- **Privacy:** `/privacy#eliminazione` e il punto 4 (per quanto tempo).
- **Super admin:** resta `admin.tenants.destroy`, che cancella subito (senza i 30 giorni).

## Magazzino live (16/12/2026, fase 7 del piano)
- **«🤔 Hai ancora questi?»** in `/magazzino/{slug}`: ogni settimana i prodotti non toccati da 7 giorni, con «✅ Sì», «❌ Finito» (pezzi a zero) e «Sì, li ho ancora tutti». Ogni modifica del negozio (a mano, Excel, file) vale come conferma (`prodotti_ricerca.confermato_il`). Dopo **60 giorni** senza conferma il prodotto scende nella ricerca del paese (`RicercaLocale::trovaIn`).
- **File sempre aggiornato**: il negozio incolla il link del suo Excel/CSV (Google Drive, Fogli Google, Dropbox, suo sito; `MagazzinoFile::normalizza`). Si legge subito e poi ogni notte alle 03:20 (`magazzino:notte`). Solo link https pubblici (niente rete interna). Si scollega con un tasto; i prodotti restano.
- **Codice a barre** (già c'era la fotocamera): se il codice è nuovo, il nome si scrive da solo da **Open Food Facts** (alimentari). Di notte, ai prodotti senza foto con codice a barre, la foto di Open Food Facts (massimo 100 a notte, citata sotto la foto in vetrina, CC BY-SA). La foto del negozio vince sempre; se il negozio la toglie, la notte non la rimette. `OPEN_FOOD_FACTS=false` spegne tutto.
- **Ponte con il gestionale** (fase 8): chiave personale in «🔌 Collega il gestionale», invio JSON o CSV a `POST /api/v1/{slug}/magazzino/ponte`. Formato per i tecnici: `docs/PONTE-MAGAZZINO.md`.
- Da fare con Max: leggere la foto del prodotto con l'IA (costo), il programmino da installare sul PC del negozio.

## Operatori e bot: Max Junior (18/12/2026, chiesto da Max)

- Un operatore (bot, es. Max Junior di Muse) lavora con una **chiave sua** (`/admin/operatori`, solo Max): solo le attività scelte, solo bozze, scadenza, revoca immediata. La chiave si vede una volta sola; si salva solo l'impronta.
- API in `/api/operatore/v1` (`app/Http/Controllers/Api/Operatore/OperatoreApiController.php`), documentata in **`docs/API-OPERATORE.md`**: attività, bozza del sito con l'IA nella lingua chiesta, promo in bozza, messaggi dei clienti, approvazioni.
- **Pubblicare e rispondere ai clienti passa sempre da Max**: `/admin/operatori/approvazioni` (`app/Support/Operatore/Approvazioni.php`). Approvando, Max pubblica come staff (niente credito scalato).
- Mai via API: pagamenti, rimborsi, prezzi, cancellazioni, invii a molti clienti. Dei clienti esce solo il nome di battesimo (niente email e telefono).
- Ogni chiamata nel registro `operatore_registro` (prima/dopo) e in «Attività clienti» (`operatore.*`).
- Attività di prova: `php artisan hub:operatore-prova` (`prova-max-junior`, fuori dalla ricerca). **Attività vere solo con il consenso del titolare e la privacy aggiornata** (le chat clienti sono private).
- Test: `tests/Feature/OperatoreApiTest.php`.

## Da fare dopo (idee di Max)

- **Pubblicità a pagamento (ads)**: comparire subito in alto nella bacheca degli annunci, delle promo o nella home. Non è ancora fatta; quando arriva va messa nei prezzi e nelle guide.

- Una chat per creare manifesti, volantini e biglietti da visita per l'offerta «1 €».
- Una pagina «Cosa puoi fare» su misura per i settori, se serve.

## Prima di consegnare

- **Test:** `php -d memory_limit=1G vendor/bin/phpunit`. Non usare `artisan test`: va in crash per la memoria.
- **Commit e push:** dopo ogni commit si fa subito `git push`.
- **Deploy:** solo con il «sì» esplicito di Max. Si fa da Plesk:
  1. Deployment → Deploy;
  2. Artisan → `optimize:clear`, `route:cache`, e `migrate --force` se ci sono migrazioni.

Vedi `docs/DEPLOY-PLESK.md`.

## Consenso di M 3.5, profilo completo, email di accesso, Max Junior con prodotti (20/12/2026)

- **Consenso Max Junior**: Max (super admin) lo dà dal suo account solo per le sue attività (`HUB_ATTIVITA_TITOLARE_MAX`, di base `m-35-srl,piramide35`), con registro di chi e quando. Per i clienti lo dà solo il titolare vero: nemmeno in «vista cliente». Versione nuova `2026-12-20` (anche prodotti/servizi): chi l'aveva dato prima rimette la spunta.
- **Dashboard di Max**: «Vista piattaforma · passa a:» con un tasto per ogni sua attività (vista cliente).
- **Profilo attività**: email per i clienti, WhatsApp, «Che cosa sei» (negozio, artigiano, professionista, studio medico, bar/ristorante/alloggio, ente/scuola/associazione), P.IVA o codice fiscale, PEC. Salvati in `settings`. A Max Junior arrivano solo i contatti pubblici.
- **Account → Accesso**: mostra l'email con cui si entra; si cambia con un codice di 6 cifre mandato alla nuova email (30 minuti, 5 tentativi). Attività, credito, token, consensi e Facebook restano. Con una Gmail si entra anche con «Continua con Google».
- **Max Junior**: bozze di prodotti e servizi con prezzo proposto (vedi `docs/API-OPERATORE.md`); il prodotto nasce solo col sì. Annunci, foto, loghi e magazzino ancora no.
- `php artisan hub:titolari {slug}`: chi entra in un'attività e se ha il consenso (sola lettura).

## Grafica nuova «Max Junior» (Max 19/12/2026)

Scelta di Max tra 3 proposte (tavola su claude.ai «3 proposte home app Hub Core (telefono)»): **app = C «Max Junior ti guida» con i colori di A**, **home pubblica = A con Max Junior**, B «Notte premium» solo come tema scuro facoltativo (non fatto).
- Colori: viola `#4c2fe0`, corallo `#ff5a3c` per l'azione principale, sfondo `#f6f5ff`, riquadri pastello. Tutto in `public/css/hub-ui.css` (blocco «TEMA 2026-12»), vale per `body.has-shell` e `body.hub-app`.
- Avatar: **sempre Max Junior seduto al PC che si muove** (`partials/max-junior-avatar`, video `max-junior-lavora-pc.mp4`, fotogramma `max-junior-pc.jpg`).
- Home dell'app (`app/partials/home-max-junior`): saluto, «N cose da fare oggi», 3 numeri veri (messaggi nuovi, promo attive, prodotti e servizi / annunci per i privati). **Visite al sito: non ancora** (serve il contatore senza cookie). Tasto fisso «Chiedi a Max Junior»; «Invia a Max» resta per scrivere al vero Max.
- Home pubblica: «Il tuo sito in 5 minuti. Lo scrive Max Junior.», tasto «Sito web a 1 €» (credito: **senza «+ IVA»**) e strada principale «Te lo facciamo noi: 50 € + IVA/anno» → `/appuntamento`; riga uguale nei prezzi.
- Accesso (`admin/login`) e scelta dell'attività (`app/index`) con Max Junior; admin di Max con la voce «Max Junior» (bozze da approvare).
- Nessun indirizzo cambiato: i collegamenti da piramide35.com e piramide35.com/app restano uguali.

## Correzioni dopo il controllo di Max Junior (Max 19/12/2026)

- **Lingua:** un account senza lingua salvata resta in italiano anche col browser in un'altra lingua (`Lingua::perRichiesta`); visitatori e ospiti appena creati usano la lingua del browser. Francese tutto col «vous».
- **Accesso:** lingue in alto, «Ciao! Entra e ti aiuto io.», Mostra/Nascondi password, aiuto per chi entra col cellulare, Privacy, Cookie, Condizioni, dati M 3.5 S.R.L.
- **Chat pubblica:** parte sempre chiusa (pillola «Max Junior»). Nell'app il tasto è «Aiuto» (guida + «Invia a Max»): **non** è Max Junior di Muse.
- **Consenso:** nella home dell'app la riga «Max Junior attivo / non attivo» porta a `admin.assistente-ia.show`.
- **Testi:** mai «Niente abbonamento» da solo: si scrive «Nessun canone mensile obbligatorio» e, vicino, che «Te lo facciamo noi» costa 50 € + IVA all'anno. Pacchetti: facoltativi, si rinnovano da soli finché non li fermi.
- **Te lo facciamo noi (Max):** lo fa Max di M 3.5 col suo team (non l'IA); prima bozza entro 3-5 giorni lavorativi dai materiali completi; compresi sito su inm35.it, spazio e mantenimento, grafica iniziale e 2 giri di modifiche, fino a 5 promo, 10 prodotti e 5 servizi, magazzino fino a 30 prodotti, assistenza di base; escluso il dominio personale (strada da 300 € in 3 rate).
- **Sito a 1 €:** si paga una volta sola, senza rinnovo. **I 15 € in regalo non scadono.**
- **Costi prima, con conferma:** lingue del sito, «Fatti trovare» (1 €) e «Traduci» (0,20 €, **senza «+ IVA»**: è credito) chiedono conferma col prezzo. Le lingue del sito dicono «Pronta · online col sito» se il sito non è online.
- **Token Max Junior:** saldo separato in «Pagamenti» (`App\Support\TokenMaxJunior`, tabella `token_max_junior`): 100 in regalo per attività verificata, 90 giorni; pacchetti 10 € = 100, 20 € = 220, 50 € = 600 (consigliata) **mostrati ma non in vendita** (`HUB_TOKEN_MJ_RICARICHE=false`) finché IVA e fatturazione non sono verificate. API: vedi `docs/API-OPERATORE.md`.
- **Home dell'app:** percorso in 3 passi (sito online → prima promo/annuncio → attiva Max Junior), si evidenzia solo il prossimo; i prodotti del magazzino contano nel terzo numero.
- **Grafica unica (pezzo 3):** il Magazzino usa il menu dell'app (barra in basso/laterale) e i colori viola al posto del verde; nel menu c'è «Magazzino» e «Aiuto e assistenza» (`feedback.show`, scrivi a Max). Nelle pagine interne c'è il tasto «Aiuto» in alto; nella home dell'app, sul telefono, «Aiuto» sta tra i tasti in alto (la pillola in basso resta solo sul computer). Le funzioni «Presto» non si vedono più nella griglia (restano quelle da sbloccare con un pacchetto).
- **Dashboard di Max (pezzo 4):** in `/admin` in alto «Oggi» mostra solo le cose da fare con un numero (ticket, richieste sito, appuntamenti da confermare, bozze ed errori di Max Junior, chiavi in scadenza, pagamenti non riusciti, problemi sui pagamenti protetti, annunci, chat segnalate, prenotazioni, ricerche senza risultato), le urgenti prima; poi i riquadri Soldi (credito dei clienti, ricariche e rimborsi 30 gg, «Te lo facciamo noi» da rinnovare, token), Attività (nuove 7 gg, da completare, ferme 30 gg) e Consensi Max Junior. Calcoli in `app/Support/AdminOggi.php`. Il registro `/admin/activity` ha filtri (attività, tipo, esito, date, parola) e copre email/telefoni e nasconde chiavi e token. «Listino prezzi» si apre in un'altra scheda.
- **Collega il tuo assistente IA (pezzo 5):** Profilo attività → «Collegamenti» (`/admin/tenants/{t}/collegamenti`). Per esperti: il titolare crea una chiave (7/30/90 giorni, massimo 3 attive) per il suo assistente IA; vale solo per la sua attività e solo per leggere e preparare bozze di sito/promo (`OperatoreToken::SCOPE_TITOLARE`, mai ticket/messaggi, pagamenti, prezzi, cancellazioni). La chiave si vede una volta sola. Le bozze arrivano nella stessa pagina e le approva il titolare; registro delle richieste e revoca immediata. Non serve il consenso a Max Junior (la chiave la crea il titolare) e non consuma i token di Max Junior. Tecnica: `operatori.tenant_id` (migrazione 2026_12_20_000002), il middleware limita sempre attività e permessi. Max Junior resta la strada consigliata (riquadro in cima alla pagina).

## Collaudo del 19/12/2026: correzioni piccole

- **Limite di richieste per indirizzo**: `throttle:N,M` ora conta ogni pagina per conto suo (`App\Http\Middleware\LimitePerIndirizzo`, alias `throttle` in `bootstrap/app.php`). Prima un solo contatore per utente valeva per tutte le pagine: dopo una chat o un import, ricarica e vetrina davano «Too Many Requests».
- **Import Excel**: una colonna «Cod. Articolo», «SKU», «EAN», «Rif.» non diventa più il nome del prodotto; tra «Descrizione» e «Articolo» vince «Descrizione» (`ListinoFile::indovinaColonne`).
- **Ricerca nel paese** (`RicercaLocale`): prima i prodotti col nome più vicino alla parola cercata («tasselli» → tasselli, non il tassellatore); ogni attività iscritta ha `indirizzo` e `mappa` (link «Portami lì»). Nella pagina `/cerca` i negozi mostrano l'orario («Aperto ora…») e «📍 Portami lì».
- **Logo**: se l'attività non ha un logo proprio vale il logo del sito creato con Max Junior (`TenantBrandManager::logoPath`); nell'app la scheda dell'attività mostra il logo invece della lettera.
- Home dell'app: «Pubblica la prima promo» apre la creazione guidata. Pagina della promo: niente «crea il sito» se il sito è già online; il codice WordPress/API solo per l'amministratore o chi ha il collegamento automatico.
- Ore nelle liste (attività, ticket, segnalazioni, feedback, prodotto del magazzino) in ora italiana.


## Vista cliente: «Passa alla tua attività» e «Prova come azienda» (19/12/2026, Max)

- Nell'admin, pagina «Oggi»: tasto **«👀 Passa alla tua attività»** → apre l'app di M 3.5 (slug in `HUB_ATTIVITA_DI_MAX`, di base `piramide35`) come la vede il titolare. Nella scheda di ogni cliente: **«👀 Prova come azienda»** fa lo stesso per quell'attività.
- In alto una striscia scura «Vista cliente · nome» con **«Torna al tuo admin»**, che riporta alla scheda del cliente.
- Non si cambia account: è sempre l'amministratore, con i poteri da amministratore in pausa solo nella sua sessione (`App\Support\VistaCliente`; `User::isSuperAdmin()` è falso, `belongsToTenant()` vero solo per quell'attività). Quello che fa lì (promo, prodotti…) è vero, come lo farebbe il titolare.
- Rotte: `POST /admin/vista-cliente/{tenant?}` (solo amministratore), `POST /vista-cliente/esci`. Test `VistaClienteTest`.

## Sistemazioni dopo il collaudo (19/12/2026, sera)

- **Vetrina**: accendendola, se non c'è ancora niente in vetrina ci vanno subito tutti i prodotti che si trovano (prima restava vuota, 404). Nel magazzino tasti «Metti tutti in vetrina» e «Togli tutti» (`POST /magazzino/{tenant}/vetrina/tutti/{metti|togli}`, `MagazzinoController::vetrinaTutti`).
- **Pagine di errore** proprie e tradotte: `resources/views/errors/` (403, 404, 419, 429, 500, 503) con Max Junior e i tasti «Vai alla home» / «Torna indietro». Pagina da sola, senza database.
- **App sul telefono**: nella testata della home restano lingua, «Messaggi clienti», «Aiuto»; Profilo, Attività, Admin ed Esci stanno in «⋯ Altro» (prima finivano fuori schermo). La bolla della chat e quella di Max Junior sono più piccole sotto i 400 px, salgono sopra i tasti fissi in basso e lasciano spazio in fondo alla pagina. La slitta di Natale passa sotto il menu.
- **Marchio**: dove lo vedono i clienti (menu, titoli delle pagine, piè del sito «Sito creato con l'IA di inm35.it», app installata, credito di benvenuto) si legge **inm35.it** invece di «Hub Core». Restano «Hub Core» le email, la privacy, le condizioni e le guide sui pagamenti: da decidere con Max.
- **`/elimina-account`**: pagina pubblica (Google Play) con i passi, il tasto per entrare e l'email per chi non riesce a entrare. Collegata dalla privacy.
- Piccole cose: tasto «🚀 Pubblica annuncio» nella pagina dell'annuncio in bozza; nei servizi il tasto dice «💬 Chiedi info su WhatsApp» o «📞 Chiama per info»; «sincronizzato automaticamente sul tuo sito»; con una sola attività `/app` entra subito nella sua home.
