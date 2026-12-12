<?php
// Kit inm35.it: indirizzo che l'hub avvisa quando il cliente pubblica o cambia qualcosa
// (promo, servizi, prodotti, novità, lavori). Controlla la firma e aggiorna subito il sito con hub-import.php.
//
// Sull'hub: php artisan hub:site-sync <cliente> https://<sito>/api/hub-sync.php --generate-secret --auto --test
// e il segreto mostrato va in ../hub-config.php ('webhook_secret').

declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

$reply = static function (int $status, string $message): never {
    http_response_code($status);
    echo json_encode(['message' => $message], JSON_UNESCAPED_UNICODE);
    exit;
};

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    $reply(405, 'Solo POST.');
}

define('HUB_IMPORT_FROM_SYNC', true);
require __DIR__ . '/hub-import.php';

$root = dirname(__DIR__);
$config = hub_config($root);
$secret = (string)($config['webhook_secret'] ?? '');
if ($config === null || strlen($secret) < 16) {
    $reply(503, 'Collegamento a inm35.it non configurato.');
}

$body = (string)file_get_contents('php://input', false, null, 0, 200000);
$expected = 'sha256=' . hash_hmac('sha256', $body, $secret);
if (!hash_equals($expected, (string)($_SERVER['HTTP_X_HUB_SIGNATURE'] ?? ''))) {
    $reply(401, 'Firma non valida.');
}

$payload = json_decode($body, true);
if (!is_array($payload) || ($payload['tenant']['slug'] ?? null) !== $config['tenant']) {
    $reply(422, 'Avviso per un altro cliente.');
}

// Un aggiornamento alla volta; se ne arriva un altro mentre lavora, basta questo.
if (!is_dir("$root/data")) {
    mkdir("$root/data", 0755, true);
}
$lock = fopen("$root/data/.hub-import.lock", 'c');
if ($lock === false || !flock($lock, LOCK_EX | LOCK_NB)) {
    $reply(202, 'Aggiornamento già in corso.');
}

if (($payload['event'] ?? '') === 'site.ping') {
    $reply(200, 'Collegamento ok.');
}

$result = hub_import($root);
flock($lock, LOCK_UN);
$reply($result['ok'] ? 200 : 502, $result['message']);
