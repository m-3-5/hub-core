<?php
// Copia questo file UNA cartella sopra la radice del sito (fuori dalla parte pubblica) come hub-config.php.
// Esempio su Plesk: sito in /var/www/vhosts/<dominio>/sito-nuovo → file in /var/www/vhosts/<dominio>/hub-config.php
// I segreti si leggono nel terminale del server quando si creano: non vanno in chat, email o GitHub.

return [
    'hub_url' => 'https://inm35.it',
    'tenant' => 'nome-del-cliente',          // slug del cliente su inm35.it, es. d-technology
    'webhook_secret' => '',                  // da: php artisan hub:site-sync <cliente> <url> --generate-secret
    // 'bridge_secret' => '',                // solo se il sito fa chiamate riservate (cassa, preventivi): hub:bridge-secret <cliente> --generate
];
