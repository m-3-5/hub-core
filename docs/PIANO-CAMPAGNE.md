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

## Passo 2 — da fare quando la campagna parte: dire a Google chi si iscrive (conversioni)

Così Google impara da solo a mostrare l'annuncio alle persone giuste. Serve:

1. **Da Max:** l'ID di Google Ads (`AW-…`) e l'etichetta della conversione «Iscrizione»; per Facebook l'ID del Pixel.
   Le chiavi le scrive solo Max nel `.env` di produzione.
2. **Il banner dei cookie** (obbligatorio per legge appena c'è il codice di Google o di Facebook):
   - barra in basso, in 5 lingue: «Usiamo cookie di misura per capire quali annunci funzionano» con **Accetta** e **Rifiuta**
     grandi uguali, e il link alla privacy;
   - finché uno non accetta, il codice di Google parte in modalità «senza consenso» (Consent Mode v2: niente cookie,
     Google stima i numeri) e quello di Facebook non parte;
   - la scelta si ricorda 6 mesi e si cambia da un link «Cookie» in fondo alla pagina.
3. **Le conversioni** che mandiamo: «Iscrizione» (account creato), «Sito online», «Scheda chiesta». Solo l'evento,
   mai nome, email o telefono.
4. **La privacy** (`/privacy`) aggiornata: quali cookie, di chi, per quanto, come si rifiuta.

Tempo: circa mezza giornata di lavoro più i test. Si mette online solo dopo il sì di Max.

## Passo 3 — dopo 2-4 settimane

- Pagine d'arrivo per paese («Sei un'attività di Policoro? Cerca la tua scheda») se i titolari arrivano dalle schede.
- Annunci diversi per chi cerca un negozio e per chi ha un'attività.

## Attenzione alle regole degli annunci

- «Gratis» solo se è chiaro che si paga con il credito regalato.
- Niente promesse che non manteniamo («primo su Google»).
- Le schede sono «da verificare»: negli annunci non diciamo «tutte le attività di…».
