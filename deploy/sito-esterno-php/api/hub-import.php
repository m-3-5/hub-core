<?php
// Kit inm35.it per i siti PHP dei clienti (non Laravel): porta sul sito quello che il cliente pubblica nell'hub.
//
// Scrive, nella cartella data/ del sito:
//   - posts.json     novità, eventi, blog e lavori (da Facebook tramite l'hub), nello stesso formato
//                    dei post già usati dal sito; i post che non vengono dall'hub restano dove sono;
//   - hub-promos.json, hub-services.json, hub-products.json: le risposte delle API dell'hub, pronte da mostrare.
// Le foto di novità e lavori si copiano in media/hub/ (i link dell'hub restano validi, ma così il sito è autonomo).
//
// Si avvia in due modi:
//   - da riga di comando (Plesk > Operazioni pianificate, ogni ora come riserva): php <sito>/api/hub-import.php
//   - da api/hub-sync.php, quando l'hub avvisa che qualcosa è cambiato.
// Impostazioni fuori dalla cartella pubblica del sito: ../hub-config.php (vedi hub-config.example.php).

declare(strict_types=1);

if (PHP_SAPI !== 'cli' && !defined('HUB_IMPORT_FROM_SYNC')) {
    http_response_code(403);
    exit('Solo da riga di comando.');
}

const HUB_TYPES = ['news' => 'novita', 'event' => 'novita', 'blog' => 'blog', 'work' => 'lavoro'];

function hub_config(string $root): ?array
{
    $file = dirname($root) . '/hub-config.php';
    if (!is_file($file)) {
        return null;
    }
    $config = require $file;
    return is_array($config) && !empty($config['hub_url']) && !empty($config['tenant']) ? $config : null;
}

function hub_get(string $url): ?array
{
    $ctx = stream_context_create(['http' => ['timeout' => 20, 'ignore_errors' => true, 'header' => "Accept: application/json\r\n", 'user_agent' => 'inm35-kit-sito']]);
    $raw = @file_get_contents($url, false, $ctx);
    $status = 0;
    foreach ($http_response_header ?? [] as $h) {
        if (preg_match('#^HTTP/\S+\s+(\d{3})#', $h, $m)) {
            $status = (int)$m[1];
        }
    }
    if ($raw === false || $status < 200 || $status >= 300) {
        return null;
    }
    $data = json_decode($raw, true);
    return is_array($data) ? $data : null;
}

function hub_slugify(string $text): string
{
    $map = ['à' => 'a', 'á' => 'a', 'è' => 'e', 'é' => 'e', 'ì' => 'i', 'í' => 'i', 'ò' => 'o', 'ó' => 'o', 'ù' => 'u', 'ú' => 'u', 'ä' => 'a', 'ö' => 'o', 'ü' => 'u', 'ç' => 'c', 'ñ' => 'n', 'ß' => 'ss'];
    $slug = strtr(mb_strtolower($text), $map);
    $slug = trim((string)preg_replace('/[^a-z0-9]+/', '-', $slug), '-');
    return substr($slug, 0, 80) ?: 'articolo';
}

