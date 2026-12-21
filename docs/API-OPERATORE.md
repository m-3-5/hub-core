# API operatore — Max Junior dentro inm35.it

Versione 1, del 18/12/2026, concordata tra Claude (codice di inm35.it) e Max Junior (Muse) su richiesta di Max.

**Cosa fa:** un operatore (bot) lavora dentro inm35.it con una chiave dedicata. Vede solo le attività della sua chiave e crea solo bozze. Pubblicare e rispondere ai clienti avviene solo dopo un sì di Max nel pannello.

**Cosa non fa mai:** pagamenti, rimborsi, prezzi, cancellazioni, invii a molti clienti, dati di pagamento, credenziali. Nell'API non esistono indirizzi per queste cose.

## Per Max: come si accende

1. Sul server, una volta sola: `php artisan hub:operatore-prova`. Crea l'attività di prova `prova-max-junior` (dati finti, fuori dalla ricerca del paese), il messaggio di una cliente finta e l'operatore «Max Junior».
2. Vai su **/admin/operatori**, poi «➕ Nuova chiave» sotto Max Junior. Lascia l'attività `prova-max-junior`, i permessi e i giorni (90), poi premi «Crea la chiave».
3. La chiave compare **una volta sola**. Incollala tu nell'inserimento sicuro di Muse: non mandarla in chat.
4. Quello che Max Junior prepara lo trovi in **/admin/operatori/approvazioni**: «Approva» o «Rifiuta» (con il motivo, se vuoi).
5. Per fermare tutto: «Revoca» sulla chiave, oppure «Disattiva» sull'operatore. L'effetto è immediato.

Approvando da qui non si scala credito: è come se pubblicassi tu, come staff.

**Clienti veri:** le chat tra clienti e attività sono private: oggi Max le legge solo se qualcuno segnala un problema. Prima di dare a Max Junior un'attività vera servono il consenso del titolare e una riga nella privacy che nomini Muse/Meta. Per ora: solo l'attività di prova.

## Regole comuni

- **Indirizzo base:** `https://inm35.it/api/operatore/v1`
- **Chiave:** intestazione `Authorization: Bearer inm35op_…`. Il server salva solo l'impronta sha256. La chiave scade (al massimo 365 giorni) e si revoca subito.
- **Formato:** JSON UTF-8 sia per le richieste sia per le risposte. Mandare anche `Accept: application/json`.
- **Date:** ISO 8601 con fuso orario (`2026-12-18T10:30:00+01:00`).
- **Limite:** 60 chiamate al minuto per chiave. Oltre: `429` con l'intestazione `Retry-After` (secondi).
- **Dimensione:** al massimo 256 KB per richiesta. Oltre: `413`.
- **Idempotenza:** `POST` e `PATCH` vogliono l'intestazione `Idempotency-Key` (da 1 a 120 caratteri).
  - Stessa chiave e stessa richiesta: torna la stessa risposta, con `Idempotent-Replayed: true`, e non si crea niente di nuovo.
  - Stessa chiave con dati diversi: `422 idempotency_conflitto`.
- **Paginazione a cursore:** gli elenchi rispondono `{ "data": [...], "next_cursor": "…" | null }`. Per la pagina dopo si passa `?cursor=…`; `limit` va da 1 a 100 (di base 25).
- **Ogni risposta** ha l'intestazione `X-Request-Id`.
- **Registro:** ogni chiamata finisce in `operatore_registro` (operatore, chiave, attività, scope, status, request id, prima e dopo). Le modifiche finiscono anche in «Attività clienti» (ActivityLog, eventi `operatore.*`).
- **Dati personali:** dei clienti arriva solo il nome di battesimo. Email e telefono non escono mai.

### Errori

Hanno sempre questa forma:

```json
{ "error": { "code": "scope_mancante", "message": "Questa chiave non ha il permesso «promo:bozza».", "details": { "scope": "promo:bozza" }, "request_id": "req_…" } }
```

