<?php

/*
 * Magazzino generico per tipo di attività (Max 13/12/2026): macro categoria → reparti → parole dei prodotti.
 * Serve alla ricerca nel paese («tachipirina» trova la farmacia anche se non ha un magazzino suo)
 * e, più avanti, a confrontare il magazzino vero di ogni attività. Chiave = tipo della mappa libera (OpenStreetMap).
 * tipo: negozio | servizio | cibo | salute | altro. Le parole si scrivono come vengono: la ricerca le rende minuscole e senza accenti.
 *
 * Tag lunghi di tutti i settori (14/12/2026, bozza per Max in docs/tag/tutti-i-settori.md): per ogni reparto le frasi che la gente
 * scrive davvero, anche i problemi («scarpe che fanno male», «occhiali rotti»), in italiano, francese e inglese.
 * I nomi dei reparti già esistenti NON si cambiano (i test e le schede li usano): si aggiungono reparti e parole.
 * I mestieri (elettricista, idraulico, falegname…) prendono i servizi da config/mestieri.php (vedi CatalogoGenerico::MESTIERI).
 */
return [
    // ── Salute ───────────────────────────────────────────────────────────────
    'pharmacy' => ['tipo' => 'salute', 'macro' => 'Salute', 'reparti' => [
        'Farmaci da banco' => 'farmaco farmaci medicina medicine pastiglie compresse sciroppo tachipirina paracetamolo aspirina oki moment brufen ibuprofene nurofen voltaren antinfiammatorio antidolorifico mal di testa febbre raffreddore tosse aulin',
        'Farmaci con ricetta' => 'ricetta antibiotico augmentin cortisone insulina pressione',
        'Igiene e cura' => 'cerotti garze disinfettante termometro mascherine pannolini latte in polvere',
        'Integratori e cosmesi' => 'integratori vitamine creme solari dermocosmesi creme viso, magnesio, fermenti lattici, vitamina b12, vitamina d, collirio, cicatrizzante',
        'Servizi' => 'farmacia di turno misurazione pressione test glicemia tampone vaccino antinfluenzale elettrocardiogramma holter cup prenotazioni prelievo galenici preparazioni ricetta elettronica',
        'Bambini e sanitari' => 'omogeneizzati tiralatte ciuccio test gravidanza calze elastiche aerosol misuratore pressione',
        'Farmacia (FR/EN)' => 'pharmacie pharmacie de garde doliprane pharmacy chemist painkillers',
    ]],
    'optician' => ['tipo' => 'negozio', 'macro' => 'Salute', 'reparti' => [
        'Occhiali' => 'occhiali vista occhiali da sole montature, occhiali progressivi, occhiali da lettura, occhiali per computer, luce blu, occhiali rotti, stanghetta rotta, aggiustare occhiali, cambiare lenti, occhiali bambini, occhiali firmati, ray-ban, lunettes de vue, lunettes de soleil, verres progressifs, monture, glasses, sunglasses, eyeglasses, frames, reading glasses',
        'Lenti' => 'lenti a contatto liquido lenti, lenti giornaliere, lenti mensili, lenti colorate, lenti progressive, lentilles de contact, contact lenses',
        'Controlli' => 'controllo vista esame vista, misurazione vista, vedo sfocato, non vedo bene da lontano, miopia, presbiopia, astigmatismo, optometrista, examen de vue, eye test, eye exam, optometrist',
    ]],
    'hearing_aids' => ['tipo' => 'salute', 'macro' => 'Salute', 'reparti' => [
        'Udito' => 'apparecchi acustici esame udito batterie apparecchio, sento poco, non sento bene, ronzio orecchie, acufeni, audiometria, audioprotesista, pile apparecchio acustico, apparecchio invisibile, prova gratuita udito, appareil auditif, audioprothesiste, test auditif, hearing aid, hearing test, hard of hearing',
    ]],
    'medical_supply' => ['tipo' => 'salute', 'macro' => 'Salute', 'reparti' => [
        'Sanitaria e ortopedia' => 'sanitaria, ortopedia, plantari, plantari su misura, busto, ginocchiera, cavigliera, tutore, collare cervicale, stampelle, deambulatore, carrozzina, sedia a rotelle, materasso antidecubito, letto ortopedico, calze a compressione, scarpe ortopediche, noleggio carrozzina, ausili anziani, magasin medical, orthopedie, semelles orthopediques, fauteuil roulant, bequilles, medical supplies, wheelchair, crutches, orthopedic insoles',
    ]],
    'herbalist' => ['tipo' => 'negozio', 'macro' => 'Salute', 'reparti' => [
        'Erboristeria' => 'erboristeria, erbe, tisane, tisana per dormire, infusi, fiori di bach, oli essenziali, prodotti naturali, rimedi naturali, integratori naturali, propoli, pappa reale, cosmetici naturali, herboristerie, plantes medicinales, infusions, herbal shop, herbal tea, essential oils, natural remedies',
    ]],
    'dentist' => ['tipo' => 'salute', 'macro' => 'Salute', 'reparti' => ['Dentista' => 'denti pulizia carie apparecchio impianto mal di denti, apparecchio invisibile, allineatori, impianti dentali, faccette, sbiancamento, dentiera, prezzi dentista']],
    'doctors' => ['tipo' => 'salute', 'macro' => 'Salute', 'reparti' => ['Medico' => 'visita ricetta certificato']],
    'veterinary' => ['tipo' => 'salute', 'macro' => 'Animali', 'reparti' => ['Veterinario' => 'vaccino cane gatto visita veterinaria']],

    // ── Alimentari e cibo ────────────────────────────────────────────────────
    'bakery' => ['tipo' => 'cibo', 'macro' => 'Alimentari', 'reparti' => [
        'Pane' => 'pane pagnotta panini focaccia, pane caldo, pane integrale, pane di grano duro, pane a lievitazione naturale, pane casereccio, pane cotto a legna, pane senza sale, friselle, pane per hamburger', 'Prodotti da forno' => 'biscotti taralli pizza al taglio grissini, calzoni, panzerotti, pitte, crostate, ciambelle',
    ]],
    'pastry' => ['tipo' => 'cibo', 'macro' => 'Alimentari', 'reparti' => [
        'Dolci' => 'dolci torta torte pasticcini cornetti cannoli, sfogliatelle, bignè, babà, tiramisù, cassata, pastiera, zeppole, cioccolatini, mignon, semifreddo, crostata, dolci tipici, paste di mandorla, dolci senza glutine, patisserie, gateau, viennoiseries, pastries, cakes',
        'Su ordinazione' => 'torta compleanno torta nuziale confetti, torta personalizzata, torta di compleanno, torta per battesimo, torta comunione, torta di laurea, torta a piani, cake design, vassoio di pasticcini, confettata, buffet di dolci, panettone artigianale, colomba artigianale, gateau anniversaire, piece montee, birthday cake, wedding cake',
    ]],
    'butcher' => ['tipo' => 'cibo', 'macro' => 'Alimentari', 'reparti' => [
        'Carne' => 'carne manzo vitello maiale pollo agnello salsiccia macinato bistecca, fiorentina, costate, spezzatino, involtini, braciole, hamburger, arrosto, capretto, coniglio, tacchino, carne per brace, carne halal, viande hachee, steak, poulet, minced meat, beef, lamb', 'Salumi' => 'salame soppressata prosciutto, capocollo, pancetta, lardo, nduja, guanciale',
    ]],
    'supermarket' => ['tipo' => 'cibo', 'macro' => 'Alimentari', 'reparti' => [
        'Spesa' => 'spesa pasta latte uova olio acqua frutta verdura detersivi, offerte, volantino, spesa online, prodotti senza glutine, prodotti per celiaci, cibo per animali, pannolini', 'Freschi' => 'formaggi salumi yogurt, banco salumeria, banco carne, banco pesce',
    ]],
    'convenience' => ['tipo' => 'cibo', 'macro' => 'Alimentari', 'reparti' => [
        'Spesa' => 'spesa pasta latte uova olio acqua pane detersivi, aperto la domenica, aperto fino a tardi, bibite, snack, birre fresche',
    ]],
    'greengrocer' => ['tipo' => 'cibo', 'macro' => 'Alimentari', 'reparti' => [
        'Frutta e verdura' => 'frutta verdura mele arance patate pomodori insalata, banane, limoni, fragole, cipolle, zucchine, melanzane, peperoni, funghi, castagne, frutta di stagione, verdura a km zero, legumi, fruits et legumes, primeur, fruit and vegetables',
    ]],
    'seafood' => ['tipo' => 'cibo', 'macro' => 'Alimentari', 'reparti' => [
        'Pesce' => 'pesce fresco frutti di mare cozze vongole gamberi baccala alici calamari, pesce spada, tonno, salmone, orata, spigola, branzino, polpo, seppie, gamberoni, scampi, ricci di mare, ostriche, sushi, crudo di mare, stoccafisso, pesce pulito, poissonnerie, poisson frais, fruits de mer, crevettes, moules, fishmonger, fresh fish, prawns, mussels, oysters',
    ]],
    'deli' => ['tipo' => 'cibo', 'macro' => 'Alimentari', 'reparti' => [
        'Gastronomia' => 'salumi formaggi prosciutto mozzarella piatti pronti rosticceria, lasagne, parmigiana, polpette, arancini, supplì, primi pronti, taglieri, panini farciti, traiteur, plats a emporter, charcuterie, delicatessen, ready meals, cold cuts',
        'Tipici' => 'olio sottoli peperoni cruschi caciocavallo soppressata, miele, marmellate, conserve, sottaceti, salsa di pomodoro, pasta fresca, cesti regalo, prodotti tipici calabresi, prodotti lucani, produits du terroir, local specialities',
    ]],
    'cheese' => ['tipo' => 'cibo', 'macro' => 'Alimentari', 'reparti' => [
        'Formaggi' => 'formaggi mozzarella ricotta caciocavallo pecorino burrata, scamorza, provola, stracciatella, treccia, fiordilatte, mozzarella di bufala, formaggio stagionato, ricotta fresca, caseificio, latte fresco, fromagerie, fromage, mozzarella, cheese shop, dairy farm',
    ]],
    'dairy' => ['tipo' => 'cibo', 'macro' => 'Alimentari', 'reparti' => ['Latticini' => 'latte mozzarella ricotta yogurt burro formaggi, caseificio, burrata, scamorza, latte crudo, cremerie, laiterie, dairy']],
    'pasta' => ['tipo' => 'cibo', 'macro' => 'Alimentari', 'reparti' => [
        'Pasta fresca' => 'pasta fresca, pastificio, ravioli, tortellini, gnocchi, orecchiette, fusilli al ferretto, tagliatelle, lasagne fresche, cavatelli, pasta ripiena, pasta fatta a mano, pates fraiches, fresh pasta, homemade pasta',
    ]],
    'wine' => ['tipo' => 'cibo', 'macro' => 'Alimentari', 'reparti' => [
        'Vini' => 'vino vini rosso bianco spumante aglianico prosecco, cirò, vino rosato, champagne, vino sfuso, damigiana, vino in cartone, bottiglia regalo, degustazione vini, vino biologico, cave a vin, caviste, vin rouge, wine shop, red wine, wine tasting',
        'Liquori' => 'liquori amaro grappa birra artigianale, limoncello, whisky, gin, rum, vodka, liquirizia, amaro del capo, spiritueux, spirits',
    ]],
    'winery' => ['tipo' => 'cibo', 'macro' => 'Alimentari', 'reparti' => [
        'Cantina' => 'cantina, azienda vinicola, vigneto, vendita vino, degustazione, visita cantina, vino sfuso, vendemmia, domaine viticole, degustation, vineyard, winery, wine tasting',
    ]],
    'alcohol' => ['tipo' => 'cibo', 'macro' => 'Alimentari', 'reparti' => ['Bevande' => 'vino birra liquori amaro grappa spumante, whisky, gin, rum, vodka, superalcolici, alcools, liquor store, off licence']],
    'beverages' => ['tipo' => 'cibo', 'macro' => 'Alimentari', 'reparti' => ['Bevande' => 'acqua bibite birra vino casse ingrosso, acqua a domicilio, fusti birra, bombole acqua, boissons, drinks']],
    'coffee' => ['tipo' => 'cibo', 'macro' => 'Alimentari', 'reparti' => [
        'Caffè' => 'caffe in grani, caffe macinato, cialde, capsule, capsule compatibili, torrefazione, macchina caffe, nespresso, lavazza, caffe da asporto, torrefaction, capsules, coffee beans, coffee pods, roastery',
    ]],
    'frozen_food' => ['tipo' => 'cibo', 'macro' => 'Alimentari', 'reparti' => ['Surgelati' => 'surgelati gelati pesce surgelato verdure surgelate, congelati, pizze surgelate, surgeles, frozen food']],
    'confectionery' => ['tipo' => 'cibo', 'macro' => 'Alimentari', 'reparti' => ['Dolciumi' => 'caramelle cioccolato confetti dolciumi, cioccolatini, liquirizia, torrone, frutta secca, lecca lecca, gommose, uova di pasqua, confiserie, bonbons, chocolat, sweets, candy, chocolate shop']],
    'ice_cream' => ['tipo' => 'cibo', 'macro' => 'Mangiare fuori', 'reparti' => [
        'Gelati' => 'gelato gelati granita coppa cono semifreddo torta gelato, gelato artigianale, gelato senza lattosio, gelato vegano, gelato senza zucchero, brioche col gelato, tartufo, affogato, frappè, frullato, crepes, gelato da asporto, vaschetta gelato, glace, glacier, sorbet, ice cream, gelato shop, sorbet',
    ]],
    'pizza' => ['tipo' => 'cibo', 'macro' => 'Mangiare fuori', 'reparti' => ['Pizzeria' => 'pizza pizze calzone asporto domicilio forno a legna, giro pizza, pizza al metro, pizza senza glutine, pizza per celiaci']],
    'restaurant' => ['tipo' => 'cibo', 'macro' => 'Mangiare fuori', 'reparti' => ['Cucina' => 'pranzo cena pizza primi secondi asporto, pesce, carne alla brace, grigliata, menu del giorno, prenotare un tavolo, tavolo per due, cena romantica, vegetariano, celiaco, ristorante sul mare, terrazza']],
    'fast_food' => ['tipo' => 'cibo', 'macro' => 'Mangiare fuori', 'reparti' => ['Asporto' => 'panini pizza patatine kebab asporto, hamburger, piadina, arancini, crocchè, friggitoria, pollo fritto, hot dog, poke, sushi da asporto, burger, frites, chips, fries, wrap']],
    'cafe' => ['tipo' => 'cibo', 'macro' => 'Mangiare fuori', 'reparti' => ['Bar' => 'caffe cappuccino cornetto colazione aperitivo, spremuta, cornetto caldo, tavola calda, tramezzini, toast, sala slot, wifi, brunch, petit dejeuner, croissant, breakfast']],
    'bar' => ['tipo' => 'cibo', 'macro' => 'Mangiare fuori', 'reparti' => ['Bar' => 'caffe aperitivo birra spritz, cocktail, apericena, partita in tv, sky calcio, happy hour, cocktails']],
    'pub' => ['tipo' => 'cibo', 'macro' => 'Mangiare fuori', 'reparti' => ['Pub e birreria' => 'pub, birreria, birra alla spina, birre artigianali, panini, hamburger, partita, musica dal vivo, freccette, biere pression, brasserie, beer, pint, live music']],
    'nightclub' => ['tipo' => 'cibo', 'macro' => 'Svago', 'reparti' => ['Discoteca' => 'discoteca, ballare, serata, dj, lista, tavolo vip, festa diciottesimo, musica, boite de nuit, soiree, club, nightclub, dance club']],

    // ── Casa e persona ───────────────────────────────────────────────────────
    'chemist' => ['tipo' => 'negozio', 'macro' => 'Casa e persona', 'reparti' => [
        'Detersivi' => 'detersivi detersivo lavatrice ammorbidente candeggina sgrassatore, anticalcare, detersivo piatti, pastiglie lavastoviglie, prodotti pulizia, detersivi alla spina, lessive, produits menagers, detergent, cleaning products',
        'Igiene' => 'shampoo bagnoschiuma dentifricio spazzolino deodorante carta igienica, assorbenti, rasoi, pannolini, salviette, hygiene, toiletries',
        'Profumi' => 'profumi profumo trucchi creme',
    ]],
    'cosmetics' => ['tipo' => 'negozio', 'macro' => 'Casa e persona', 'reparti' => ['Cosmetici' => 'trucchi rossetto mascara fondotinta smalto creme viso profumi, correttore, ombretto, cipria, matita occhi, pennelli trucco, struccante, siero viso, crema antirughe, maquillage, rouge a levres, cosmetiques, makeup, lipstick, skincare']],
    'perfumery' => ['tipo' => 'negozio', 'macro' => 'Casa e persona', 'reparti' => ['Profumi' => 'profumi profumo trucchi creme regalo, profumo donna, profumo uomo, eau de parfum, campioncini, confezione regalo profumo, parfumerie, parfum, perfume, fragrance']],
    'houseware' => ['tipo' => 'negozio', 'macro' => 'Casa e regali', 'reparti' => [
        'Casalinghi' => 'pentole padelle piatti bicchieri posate caffettiera moka contenitori, servizio di piatti, tovaglie, asciugapiatti, coltelli, teglie, pentola a pressione, bilancia cucina, stendino, scope, secchio, termos, lista nozze, liste de mariage, vaisselle, casseroles, ustensiles de cuisine, kitchenware, pots and pans, cookware, homeware',
    ]],
    'variety_store' => ['tipo' => 'negozio', 'macro' => 'Casa e regali', 'reparti' => ['Tutto a poco' => 'tutto a un euro, articoli vari, emporio, bazar, casalinghi economici, decorazioni, articoli per feste, palloncini, prezzi bassi, cineserie, bazar, solderie, discount store, pound shop, dollar store']],
    'department_store' => ['tipo' => 'negozio', 'macro' => 'Casa e regali', 'reparti' => ['Grande magazzino' => 'grande magazzino, abbigliamento, casalinghi, profumi, intimo, biancheria, grand magasin, department store']],
    'furniture' => ['tipo' => 'negozio', 'macro' => 'Casa e regali', 'reparti' => [
        'Mobili' => 'mobili divano letto armadio cucina tavolo sedie materasso camera, camera da letto, cameretta, soggiorno, divano letto, poltrona, poltrona relax, mobile tv, libreria, scrivania, mobili da giardino, arredo bagno, cucina componibile, mobili su misura, meubles, canape, armoire, salle a manger, sofa, wardrobe, bedroom furniture',
    ]],
    'bed' => ['tipo' => 'negozio', 'macro' => 'Casa e regali', 'reparti' => ['Letti' => 'materasso letto cuscini reti lenzuola, materasso memory, rete a doghe, letto contenitore, guanciale, piumone, coprimaterasso, matelas, sommier, oreiller, mattress, pillow']],
    'kitchen' => ['tipo' => 'negozio', 'macro' => 'Casa e regali', 'reparti' => ['Cucine' => 'cucine, cucina su misura, cucina componibile, top cucina, piano lavoro, ante cucina, progetto cucina, isola cucina, elettrodomestici da incasso, cuisine equipee, cuisiniste, fitted kitchen, kitchen design']],
    'interior_decoration' => ['tipo' => 'negozio', 'macro' => 'Casa e regali', 'reparti' => ['Arredo' => 'tende tappeti quadri lampade complementi arredo, cuscini, specchi, vasi, candele, oggettistica, carta da parati, decorazioni natalizie, decoration, deco maison, home decor, interior design']],
    'curtain' => ['tipo' => 'negozio', 'macro' => 'Casa e regali', 'reparti' => ['Tende' => 'tende tendaggi zanzariere tende da sole, tende da interno, tende su misura, bastoni tende, tende a rullo, veneziane, tapparelle, rideaux, store, moustiquaire, curtains, blinds']],
    'appliance' => ['tipo' => 'negozio', 'macro' => 'Elettronica', 'reparti' => ['Elettrodomestici' => 'lavatrice frigorifero forno lavastoviglie asciugatrice condizionatore aspirapolvere, congelatore, piano cottura, cappa, microonde, friggitrice ad aria, robot aspirapolvere, ferro da stiro, macchina del caffe, frullatore, scaldabagno, stufa, ventilatore, deumidificatore, electromenager, lave-linge, refrigerateur, washing machine, fridge, dishwasher, vacuum cleaner']],
    'florist' => ['tipo' => 'negozio', 'macro' => 'Casa e regali', 'reparti' => [
        'Fiori' => 'fiori rose bouquet piante corona funebre, mazzo di fiori, fiori a domicilio, consegna fiori, rose rosse, bouquet sposa, addobbi matrimonio, addobbo chiesa, fiori per funerale, cuscino funebre, fiori per cimitero, piante grasse, orchidea, fiori per san valentino, festa della mamma, mimose, fleuriste, fleurs, bouquet de fleurs, couronne mortuaire, florist, flowers, flower delivery, wreath',
    ]],
    'garden_centre' => ['tipo' => 'negozio', 'macro' => 'Casa e regali', 'reparti' => [
        'Piante' => 'piante fiori vasi terriccio concime semi piantine alberi da frutto, piantine dell orto, piante da orto, ulivi, agrumi, limoni in vaso, siepe, rose, piante da appartamento, prato a rotoli, antiparassitari, fertilizzante, vivaio, pepiniere, jardinerie, plantes, plant nursery, garden centre, seedlings',
    ]],
    'pet' => ['tipo' => 'negozio', 'macro' => 'Animali', 'reparti' => [
        'Animali' => 'crocchette mangime lettiera guinzaglio antiparassitario, cibo per cani, cibo per gatti, scatolette, cuccia, collare, trasportino, tiragraffi, giochi per cani, acquario, pesci rossi, uccellini, gabbia, mangime per galline, toelettatura, tolettatura cani, lavaggio cane, animalerie, croquettes, nourriture pour chien, toilettage, pet shop, dog food, cat food, cat litter, dog grooming',
    ]],
    'tobacco' => ['tipo' => 'negozio', 'macro' => 'Servizi utili', 'reparti' => [
        'Tabacchi' => 'sigarette tabacco accendino, cartine, filtri, sigari, tabacco trinciato, iqos, terea, heets, bureau de tabac, cigarettes, tobacco, cigars',
        'Servizi' => 'ricarica telefonica marca da bollo bollettini gratta e vinci lotto superenalotto, pagare bollettino, pagobancomat, ricarica postepay, ricarica paysafecard, pagare multe, bollo auto, francobolli, biglietti autobus, pagamento f24, recharge telephone, timbre, loto, stamps, lottery tickets, top up',
    ]],
    'e-cigarette' => ['tipo' => 'negozio', 'macro' => 'Servizi utili', 'reparti' => ['Sigarette elettroniche' => 'sigaretta elettronica, svapo, liquidi, liquido, resistenze, pod, atomizzatore, aromi, cigarette electronique, vape, e-liquide, vape shop, e-liquid']],
    'newsagent' => ['tipo' => 'negozio', 'macro' => 'Servizi utili', 'reparti' => ['Edicola' => 'giornali riviste quotidiano figurine, giornale di oggi, settimanali, fumetti, album figurine, gazzetta, cruciverba, enigmistica, journaux, magazines, newspapers, comics']],
    'kiosk' => ['tipo' => 'negozio', 'macro' => 'Servizi utili', 'reparti' => ['Chiosco' => 'chiosco, edicola, giornali, bibite, snack, gratta e vinci, kiosque, kiosk']],
    'books' => ['tipo' => 'negozio', 'macro' => 'Scuola e ufficio', 'reparti' => ['Libri' => 'libri libri scolastici romanzi, libri usati, prenotare libri scuola, testi scolastici, dizionario, libri per bambini, gialli, fumetti, manga, libri in inglese, buono libri, cedole librarie, librairie, livres, livres scolaires, bookshop, bookstore, schoolbooks']],
    'stationery' => ['tipo' => 'negozio', 'macro' => 'Scuola e ufficio', 'reparti' => ['Cartoleria' => 'quaderni penne zaino astuccio colori fotocopie, diario, matite, pennarelli, gomme, righello, compasso, colla stick, cartelline, raccoglitori, carta per stampante, biglietti auguri, materiale scolastico, articoli da ufficio, timbri, papeterie, cahiers, cartable, fournitures scolaires, stationery, school supplies, notebooks, pens']],
    'toys' => ['tipo' => 'negozio', 'macro' => 'Casa e regali', 'reparti' => ['Giocattoli' => 'giocattoli giochi bambole lego puzzle peluche, giochi per bambini, giochi da tavolo, macchinine, trenino, costumi di carnevale, giochi educativi, playmobil, regalo bambino, jouets, jeux de societe, toys, board games']],
    'gift' => ['tipo' => 'negozio', 'macro' => 'Casa e regali', 'reparti' => ['Regali' => 'regali bomboniere articoli da regalo souvenir, idee regalo, bomboniere matrimonio, bomboniere battesimo, bomboniere comunione, confetti, lista nozze, oggettistica, cornici, regalo per lei, regalo per lui, cadeaux, dragees, souvenirs, gifts, gift shop, wedding favours']],
    'photo' => ['tipo' => 'servizio', 'macro' => 'Servizi utili', 'reparti' => ['Foto' => 'fototessera foto stampa foto matrimonio servizio fotografico, foto per passaporto, foto per carta identita, foto per patente, stampare foto, sviluppo foto, album foto, fotolibro, foto su tela, video matrimonio, drone, photo identite, tirage photo, photographe mariage, passport photo, photo printing, wedding photographer']],
    'photographer' => ['tipo' => 'servizio', 'macro' => 'Servizi utili', 'reparti' => ['Fotografo' => 'fotografo, servizio fotografico, foto matrimonio, fotografo matrimonio, video matrimonio, foto battesimo, foto comunione, book fotografico, foto prodotti, foto aziendali, servizio fotografico gravidanza, newborn, drone, photographe, reportage mariage, photographer, wedding photographer, photo shoot']],
    'copyshop' => ['tipo' => 'servizio', 'macro' => 'Scuola e ufficio', 'reparti' => ['Stampa' => 'fotocopie stampa biglietti da visita volantini rilegatura tesi manifesti, stampa tesi, rilegatura tesi, stampa a colori, plastificazione, scansione, stampa magliette, stampa tazze, striscioni, banner, adesivi, timbri, inviti matrimonio, partecipazioni, photocopies, impression, reliure, flyers, printing, photocopying, business cards, binding']],
    'laundry' => ['tipo' => 'servizio', 'macro' => 'Casa e persona', 'reparti' => ['Lavanderia' => 'lavanderia lavaggio piumoni tappeti stiratura, lavanderia self service, lavanderia a gettoni, asciugatrice, lavare piumone, lavare coperte, lavare tende, stirare camicie, lavaggio divani, laverie, laverie automatique, repassage, laundry, laundromat, ironing']],
    'dry_cleaning' => ['tipo' => 'servizio', 'macro' => 'Casa e persona', 'reparti' => ['Tintoria' => 'lavaggio a secco tintoria abiti piumoni stiratura, smacchiare, macchia, abito da sposa, lavare giacca, lavare cappotto, giacca di pelle, pressing, nettoyage a sec, teinturerie, dry cleaning, dry cleaner, stain removal']],
    'tailor' => ['tipo' => 'servizio', 'macro' => 'Moda', 'reparti' => ['Sartoria' => 'sarta orlo riparazioni vestiti abiti su misura cerniera, orlo pantaloni, accorciare pantaloni, stringere vestito, allargare, cambiare cerniera, zip rotta, toppa, abito da sposa, riparare giacca, sartoria su misura, cucire, couturiere, retouches, ourlet, fermeture eclair, tailor, alterations, hemming, seamstress']],
    'shoemaker' => ['tipo' => 'servizio', 'macro' => 'Moda', 'reparti' => ['Calzolaio' => 'riparazione scarpe tacchi suole chiavi, risuolare, tacco rotto, cambiare tacchi, allargare scarpe, riparare borse, riparare cinture, lucidare scarpe, cordonnier, ressemelage, talon, cobbler, shoe repair, heel repair']],
    'funeral_directors' => ['tipo' => 'servizio', 'macro' => 'Servizi utili', 'reparti' => ['Onoranze funebri' => 'funerale onoranze funebri necrologi fiori lapidi, pompe funebri, agenzia funebre, cremazione, carro funebre, manifesti funebri, bara, cofano, trasporto salma, camera ardente, loculo, servizio funebre 24 ore, pompes funebres, obseques, cremation, funeral home, undertaker, funeral service']],

    // ── Elettronica ──────────────────────────────────────────────────────────
    'mobile_phone' => ['tipo' => 'negozio', 'macro' => 'Elettronica', 'reparti' => [
        'Telefoni' => 'cellulare smartphone telefono, iphone, samsung, xiaomi, cellulare usato, cellulare ricondizionato, telefono per anziani, cambio operatore, offerta telefonica, fibra, portabilita numero, telephone portable, smartphone, mobile phone, cell phone',
        'Accessori' => 'cover caricabatterie cuffie auricolari, pellicola, vetro temperato, powerbank, cavo usb, coque, chargeur, ecouteurs, phone case, charger, screen protector',
        'Assistenza' => 'riparazione schermo sim ricarica, schermo rotto, vetro rotto, display rotto, batteria che dura poco, cellulare non si accende, cellulare caduto in acqua, cambio batteria, connettore di ricarica, recupero dati, sbloccare telefono, ecran casse, reparation telephone, cracked screen, phone repair, battery replacement',
    ]],
    'telecommunication' => ['tipo' => 'negozio', 'macro' => 'Elettronica', 'reparti' => ['Telefonia e internet' => 'tim, vodafone, windtre, iliad, fastweb, fibra, adsl, internet casa, modem, router, sim, cambio operatore, offerta internet, linea fissa, guasto linea, operatore telefonico, forfait, box internet, fibre, internet provider, broadband, sim card']],
    'electronics' => ['tipo' => 'negozio', 'macro' => 'Elettronica', 'reparti' => [
        'Elettronica' => 'tv televisore computer stampante cuffie, smart tv, decoder, soundbar, casse bluetooth, console, playstation, videogiochi, fotocamera, tablet, chiavetta usb, hard disk, televiseur, ecouteurs, console de jeux, television, speakers, video games',
        'Elettrodomestici' => 'lavatrice frigorifero forno phon, piastra capelli, rasoio elettrico, friggitrice ad aria',
    ]],
    'electronics_repair' => ['tipo' => 'servizio', 'macro' => 'Elettronica', 'reparti' => ['Riparazioni elettroniche' => 'riparazione tv, tv non si accende, riparazione elettrodomestici, lavatrice rotta, frigorifero non raffredda, riparazione console, riparazione computer, tecnico elettronico, riparazione schede, reparation tv, reparation electromenager, tv repair, appliance repair, electronics repair']],
    'computer' => ['tipo' => 'negozio', 'macro' => 'Elettronica', 'reparti' => [
        'Computer' => 'computer pc portatile notebook stampante cartucce toner mouse tastiera, pc fisso, monitor, cartucce stampante, ricarica cartucce, hard disk, ssd, memoria ram, webcam, windows, office, antivirus, ordinateur, ordinateur portable, imprimante, cartouches, laptop, printer, ink cartridges',
    ]],

    // ── Moda ─────────────────────────────────────────────────────────────────
    'clothes' => ['tipo' => 'negozio', 'macro' => 'Moda', 'reparti' => [
        'Abbigliamento' => 'vestiti magliette pantaloni giacca cappotto jeans maglione intimo, abbigliamento donna, abbigliamento uomo, abbigliamento bambino, abiti da cerimonia, vestito da sera, abito elegante, camicie, felpe, tute, piumino, giubbotto, costumi da bagno, pigiama, calze, taglie forti, saldi, outlet, vetements, robe, pantalon, chemise, manteau, clothes, dress, trousers, jacket, coat, clothing store',
    ]],
    'boutique' => ['tipo' => 'negozio', 'macro' => 'Moda', 'reparti' => ['Abbigliamento' => 'vestiti abiti cerimonia giacca camicia, firmati, griffe, abito da sera, borsa firmata, boutique, designer clothes']],
    'shoes' => ['tipo' => 'negozio', 'macro' => 'Moda', 'reparti' => ['Scarpe' => 'scarpe stivali sandali scarpe da ginnastica ciabatte, scarpe donna, scarpe uomo, scarpe bambino, scarpe eleganti, scarpe da cerimonia, decolletè, tacchi, mocassini, stivaletti, sneakers, scarpe comode, scarpe larghe, scarpe numeri grandi, scarpe che fanno male, pantofole, chaussures, bottes, baskets, sandales, shoes, boots, trainers, sneakers']],
    'jewelry' => ['tipo' => 'negozio', 'macro' => 'Moda', 'reparti' => [
        'Gioielli' => 'anelli fedi collane bracciali orecchini oro argento, fedi nuziali, anello di fidanzamento, solitario, diamanti, pandora, catenina, battesimo oro, compro oro, vendere oro, incisione, riparare collana, allargare anello, bijouterie, bijoux, bague, alliance, collier, jewellery, wedding ring, engagement ring, necklace',
        'Orologi' => 'orologi orologio cinturino batteria orologio riparazione, cambio pila orologio, orologio fermo, orologiaio, horlogerie, montre, pile montre, watch, watch battery, watchmaker',
    ]],
    'watches' => ['tipo' => 'negozio', 'macro' => 'Moda', 'reparti' => ['Orologi' => 'orologi orologio cinturino batteria riparazione, cambio pila orologio, orologiaio, horlogerie, montre, watch, watchmaker']],
    'bag' => ['tipo' => 'negozio', 'macro' => 'Moda', 'reparti' => ['Borse' => 'borse borsa zaini valigie portafogli cinture, valigia, trolley, bagaglio a mano, zaino scuola, pelletteria, maroquinerie, sac a main, valise, handbag, suitcase, luggage, wallet']],
    'leather' => ['tipo' => 'negozio', 'macro' => 'Moda', 'reparti' => ['Pelletteria' => 'pelletteria, borse in pelle, giacca di pelle, cinture in pelle, portafogli, pelle, cuoio, maroquinerie, cuir, leather goods, leather jacket']],
    'fashion_accessories' => ['tipo' => 'negozio', 'macro' => 'Moda', 'reparti' => ['Accessori moda' => 'cappelli, sciarpe, foulard, guanti, cinture, bigiotteria, cravatte, ombrelli, chapeaux, echarpes, accessoires de mode, hats, scarves, fashion accessories']],
    'baby_goods' => ['tipo' => 'negozio', 'macro' => 'Moda', 'reparti' => ['Bambini' => 'passeggino seggiolino pannolini vestiti neonato culla biberon, trio, ovetto, seggiolino auto, lettino, fasciatoio, corredino, body neonato, sterilizzatore, lista nascita, puericultura, puericulture, poussette, siege auto, berceau, pram, stroller, car seat, baby clothes']],

    // ── Casa e fai da te ─────────────────────────────────────────────────────
    'hardware' => ['tipo' => 'negozio', 'macro' => 'Casa e fai da te', 'reparti' => [
        'Utensili' => 'trapano avvitatore martello cacciavite pinze seghetto flessibile',
        'Minuteria' => 'viti chiodi tasselli bulloni colla silicone nastro',
        'Elettricita' => 'lampadine prese cavi prolunga interruttore',
        'Idraulica' => 'rubinetto tubo guarnizioni raccordi',
    ]],
    'doityourself' => ['tipo' => 'negozio', 'macro' => 'Casa e fai da te', 'reparti' => [
        'Utensili' => 'trapano avvitatore martello cacciavite', 'Vernici' => 'vernice pittura pennelli rulli', 'Legno e taglio' => 'pannelli legno, taglio legno su misura, mensole, battiscopa, laminato, mattonelle, bricolage, brico, diy store',
    ]],
    'paint' => ['tipo' => 'negozio', 'macro' => 'Casa e fai da te', 'reparti' => ['Colori' => 'vernice pittura idropittura smalto pennelli rulli stucco antimuffa, colorificio, tinte su misura, mazzetta colori, pittura lavabile, impregnante legno, vernice per ferro, spray, resina, carta da parati, quarzo, peinture, vernis, rouleau, paint shop, paint, varnish']],
    'trade' => ['tipo' => 'negozio', 'macro' => 'Casa e fai da te', 'reparti' => ['Materiali edili' => 'materiali edili, edilizia, cemento, calce, sabbia, mattoni, blocchi, cartongesso, piastrelle, gres, pavimenti, sanitari, rubinetteria, legname, travi, tegole, isolante, materiaux de construction, carrelage, builders merchant, building materials, tiles, timber']],
    'tiles' => ['tipo' => 'negozio', 'macro' => 'Casa e fai da te', 'reparti' => ['Piastrelle' => 'piastrelle, pavimenti, rivestimenti, gres porcellanato, parquet, bagno, sanitari, arredo bagno, carrelage, tiles']],
    'bathroom_furnishing' => ['tipo' => 'negozio', 'macro' => 'Casa e fai da te', 'reparti' => ['Arredo bagno' => 'arredo bagno, sanitari, box doccia, mobile bagno, rubinetteria, piatto doccia, vasca idromassaggio, salle de bain, bathroom']],

    // ── Auto, moto e bici ────────────────────────────────────────────────────
    'fuel' => ['tipo' => 'servizio', 'macro' => 'Auto e moto', 'reparti' => ['Carburante' => 'benzina gasolio diesel gpl metano aria gomme lavaggio, distributore aperto, self service, self 24 ore, pieno, rifornimento, adblue, gonfiare gomme, cambio olio, station service, essence, gazole, petrol station, gas station, fuel']],
    'car_wash' => ['tipo' => 'servizio', 'macro' => 'Auto e moto', 'reparti' => ['Lavaggio' => 'lavaggio auto autolavaggio interni aspirapolvere, lavaggio a mano, lavaggio esterno, lavaggio interni, igienizzazione interni, sanificazione auto, lucidatura, lavaggio sedili, lavaggio moto, lavaggio furgone, self service lavaggio, gettoni, lavage auto, lavage voiture, car wash, valeting, car detailing']],
    'car' => ['tipo' => 'negozio', 'macro' => 'Auto e moto', 'reparti' => ['Auto' => 'auto nuove auto usate km zero permuta finanziamento, concessionaria, auto aziendali, noleggio lungo termine, valutazione usato, auto elettrica, ibrida, fiat, toyota, volkswagen, voiture occasion, concessionnaire, used cars, car dealer, new cars']],
    'car_parts' => ['tipo' => 'negozio', 'macro' => 'Auto e moto', 'reparti' => ['Ricambi' => 'ricambi batteria pastiglie freni olio motore filtro tergicristalli lampadine auto, ricambi originali, ricambi usati, autoricambi, spazzole tergicristallo, catene da neve, liquido refrigerante, autoradio, pieces auto, pieces detachees, car parts, spare parts, wiper blades']],
    'car_rental' => ['tipo' => 'servizio', 'macro' => 'Auto e moto', 'reparti' => ['Noleggio' => 'noleggio auto, noleggio furgone, noleggio pulmino, noleggio con conducente, noleggio 9 posti, auto a noleggio, noleggio breve, location voiture, location utilitaire, car rental, van hire, rent a car']],
    'motorcycle' => ['tipo' => 'negozio', 'macro' => 'Auto e moto', 'reparti' => ['Moto' => 'moto scooter casco ricambi moto tagliando moto, motorino, cinquantino, moto usate, abbigliamento moto, giacca moto, guanti moto, gomme moto, moto elettrica, quad, moto, scooter, casque, motorbike, helmet, motorcycle dealer']],
    'motorcycle_repair' => ['tipo' => 'servizio', 'macro' => 'Auto e moto', 'reparti' => ['Officina moto' => 'meccanico moto, officina moto, tagliando moto, tagliando scooter, riparazione scooter, cambio gomme moto, moto non parte, carburatore, catena moto, revisione moto, garage moto, motorcycle repair, motorbike mechanic']],
    'tyres' => ['tipo' => 'servizio', 'macro' => 'Auto e moto', 'reparti' => ['Gomme' => 'gomme pneumatici cambio gomme invernali equilibratura']],
    'car_repair' => ['tipo' => 'servizio', 'macro' => 'Auto e moto', 'reparti' => ['Officina' => 'tagliando freni batteria revisione cambio olio frizione']],
    'bicycle' => ['tipo' => 'negozio', 'macro' => 'Sport', 'reparti' => ['Bici' => 'bici bicicletta bici elettrica camera d aria riparazione bici, mountain bike, bici da corsa, bici bambino, ebike, monopattino, monopattino elettrico, gonfiare ruota bici, cambio bici, freni bici, catena bici, noleggio bici, velo, velo electrique, trottinette, bike shop, e-bike, bike repair, scooter electrique']],

    // ── Sport, svago e tempo libero ──────────────────────────────────────────
    'sports' => ['tipo' => 'negozio', 'macro' => 'Sport', 'reparti' => ['Sport' => 'scarpe da ginnastica tuta pallone attrezzi palestra bici caccia pesca, scarpe da calcio, scarpe da corsa, scarpe running, scarpe da tennis, racchetta padel, racchetta tennis, divisa calcio, maglia squadra, tuta sportiva, costume piscina, occhialini, sci, scarponi, zaino trekking, articles de sport, chaussures de foot, sports shop, running shoes, football boots']],
    'fishing' => ['tipo' => 'negozio', 'macro' => 'Sport', 'reparti' => ['Pesca' => 'pesca, canna da pesca, mulinello, esche, ami, lenze, articoli da pesca, licenza di pesca, pesca sportiva, surfcasting, peche, canne a peche, appats, fishing tackle, fishing rod, bait']],
    'hunting' => ['tipo' => 'negozio', 'macro' => 'Sport', 'reparti' => ['Caccia' => 'caccia, armeria, fucile, cartucce, porto d armi, abbigliamento caccia, cani da caccia, chasse, armurerie, hunting, gun shop']],
    'musical_instrument' => ['tipo' => 'negozio', 'macro' => 'Svago', 'reparti' => ['Strumenti musicali' => 'strumenti musicali, chitarra, pianoforte, tastiera, batteria musicale, violino, fisarmonica, corde chitarra, amplificatore, microfono, spartiti, noleggio strumenti, instruments de musique, guitare, piano, musical instruments, guitar, music shop']],
    'fitness_centre' => ['tipo' => 'servizio', 'macro' => 'Sport', 'reparti' => ['Palestra' => 'palestra pesi corsi fitness personal trainer abbonamento, sala pesi, crossfit, pilates, yoga, zumba, spinning, functional, body building, dimagrire, perdere peso, tonificare, abbonamento mensile, ingresso giornaliero, palestra aperta domenica, salle de sport, musculation, gym, fitness, personal trainer, weight training']],
    'sports_centre' => ['tipo' => 'servizio', 'macro' => 'Sport', 'reparti' => ['Sport' => 'campo calcetto piscina tennis padel corsi, campo da calcetto, prenotare campo, campo da padel, campo da tennis, scuola calcio, pallavolo, basket, terrain de foot, padel, tennis court, football pitch']],
    'swimming_pool' => ['tipo' => 'servizio', 'macro' => 'Sport', 'reparti' => ['Piscina' => 'piscina, nuoto, corso di nuoto, nuoto bambini, acquagym, idrobike, nuoto libero, piscina coperta, piscina estiva, piscine, natation, aquagym, swimming pool, swimming lessons']],
    'dance' => ['tipo' => 'servizio', 'macro' => 'Sport', 'reparti' => ['Danza e ballo' => 'scuola di danza, danza classica, danza moderna, hip hop, ballo, balli latini, salsa, bachata, tango, liscio, ballo di coppia, saggio di danza, ecole de danse, cours de danse, dance school, dance lessons, ballet']],
    'music_school' => ['tipo' => 'servizio', 'macro' => 'Svago', 'reparti' => ['Scuola di musica' => 'scuola di musica, lezioni di chitarra, lezioni di pianoforte, canto, lezioni di canto, batteria, violino, solfeggio, conservatorio, ecole de musique, cours de guitare, cours de piano, music school, guitar lessons, piano lessons, singing lessons']],
    'language_school' => ['tipo' => 'servizio', 'macro' => 'Scuola e ufficio', 'reparti' => ['Lingue' => 'scuola di lingue, corso di inglese, inglese, francese, spagnolo, tedesco, certificazione inglese, cambridge, ielts, italiano per stranieri, ecole de langues, cours d anglais, language school, english lessons']],
    'school' => ['tipo' => 'servizio', 'macro' => 'Scuola e ufficio', 'reparti' => ['Scuola e ripetizioni' => 'ripetizioni, doposcuola, aiuto compiti, ripetizioni matematica, recupero debiti, preparazione esami, maturita, test universitari, corsi serali, corsi professionali, soutien scolaire, cours particuliers, tutoring, after school, homework help']],
    'kindergarten' => ['tipo' => 'servizio', 'macro' => 'Scuola e ufficio', 'reparti' => ['Asilo' => 'asilo nido scuola infanzia bambini, materna, iscrizione asilo, sezione primavera, ludoteca, baby parking, creche, ecole maternelle, nursery, kindergarten, daycare']],
    'childcare' => ['tipo' => 'servizio', 'macro' => 'Scuola e ufficio', 'reparti' => ['Bambini' => 'baby parking, ludoteca, babysitter, centro estivo, feste per bambini, animazione, garderie, nounou, babysitting, childcare, summer camp']],
    'beach_resort' => ['tipo' => 'servizio', 'macro' => 'Svago', 'reparti' => ['Lido' => 'lido, stabilimento balneare, ombrellone, lettino, sdraio, spiaggia, abbonamento ombrellone, chiosco sulla spiaggia, plage privee, parasol, transat, beach club, sunbed, umbrella']],
    'cinema' => ['tipo' => 'altro', 'macro' => 'Svago', 'reparti' => ['Cinema' => 'cinema, film, programmazione, biglietti cinema, spettacolo, cine, seance, movie, film showtimes']],
    'museum' => ['tipo' => 'altro', 'macro' => 'Svago', 'reparti' => ['Museo' => 'museo, mostra, orari museo, biglietto museo, visita guidata, musee, exposition, museum, exhibition']],
    'hairdresser' => ['tipo' => 'servizio', 'macro' => 'Bellezza', 'reparti' => ['Capelli' => 'taglio piega colore tinta barba shampoo']],
    'beauty' => ['tipo' => 'servizio', 'macro' => 'Bellezza', 'reparti' => ['Estetica' => 'ceretta manicure pedicure unghie trucco massaggio']],
    'tattoo' => ['tipo' => 'servizio', 'macro' => 'Bellezza', 'reparti' => ['Tatuaggi' => 'tatuaggio, tatuaggi, tatuatore, piercing, coprire tatuaggio, rimozione tatuaggio, tatuaggio piccolo, tatouage, tatoueur, tattoo, tattoo artist']],
    'bookmaker' => ['tipo' => 'altro', 'macro' => 'Svago', 'reparti' => ['Scommesse' => 'scommesse, sala scommesse, giocata, schedina, snai, sisal, slot, paris sportifs, betting shop, bookmaker']],
    'events_venue' => ['tipo' => 'servizio', 'macro' => 'Svago', 'reparti' => ['Sala ricevimenti' => 'sala ricevimenti, sala per feste, matrimonio, location matrimonio, festa diciottesimo, festa di laurea, sala per comunione, banchetti, salle de reception, salle des fetes, wedding venue, party venue, banquet hall']],

    // ── Servizi ──────────────────────────────────────────────────────────────
    'post_office' => ['tipo' => 'servizio', 'macro' => 'Servizi utili', 'reparti' => ['Poste' => 'spedire pacco raccomandata bollettino pensione spid, ritirare pacco, ritiro raccomandata, giacenza, francobolli, postepay, libretto postale, buono fruttifero, pagare bollette, poste, colis, lettre recommandee, post office, parcel, registered letter']],
    'bank' => ['tipo' => 'servizio', 'macro' => 'Servizi utili', 'reparti' => ['Banca' => 'conto bonifico prelievo mutuo, aprire conto, conto corrente, prestito, carta di credito, bancomat, versamento, cassetta di sicurezza, cambio valuta, mutuo prima casa, banque, compte, pret, retrait, bank account, loan, mortgage, cash machine']],
    'atm' => ['tipo' => 'servizio', 'macro' => 'Servizi utili', 'reparti' => ['Bancomat' => 'bancomat, prelievo, prelevare contanti, sportello, distributeur, retrait, cashpoint, atm']],
    'insurance' => ['tipo' => 'servizio', 'macro' => 'Servizi utili', 'reparti' => ['Assicurazioni' => 'assicurazione auto rc auto casa vita polizza, assicurazione moto, preventivo assicurazione, rinnovo assicurazione, incidente, sinistro, cid, constatazione amichevole, assicurazione casa, infortuni, polizza vita, tutela legale, assurance auto, assurance habitation, sinistre, car insurance, home insurance, insurance quote']],
    'estate_agent' => ['tipo' => 'servizio', 'macro' => 'Servizi utili', 'reparti' => ['Immobili' => 'casa in vendita affitto appartamento terreno valutazione casa, case in affitto, casa in affitto, appartamento in affitto, monolocale, bilocale, villa, villetta, terreno edificabile, locale commerciale, vendere casa, comprare casa, stima casa, agenzia immobiliare, affitto studenti, agence immobiliere, appartement a louer, maison a vendre, estate agent, flat to rent, house for sale']],
    'accountant' => ['tipo' => 'servizio', 'macro' => 'Servizi utili', 'reparti' => ['Commercialista' => 'dichiarazione dei redditi 730 partita iva contabilita fatture isee, modello unico, aprire partita iva, regime forfettario, fatturazione elettronica, buste paga, consulente del lavoro, bilancio, f24, imu, successione, caf, patronato, rimborso tasse, cartella esattoriale, rottamazione, expert comptable, declaration d impots, comptabilite, accountant, tax return, bookkeeping, payroll']],
    'tax_advisor' => ['tipo' => 'servizio', 'macro' => 'Servizi utili', 'reparti' => ['Fisco' => 'consulente fiscale, tasse, 730, isee, dichiarazione redditi, caf, patronato, partita iva, conseiller fiscal, impots, tax advisor, tax return']],
    'lawyer' => ['tipo' => 'servizio', 'macro' => 'Servizi utili', 'reparti' => ['Avvocato' => 'avvocato causa separazione eredita contratto consulenza legale, divorzio, affidamento figli, assegno di mantenimento, sfratto, recupero crediti, multa, ricorso, incidente stradale, risarcimento danni, licenziamento, avvocato penalista, avvocato civilista, querela, testamento, avocat, divorce, conseil juridique, lawyer, solicitor, legal advice, divorce lawyer']],
    'notary' => ['tipo' => 'servizio', 'macro' => 'Servizi utili', 'reparti' => ['Notaio' => 'notaio rogito compravendita testamento procura, atto notarile, donazione, successione, costituzione societa, autentica firma, passaggio di proprieta, mutuo, notaire, acte de vente, notary, deed']],
    'travel_agency' => ['tipo' => 'servizio', 'macro' => 'Servizi utili', 'reparti' => ['Viaggi' => 'viaggi vacanze biglietti aereo treno crociera pacchetti, viaggio di nozze, last minute, settimana bianca, gita, pellegrinaggio, viaggi organizzati, biglietti nave, traghetto, voli low cost, visto, agence de voyage, billets d avion, sejour, travel agent, holidays, flights, cruise, honeymoon']],
    'driving_school' => ['tipo' => 'servizio', 'macro' => 'Servizi utili', 'reparti' => ['Patenti' => 'patente patente b patente moto rinnovo patente guide teoria, patentino, patente am, patente a2, patente c, cqc, foglio rosa, esame teoria, esame di guida, lezioni di guida, recupero punti, duplicato patente, patente nautica, pratiche auto, passaggio di proprieta, auto ecole, permis de conduire, code de la route, driving school, driving lessons, driving licence']],
    'energy_supplier' => ['tipo' => 'servizio', 'macro' => 'Servizi utili', 'reparti' => ['Luce e gas' => 'luce e gas, bolletta luce, bolletta gas, cambio fornitore, offerta luce, enel, eni plenitude, edison, contratto luce, voltura, allaccio contatore, bolletta alta, fournisseur electricite, facture gaz, energy supplier, electricity bill, gas bill']],
    'employment_agency' => ['tipo' => 'servizio', 'macro' => 'Servizi utili', 'reparti' => ['Lavoro' => 'agenzia per il lavoro, cerco lavoro, offerte di lavoro, curriculum, lavoro interinale, badante, colf, agence d interim, emploi, recruitment agency, job agency']],
    'hotel' => ['tipo' => 'servizio', 'macro' => 'Dormire', 'reparti' => ['Camere' => 'camera dormire notte colazione, camera doppia, camera singola, mezza pensione, pensione completa, parcheggio, animali ammessi, piscina, centro benessere, spa, chambre, nuit, room, night']],
    'guest_house' => ['tipo' => 'servizio', 'macro' => 'Dormire', 'reparti' => ['Camere' => 'camera dormire notte colazione, affittacamere, camera matrimoniale, chambre d hotes, room, night']],
    'hostel' => ['tipo' => 'servizio', 'macro' => 'Dormire', 'reparti' => ['Ostello' => 'ostello, posto letto, dormitorio, economico, auberge de jeunesse, hostel, dormitory']],
    'camp_site' => ['tipo' => 'servizio', 'macro' => 'Dormire', 'reparti' => ['Campeggio' => 'campeggio, tenda, piazzola, bungalow, villaggio turistico, camper, roulotte, camping, emplacement, campsite, tent pitch']],
    'caravan_site' => ['tipo' => 'servizio', 'macro' => 'Dormire', 'reparti' => ['Area camper' => 'area camper, sosta camper, camper service, scarico camper, aire de camping-car, motorhome, caravan park']],
    // ── Senise, dati Google (15/12/2026): riscaldamento d'inverno, patronati, ospedale ─────────
    'firewood' => ['tipo' => 'negozio', 'macro' => 'Casa e riscaldamento', 'reparti' => [
        'Legna e pellet' => 'legna da ardere, legna al quintale, legna secca, legna di quercia, legna di faggio, ceppi, tronchetti, pellet, bancale pellet, sacchi pellet, pellet in offerta, pellet consegna a domicilio, pagamento alla consegna, carbonella, bricchetti, bois de chauffage, granules, firewood, wood pellets',
    ]],
    'fireplace' => ['tipo' => 'negozio', 'macro' => 'Casa e riscaldamento', 'reparti' => [
        'Stufe e camini' => 'stufa a pellet, stufa a legna, termostufa, termocamino, camino, inserto camino, canna fumaria, pulizia stufa, manutenzione stufa a pellet, pellet, poele a granules, cheminee, pellet stove, fireplace',
    ]],
    'agrarian' => ['tipo' => 'negozio', 'macro' => 'Casa e riscaldamento', 'reparti' => [
        'Agraria' => 'consorzio agrario, mangimi, sementi, concimi, piantine, attrezzi agricoli, motosega, decespugliatore, pellet, legna, abbigliamento da lavoro, produits agricoles, farm supplies',
    ]],
    'gas' => ['tipo' => 'negozio', 'macro' => 'Casa e riscaldamento', 'reparti' => ['Gas in bombola' => 'bombola gpl, bombole gas, gas in bombola, consegna bombole, gas per cucina, bouteille de gaz, gas cylinder']],
    'sawmill' => ['tipo' => 'servizio', 'macro' => 'Casa e riscaldamento', 'reparti' => ['Segheria' => 'segheria, legname, travi, tavole, legna da ardere, scierie, sawmill']],
    'chimney_sweeper' => ['tipo' => 'servizio', 'macro' => 'Casa e riscaldamento', 'reparti' => ['Canne fumarie' => 'spazzacamino, pulizia canna fumaria, pulizia camino, pulizia stufa, ramoneur, chimney sweep']],
    'union' => ['tipo' => 'servizio', 'macro' => 'Servizi utili', 'reparti' => [
        'Patronato e CAF' => 'patronato, caf, isee, 730, spid, pensione, domanda pensione, naspi, disoccupazione, assegno unico, invalidità, accompagnamento, inps, red, successione, colf e badanti, sindacato, syndicat, trade union',
    ]],
    'hospital' => ['tipo' => 'salute', 'macro' => 'Salute', 'reparti' => ['Ospedale' => 'ospedale, pronto soccorso, guardia medica, cup, prenotazione visite, analisi, radiologia, hopital, urgences, hospital, emergency']],
];
