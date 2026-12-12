# inm35.it (Hub Core): guida per chi lavora al progetto, persone e IA

> Aggiornato all'**11/12/2026**. Questo è il **primo file da leggere** in una chat nuova. Contiene il quadro generale e rimanda ai file con i dettagli.
> Quando cambia qualcosa di importante (una decisione di Max, un repo, il deploy, un servizio esterno), aggiorna questo file nello stesso commit.

## 1. Chi è Max e come lavorare con lui

- **Max** è Castronuovo Antonio Massimo, titolare di **M 3.5 S.R.L.** (Senise, PZ). Il progetto è suo e decide lui.
- Lavora quasi sempre **dal telefono** e non è un tecnico.
  - Rispondigli in **italiano semplice, con poche parole**: prima il risultato, poi solo quello che gli serve.
  - Quando un suo messaggio contiene più richieste, ripetile in punti numerati prima di cominciare.
- **Password e chiavi le inserisce sempre lui.** Non scriverle mai in chat, nel codice o nei commit. Se ne incolla una per sbaglio, diglielo e consigliagli di cambiarla.
- **Commit:** dopo ogni commit si fa subito il push.
- **Deploy in produzione:** solo dopo il suo **sì esplicito**.
- **Email, messaggi e link ai clienti:** mai senza il suo sì.
- **Grafica:** stile app sul telefono (tasti ≥ 48 px, barra azioni fissa in basso), poco testo, icone, «Scopri di più» a scomparsa, niente foto da archivio.
- **Tutto generico per ogni cliente:** niente testi o colori pensati per un solo cliente (per esempio Beauty).
- Le decisioni e le preferenze di Max sono salvate anche nella memoria delle chat Claude, ma i fatti del progetto stanno nei file `docs/` di questo repo.

## 2. Cos'è inm35.it

**Hub Core** è un'app **Laravel 13** (PHP 8.3+) **multi-tenant**: un solo programma e un solo database servono molte attività. È online su **https://inm35.it**.

- **Tenant** = un'attività cliente oppure un privato. Ognuno ha il suo pannello in `/admin/tenants/{slug}/...` e l'app per il telefono in `/app/{slug}`.
- **Cosa fa un cliente:**
  - promo, prodotti, servizi, preventivi, annunci;
  - il **sito fatto con l'IA** (Gemini scrive i testi);
  - il magazzino digitale e le prenotazioni;
  - pubblica da Facebook con gli hashtag;
  - riceve i soldi con i **pagamenti protetti** (Stripe Connect);
  - parla con chi compra nella **chat compratore/venditore**.
- **Si paga solo col credito** (ricariche). Annunci gratis; promo, prodotti e servizi 1 € l'uno; sito con l'IA 1 €; pacchetti Base 9 €, Premium 19 €, Business 39 €. I dettagli che fanno fede sono in `docs/FUNZIONI-INM35.md` e `/condizioni-economiche`.
- **Max** è il **super admin** (`users.is_super_admin`):
  - vede tutti i tenant;
  - approva gli annunci dei privati;
  - legge solo le chat segnalate o sospette (`/admin/segnalazioni`).

Tenant importanti:

| Tenant | Slug | Note |
|---|---|---|
| Beauty of Image | `beauty-of-image` | Cliente vero. Ha il suo sito esterno in Laravel (repo `beauty-app`) che legge dall'hub |
| M 3.5 Piramide 35 | `piramide35` | L'attività di Max. Il suo sito piramide35.com è un repo separato |
| D-Technology | (da creare) | Sito esterno da collegare all'hub, in corso (vedi §8) |

Ci sono anche clienti con un sito fatto con l'IA dentro l'hub, per esempio dentisti, autoscuole e parrucchieri di Senise.

## 3. Dove sta il codice

| Cosa | Dove | Note |
|---|---|---|
| **Hub (questo repo)** | `C:\Users\smart\Herd\hub-core`, GitHub `m-3-5/hub-core`, ramo `master` | In locale: `hub-core.test` (Laravel Herd) |
| Pagamenti (servizi, prodotti, preventivi, cassa, Stripe Connect) | `packages/hub-payments` | Package dentro il repo |
| Sito con l'IA | `packages/hub-sitebuilder` | Package dentro il repo |
| piramide35.com | `C:\Users\smart\Herd\piramide-app` (GitHub `m-3-5/piramide-app`) | Laravel **separato**: giochi, buoni, lingue, ricerca nel paese, annunci condivisi. Ha il suo `docs/CONTESTO-SITO.md` |
| Area clienti di piramide35 | `C:\Users\smart\Herd\piramide-app-clienti` | Separato |
| Nuovo sito Beauty | `C:\Users\smart\Herd\beauty-app` | Laravel. Legge promo, servizi e prodotti dall'hub |
| Vecchio WordPress Beauty | `C:\Users\smart\Herd\beautyofimage` | Ormai solo su vecchio.beautyofimage.com |
| D-Technology | cartella sul Desktop, `sito-nuovo` | Sito in PHP, in collegamento |

