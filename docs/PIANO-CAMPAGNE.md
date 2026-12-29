# Piano campagne Google e Facebook (29/12/2026)

## Passo 1 — fatto: il nostro conteggio (`/admin/campagne`)

- Ogni annuncio ha il suo link: `https://inm35.it/crea-sito?ref=google-senise` (chi vuole il sito) oppure
  `https://inm35.it/attivita/senise?ref=facebook-titolari-senise` (i titolari di un paese). Vanno bene anche i link
  di Google con `utm_source=google&utm_campaign=senise` (diventa «google-senise»).
- Il nome comincia con `google-`, `facebook-`, `instagram-`, `locandina-`, `volantino-` o `campagna-`.
- Nel pannello, per ogni campagna: **visite** (una per persona), **iscritti**, **siti online**, **schede chieste**, **schede prese**.
- Chi arriva dal link viene ricordato anche se prima guarda le schede o esce e torna (nella stessa sessione).
- Solo numeri, niente cookie di pubblicità: **non serve il banner**.

Cosa ci fai: dopo 5-7 giorni guardi la tabella. Un annuncio con tante visite e zero iscritti → cambi il testo o la
parola chiave; uno con iscritti → ci metti più soldi. Le modifiche le fai tu dentro Google Ads, guardando questi numeri.

## Passo 2 — fatto il codice (29/12/2026): dire a Google chi si iscrive (conversioni)

Pronto e spento: si accende quando Max scrive i codici nel `.env` di produzione (le chiavi le scrive solo lui).

```
HUB_GOOGLE_ADS_ID=AW-123456789
HUB_GOOGLE_ADS_ISCRIZIONE=etichetta-della-conversione-iscrizione
HUB_GOOGLE_ADS_SITO=etichetta-della-conversione-sito-online
HUB_GOOGLE_ADS_SCHEDA=etichetta-della-conversione-scheda-chiesta
HUB_META_PIXEL_ID=1234567890123
```

Poi `php artisan optimize:clear` (Artisan in Plesk).

Dove si prendono: Google Ads → Obiettivi → Conversioni → «Nuova azione di conversione» → Sito web → «Aggiungi
manualmente» (una per Iscrizione, Sito online, Scheda chiesta): ognuna ha l'ID `AW-…` (uguale per tutte) e
un'etichetta diversa (`send_to: AW-…/ETICHETTA`). Il Pixel: Meta Business → Gestione eventi → Origini dati.

Come funziona (`App\Support\Misure`, middleware `InjectConsenso`, `layouts/partials/consenso.blade.php`):

- **Banner** in basso su inm35.it (5 lingue), **Accetta** e **Rifiuta** grandi uguali, link alla privacy. Mai sui siti,
  le promo e gli annunci dei clienti (`/site`, `/p`, `/a`).
- **Prima di «Accetta» la pagina non contatta né Google né Facebook** (consenso «di base»: il codice si carica solo dopo).
- La scelta resta 6 mesi (cookie `inm35_consenso`); «Cambia le scelte sui cookie» nella privacy la cancella.
- **Conversioni**: Iscrizione (registrazione o sito veloce confermato), Sito online (prima pubblicazione), Scheda chiesta
  («Sei il titolare?»). Partono alla pagina dopo, una volta sola, solo col consenso: solo il nome dell'evento, mai
  nome, email o telefono. Su Facebook: CompleteRegistration, SitoOnline, Lead.
- La **privacy** cambia da sola: senza codici dice «solo cookie tecnici», con i codici elenca Google Ads, Pixel e il cookie della scelta.

## Passo 3 — dopo 2-4 settimane

- Pagine d'arrivo per paese («Sei un'attività di Policoro? Cerca la tua scheda») se i titolari arrivano dalle schede.
- Annunci diversi per chi cerca un negozio e per chi ha un'attività.

## Attenzione alle regole degli annunci

- «Gratis» solo se è chiaro che si paga con il credito regalato.
- Niente promesse che non manteniamo («primo su Google»).
- Le schede sono «da verificare»: negli annunci non diciamo «tutte le attività di…».
