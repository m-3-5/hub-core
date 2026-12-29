<?php

return [

    /*
  |--------------------------------------------------------------------------
  | WordPress bridge (ponte SSO da sito cliente)
  |--------------------------------------------------------------------------
  |
  | Il sito WordPress genera un link firmato verso /auth/wp-bridge con
  | tenant, wp_user, ts e sig = HMAC-SHA256(tenant|wp_user|ts, secret).
  |
  */
    'bridge_secret' => env('HUB_BRIDGE_SECRET'),

    // Annunci condivisi con piramide35.com: stessi annunci, due grafiche. piramide35 chiama /api/annunci-condivisi/*
    // con la firma X-Hub-Signature = sha256=HMAC(timestamp.corpo, ANNUNCI_CONDIVISI_SEGRETO). La chiave la scrive Max nei due .env.
    // Ricerca nel comune («c'è questo a Senise?»): domande alle aziende che l'hanno chiesto quando non si trova niente,
    // e una copia di ogni ricerca a Max. Le domande alle aziende si accendono con HUB_DOMANDE_AZIENDE=true (Max).
    // Traduzioni chieste gratis dai clienti («chiedi a Max»): di notte le fa l'IA (traduzioni:richieste). false = le fa solo Max a mano.
    'traduzioni_notte' => (bool) env('HUB_TRADUZIONI_NOTTE', true),

    'ricerca' => [
        'domande_aziende' => (bool) env('HUB_DOMANDE_AZIENDE', false),
        'domande_al_giorno' => (int) env('HUB_DOMANDE_AL_GIORNO', 5),
        // A Max (14/12/2026): niente più un'email per ogni ricerca. Un solo riassunto al giorno (ricerca:riassunto, ore 20:00).
        // avvisa_max spegne anche il riassunto; avvisa_max_subito riaccende le email una per una (solo per prove).
        'avvisa_max' => (bool) env('HUB_RICERCA_AVVISA_MAX', true),
        'avvisa_max_subito' => (bool) env('HUB_RICERCA_AVVISA_MAX_SUBITO', false),
        // Fase 7: il lunedì alle aziende trovate «Questa settimana ti hanno trovato X volte» (ricerca:settimana). Accesa da Max il 14/12/2026.
        'settimana_aziende' => (bool) env('HUB_SETTIMANA_AZIENDE', true),
        // Fase 7 (Max 14/12/2026): annunci da controllare e contenuti segnalati non più uno per uno, ma nel riassunto della sera.
        // true riaccende le email subito.
        'controlli_subito' => (bool) env('HUB_CONTROLLI_SUBITO', false),
        // Ricerca fuori dall'app (13/12/2026, Max): se nell'app non c'è niente, 2° gradino la mappa libera (OpenStreetMap, gratis),
        // 3° gradino Gemini con la ricerca web. Le attività trovate diventano profili nascosti (attivita_trovate).
        'web' => (bool) env('HUB_RICERCA_WEB', true),
        'osm_url' => env('HUB_RICERCA_OSM_URL', 'https://overpass-api.de/api/interpreter'),
        // server di riserva della stessa mappa libera: se il primo è pieno (502/504/429) si prova il successivo
        'osm_riserva' => array_filter(explode(',', (string) env('HUB_RICERCA_OSM_RISERVA', 'https://overpass.private.coffee/api/interpreter,https://overpass.kumi.systems/api/interpreter'))),
        'gemini' => (bool) env('HUB_RICERCA_GEMINI', true),
        'gemini_al_giorno' => (int) env('HUB_RICERCA_GEMINI_AL_GIORNO', 30),   // tetto: oltre, Gemini si ferma fino a domani
        // Sistema misto (Max 14/12/2026): un file per comune con le attività della mappa (ricerca:importa). Nei test: una cartella vuota.
        'mappa_cartella' => env('HUB_RICERCA_MAPPA_CARTELLA', 'storage/app/osm'),
        'cache_giorni' => (int) env('HUB_RICERCA_CACHE_GIORNI', 15),          // la stessa ricerca nello stesso paese non si paga due volte
        // 13/12/2026 (Max): la prima ricerca in un paese riempie da sola tutto il paese dalla mappa (gratis).
        // Le grandi città no (troppe attività, risultati lontani): si cerca solo intorno a chi cerca, entro pochi km.
        'popola_da_solo' => (bool) env('HUB_RICERCA_POPOLA', true),
        'raggio_km' => 2,          // proposta per le grandi città
        'raggio_max_km' => 10,     // il cliente può scrivere i km, mai oltre
        'grandi_citta' => ['roma', 'rome', 'milano', 'milan', 'napoli', 'naples', 'torino', 'turin', 'palermo', 'genova', 'genoa', 'bologna',
            'firenze', 'florence', 'bari', 'catania', 'verona', 'venezia', 'venice', 'messina', 'padova', 'trieste', 'parma', 'brescia', 'prato',
            'taranto', 'modena', 'reggio calabria', 'reggio emilia', 'perugia', 'ravenna', 'livorno', 'cagliari', 'foggia', 'rimini', 'salerno',
            'paris', 'parigi', 'london', 'londra', 'berlin', 'berlino', 'madrid', 'barcelona', 'barcellona', 'algeri', 'alger', 'algiers',
            'new york', 'tunisi', 'tunis', 'casablanca', 'bruxelles', 'vienna', 'wien', 'lisbona', 'lisboa', 'amsterdam', 'monaco di baviera', 'münchen'],
    ],

    'annunci_condivisi' => [
        'secret' => env('ANNUNCI_CONDIVISI_SEGRETO'),
        'piramide_url' => rtrim((string) env('PIRAMIDE_URL', 'https://piramide35.com'), '/'),
    ],

    // Elenco pubblico di piramide35.com: piramide:sync lo legge e porta tra le promo di inm35.it SOLO le voci scelte qui
    // (slug delle pagine paese, "settore-..." per i tipi di attività, "servizio-..." per i servizi). Si cambia con PIRAMIDE_SELEZIONE.
    // «Passa alla tua attività» nell'admin (vista cliente, 19/12/2026): lo slug dell'attività di Max (M 3.5).
    'attivita_di_max' => env('HUB_ATTIVITA_DI_MAX', 'piramide35'),
    // Attività di cui Max (super admin) è anche titolare: solo per queste può dare il consenso a Max Junior dal suo account (20/12/2026).
    // Max Junior risulta assente se non legge le richieste da 15 minuti: allora risponde Max automatico (20/12/2026)
    'junior_presenza' => (bool) env('HUB_JUNIOR_PRESENZA', true),

    'attivita_titolare_max' => array_values(array_filter(array_map('trim', explode(',', (string) env('HUB_ATTIVITA_TITOLARE_MAX', 'm-35-srl,piramide35'))))),
    'piramide_feed' => env('PIRAMIDE_FEED_URL', 'https://piramide35.com/feed/inm35.json'),
    'piramide_selezione' => array_filter(array_map('trim', explode(',', (string) env(
        'PIRAMIDE_SELEZIONE',
        'senise,colobraro,tursi,matera,corigliano-rossano,settore-bb-case-vacanze,settore-ristoranti-pizzerie,settore-aziende-agricole-cantine,settore-negozi-online-ecommerce'
    )))),

    // Bozze di promo create da post esterni (Facebook…): da quali host si scarica la foto (https, suffisso del dominio).
    'promo_import' => [
        'image_hosts' => ['fbcdn.net', 'cdninstagram.com', 'facebook.com'],
    ],

    // Vita dei siti creati con Max: chi non paga o non li usa più riceve un avviso, poi il sito va nell'archivio dell'amministratore.
    // Spento finché non si mette HUB_SITE_LIFECYCLE=true (il comando hub:sites-lifecycle senza --apply mostra solo cosa farebbe).
    'site_lifecycle' => [
        'enabled' => (bool) env('HUB_SITE_LIFECYCLE', false),
        'inactive_days' => (int) env('HUB_SITE_INACTIVE_DAYS', 120),
        'grace_days' => (int) env('HUB_SITE_GRACE_DAYS', 14),
        'unverified_days' => (int) env('HUB_SITE_UNVERIFIED_DAYS', 30),
    ],

    // Email «un'idea a settimana» ai clienti (sempre con il link per non riceverle più).
    // HUB_MARKETING_OFFER: frase dell'offerta del momento da aggiungere (vuota = nessuna offerta).
    'marketing' => [
        'enabled' => (bool) env('HUB_MARKETING_EMAILS', false), // spente finché Max non le accende
        'offer' => env('HUB_MARKETING_OFFER'),
    ],

    'default_password' => env('HUB_DEFAULT_PASSWORD', 'HubCore2026!'),

    // Immagini promo via Gemini (richiede billing). Se false: volantino + SVG tematici.
    'promo_ai_images' => env('PROMO_AI_IMAGES', false),

    'promo_included_quota' => (int) env('PROMO_INCLUDED_QUOTA', 20),

    'workspace' => [
        'beauty-of-image' => [
            'database' => env('TENANT_BEAUTY_DATABASE', 'hub_beauty'),
            'username' => env('TENANT_BEAUTY_DB_USERNAME'),
            'password' => env('TENANT_BEAUTY_DB_PASSWORD'),
            'url' => env('TENANT_BEAUTY_URL'),
        ],
        'piramide35' => [
            'database' => env('TENANT_PIRAMIDE35_DATABASE', 'hub_piramide35'),
            'username' => env('TENANT_PIRAMIDE35_DB_USERNAME'),
            'password' => env('TENANT_PIRAMIDE35_DB_PASSWORD'),
            'url' => env('TENANT_PIRAMIDE35_URL'),
        ],
    ],

    // Decorazioni natalizie (1 dicembre - 6 gennaio): HUB_NATALE=false per spegnerle. Vedi App\SupportNatale.
    'natale' => (bool) env('HUB_NATALE', true),

    // 'for_types' elenca a chi è rivolto il modulo (azienda, privato, ente).
    // Se un tenant non rientra, il modulo compare comunque in home ma come suggerimento
    // ("Solo per Aziende/Enti"), non cliccabile — vedi HubModules::forTenant().
    'modules' => [
        'promo' => [
            'key' => 'promo',
            'label' => 'Crea promo',
            'description' => 'Volantini e landing promozionali',
            'emoji' => '✨',
            'active' => true,
            'for_types' => ['azienda', 'privato', 'ente'],
        ],
        'services' => [
            'key' => 'services',
            'label' => 'Servizi',
            'description' => 'Link di pagamento Stripe per trattamenti',
            'emoji' => '💆',
            'active' => true,
            'for_types' => ['azienda', 'ente'],
        ],
        'products' => [
            'key' => 'products',
            'label' => 'Prodotti',
            'description' => 'Prodotti con link Stripe e carrello',
            'emoji' => '📦',
            'active' => true,
            'for_types' => ['azienda', 'ente'],
        ],
        'magazzino' => [
            'key' => 'magazzino',
            'label' => 'Magazzino',
            'description' => 'Prodotti dal telefono: scansione, carico e scarico, ricerca nel paese',
            'emoji' => '🏷️',
            'active' => true,
            'for_types' => ['azienda', 'ente'],
        ],
        'quotes' => [
            'key' => 'quotes',
            'label' => 'Preventivi',
            'description' => 'Importo libero con link di pagamento Stripe',
            'emoji' => '🧾',
            'active' => true,
            'for_types' => ['azienda', 'ente'],
        ],
        'shop' => [
            'key' => 'shop',
            'label' => 'Vendi',
            'description' => 'Store e prodotti online',
            'emoji' => '🛍️',
            'active' => false,
            'for_types' => ['azienda', 'ente'],
        ],
        'agenda' => [
            'key' => 'agenda',
            'label' => 'Agenda',
            'description' => 'Prenotazioni e appuntamenti',
            'emoji' => '📅',
            'active' => false,
            'for_types' => ['azienda', 'ente'],
        ],
        'rentals' => [
            'key' => 'rentals',
            'label' => 'Affitti',
            'description' => 'B&B e case vacanza',
            'emoji' => '🏠',
            'active' => false,
            'for_types' => ['azienda', 'privato', 'ente'],
        ],
        'website' => [
            'key' => 'website',
            'label' => 'Crea sito',
            'description' => 'Il tuo sito web',
            'emoji' => '🌐',
            'active' => true,
            'for_types' => ['azienda', 'privato', 'ente'],
        ],
        'classifieds' => [
            'key' => 'classifieds',
            'label' => 'Annunci',
            'description' => 'Affitti, immobili e oggetti in vendita',
            'emoji' => '📋',
            'active' => true,
            'for_types' => ['azienda', 'privato', 'ente'],
        ],
        'giftcard' => [
            'key' => 'giftcard',
            'label' => 'Gift card',
            'description' => 'Buoni regalo e sconti in card',
            'emoji' => '🎁',
            'active' => false,
            'for_types' => ['azienda', 'ente'],
        ],
        'loyalty' => [
            'key' => 'loyalty',
            'label' => 'Card clienti',
            'description' => 'Tessere fedeltà e sconti condivisi tra strutture',
            'emoji' => '💳',
            'active' => false,
            'for_types' => ['azienda', 'ente'],
        ],
        'billing' => [
            'key' => 'billing',
            'label' => 'Pagamenti',
            'description' => 'Stato demo e pagamento Hub Core',
            'emoji' => '🧾',
            'active' => true,
            'for_types' => ['azienda', 'privato', 'ente'],
        ],
    ],

    // Misura degli annunci (Max 29/12/2026, docs/PIANO-CAMPAGNE.md): codici di Google Ads e del Pixel di Facebook.
    // Vuoti = niente codici esterni e niente banner. Pieni = banner dei cookie, e i codici partono solo dopo «Accetta».
    'misure' => [
        'google_ads_id' => env('HUB_GOOGLE_ADS_ID'),            // AW-123456789
        'google_ads_etichette' => [                             // l'etichetta di ogni conversione creata in Google Ads
            'iscrizione' => env('HUB_GOOGLE_ADS_ISCRIZIONE'),
            'sito_online' => env('HUB_GOOGLE_ADS_SITO'),
            'scheda_chiesta' => env('HUB_GOOGLE_ADS_SCHEDA'),
        ],
        'meta_pixel_id' => env('HUB_META_PIXEL_ID'),            // solo cifre
    ],

    // Schede pubbliche delle attività trovate (Max 19/12/2026): elenco del paese e scheda con «Prendila» e «Toglila».
    // Solo i paesi elencati. Su Google da subito (Max 19/12/2026, «non nascondiamole a Google»): HUB_SCHEDE_INDICIZZA=false le rinasconde.
    // Paesi con le schede pubbliche: Senise dal 19/12/2026, gli 11 paesi intorno dal 20/12/2026, Maratea, Matera, Castrovillari e Corigliano-Rossano dal 21/12/2026 (elenchi di Max), Potenza dal 27/12, 26 paesi tra Pollino, costa ionica e Val d'Agri dal 29/12/2026 (ricerche di Max con Gravity).
    'schede_pubbliche' => [
        'comuni' => array_values(array_filter(array_map('trim', explode(',', (string) env('HUB_SCHEDE_COMUNI', "Senise,Chiaromonte,Noepoli,Roccanova,Colobraro,San Giorgio Lucano,Sant'Arcangelo,Francavilla in Sinni,Castronuovo di Sant'Andrea,Fardella,Teana,Episcopia,Maratea,Matera,Castrovillari,Corigliano-Rossano,Potenza,Amendolara,Bernalda,Carbone,Cassano allo Ionio,Cersosimo,Grumento Nova,Lagonegro,Latronico,Lauria,Marsicovetere,Moliterno,Montalbano Jonico,Nova Siri,Oriolo,Pisticci,Policoro,San Costantino Albanese,San Paolo Albanese,San Severino Lucano,Scanzano Jonico,Terranova di Pollino,Trebisacce,Tursi,Valsinni,Viggiano,Villapiana"))))),
        'indicizza' => (bool) env('HUB_SCHEDE_INDICIZZA', true),
        // Persone che hanno chiesto di non comparire mai (Max 19/12/2026): ogni voce = pezzi del nome che devono esserci tutti.
        // Le schede con questi nomi nascono già «rimosse», da qualunque ricerca o elenco arrivino.
        'mai' => [
            ['de-fina', 'teresa'],
            ['de-fina', 'avv'],
            ['de-fina', 'legal'],
        ],
    ],

    // Fase 7 (16/12/2026): magazzino live. Nome e foto dal codice a barre (Open Food Facts, libero, citato sotto la foto).
    'magazzino_live' => [
        'open_food_facts' => (bool) env('OPEN_FOOD_FACTS', true),
        'foto_per_notte' => 100,
    ],
];