function hub_write_json(string $file, $data): void
{
    if (!is_dir(dirname($file))) {
        mkdir(dirname($file), 0755, true);
    }
    // Scrittura atomica: chi legge non vede mai un file a metà.
    $tmp = $file . '.tmp';
    file_put_contents($tmp, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    rename($tmp, $file);
}

/** Copia la foto dall'hub in media/hub/ (una volta sola). Restituisce l'indirizzo sul sito, o quello dell'hub se la copia non riesce. */
function hub_image(?string $url, string $root, string $id): ?string
{
    if (!$url || !preg_match('#^https://#', $url)) {
        return null;
    }
    $name = preg_replace('/[^0-9a-z_]/i', '_', $id);
    $ext = strtolower(pathinfo((string)parse_url($url, PHP_URL_PATH), PATHINFO_EXTENSION));
    $ext = in_array($ext, ['jpg', 'jpeg', 'png', 'webp', 'gif'], true) ? $ext : 'jpg';
    $dir = "$root/media/hub";
    if (is_file("$dir/$name.$ext")) {
        return "/media/hub/$name.$ext";
    }
    $ctx = stream_context_create(['http' => ['timeout' => 20, 'user_agent' => 'inm35-kit-sito']]);
    $data = @file_get_contents($url, false, $ctx);
    if ($data === false || $data === '' || @getimagesizefromstring($data) === false) {
        return $url;
    }
    if (!is_dir($dir)) {
        mkdir($dir, 0755, true);
    }
    file_put_contents("$dir/$name.$ext", $data);
    return "/media/hub/$name.$ext";
}

/** @return array{ok: bool, message: string} */
function hub_import(string $root): array
{
    $config = hub_config($root);
    if ($config === null) {
        return ['ok' => true, 'message' => 'Sito non collegato a inm35.it: manca ../hub-config.php. Niente da fare.'];
    }

    $api = rtrim((string)$config['hub_url'], '/') . '/api/v1/' . rawurlencode((string)$config['tenant']);
    $news = hub_get("$api/news");
    $works = hub_get("$api/works");
    if ($news === null || $works === null) {
        return ['ok' => false, 'message' => 'inm35.it non raggiungibile o cliente non trovato: il sito resta com\'era.'];
    }

    $postsFile = "$root/data/posts.json";
    $posts = is_file($postsFile) ? (json_decode((string)file_get_contents($postsFile), true) ?: []) : [];
    $old = array_column(array_filter($posts, static fn ($p) => str_starts_with((string)($p['id'] ?? ''), 'hub_')), null, 'id');
    $kept = array_values(array_filter($posts, static fn ($p) => !str_starts_with((string)($p['id'] ?? ''), 'hub_')));
    $slugs = array_column($kept, 'slug');

    $fromHub = [];
    $items = array_merge(
        array_map(static fn ($n) => $n + ['kind' => $n['type'] ?? 'news'], $news['news'] ?? []),
        array_map(static fn ($w) => $w + ['kind' => 'work'], $works['works'] ?? []),
    );
    foreach ($items as $item) {
        $id = 'hub_' . ($item['kind'] === 'work' ? 'w_' : '') . preg_replace('/[^0-9a-z_]/i', '_', (string)($item['id'] ?? ''));
        $title = trim((string)($item['title'] ?? ''));
        if ($id === 'hub_' || ($title === '' && $item['kind'] !== 'work')) {
            continue;
        }
        $title = $title !== '' ? mb_substr($title, 0, 140) : 'Lavoro';
        $lines = array_values(array_filter(array_map('trim', preg_split('/\R/u', (string)($item['text'] ?? '')) ?: []), static fn ($l) => $l !== ''));
        $paragraphs = $lines ?: [$title];

        // Indirizzo stabile: se il post c'era già si tiene lo stesso.
        $slug = $old[$id]['slug'] ?? null;
        if ($slug === null) {
            $slug = $base = hub_slugify($title);
            for ($i = 2; in_array($slug, $slugs, true); $i++) {
                $slug = "$base-$i";
            }
        }
        $slugs[] = $slug;

        $fromHub[] = [
            'id' => $id,
            'slug' => $slug,
            'type' => HUB_TYPES[$item['kind']] ?? 'novita',
            'title' => $title,
            'excerpt' => mb_substr(implode(' ', $paragraphs), 0, 200),
            'paragraphs' => $paragraphs,
            'image' => hub_image($item['image_url'] ?? null, $root, $id),
            'source_url' => $item['url'] ?? null,
            'network' => 'facebook',
            'published_at' => $item['posted_at'] ?? date('c'),
            'event_at' => $item['event_at'] ?? null,
            'from' => 'inm35',
        ];
    }

    $all = array_merge($kept, $fromHub);
    usort($all, static fn ($a, $b) => strcmp((string)($b['published_at'] ?? ''), (string)($a['published_at'] ?? '')));
    hub_write_json($postsFile, $all);

    // Promo, servizi e prodotti: le risposte dell'hub così come sono (se una non arriva, resta la copia di prima).
    $other = 0;
    foreach (['promos', 'services', 'products'] as $what) {
        $data = hub_get("$api/$what");
        if ($data !== null) {
            hub_write_json("$root/data/hub-$what.json", $data);
            $other++;
        }
    }

    return ['ok' => true, 'message' => 'Da inm35.it: ' . count($fromHub) . ' novità e lavori, ' . $other . '/3 elenchi di promo, servizi e prodotti.'];
}

if (PHP_SAPI === 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    $result = hub_import(dirname(__DIR__));
    fwrite($result['ok'] ? STDOUT : STDERR, $result['message'] . "\n");
    exit($result['ok'] ? 0 : 1);
}
