<?php

/*
 * Lingue del sito e dell'app inm35.it.
 * Per aggiungere una lingua (es. il portoghese): una riga qui sotto + il file lang/{codice}.json
 * (stesse chiavi di lang/en.json). I test controllano che non manchi nessuna frase.
 * Le frasi nel codice sono scritte in italiano: l'italiano non ha bisogno di file.
 */
return [
    'predefinita' => 'it',

    // codice => [nome nella sua lingua, sigla sul tasto, locale per Open Graph]
    'disponibili' => [
        'it' => ['nome' => 'Italiano', 'sigla' => 'IT', 'og' => 'it_IT'],
        'en' => ['nome' => 'English', 'sigla' => 'EN', 'og' => 'en_GB'],
        'fr' => ['nome' => 'Français', 'sigla' => 'FR', 'og' => 'fr_FR'],
        'es' => ['nome' => 'Español', 'sigla' => 'ES', 'og' => 'es_ES'],
        'de' => ['nome' => 'Deutsch', 'sigla' => 'DE', 'og' => 'de_DE'],
    ],

    // Lingue che arrivano dall'app di piramide35.com (ricerca, prenotazioni) ma che inm35.it non ha ancora:
    // si accettano e si ricordano; email e avvisi partono in inglese finché la lingua non entra in 'disponibili'.
    'dalle_app' => [],

    // ?lingua=xx nel link sceglie la lingua; la scelta resta in questo cookie (e sull'account se si è entrati)
    'parametro' => 'lingua',
    'cookie' => 'inm35_lingua',
];
