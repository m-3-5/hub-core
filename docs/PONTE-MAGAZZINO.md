# Ponte magazzino: il gestionale del negozio manda i prodotti a inm35.it

Fase 8 del piano (16/12/2026). Per il tecnico del negozio. Resta tutto sotto il controllo del negozio: la chiave si crea, si cambia e si spegne in **Magazzino → Excel e gestionale → 🔌 Collega il gestionale**.

## Indirizzo e chiave
```
POST https://inm35.it/api/v1/{slug-del-negozio}/magazzino/ponte
Authorization: Bearer m35_…   (la chiave si vede una sola volta: inm35 ne tiene solo l'impronta)
```
Massimo 30 invii all'ora. Consigliato: uno ogni 1-6 ore, sempre l'elenco completo o solo quelli cambiati.

## Formato JSON
```json
{"prodotti": [
  {"codice": "8001234567890", "nome": "Trapano 18V", "prezzo": "89,90", "quantita": 3, "categoria": "Utensili", "descrizione": "…", "scorta": 2}
]}
```
Solo `nome` è obbligatorio. Stesso `codice` (o, senza codice, stesso nome) = stesso prodotto: si aggiorna, niente doppioni. Foto e storico restano. Massimo 5.000 righe per invio.

## Formato CSV
Lo stesso, come CSV (separatore `;` o `,`), con la prima riga di titoli: `codice;nome;prezzo;quantita;categoria`. `Content-Type: text/csv`.

## Risposta
`200 {"ok":true,"salvati":2,"nuovi":1,"aggiornati":1,"oltre":0}`. `oltre` = prodotti che non entrano nei posti del magazzino.
Errori: `401` chiave sbagliata o ponte spento, `402` magazzino non acceso, `422` formato sbagliato (`errore` spiega cosa manca).

## Esempio
```
curl -X POST https://inm35.it/api/v1/ferramenta-rossi/magazzino/ponte \
  -H "Authorization: Bearer m35_…" -H "Content-Type: application/json" \
  -d '{"prodotti":[{"codice":"T1","nome":"Trapano 18V","prezzo":"89,90","quantita":3}]}'
```
Ogni invio vale anche come «sì, ce l'ho ancora» per i prodotti mandati (vedi «Hai ancora questi?»).
Prossimo passo, con Max: un piccolo programma da installare sul PC del negozio che manda il file del gestionale da solo.
