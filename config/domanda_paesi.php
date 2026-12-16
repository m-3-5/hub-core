<?php

/*
 * Fase 2 del piano «Piramide che impara» (Max 16/12/2026): quanto si cerca, paese per paese, per ogni tipo di attività.
 * Solo numeri veri e verificabili: Google Ads, Strumento parole chiave (account di Max), zona del paese, 12 mesi.
 * Fonte e metodo: piramide-app/docs/ricerche/{paese}.md. Senza campagna attiva Google dà fasce, non numeri precisi.
 *
 * Per ogni paese: 'periodo', 'gruppi' (chiave → numeri) e 'chiavi' (categoria della mappa o macro del catalogo → gruppo).
 *  - frasi  = quante frasi diverse di quel bisogno sono cercate almeno 10 volte al mese nella zona
 *  - fascia = la fascia di Google per la parola principale (ricerche al mese)
 *  - esempi = frasi vere della ricerca
 */
return [
    'senise' => [
        'nome' => 'Senise',
        'periodo' => 'dicembre 2025 - novembre 2026',
        'gruppi' => [
            'ristorazione' => ['bisogno' => 'ristoranti, pizzerie e bar', 'parola' => 'ristoranti', 'fascia' => '100-1.000', 'frasi' => 636,
                'esempi' => ['pizzeria asporto', 'ristorante aperto oggi', 'pizzeria vicino a me', 'senza glutine']],
            'alloggi' => ['bisogno' => 'hotel, b&b e case vacanza', 'parola' => 'hotel', 'fascia' => '100-1.000', 'frasi' => 389,
                'esempi' => ['hotel', 'b&b', 'casa vacanza']],
            'alimentari' => ['bisogno' => 'spesa e alimentari', 'parola' => 'supermercato', 'fascia' => '10-100', 'frasi' => 420,
                'esempi' => ['supermercato aperto oggi', 'panificio', 'macelleria', 'eurospin senise']],
            'negozi' => ['bisogno' => 'moda, regali, ottico, tabacchi e telefonia', 'parola' => 'negozi', 'fascia' => '10-100', 'frasi' => 2094,
                'esempi' => ['scarpe', 'regali di Natale', 'ottico', 'tabacchi aperto']],
            'casa' => ['bisogno' => 'casa e fai da te (ferramenta, mobili, elettrodomestici)', 'parola' => 'ferramenta', 'fascia' => '10-100', 'frasi' => 471,
                'esempi' => ['ferramenta', 'mobili', 'elettrodomestici']],
            'riscaldamento' => ['bisogno' => 'pellet, legna, stufe e gpl', 'parola' => 'pellet', 'fascia' => '10-100', 'frasi' => 308,
                'esempi' => ['bancale pellet in offerta', 'legna al quintale prezzo', 'pellet consegna a domicilio']],
            'auto' => ['bisogno' => 'auto e moto', 'parola' => 'gommista', 'fascia' => '10-100', 'frasi' => 363,
                'esempi' => ['gommista aperto ora', 'carrozzeria', 'benzinaio gpl']],
            'lavori' => ['bisogno' => 'impianti e lavori in casa (elettricista, idraulico, muratore, fabbro)', 'parola' => 'muratore', 'fascia' => '10-100', 'frasi' => 232,
                'esempi' => ['elettricista', 'idraulico', 'muratore', 'imbianchino']],
            'uffici' => ['bisogno' => 'uffici e professionisti (caf, patronato, assicurazioni, avvocato)', 'parola' => 'caf', 'fascia' => '10-100', 'frasi' => 279,
                'esempi' => ['caf vicino a me', 'patronato', 'isee', 'assicurazioni']],
            'farmacia' => ['bisogno' => 'farmacia e salute', 'parola' => 'farmacia', 'fascia' => '10-100', 'frasi' => 194,
                'esempi' => ['farmacia di turno', 'farmacia aperta oggi', 'farmacia vicino a me']],
            'dentista' => ['bisogno' => 'dentista', 'parola' => 'dentista', 'fascia' => '10-100', 'frasi' => 189,
                'esempi' => ['impianti dentali', 'apparecchio invisibile', 'dentista prezzi']],
            'medici' => ['bisogno' => 'medici e fisioterapia', 'parola' => 'medico', 'fascia' => '10-100', 'frasi' => 95,
                'esempi' => ['fisioterapia', 'centro medico', 'medico']],
            'bellezza' => ['bisogno' => 'parrucchiere, estetista e palestra', 'parola' => 'parrucchiere', 'fascia' => '10-100', 'frasi' => 89,
                'esempi' => ['parrucchiere', 'estetista', 'palestra']],
            'famiglia' => ['bisogno' => 'scuola e famiglia (asilo, badante, onoranze funebri)', 'parola' => 'asilo nido', 'fascia' => '10-100', 'frasi' => 57,
                'esempi' => ['asilo nido', 'badante', 'onoranze funebri']],
            'animali' => ['bisogno' => 'veterinario', 'parola' => 'veterinario', 'fascia' => '10-100', 'frasi' => 24,
                'esempi' => ['veterinario']],
            'taxi' => ['bisogno' => 'taxi', 'parola' => 'taxi', 'fascia' => '10-100', 'frasi' => 17,
                'esempi' => ['taxi']],
        ],
        // prima la categoria della mappa (OpenStreetMap), poi la macro del catalogo generico, poi il tipo
        'chiavi' => [
            'pharmacy' => 'farmacia', 'chemist' => 'farmacia', 'dentist' => 'dentista', 'doctors' => 'medici', 'clinic' => 'medici', 'physiotherapist' => 'medici', 'hospital' => 'medici',
            'veterinary' => 'animali', 'taxi' => 'taxi', 'fuel' => 'auto', 'kindergarten' => 'famiglia', 'funeral_directors' => 'famiglia',
            'gym' => 'bellezza', 'fitness_centre' => 'bellezza', 'hardware' => 'casa', 'doityourself' => 'casa', 'furniture' => 'casa', 'electronics' => 'casa',
            'ristorazione' => 'ristorazione', 'alloggi' => 'alloggi', 'alimentari' => 'alimentari', 'auto' => 'auto', 'ferramenta' => 'casa', 'agricoltura' => 'riscaldamento',
            'idraulico' => 'lavori', 'elettricista' => 'lavori', 'edilizia' => 'lavori', 'imbianchino' => 'lavori', 'falegname' => 'lavori', 'fabbro' => 'lavori', 'giardiniere' => 'lavori',
            'parrucchiere' => 'bellezza', 'estetista' => 'bellezza', 'informatica' => 'negozi', 'trasporti' => 'taxi', 'salute' => 'medici',
            'negozio' => 'negozi', 'cibo' => 'ristorazione',
        ],
    ],
];
