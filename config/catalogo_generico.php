<?php

/*
 * Magazzino generico per tipo di attività (Max 13/12/2026): macro categoria → reparti → parole dei prodotti.
 * Serve alla ricerca nel paese («tachipirina» trova la farmacia anche se non ha un magazzino suo)
 * e, più avanti, a confrontare il magazzino vero di ogni attività. Chiave = tipo della mappa libera (OpenStreetMap).
 * tipo: negozio | servizio | cibo | salute | altro. Parole senza accenti, minuscole.
 */
return [
    'pharmacy' => ['tipo' => 'salute', 'macro' => 'Salute', 'reparti' => [
        'Farmaci da banco' => 'farmaco farmaci medicina medicine pastiglie compresse sciroppo tachipirina paracetamolo aspirina oki moment brufen ibuprofene nurofen voltaren antinfiammatorio antidolorifico mal di testa febbre raffreddore tosse aulin',
        'Farmaci con ricetta' => 'ricetta antibiotico augmentin cortisone insulina pressione',
        'Igiene e cura' => 'cerotti garze disinfettante termometro mascherine pannolini latte in polvere',
        'Integratori e cosmesi' => 'integratori vitamine creme solari dermocosmesi',
    ]],
    'optician' => ['tipo' => 'negozio', 'macro' => 'Salute', 'reparti' => [
        'Occhiali' => 'occhiali vista occhiali da sole montature',
        'Lenti' => 'lenti a contatto liquido lenti',
        'Controlli' => 'controllo vista esame vista',
    ]],
    'hardware' => ['tipo' => 'negozio', 'macro' => 'Casa e fai da te', 'reparti' => [
        'Utensili' => 'trapano avvitatore martello cacciavite pinze seghetto flessibile',
        'Minuteria' => 'viti chiodi tasselli bulloni colla silicone nastro',
        'Elettricita' => 'lampadine prese cavi prolunga interruttore',
        'Idraulica' => 'rubinetto tubo guarnizioni raccordi',
    ]],
    'doityourself' => ['tipo' => 'negozio', 'macro' => 'Casa e fai da te', 'reparti' => [
        'Utensili' => 'trapano avvitatore martello cacciavite', 'Vernici' => 'vernice pittura pennelli rulli',
    ]],
    'bakery' => ['tipo' => 'cibo', 'macro' => 'Alimentari', 'reparti' => [
        'Pane' => 'pane pagnotta panini focaccia', 'Prodotti da forno' => 'biscotti taralli pizza al taglio grissini',
    ]],
    'pastry' => ['tipo' => 'cibo', 'macro' => 'Alimentari', 'reparti' => [
        'Dolci' => 'dolci torta torte pasticcini cornetti cannoli', 'Su ordinazione' => 'torta compleanno torta nuziale confetti',
    ]],
    'butcher' => ['tipo' => 'cibo', 'macro' => 'Alimentari', 'reparti' => [
        'Carne' => 'carne manzo vitello maiale pollo agnello salsiccia macinato bistecca', 'Salumi' => 'salame soppressata prosciutto',
    ]],
    'supermarket' => ['tipo' => 'cibo', 'macro' => 'Alimentari', 'reparti' => [
        'Spesa' => 'spesa pasta latte uova olio acqua frutta verdura detersivi', 'Freschi' => 'formaggi salumi yogurt',
    ]],
    'convenience' => ['tipo' => 'cibo', 'macro' => 'Alimentari', 'reparti' => [
        'Spesa' => 'spesa pasta latte uova olio acqua pane detersivi',
    ]],
    'greengrocer' => ['tipo' => 'cibo', 'macro' => 'Alimentari', 'reparti' => [
        'Frutta e verdura' => 'frutta verdura mele arance patate pomodori insalata',
    ]],
    'tobacco' => ['tipo' => 'negozio', 'macro' => 'Servizi utili', 'reparti' => [
        'Tabacchi' => 'sigarette tabacco accendino', 'Servizi' => 'ricarica telefonica marca da bollo bollettini gratta e vinci lotto superenalotto',
    ]],
    'mobile_phone' => ['tipo' => 'negozio', 'macro' => 'Elettronica', 'reparti' => [
        'Telefoni' => 'cellulare smartphone telefono', 'Accessori' => 'cover caricabatterie cuffie auricolari', 'Assistenza' => 'riparazione schermo sim ricarica',
    ]],
    'electronics' => ['tipo' => 'negozio', 'macro' => 'Elettronica', 'reparti' => [
        'Elettronica' => 'tv televisore computer stampante cuffie', 'Elettrodomestici' => 'lavatrice frigorifero forno phon',
    ]],
    'clothes' => ['tipo' => 'negozio', 'macro' => 'Moda', 'reparti' => [
        'Abbigliamento' => 'vestiti magliette pantaloni giacca cappotto jeans maglione intimo',
    ]],
    'shoes' => ['tipo' => 'negozio', 'macro' => 'Moda', 'reparti' => ['Scarpe' => 'scarpe stivali sandali scarpe da ginnastica ciabatte']],
    'florist' => ['tipo' => 'negozio', 'macro' => 'Casa e regali', 'reparti' => ['Fiori' => 'fiori rose bouquet piante corona funebre']],
    'pet' => ['tipo' => 'negozio', 'macro' => 'Animali', 'reparti' => ['Animali' => 'crocchette mangime lettiera guinzaglio antiparassitario']],
    'stationery' => ['tipo' => 'negozio', 'macro' => 'Scuola e ufficio', 'reparti' => ['Cartoleria' => 'quaderni penne zaino astuccio colori fotocopie']],
    'books' => ['tipo' => 'negozio', 'macro' => 'Scuola e ufficio', 'reparti' => ['Libri' => 'libri libri scolastici romanzi']],
    'newsagent' => ['tipo' => 'negozio', 'macro' => 'Servizi utili', 'reparti' => ['Edicola' => 'giornali riviste quotidiano figurine']],
    'fuel' => ['tipo' => 'servizio', 'macro' => 'Auto e moto', 'reparti' => ['Carburante' => 'benzina gasolio diesel gpl metano aria gomme lavaggio']],
    'car_repair' => ['tipo' => 'servizio', 'macro' => 'Auto e moto', 'reparti' => ['Officina' => 'tagliando freni batteria revisione cambio olio frizione']],
    'tyres' => ['tipo' => 'servizio', 'macro' => 'Auto e moto', 'reparti' => ['Gomme' => 'gomme pneumatici cambio gomme invernali equilibratura']],
    'hairdresser' => ['tipo' => 'servizio', 'macro' => 'Bellezza', 'reparti' => ['Capelli' => 'taglio piega colore tinta barba shampoo']],
    'beauty' => ['tipo' => 'servizio', 'macro' => 'Bellezza', 'reparti' => ['Estetica' => 'ceretta manicure pedicure unghie trucco massaggio']],
    'restaurant' => ['tipo' => 'cibo', 'macro' => 'Mangiare fuori', 'reparti' => ['Cucina' => 'pranzo cena pizza primi secondi asporto']],
    'fast_food' => ['tipo' => 'cibo', 'macro' => 'Mangiare fuori', 'reparti' => ['Asporto' => 'panini pizza patatine kebab asporto']],
    'cafe' => ['tipo' => 'cibo', 'macro' => 'Mangiare fuori', 'reparti' => ['Bar' => 'caffe cappuccino cornetto colazione aperitivo']],
    'bar' => ['tipo' => 'cibo', 'macro' => 'Mangiare fuori', 'reparti' => ['Bar' => 'caffe aperitivo birra spritz']],
    'dentist' => ['tipo' => 'salute', 'macro' => 'Salute', 'reparti' => ['Dentista' => 'denti pulizia carie apparecchio impianto mal di denti']],
    'doctors' => ['tipo' => 'salute', 'macro' => 'Salute', 'reparti' => ['Medico' => 'visita ricetta certificato']],
    'veterinary' => ['tipo' => 'salute', 'macro' => 'Animali', 'reparti' => ['Veterinario' => 'vaccino cane gatto visita veterinaria']],
    'post_office' => ['tipo' => 'servizio', 'macro' => 'Servizi utili', 'reparti' => ['Poste' => 'spedire pacco raccomandata bollettino pensione spid']],
    'bank' => ['tipo' => 'servizio', 'macro' => 'Servizi utili', 'reparti' => ['Banca' => 'conto bonifico prelievo mutuo']],
];