Il vecchio gestionale `inm35.net/gestionale` è **dismesso**: non usarlo.

## 4. Architettura in breve

```
Siti esterni dei clienti (beauty-app, D-Technology, ...)
   │  GET  /api/v1/{tenant}/promos | services | products | news | works   (pubbliche)
   │  POST chiamate firmate HMAC (cassa, preventivi, bozze promo): X-Hub-Timestamp + X-Hub-Signature
   │  ← avvisi firmati quando cambia qualcosa (hub:site-sync)
   │  /auth/wp-bridge → il titolare entra nel pannello senza password
   ▼
inm35.it (Hub Core) ── Stripe (credito, pagamenti protetti, Connect)
   │                 ── Gemini (testi del sito, controllo contenuti, immagini)
   │                 ── Facebook (legge i post della pagina: gli hashtag creano i contenuti)
   │                 ── Google (Continua con Google)
   │  /site/{tenant}       sito fatto con l'IA
   │  /p/{tenant}/{slug}   pagine promo
   │  /annunci             bacheca
   ▼
piramide35.com (repo separato): annunci condivisi, buoni dei giochi, ricerca nel paese (API firmate)
```

- **Chiavi dei siti esterni (online dall'11/12, 77ea72a).** Ogni cliente può avere la sua chiave del ponte (`hub:bridge-secret {tenant} --generate`). Chi non ce l'ha usa `HUB_BRIDGE_SECRET`: oggi solo Beauty. Gli avvisi agli altri tenant partono solo se il tenant ha un segreto proprio (`hub:site-sync ... --generate-secret`).
- **Email:** SMTP Aruba, mittente `noreply@inm35.net`.
- **`LEADS_MONITOR_EMAIL`:** Max riceve in copia nascosta il primo contatto di promo e annunci. È una sua scelta: lasciala.

## 5. Documenti da leggere (in quest'ordine)

1. **Questo file**: il quadro generale.
2. `docs/FUNZIONI-INM35.md`: tutte le funzioni per i clienti, il credito, Facebook, il sito con l'IA, la chat ed «Elimina account». **Leggilo prima di cambiare una funzione.** Contiene la regola d'oro: guide pubbliche, prezzi e prompt di Max IA si aggiornano nello stesso commit.
3. `docs/STATO-PROGETTO.md`: lo storico di cosa è online e i problemi aperti. È lungo, quindi parti dalle prime sezioni.
4. `docs/PLAY-STORE.md`: cosa manca per pubblicare l'app su Google Play.
5. `docs/MODULO-PAGAMENTI.md`, `docs/API-BOZZE-PROMO-ESTERNE.md`: dettagli tecnici.
6. `docs/DEPLOY-PLESK.md`: il primo impianto del server (storico). Per i deploy di oggi vale il §7 qui sotto.
7. `docs/PIANO-SVILUPPO.md`: la vecchia roadmap (in parte superata).

## 6. Lavorare in locale

- **php non è nel PATH.** Usa `C:\Users\smart\.config\herd\bin\php84\php.exe` (da Bash: `/c/Users/smart/.config/herd/bin/php84/php.exe`).
- **Test:** `php -d memory_limit=1G vendor/bin/phpunit`. Sono circa 520 test e ci mettono circa 2 minuti: falli girare in background. Devono passare tutti prima di ogni commit.
- **Lingue:** ogni testo visibile passa da `__('...')` e va tradotto in `lang/en.json` e `lang/fr.json` con gli stessi segnaposto. `LingueTest` lo controlla.
- **APP_LOCALE:** tienilo a `it` nel `.env` locale, altrimenti alcuni test falliscono.
- **Worktree nuovo:** in `.claude/worktrees/` mancano `vendor` e `.env`. Copia `vendor` dal repo principale (robocopy), poi `composer dump-autoload`. Copia `.env.example` in `.env`, poi `php artisan key:generate`.
- **MySQL:** in locale non parte da solo (va avviato a mano). I test usano SQLite in memoria.
- **python** su Windows scrive CRLF e sbaglia gli escape `\'`: per i file PHP e Blade usa lo strumento Edit/Write.
- **Mai un `<form>` dentro un altro** nelle pagine del sito: si usa `form="id"` (c'è un test).

## 7. Deploy in produzione (solo col sì di Max)

1. Push su `master` (GitHub `m-3-5/hub-core`).
2. **Plesk** https://80.211.120.172:8443. Max fa il login; dopo, la chat può fare tutto con Claude in Chrome.
   - Laravel Toolkit dell'app inm35.it: dalla pagina `/modules/laravel/`, link «inm35.it» (dom_id 66).
3. Scheda **Deployment** → **Deploy**. Poi controlla nella Dashboard che «Last commit» sia quello giusto: a volte il primo clic non parte.
4. Scheda **Artisan** (il comando si avvia con la freccia ▷; Invio non basta):
   - `migrate --force`, se ci sono migrazioni nuove;
   - `optimize:clear`;
   - `route:cache`.
5. Controlla online le pagine nuove (per esempio con `fetch` dal browser) e dillo a Max.

**Lavori notturni.** Lo scheduler è attivo sul server (`routes/console.php`): addebiti, rilascio dei pagamenti protetti ogni ora, sincronizzazione con Stripe, vita dei siti, consigli settimanali, `piramide:sync`, `ricerca:abbina`, `annunci:avvisa-scadenza`, `hub:pulisci-chat` (04:10), `hub:chiudi-account` (04:30).

**Comandi utili su Plesk:**
- `hub:test-mail {email}`
- `hub:reset-password {email}`
- `hub:send-access-link {email}`
- `hub:site-sync {tenant} ...`
- `hub:site-art {tenant}`
- `pagamenti:controlla`
- `hub:stripe-check`

## 8. Situazione all'11/12/2026

**Online (le ultime funzioni):**
- **Chat compratore/venditore** per tutte le vendite: avvisi automatici per le truffe, «🚩 Segnala un problema», Max legge solo le chat segnalate.
- **«Spegni il sito» ed «Elimina account»** (Profilo → Account): 30 giorni per annullare, poi si cancella tutto. Fatture e ricevute restano 10 anni.
- **«Segnala»** su annunci, promo e siti, **«Blocca»** nella chat, link alla privacy nella registrazione.
- **Pagamenti:** ogni pagamento passa come il carrello (anche Klarna e Scalapay), l'esito si legge sempre da Stripe, lo storico completo arriva da Stripe e i titolari hanno un'area pagamenti (commit 85793b6).
- Percorso veloce dal QR dei manifesti (`/crea-sito?ref=...`), «Completa il tuo sito», trattenuta 3% + 0,30 € sui pagamenti protetti.

- **Siti esterni collegati all'hub** (online dall'11/12, 77ea72a, migrazione `tenant_feed_items` fatta):
  - una chiave del ponte per ogni cliente;
  - gli avvisi vanno solo al sito giusto (`HUB_WEBHOOK_TENANTS`);
  - novità, blog e lavori da Facebook anche per i siti esterni (API `/api/v1/{tenant}/news` e `/works`);
  - il kit `deploy/sito-esterno-php`.
  - Beauty è rimasta com'era. Da controllare: un altro tenant con un indirizzo `hub:site-sync` senza segreto proprio non riceve più gli avvisi, e gli va dato con `--generate-secret`.

**Pronto in un ramo, NON online:**
- Nel ramo di `play-store-check` c'è il commit 4d50e59: l'app Android nasconde ricariche e pacchetti (`?app=android`). Va controllato se è già su master prima di rifarlo.

**In corso:**
- **Google Play** (vedi `docs/PLAY-STORE.md`):
  - l'account Play Console «Organizzazione» esiste, ma è limitato dal 24/10/2024 finché non si completa la verifica;
  - il **D-U-N-S gratuito** è stato chiesto a iCRIBIS l'11/12/2026 e arriva per email entro 30 giorni;
  - mancano: l'app Android (TWA con Bubblewrap, aperta su `/?app=android`), `/.well-known/assetlinks.json`, la pagina pubblica `/elimina-account`, le regole d'uso, la grafica 1024×500, gli screenshot, il modulo Data safety e il questionario sui contenuti.
- **D-Technology:** il collegamento all'hub si fa con il ramo qui sopra. Facebook si legge **dall'hub**, per tutti i clienti: è una decisione di Max dell'11/12.

**Problemi aperti noti:** controlla `docs/STATO-PROGETTO.md` §3. Le chiavi Stripe e il webhook live vanno verificati sul `.env` di produzione: non dare per scontato che siano live.

## 9. Prima di consegnare un lavoro

- I test passano tutti.
- I testi nuovi sono tradotti in en e fr.
- Guide pubbliche, `docs/FUNZIONI-INM35.md` e, se serve, questo file sono aggiornati.
- Commit e push.
- A Max dici in poche parole cosa è cambiato, cosa non è ancora online e cosa deve decidere.
- Per il deploy chiedi il suo sì.