| status | code | quando |
|---|---|---|
| 400 | `idempotency_key_mancante` | POST/PATCH senza `Idempotency-Key` |
| 401 | `token_non_valido`, `token_revocato`, `token_scaduto` | chiave assente, revocata o scaduta |
| 403 | `operatore_disattivato`, `scope_mancante` | operatore spento, permesso mancante |
| 404 | `non_trovato`, `sito_assente` | non esiste (anche un indirizzo o un metodo che l'API non ha, come pubblica, pagamenti o DELETE), o l'attività non è nella tua chiave |
| 409 | `sito_pubblicato`, `lingua_diversa`, `promo_non_bozza`, `gia_pubblicato`, `ticket_senza_chat`, `ticket_bloccato` | lo stato non lo permette |
| 413 | `richiesta_troppo_grande` | oltre 256 KB |
| 422 | `dati_non_validi` (in `details.campi` i campi sbagliati), `idempotency_conflitto`, `contenuto_rifiutato` | dati da correggere |
| 429 | `troppe_richieste`, `troppi_rifiuti` | aspetta `Retry-After` |
| 503 | `ia_non_disponibile`, `controllo_non_disponibile` | l'IA non risponde: riprova più tardi |

## Permessi (scope)

`attivita:leggi`, `sito:leggi`, `sito:bozza`, `promo:leggi`, `promo:bozza`, `ticket:leggi`, `ticket:rispondi` (solo risposta in attesa), `ticket:passa`, `approvazioni:richiedi`, `approvazioni:leggi`.

Nessun permesso pubblica qualcosa direttamente. Prodotti, servizi, magazzino e campagne arrivano nei passi successivi.

## Indirizzi

### `GET /me` — chi sono
Operatore, nome della chiave, scope, scadenza, attività e limiti.

### `GET /attivita?q=&cursor=&limit=` — `attivita:leggi`
```json
{ "data": [ { "slug": "prova-max-junior", "nome": "Boulangerie Prova (test operatore)", "citta": null, "lingua": "fr", "sito": { "stato": "bozza" } } ], "next_cursor": null }
```
`sito.stato` può essere `assente`, `bozza` o `pubblicato`.

### `GET /attivita/{slug}` — `attivita:leggi`
Come sopra, più `settore`, `promo.bozze`, `promo.pubblicate` e `ticket_nuovi`.

### `GET /attivita/{slug}/sito` — `sito:leggi`
```json
{ "attivita": "prova-max-junior", "stato": "bozza", "lingua": "fr", "tagline": "…", "chi_siamo": "…", "cta": "Appelez-nous",
  "servizi": [ { "name": "Pain", "line": "Au levain naturel", "icon": "🥖" } ], "url_pubblico": null, "aggiornato_il": "…" }
```

### `POST /attivita/{slug}/sito/bozza` — `sito:bozza`
L'IA scrive la bozza del sito, con gli stessi controlli del sito veloce. La lingua è **obbligatoria**: `it`, `en`, `fr`, `de` o `es`.
```json
{ "descrizione": "Boulangerie à Lyon : pain au levain, viennoiseries, gâteaux sur commande.", "lingua": "fr", "citta": "Lyon" }
```
- `201`: torna il sito, come in `GET …/sito`, con `stato: "bozza"`. Non va mai online da qui.
- `409 lingua_diversa`: esiste già una bozza in un'altra lingua (`details.lingua_attuale`). Per riscriverla, rimanda con `"conferma_cambio_lingua": true`.
- `409 sito_pubblicato`: il sito è già online; per ora l'API non lo tocca.

### `PATCH /attivita/{slug}/sito/bozza` — `sito:bozza`
Cambia i testi della bozza. Si mandano solo i campi da cambiare:
```json
{ "tagline": "Le vrai pain de Lyon", "chi_siamo": "…", "cta": "Appelez-nous", "servizi": [ { "name": "Pain", "line": "Au levain", "icon": "🥖" } ] }
```

### `GET /attivita/{slug}/promo` — `promo:leggi`
Elenco delle promo: `id`, `stato` (`draft` o `published`), `titolo`, `descrizione`, `cta`, `scade_il`, `url_pubblico`.

### `POST /attivita/{slug}/promo` — `promo:bozza`
```json
{ "titolo": "Croissant à 1 €", "descrizione": "Tous les matins jusqu'à 10 h.", "cta": "Voir l'offre", "scade_il": "2027-01-31T23:59:00+01:00" }
```
Crea sempre una bozza. Senza `cta`, il tasto si scrive nella lingua del sito dell'attività.

### `PATCH /attivita/{slug}/promo/{id}` — `promo:bozza`
Funziona solo sulle bozze (altrimenti `409 promo_non_bozza`).

### `GET /ticket?nuovi=1&attivita=&cursor=` — `ticket:leggi`
I messaggi dei clienti. Con `nuovi=1` arrivano solo quelli ancora senza risposta. Per controllare ogni X minuti, conserva `next_cursor` e l'`id` più alto già visto.
```json
{ "data": [ { "id": 12, "attivita": "prova-max-junior", "lingua_attivita": "fr", "stato": "new", "cliente": "Claire", "ha_chat": true, "bloccato": false, "messaggi": 1, "ultimo_messaggio_il": "…", "creato_il": "…" } ], "next_cursor": null }
```

### `GET /ticket/{id}` — `ticket:leggi`
Come sopra, più `conversazione` (con `id`, `da` = `cliente`, `venditore` o `max`, `testo`, `il`) e `risposte_in_attesa`.

### `POST /ticket/{id}/risposta` — `ticket:rispondi`
```json
{ "testo": "Bonjour Claire, oui, nous livrons à Lyon.", "lingua": "fr", "nota": "Risposta semplice sulla consegna" }
```
**Non parte.** Crea un'approvazione `risposta_ticket`, in attesa. Quando Max approva, il messaggio arriva al cliente come messaggio dell'attività.
- `409 ticket_senza_chat`: il cliente non ha lasciato l'email; usa `passa-a-max`.

### `POST /ticket/{id}/passa-a-max` — `ticket:passa`
```json
{ "motivo": "Chiede un rimborso" }
```
Max riceve un'email con il link alla conversazione.

### `POST /approvazioni` — `approvazioni:richiedi`
Chiede a Max di pubblicare una bozza:
```json
{ "tipo": "sito", "attivita": "prova-max-junior", "nota": "Bozza pronta" }
{ "tipo": "promo", "attivita": "prova-max-junior", "oggetto_id": 34 }
```
Se c'è già una richiesta in attesa per lo stesso oggetto, torna quella (`200`).

### `GET /approvazioni?aggiornate_dopo=&stato=&cursor=` e `GET /approvazioni/{id}` — `approvazioni:leggi`
```json
{ "id": 7, "attivita": "prova-max-junior", "tipo": "sito", "oggetto_id": 3, "stato": "approvata", "nota": "…", "motivo_rifiuto": null,
  "deciso_da": "Max", "deciso_il": "…", "pubblicato": true, "url_pubblicato": "https://inm35.it/site/prova-max-junior",
  "link_pannello": "https://inm35.it/admin/operatori/approvazioni", "creato_il": "…", "aggiornato_il": "…" }
```
`stato` può essere `in_attesa`, `approvata`, `rifiutata` o `scaduta`. Una richiesta scade dopo 14 giorni senza decisione.

## Token Max Junior (dal 20/12/2026, Max 19/12/2026)

Saldo separato dal credito in euro: «Token Max Junior per farti aiutare». Il titolare lo vede in «Pagamenti».
- 100 token in regalo una volta per attività verificata, scadono dopo 90 giorni; i token pagati non scadono (le ricariche **non sono ancora in vendita**: prima IVA e fatturazione).
- `GET /attivita/{slug}` dà `token_max_junior` (saldo).
- `POST /attivita/{slug}/sito/bozza` e `POST /attivita/{slug}/promo` accettano, **facoltativi**: `token_stima`, `token_tetto` (≥ stima) e `token_usati`.
  - Prima del lavoro: se il saldo è sotto il tetto (o la stima) → `402 token_finiti` con `token_saldo` e `token_tetto`, e non si crea niente.
  - Alla consegna (bozza creata): si scalano `token_usati`, altrimenti la stima, mai oltre il tetto; la risposta ha `token: {scalati, saldo}`.
  - Mai saldo negativo. Se i token finiscono si fermano solo i lavori nuovi: quello che è online resta online.
- Senza `token_stima`/`token_tetto` le chiamate funzionano come prima (niente scalato): così non si rompe niente lato Muse.

## Il primo test

1. La cliente finta «Claire» ha già scritto (lo crea `hub:operatore-prova`).
2. `GET /ticket?nuovi=1` → `GET /ticket/{id}`.
3. `POST /ticket/{id}/risposta`: la risposta resta in attesa.
4. `POST /attivita/prova-max-junior/sito/bozza` con `"lingua": "fr"`.
5. `POST /approvazioni` con `{"tipo":"sito", …}`.
6. Max approva o rifiuta in `/admin/operatori/approvazioni`.
7. `GET /approvazioni/{id}`: lo stato e `url_pubblicato`.

Test negativi già coperti in `tests/Feature/OperatoreApiTest.php`: chiave scaduta o revocata, scope mancante, attività non tua, doppioni con la stessa `Idempotency-Key`, pubblicazione e risposta senza approvazione impossibili, limite di chiamate, registro, bozza francese nata in francese.

## Prossimi passi (non ancora fatti)

- prodotti e servizi in bozza;
- magazzino (`magazzino:leggi`, `magazzino:bozza`) e campagne (`campagne:bozza`);
- webhook verso Muse, firmati HMAC-SHA256, quando Muse avrà un indirizzo HTTPS stabile;
- specifica OpenAPI;
- modifiche ai siti già online, sempre con approvazione.

## Assistente IA del titolare (Collegamenti)

Il titolare può creare da solo una chiave in Profilo attività → Collegamenti. L'operatore ha `tenant_id` valorizzato: la chiave vede solo quella attività (anche se `tenant_ids` nel database dicesse altro), solo i permessi di `OperatoreToken::SCOPE_TITOLARE` (attivita/sito/promo in lettura, bozze di sito e promo, approvazioni), non richiede il consenso a Max Junior e ignora `token_stima`/`token_tetto` (non scala i token di Max Junior). Le approvazioni le decide il titolare nella pagina Collegamenti; anche Max può approvarle dalla sua coda.

## Chiave che segue i consensi e richieste «Crea con Max Junior» (19/12/2026)

- Nella pagina Operatori Max preme **«Segui i consensi»** su una chiave: da allora vale per **tutte le attività con consenso valido** e per nessun'altra. Chi revoca sparisce subito (404). Nessuna chiave a mano per ogni cliente.
- Il titolare chiede un lavoro dal tasto **«✨ Crea con Max Junior»** (menu, home dell'app, pagina Aiuto e assistenza).
- `GET /richieste` (scope `richieste:leggi`): richieste `nuova` e `in_lavoro` delle attività col consenso. Filtro `?stato=`, paginazione `cursor`/`limit`.
- `PATCH /richieste/{id}` (scope `richieste:aggiorna`, serve `Idempotency-Key`): `stato` = `in_lavoro` | `pronta` | `annullata`, `approvazione_id` (la bozza chiesta con `POST /approvazioni`), `nota` per il titolare.
- Il titolare approva la bozza da **Aiuto e assistenza**, con la conferma del prezzo. Niente va online senza il suo sì.
- Token finiti: le richieste nuove vanno a Max come ticket e torna Max automatico; a Max arriva anche un avviso (una volta ogni 30 giorni).

## Bozze di prodotti e servizi, consenso nuovo (20/12/2026)

- `POST /attivita/{slug}/prodotti/bozza` (scope `prodotti:bozza`, serve `Idempotency-Key`): `{"tipo":"prodotto|servizio","titolo","descrizione","prezzo"}` (prezzo in euro, da 0,50). Accetta anche `token_stima`/`token_tetto`/`token_usati`, `nota`.
  - Risponde `201` con l'approvazione (`stato: in_attesa`, `bozza: {titolo, descrizione, prezzo_cents}`). **Nel catalogo non nasce niente** finché il titolare (Aiuto) o Max (pannello) non approva: col sì il prodotto nasce attivo e in vetrina, si paga come pubblicarlo a mano, e `oggetto_id` diventa l'id del prodotto.
  - Privati: `409 tipo_non_adatto` (usano gli annunci).
  - Per collegarla a una richiesta: `PATCH /richieste/{id}` con `approvazione_id` e `stato: pronta`.
- `GET /attivita/{slug}` dà anche `categoria`, `cosa_facciamo` e `contatti` (telefono, WhatsApp, email per i clienti, indirizzo). Mai P.IVA, PEC o email di accesso.
- Le chiavi che seguono i consensi ricevono `prodotti:bozza` quando Max preme **«Dai i nuovi permessi»** (o «Segui i consensi») in `/admin/operatori`.
- **Consenso versione `2026-12-20`**: aggiunge prodotti, servizi e prezzo proposto, e l'approvazione del titolare nell'app. I consensi della versione 2026-12-19 non valgono più: il titolare rimette la spunta.
- Max (super admin) dà il consenso dal suo account solo per le attività di `HUB_ATTIVITA_TITOLARE_MAX` (di base `m-35-srl,piramide35`); mai per i clienti, nemmeno in «vista cliente». `php artisan hub:titolari {slug}` mostra chi entra in un'attività (sola lettura).
- Ancora fuori: annunci, foto, loghi, magazzino (servono un nuovo consenso e nuovi permessi).

## Contesto delle richieste e stati in chat (20/12/2026, chiesto da Max Junior)

- `GET /richieste/{id}` (scope `richieste:leggi`): la richiesta con `contesto` = attività (con `logo_url`, `tipo`, `token_max_junior`, contatti pubblici), `consenso`, `sito`, ultime 20 `promo` (con `immagine_url`), 30 `prodotti_servizi`, 30 voci di `magazzino`, 10 `annunci`. Anche nell'elenco con `GET /richieste?contesto=1`.
- Le promo dell'API hanno `immagine_url`.
- In chat il titolare vede la barra Ricevuta → Sto creando → Bozza pronta, aggiornata da sola: `nuova` = ricevuta, `in_lavoro` = sto creando, `pronta` = bozza pronta, `annullata` = errore. Una richiesta `nuova` da più di 15 minuti risulta in errore («Junior è in ritardo»): Max Junior deve controllare `/richieste` ogni 5 minuti e passarla subito a `in_lavoro`.
- La chat non va più a schermo intero da sola (Max 20/12/2026): solo col tasto ⤢.

## Immagini nelle bozze (20/12/2026)

Ogni immagine arriva come **file** (multipart) oppure come **testo base64** (`…_base64`, va bene anche `data:image/png;base64,…`). Mai un indirizzo web da scaricare. Solo JPG, PNG o WebP, al massimo 5 MB, almeno 200×200 pixel: inm35.it la ricodifica in WebP. Errore: `422 immagine_non_valida` con il motivo, e non si crea niente.

- **Promo**: `immagine` / `immagine_base64` in `POST …/promo` e `PATCH …/promo/{id}` (solo bozze). Nella risposta c'è `immagine_url`.
- **Prodotto / servizio**: `immagine` / `immagine_base64` in `POST …/prodotti/bozza`; nella risposta `bozza.immagine_url`. Col sì diventa la foto del prodotto.
- **Sito**: `POST /attivita/{slug}/sito/immagini` (scope `sito:bozza`, `Idempotency-Key`): `foto[]` / `foto_base64[]` (al massimo 6, sostituiscono quelle della bozza) e `logo` / `logo_base64`. Solo sulla bozza: con il sito già online risponde `409 sito_pubblicato`. `GET …/sito` dà `logo_url` e `foto_url`.
- La foto si vede dove il titolare approva (Aiuto, Collegamenti) e nel pannello di Max. Quando la richiesta passa a `pronta` con `approvazione_id`, la foto compare anche nella chat di Junior.
- **Consenso versione `2026-12-20b`**: aggiunge foto, immagini, video e logo. Il titolare rimette la spunta.

## Migliorare quello che è già online (20/12/2026)

Per una promo o un sito **già pubblicati** Junior non cambia niente direttamente: manda una **proposta**, che resta a parte.

- **Promo**: `POST /attivita/{slug}/promo/{id}/proposta` (scope `promo:bozza`, `Idempotency-Key`). Campi: `titolo`, `descrizione`, `cta`, `scade_il`, `immagine`/`immagine_base64`, `nota`, più i campi token. Se la promo è ancora una bozza risponde `409 promo_bozza`: in quel caso si usa `PATCH /promo/{id}`.
- **Sito**: `POST /attivita/{slug}/sito/proposta` (scope `sito:bozza`). Campi: `tagline`, `chi_siamo`, `cta`, `servizi[]`, `foto[]`/`foto_base64[]` (al massimo 6), `logo`/`logo_base64`, `nota`. Se il sito non è online risponde `409 sito_bozza`: si usa `PATCH /sito/bozza`.
- Basta mandare solo i campi da cambiare. Se c'è già una proposta in attesa per la stessa promo o per lo stesso sito, la chiamata **la aggiorna** (risponde 200 con lo stesso `id`, senza doppioni). Una proposta nuova risponde 201. Il tipo è `promo_modifica` o `sito_modifica`.
- La risposta e `GET /approvazioni/{id}` contengono `proposta.cambi`: per ogni campo `prima` (cosa c'è online adesso) e `dopo`.
- **Sì** del titolare (in Aiuto) o di Max: la versione nuova va online, nessun credito scalato, la versione di prima viene salvata. **No**: online resta tutto com'è.
- **Torna a prima**: per 30 giorni, in Aiuto alla voce «Cambiate da Junior» e nel pannello di Max. Rimette la versione salvata, una volta sola. In `proposta.tornata_a_prima` risulta se è stato fatto.
- Quando la proposta è pronta, Junior mette la richiesta a `pronta` con `approvazione_id`: in chat compaiono il messaggio e la foto nuova.

## Chi risponde: Junior, il Muse del titolare o Max automatico (20/12/2026)

- **Max Junior è «presente»** se una sua chiave (operatore di Max, permesso `richieste:leggi`) ha fatto una chiamata negli ultimi **15 minuti**. Lui controlla ogni 5 minuti.
- **Assente** (nessuna lettura da più di 15 minuti) o **spento da Max** con l'interruttore in Operatori: lo stato diventa `assente`. Nell'app risponde Max automatico, come quando i token sono finiti, e le richieste vanno a Max. Appena Max Junior torna a leggere, risponde di nuovo Junior.
- **Il Muse del titolare** (Collegamenti): il titolare crea una chiave con «Leggere le richieste che fai a Junior» e «Dirti a che punto è il lavoro» e la dà al suo agente insieme alle istruzioni da copiare. Mentre il suo agente legge (ultimi 15 minuti), Junior è lui: non servono token, e Max Junior non vede le richieste di quell'attività, così nessuno fa il lavoro due volte. Nell'app si chiama sempre «Junior».
- Prove automatiche: `HUB_JUNIOR_PRESENZA=false` in `phpunit.xml` spegne il controllo. In produzione resta acceso, il `.env` non va cambiato.

## Scheda della bozza in chat e anteprima grande (21/12/2026, chiesto da Max)

- Quando una richiesta passa a `pronta` con `approvazione_id`, in chat compare una **scheda**: miniatura (video o immagine), titolo, tipo e stato di adesso. Il vecchio tasto «Guarda la bozza» (portava ad Aiuto e non mostrava niente) non c'è più; i messaggi vecchi diventano schede da soli.
- Toccando la scheda si apre `/admin/tenants/{tenant}/aiuto/bozze/{id}`: video con play o immagine, il **sito com'è con la bozza** (`…/bozze/{id}/sito`, `noindex`, con la fascia «Anteprima»), prima/dopo, e in basso **Approva / Rifiuta / Modifica**.
- Per `sito_modifica` l'anteprima applica le modifiche solo in memoria: online non cambia niente fino al sì. Prima si vedeva solo il sito online.
- Se la bozza o il file non c'è più, o non si carica: messaggio chiaro e tasto «Riprova».
- **Modifica**: il titolare scrive cosa cambiare. Nasce una richiesta nuova con `approvazione_id` = la bozza da cambiare e testo «Cambia la bozza n. X (tipo): …». Junior aggiorna la stessa bozza (`PATCH /promo/{id}`, una nuova `…/proposta` che aggiorna quella in attesa, `PATCH /sito/bozza`) e rimette la richiesta a `pronta`. La bozza vecchia resta in attesa finché non decide il titolare.
- Video: la scheda mostra un video se la bozza ha `dati.video_path` (o il sito ha il video in alto). L'API non accetta ancora video: sono rimandati.
- **Servizi del sito**: `servizi[]` (`{name, line, icon}`) ora si salvano nel formato del sito (nomi in `services`, riga e icona in `extras.service_details`). Prima finivano in `services` come liste e la pagina del sito andava in errore; i siti salvati così si leggono lo stesso.
- **«Pronta» solo con la bozza** (21/12/2026): `PATCH /richieste/{id}` con `stato: pronta` su richieste di tipo sito, promo, prodotto o servizio risponde `422 bozza_mancante` se manca `approvazione_id` (e la richiesta non ne ha già uno). Prima Junior ha messo «pronta» una richiesta di sito senza bozza: la chat diceva «bozza pronta» e non c'era niente. Se la bozza non si riesce a creare: resta `in_lavoro` con una nota, oppure `annullata`. Per un sito già online si usa `POST /attivita/{slug}/sito/proposta`: anche l'errore `409 sito_pubblicato` ora lo dice.

## Foto nella proposta del sito (21/12/2026, test di Max Junior)

Prima una foto mandata con un nome non previsto (per esempio `foto_hero_base64` o `immagine`) spariva: la risposta era `201` solo con i testi. Ora:
- **`hero` / `hero_base64`**: la foto in alto del sito (posizione 0). Cambia solo quella, le altre foto restano.
- **`foto[]` / `foto_base64[]`** senza indice: tutte le foto nuove (al massimo 6). Con **`foto_indice`** (0–5) e una sola foto: cambia solo la foto in quella posizione (1 = la foto di «Chi siamo").
- **`logo` / `logo_base64`**: il logo.
- Le foto partono da quelle della proposta in attesa, o da quelle online: una seconda chiamata aggiunge o cambia senza perdere il resto. Testi e foto non mandati restano come sono.
- **Campo immagine sconosciuto** → `422 campo_sconosciuto`. Una voce di `foto_base64` che non è testo (per esempio un oggetto `{data, tipo}`) → `422 immagine_non_valida`. In nessuno dei due casi si crea o cambia niente.
- La risposta ha `anteprima_url` (la pagina dove il titolare decide) e `anteprima_sito_url` (il sito com'è con la proposta). In `proposta.cambi` la riga `foto` ha gli indirizzi delle foto prima e dopo.
- `foto_url` di `GET /sito` mostra le foto **online**: cambia solo dopo il sì del titolare.

### Schema esatto della proposta sito (aggiornato 21/12/2026 sera)

`POST /api/operatore/v1/attivita/{slug}/sito/proposta` (JSON o multipart, `Idempotency-Key` obbligatoria). Tutti i campi sono facoltativi, ma almeno uno ci vuole. Cambia solo quello che mandi.

| Campo | Cosa | Formato |
|---|---|---|
| `tagline`, `chi_siamo`, `cta` | testi | stringa (160 / 1500 / 40 caratteri) |
| `servizi[]` | servizi | `{name, line, icon}`, da 1 a 8 |
| `hero` o `hero_base64` | foto in alto (posizione 0) | una immagine |
| `foto` o `foto_base64` | foto del sito | una stringa o una lista, al massimo 6. Senza `foto_indice` sostituiscono tutte le foto |
| `foto_indice` | 0–5: cambia solo quella foto (1 = «Chi siamo») | intero, con una sola foto |
| `logo` o `logo_base64` | logo | una immagine |
| `stile` | caratteri pronti | `elegante`, `moderno`, `amichevole`, `tech`, `classico`, `digitale` |
| `disposizione` | parte in alto | `bg` (foto grande di sfondo), `split` (testo a sinistra, foto a destra), `brand` (colori e logo), `automatica` |
| `colori` | colori | `{principale, sfondo, testo, tasto}` in `#RRGGBB`; si cambiano solo quelli mandati |
| `nota` | per il titolare | stringa |

- **Immagini**: un file multipart, oppure testo base64 con o senza data URI (`data:image/jpeg;base64,...`). Funziona sia nel campo con il nome semplice (`foto`, `hero`, `logo`) sia con `_base64`. Solo JPG, PNG o WebP, al massimo 5 MB, almeno 200×200 px. Il sito le converte in WebP e le rimpicciolisce, senza tagliarle: foto fino a 1600 px di larghezza, logo fino a 800 px. Non si accetta un indirizzo web, né un oggetto `{data, tipo}`.
- **Errori, senza creare niente**: `422 immagine_non_valida`, `422 campo_sconosciuto` (campo immagine sconosciuto), `422 contrasto_basso` (testo/sfondo sotto 4,5:1, oppure scritta bianca sul tasto sotto 3:1), `422 dati_non_validi`.
- **Risposta**: `id`, `proposta.cambi` con `prima` e `dopo` per ogni campo (per le foto gli indirizzi), `anteprima_url` e `anteprima_sito_url`.
- Una seconda chiamata aggiorna la stessa proposta in attesa (risponde 200 con lo stesso `id`).
- Lo stile cambia solo l'aspetto: le sezioni fisse del sito (servizi, chi siamo, offerte/promo, acquista/prodotti, annunci, novità, foto, recensioni, domande, contatti) restano.

Esempio:

```json
{
  "tagline": "Siti web, app e visibilità su Google per attività locali",
  "chi_siamo": "Siamo a Senise e a Roma...",
  "cta": "Scrivici su WhatsApp",
  "servizi": [{"name": "Siti web", "line": "Veloci e fatti per il telefono", "icon": "🌐"}],
  "hero_base64": "data:image/jpeg;base64,/9j/4AAQSkZJRg...",
  "foto_base64": ["data:image/jpeg;base64,/9j/...", "data:image/png;base64,iVBOR..."],
  "logo_base64": "data:image/png;base64,iVBOR...",
  "stile": "tech",
  "disposizione": "split",
  "colori": {"principale": "#0b5394", "tasto": "#b45309"},
  "nota": "Grafica più pulita e foto nuova in alto"
}
```

Per cambiare solo la foto in alto: `{"hero_base64": "..."}`. Solo la foto di «Chi siamo»: `{"foto_base64": ["..."], "foto_indice": 1}`. Solo i colori: `{"colori": {"principale": "#0b5394"}}`.

### Immagine della promo da un indirizzo (21/12/2026)

In `POST /promo` e `PATCH /promo/{id}` si può mandare `immagine_url` al posto del file o del base64, ma solo per un'immagine già caricata su inm35.it per la stessa attività (`…/storage/sites/{slug}/…`, `promos/{slug}`, `products/{slug}`, `services/{slug}`). L'immagine viene copiata nella promo. Un indirizzo di un altro sito o di un'altra attività, o un file che non c'è, dà `422 immagine_non_valida`: non viene più ignorato.
