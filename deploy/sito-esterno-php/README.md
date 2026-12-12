# Kit inm35.it per i siti PHP dei clienti

Per i siti che non sono Laravel (per esempio un sito statico con qualche file PHP, come D-Technology).
Per i siti Laravel si riusa il codice di Beauty (`beauty-app`: `HubShop`, `HubPromos`, `BridgeController::hubSync`).

Il cliente pubblica su inm35.it, dall'app o con gli hashtag su Facebook, e il sito si aggiorna da solo.

## File

| File | Dove va sul sito | Cosa fa |
|---|---|---|
| `api/hub-import.php` | `<radice>/api/` | Legge da inm35.it novità, lavori, promo, servizi e prodotti e scrive `data/posts.json` e `data/hub-*.json` |
| `api/hub-sync.php` | `<radice>/api/` | Riceve l'avviso firmato dell'hub e lancia subito l'aggiornamento |
| `hub-config.example.php` | una cartella **sopra** la radice, come `hub-config.php` | Indirizzo dell'hub, cliente, segreto |

`data/posts.json` ha lo stesso formato dei post già usati dai nostri siti (id, slug, type, title, excerpt, paragraphs, image, source_url, published_at).
I post dell'hub hanno l'id che comincia con `hub_`; quelli che arrivano da altre fonti restano dove sono.
Tipi: `#novita`/`#evento` → `novita`, `#blog` → `blog`, `#lavori` → `lavoro`.

## Collegare un cliente nuovo

1. Su inm35.it il cliente deve esistere (tenant) e avere collegato la sua pagina Facebook dall'app («Facebook» → «Collega Facebook»).
2. Copia i due file in `<radice>/api/` e `hub-config.example.php` sopra la radice come `hub-config.php`, con `tenant` giusto.
3. Sul server dell'hub (Plesk → inm35.it → terminale o Artisan):
   ```
   php artisan hub:site-sync <cliente> https://<sito>/api/hub-sync.php --generate-secret --auto
   ```
   Copia il segreto mostrato in `hub-config.php` → `webhook_secret`. Non incollarlo in chat o email.
4. Prova: `php artisan hub:site-sync <cliente> --test` deve rispondere `HTTP 200 (ok)`.
5. Riserva: Plesk → Operazioni pianificate del sito, ogni ora: `php <radice>/api/hub-import.php`.
6. Solo se il sito fa chiamate riservate (cassa, preventivi): `php artisan hub:bridge-secret <cliente> --generate` e il valore in `bridge_secret`.

## Sicurezza

- L'avviso è firmato con il segreto del cliente (`X-Hub-Signature: sha256=HMAC(corpo)`): senza la firma giusta il sito risponde 401.
- Ogni cliente ha i suoi segreti: con quelli di un cliente non si legge né si firma niente per un altro.
- Le API lette (`/api/v1/<cliente>/news`, `works`, `promos`, `services`, `products`) sono pubbliche come le pagine del sito.
