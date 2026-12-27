<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    // «Continua con Google»: client OAuth del progetto Google Cloud «Hub Core inm35».
    // Indirizzo di ritorno da autorizzare: {APP_URL}/accedi/google/ritorno. Vuoti = tasto nascosto.
    'google_login' => [
        'client_id' => env('GOOGLE_CLIENT_ID'),
        'client_secret' => env('GOOGLE_CLIENT_SECRET'),
    ],

    // «Collega Facebook»: i post della pagina con l'hashtag diventano promo (e vanno nel sito).
    // App Meta «Hub Core»: ritorno {APP_URL}/facebook/ritorno, webhook {APP_URL}/api/facebook/webhook (campo «feed» delle pagine).
    // Vuoti = funzione nascosta.
    'facebook' => [
        'app_id' => env('FACEBOOK_APP_ID'),
        'app_secret' => env('FACEBOOK_APP_SECRET'),
        'verify_token' => env('FACEBOOK_VERIFY_TOKEN'),
        'graph_version' => env('FACEBOOK_GRAPH_VERSION', 'v27.0'),
        'hashtag' => env('FACEBOOK_HASHTAG', '#promo'),
    ],

    'gemini' => [
        'api_key' => env('GEMINI_API_KEY'),
        // Solo per prove in locale con un finto Gemini: in produzione resta l'indirizzo ufficiale.
        'base_url' => env('GEMINI_BASE_URL', 'https://generativelanguage.googleapis.com'),
        // See https://ai.google.dev/gemini-api/docs/models and pricing (free tier)
        'model' => env('GEMINI_MODEL', 'gemini-2.5-flash'),
        'fallback_models' => array_filter(array_map('trim', explode(',', env(
            'GEMINI_FALLBACK_MODELS',
            'gemini-2.5-flash-lite,gemini-3.5-flash'
        )))),
        // Image generation (may require billing on some accounts)
        'image_model' => env('GEMINI_IMAGE_MODEL', 'gemini-2.5-flash-image'),
        'image_fallback_models' => array_filter(array_map('trim', explode(',', env(
            'GEMINI_IMAGE_FALLBACK_MODELS',
            'gemini-3.1-flash-image,gemini-3-pro-image'
        )))),
    ],

    'hub' => [
        'webhook_url' => env('HUB_WEBHOOK_URL'),
        'webhook_secret' => env('HUB_WEBHOOK_SECRET'),
        'services_webhook_url' => env('HUB_SERVICES_WEBHOOK_URL'),
        // I vecchi indirizzi globali qui sopra sono del sito di Beauty of Image: avvisano SOLO questi tenant.
        // Ogni altro cliente riceve gli avvisi solo al suo indirizzo (hub:site-sync).
        'global_webhook_tenants' => array_values(array_filter(array_map('trim', explode(',', (string) env('HUB_WEBHOOK_TENANTS', 'beauty-of-image'))))),
    ],

    // IndexNow: avvisa i motori di ricerca dei contenuti nuovi o cambiati (attivo da solo in produzione).
    'indexnow' => [
        'enabled' => env('INDEXNOW_ENABLED'),
        'key' => env('INDEXNOW_KEY'),
    ],

    // Token Max Junior (Max 19/12/2026): saldo separato dal credito €. Ricariche spente finché IVA e fatturazione non sono verificate.
    'token_max_junior' => [
        'regalo' => (int) env('HUB_TOKEN_MJ_REGALO', 100),
        'regalo_giorni' => (int) env('HUB_TOKEN_MJ_REGALO_GIORNI', 90),
        'pacchetti' => [10 => 100, 20 => 220, 50 => 600],   // euro => token; 50 € la ricarica consigliata
        'ricariche' => (bool) env('HUB_TOKEN_MJ_RICARICHE', false),
    ],

    'hub_billing' => [
        'secret_key' => env('HUB_STRIPE_SECRET_KEY'),
        'api_base' => env('HUB_STRIPE_API_BASE', 'https://api.stripe.com'),
        'webhook_secret' => env('HUB_STRIPE_WEBHOOK_SECRET'),
        // Prova gratuita (free_days) senza carta; poi l'euro di lancio; poi trial_days di prova prima del canone: il primo canone parte dopo ~4 mesi.
        'free_days' => (int) env('HUB_FREE_DAYS', 30),
        'trial_days' => (int) env('HUB_TRIAL_DAYS', 90),
        'monthly_price_eur' => (int) env('HUB_MONTHLY_PRICE_EUR', 9),
        'annual_price_eur' => (int) env('HUB_ANNUAL_PRICE_EUR', 79),
        // Offerta di lancio per i clienti azienda/ente: 1€ chiesto DOPO la prova gratuita (free_days),
        // tutti i moduli inclusi nel canone, nessuna attivazione per modulo. I privati
        // restano sempre gratis (subscription_status=free), non toccati da questa offerta.
        'launch_offer_price_eur' => (int) env('HUB_LAUNCH_OFFER_PRICE_EUR', 1),
        // Paghi quello che pubblichi (spento finché HUB_PAY_PER_USE=true): annunci gratis; promo, prodotti e servizi
        // 1 € l'uno, che scende con l'uso nel mese; chi ha il sito ne ha alcuni inclusi. Si pubblica subito con la
        // carta salvata e si addebita dopo bill_after_days giorni, tutto insieme (una sola commissione Stripe).
        'pay_per_use' => [
            'enabled' => (bool) env('HUB_PAY_PER_USE', true),
            'included_with_site' => (int) env('HUB_PPU_INCLUDED_WITH_SITE', 3), // per tipo: promo, prodotti, servizi
            'bill_after_days' => (int) env('HUB_PPU_BILL_AFTER_DAYS', 30),
            // Sito con l'IA: prezzo fisso, una volta sola alla prima pubblicazione (le modifiche non costano).
            'site_cents' => (int) env('HUB_PPU_SITE_CENTS', 100),
            // Invito amico: a chi invita, quando l'amico ha pagato il sito e fatto una ricarica vera (Max 14/12/2026).
            'invite_cents' => (int) env('HUB_PPU_INVITE_CENTS', 500),
            // Magazzino digitale (Max 12/12/2026): accensione (300 prodotti), ogni +500 prodotti e la vetrina, 1 € l'uno una volta sola.
            'magazzino_cents' => (int) env('HUB_PPU_MAGAZZINO_CENTS', 100),
            // «Traduci» con l'IA una promo, un servizio/prodotto o un articolo: 0,20 € + IVA per lingua (Max 16/12/2026)
            'traduzione_cents' => (int) env('HUB_PPU_TRADUZIONE_CENTS', 20),
            // [da quante pubblicazioni pagate nel mese => centesimi]
            'steps' => [1 => 100, 6 => 80, 21 => 50],
            // Credito prepagato: 15 € in regalo la prima volta (li finanzia Hub Core), ricariche da 5 € in su,
            // fido senza carta per non fermare il lavoro (si salda con la ricarica).
            'welcome_credit_cents' => (int) env('HUB_PPU_WELCOME_CREDIT_CENTS', 1500),
            'topup_min_cents' => (int) env('HUB_PPU_TOPUP_MIN_CENTS', 500),
            'overdraft_cents' => (int) env('HUB_PPU_OVERDRAFT_CENTS', 500),
            // Carta salvata con addebito dopo 30 giorni: SPENTA (Max 28/11/2026: si paga solo con le ricariche del credito).
            // Le voci già «pending» di chi l'aveva salvata vengono comunque addebitate da hub:bill-usage.
            'card_enabled' => (bool) env('HUB_PPU_CARD', false),
            // Credito vinto ai giochi di piramide35.com: se ne spende al massimo questo finché
            // l'attività non fa una ricarica vera (almeno topup_min_cents); poi si sblocca tutto.
            'game_free_cents' => (int) env('HUB_PPU_GAME_FREE_CENTS', 300),
            // Pacchetti facoltativi Base / Premium / Business (Max 28/11/2026), logica in App\Support\Packages:
            // dal credito, 1/3/6/12 mesi con sconto, tetto di pubblicazioni al mese (poi over_cents), rinnovo da solo,
            // cambio con rimborso della parte non usata. Chi esce paga exit_cents per exit_days giorni, poi il prezzo normale.
            'premium' => [
                'enabled' => (bool) env('HUB_PPU_PREMIUM', true),
                'days' => 30,                       // un «mese» di pacchetto
                'over_cents' => 50,                 // oltre il tetto del mese: 0,50 € a pubblicazione
                'exit_cents' => (int) env('HUB_PPU_PREMIUM_EXIT_CENTS', 80),
                'exit_days' => (int) env('HUB_PPU_PREMIUM_EXIT_DAYS', 30),
                // mesi comprati insieme => sconto in %
                'months' => [1 => 0, 3 => 10, 6 => 15, 12 => 20],
                // Pacchetti (Max 28/11/2026). items = promo+prodotti+servizi al mese; addons = SEO, IA, indicizza inclusi;
                // langs = lingue del sito incluse (99 = tutte); done_for_you = lo facciamo noi;
                // magazzino = prodotti che si possono caricare; vetrina = vetrina pubblica del magazzino inclusa (Max 12/12/2026).
                'plans' => [
                    'base' => ['label' => 'Base', 'stars' => '⭐', 'cents' => (int) env('HUB_PACK_BASE_CENTS', 900), 'items' => 15, 'addons' => false, 'langs' => 0, 'done_for_you' => false, 'priority' => false, 'magazzino' => 500, 'vetrina' => false],
                    'premium' => ['label' => 'Premium', 'stars' => '⭐⭐', 'cents' => (int) env('HUB_PPU_PREMIUM_CENTS', 1900), 'items' => 50, 'addons' => true, 'langs' => 2, 'done_for_you' => false, 'priority' => false, 'magazzino' => 5000, 'vetrina' => true],
                    'business' => ['label' => 'Business', 'stars' => '⭐⭐⭐', 'cents' => (int) env('HUB_PACK_BUSINESS_CENTS', 3900), 'items' => 150, 'addons' => true, 'langs' => 99, 'done_for_you' => true, 'priority' => true, 'magazzino' => 5000, 'vetrina' => true],
                ],
            ],
        ],
        // Un solo abbonamento, due livelli. Silver = tutto il necessario; Premium = in più sito web con Max, quote molto più alte, assistenza prioritaria.
        // Durante prova gratuita e lancio ogni cliente ha tutto (anche il sito web).
        'tiers' => [
            'silver' => [
                'label' => 'Silver',
                'monthly' => (int) env('HUB_MONTHLY_PRICE_EUR', 9),
                'annual' => (int) env('HUB_ANNUAL_PRICE_EUR', 79),
                'promo_quota' => (int) env('HUB_SILVER_PROMO_QUOTA', 20),
                'services_quota' => (int) env('HUB_SILVER_SERVICES_QUOTA', 20),
            ],
            'premium' => [
                'label' => 'Premium',
                'monthly' => (int) env('HUB_PREMIUM_MONTHLY_EUR', 19),
                'annual' => (int) env('HUB_PREMIUM_ANNUAL_EUR', 169),
                'promo_quota' => (int) env('HUB_PREMIUM_PROMO_QUOTA', 100),
                'services_quota' => (int) env('HUB_PREMIUM_SERVICES_QUOTA', 100),
            ],
        ],
    ],

    // «Sito fatto da noi» su inm35.it (Max 14/12/2026): 50 € + IVA una volta, poi 50 € + IVA ogni anno.
    // Al primo pagamento: 50 € di credito in regalo (in più dei 15 di benvenuto) e 3 mesi con tutti i servizi gratis.
    // Si paga sulla pagina di Stripe con tutti i metodi attivi (anche Klarna e Scalapay a rate).
    'sito_noi' => [
        'cents' => (int) env('HUB_SITO_NOI_CENTS', 5000),
        'iva' => (int) env('HUB_SITO_NOI_IVA', 22),
        'regalo_cents' => (int) env('HUB_SITO_NOI_REGALO_CENTS', 5000),
        'mesi_gratis' => (int) env('HUB_SITO_NOI_MESI_GRATIS', 3),
    ],

    // Buoni credito vinti ai giochi di piramide35.com: M35G-{centesimi}-{AAMMGG}-{6 casuali}-{firma HMAC}.
    // Il segreto è lo stesso nel .env dei due siti (lo scrive Max). Senza segreto i buoni sono spenti.
    'game_vouchers' => [
        'secret' => env('GIOCO_BUONI_SEGRETO'),
        'monthly_limit' => (int) env('GIOCO_BUONI_MAX_MESE', 3),   // buoni per utente/attività al mese
        'max_cents' => (int) env('GIOCO_BUONI_MAX_CENTESIMI', 500), // un buono non vale più di così
    ],

    // Verifica dei titolari delle schede (Max 27/12/2026).
    // CallMeBot: avvisi WhatsApp SOLO al numero di Max (gratis). Max attiva il servizio dal suo telefono e scrive qui la chiave.
    'callmebot' => [
        'phone' => env('CALLMEBOT_PHONE'),   // es. 393487564418
        'apikey' => env('CALLMEBOT_APIKEY'),
    ],
    // WhatsApp ufficiale di Meta (Cloud API): codice al numero della scheda. Spento finché mancano token e numero.
    'whatsapp_cloud' => [
        'token' => env('WHATSAPP_CLOUD_TOKEN'),
        'phone_id' => env('WHATSAPP_CLOUD_PHONE_ID'),
        'template' => env('WHATSAPP_CLOUD_TEMPLATE_CODICE', 'codice_verifica'),
        'lingua' => env('WHATSAPP_CLOUD_TEMPLATE_LINGUA', 'it'),
    ],

];
