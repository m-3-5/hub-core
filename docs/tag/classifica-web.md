# Classifica web: cosa cerca la gente per ogni settore

**Aggiornato:** 14/12/2026 · **Fonte:** suggerimenti pubblici di Google, quelli che escono mentre scrivi
(una richiesta ogni 2 secondi, senza account e senza spese). Per ogni settore ho provato la parola da sola
e con «a / per / prezzo» (FR: «à / pour / prix», EN: «near / for / cost»).

Ho tolto le città, i nomi di negozi, i giochi, i lavori e gli stipendi, i costumi e le traduzioni.
Restano le frasi che dicono **un servizio**. Sono più o meno in ordine, dalla più cercata.

> **Cosa non c'è:** Google non dice *quante volte* viene cercata ogni frase. I numeri veri stanno nel
> Keyword Planner di Google Ads, ma serve l'account di Max: **non l'ho usato**. Se Max vuole i numeri,
> deve aprirlo lui (è gratis, ma chiede di creare una campagna).
>
> **Le nostre ricerche vere:** pagina admin **📊 Parole più cercate** (`/admin/classifica-ricerche`)
> oppure `php artisan ricerca:classifica --giorni=30` in produzione.

## Cosa vale per tutti i settori

- **«vicino a me» / «autour de moi» / «near me»** è la ricerca n. 1 in tutte e tre le lingue.
  Anche «aperto adesso / aperto oggi / aperto domenica», «ouvert actuellement», «open now».
- **«prezzo / prix / cost»**: subito dopo. Prezzo all'ora, manodopera, al metro quadro.
- **«a domicilio / à domicile / home service»**: parrucchiere, estetista, meccanico, elettricista.
- **«pronto intervento / urgence»**: elettricista e idraulico.

Queste parole **non** sono un tipo di attività: la ricerca deve ignorarle (non sono tag), ma
«aperto adesso» e «a domicilio» potrebbero diventare filtri, in futuro.

## Elettricista (electrician)

- **IT:** pronto intervento · certificazione impianto elettrico · cancelli automatici · citofoni ·
  piccoli lavori · elettricista per auto · installazione wallbox · prezzo punto luce · prezzo all'ora / a giornata
- **FR:** électricien auto · IRVE · borne de recharge · installation fibre · piscine · camping-car ·
  électricien industriel · prix de l'heure · main d'œuvre
- **EN:** electrician for cars · store (materiale elettrico) · cost per hour · install ceiling fan · home service

## Idraulico (plumber)

- **IT:** pronto intervento · caldaia · perdita gas · perdite occulte · perdite acqua · termosifoni ·
  sturare lavandino · rifare il bagno · prezzo punto acqua · prezzo orario
- **FR:** plombier chauffagiste · urgence · chauffe-eau · recherche / détection de fuite · toilette ·
  changer un robinet · adoucisseur d'eau · machine à laver · refaire salle de bain · débouchage · prix déplacement
- **EN:** clogged toilet · toilet · water heater · gas leak · cost to replace toilet · cost per hour

## Meccanico / auto (car_repair)

- **IT:** meccanico moto · scooter / motorini · bici · auto · a domicilio · cambio automatico ·
  cinghia di distribuzione · prezzo manodopera / all'ora
- **FR:** garagiste à domicile · moto · camping-car · changer les pneus · vidange · diagnostic ·
  voiture sans permis · aménagement voiture handicapé · prix main d'œuvre
- **EN:** car mechanic shop · home service · 24 hours · electrical problems · inspection /
  used car inspection · battery

## Parrucchiere (hairdresser)

- **IT:** parrucchiere uomo · capelli ricci · bambini · a domicilio · aperto domenica · sposa / matrimonio ·
  prezzo donna / uomo · acconciatura
- **FR:** coiffeur homme · femme · enfant / bébé · cheveux bouclés · poux · prix coupe · couleur · permanente
- **EN:** hairdresser for men · women · kids · curly hair · open sunday · prices

## Estetista (beauty)

- **IT:** estetista unghie · sopracciglia · a domicilio · per uomo · depilazione (anche intima uomo) ·
  pedicure · trucco · estetista cinica
- **FR:** esthéticienne à domicile · pour homme · sourcils · ongles · maillot · épilation · jambes · ado / enfant
- **EN:** beauty salon eyebrows · with price list · for men · for women

## Imbianchino (painter)

- **IT:** imbianchino per esterni · interni · facciate esterne · muffa · prezzo al mq · a stanza · al giorno
- **FR:** peintre en bâtiment · prix m² · tarif horaire · peinture maison prix
- **EN:** house painters interior · exterior · cheap · prices · cost per hour

## Ferramenta (hardware)

- **IT:** ferramenta aperta · per mobili · per finestre in legno · per scuri in legno
- **FR:** quincaillerie pour porte coulissante · porte d'entrée · meuble · volet bois · escalier escamotable · outillage
- **EN:** hardware store open now · near me

## Alimentari (convenience / supermarket)

- **IT:** alimentari aperti adesso · asiatici / cinesi · per diabetici · per cani
- **FR:** épicerie italienne · pour diabétique · ouvert actuellement · pour pâtisserie
- **EN:** grocery store open now · near me

## Ristorante (restaurant)

- **IT:** ristorante di pesce · cinese · peruviano · a prezzo fisso (pranzo) · aperto
- **FR:** restaurant pour enfant · pour anniversaire · Saint-Sylvestre / Noël · prix raisonnable · menu
- **EN:** restaurant for lunch · dinner · breakfast · birthday celebration

## Farmacia (pharmacy)

- **IT:** farmacia di turno (oggi) · aperta 24 ore · aperta ora · per animali · online · elettrocardiogramma
- **FR:** pharmacie de garde · ouverte · pour animaux / chien · vaccin grippe
- **EN:** pharmacy open now · 24 hours

## Prova sulla nostra ricerca (14/12/2026)

Ho passato le frasi qui sopra a `RicercaWeb::categorie()` (la parte che sceglie il tipo di attività).

**Già giuste:** wallbox, citofono, punto luce, caldaia, perdite occulte, sturare lavandino, muffa,
sopracciglia, pedicure, unghie, capelli ricci, barbiere, farmacia di turno, cinghia distribuzione,
vidange, chauffe-eau, fuite, épilation, water heater, gas leak, curly hair.

**Tag mancanti** (nessun tipo di attività):

| Frase | Settore giusto |
|---|---|
| depilazione | beauty |
| diabetici (alimentari per diabetici) | convenience / supermarket |
| IRVE | electrician |
| chauffagiste | plumber / hvac |
| robinet | plumber |
| débouchage | plumber |
| clogged toilet | plumber |
| sourcils | beauty |
| ongles | beauty |
| eyebrows | beauty |
| bouclés (cheveux bouclés) | hairdresser |
| poux | hairdresser |
| ceiling fan | electrician |
| groceries | supermarket / convenience |

**Tipo sbagliato** (da correggere):

| Frase | La ricerca dice | Giusto |
|---|---|---|
| cambio automatico | electrician | car_repair |
| diagnostic (auto, FR) | electrician | car_repair (entrambi vanno bene) |
| car inspection | chemist, butcher, dentist, car_repair… | car_repair |
| scuri legno | carpenter, **pizzeria, pizza** | carpenter, hardware |
| ferramenta mobili | … **mobile_phone** … | hardware, furniture |
| home service | car_repair | nessun tipo (parola generica) |

> I tag vanno in `config/mestieri.php`, `config/catalogo_generico.php` e `config/ricerca_sinonimi.php`.
> Questo file non li cambia: è solo l'elenco da cui sceglierli.
