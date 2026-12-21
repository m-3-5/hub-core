<?php

namespace App\Support\Operatore;

use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use M35\HubPayments\Support\ImageOptimizer;
use RuntimeException;

/**
 * Immagini mandate da un operatore (Max Junior, 20/12/2026): file in multipart («immagine») oppure testo base64
 * («immagine_base64», anche «data:image/png;base64,…»). Mai un indirizzo web da scaricare.
 * Solo JPG, PNG o WebP fino a 5 MB, almeno 200×200 px: si ricodifica in WebP (così nel file resta solo l'immagine).
 */
class ImmagineOperatore
{
    public const MAX_BYTE = 5 * 1024 * 1024;

    public const TIPI = ['image/jpeg', 'image/png', 'image/webp'];

    /** C'è un'immagine per questo campo (file o base64)? */
    public static function presente(Request $request, string $campo): bool
    {
        return $request->hasFile($campo) || self::testi($request, $campo) !== [];
    }

    /**
     * I testi base64 del campo: da «campo_base64» e anche da «campo» quando arriva come testo e non come file
     * (Max Junior 21/12/2026 mandava la foto in «foto»: prima veniva ignorata in silenzio).
     *
     * @return list<mixed>
     */
    private static function testi(Request $request, string $campo): array
    {
        $voci = (array) $request->input($campo.'_base64', []);
        if (! $request->hasFile($campo) && $request->has($campo)) {
            $voci = array_merge($voci, (array) $request->input($campo));
        }

        return array_values(array_filter($voci, fn ($x) => $x !== null && $x !== ''));
    }

    /**
     * Il primo campo con un'immagine che non è tra quelli ammessi (file mandati o «…_base64»), oppure null.
     * Così una foto con il nome sbagliato dà errore invece di sparire.
     *
     * @param  list<string>  $ammessi
     */
    public static function campoSconosciuto(Request $request, array $ammessi): ?string
    {
        foreach (array_keys($request->allFiles()) as $k) {
            if (! in_array($k, $ammessi, true)) {
                return (string) $k;
            }
        }
        foreach (array_keys($request->all()) as $k) {
            if ((str_ends_with((string) $k, '_base64') && ! in_array(substr((string) $k, 0, -7), $ammessi, true))
                || in_array((string) $k, ['immagine', 'image', 'images', 'foto_url', 'hero_url', 'logo_url', 'immagini'], true)) {
                return (string) $k;
            }
        }

        return null;
    }

    /**
     * Copia un'immagine che è già nello spazio dell'attività su inm35.it (per esempio una foto del sito)
     * e torna il nuovo percorso. Indirizzi di altri siti o di altre attività: errore chiaro, mai ignorati.
     *
     * @throws RuntimeException
     */
    public static function daIndirizzo(string $url, string $slug, string $cartella): string
    {
        $percorso = (string) parse_url($url, PHP_URL_PATH);
        $host = parse_url($url, PHP_URL_HOST);
        $nostri = array_filter([parse_url((string) config('app.url'), PHP_URL_HOST), request()->getHost()]);
        $rel = str_starts_with($percorso, '/storage/') ? rawurldecode(substr($percorso, 9)) : '';
        $ok = ($host === null || in_array($host, $nostri, true))
            && ! str_contains($rel, '..')
            && preg_match('#^(sites|promos|products|services)/'.preg_quote($slug, '#').'/[A-Za-z0-9/_\-]+\.(webp|jpe?g|png)$#i', $rel);
        if (! $ok) {
            throw new RuntimeException('immagine_url deve essere un\'immagine già caricata su inm35.it per questa attività (…/storage/sites/'.$slug.'/…). Per un\'immagine nuova manda il file o il base64.');
        }
        $disk = \Illuminate\Support\Facades\Storage::disk('public');
        if (! $disk->exists($rel)) {
            throw new RuntimeException('Non trovo l\'immagine a questo indirizzo: '.$url);
        }
        $nuovo = trim($cartella, '/').'/'.\Illuminate\Support\Str::random(32).'.'.strtolower(pathinfo($rel, PATHINFO_EXTENSION));
        $disk->copy($rel, $nuovo);

        return $nuovo;
    }

    /**
     * Salva l'immagine del campo e torna il percorso sul disco «public».
     *
     * @throws RuntimeException con un messaggio per l'operatore
     */
    public static function salva(Request $request, string $campo, string $cartella, int $larghezzaMax = 1600): string
    {
        $file = $request->file($campo);
        $testi = self::testi($request, $campo);
        if (! $file && count($testi) > 1) {
            throw new RuntimeException("In {$campo} va una sola immagine.");
        }
        if (! $file && isset($testi[0]) && ! is_string($testi[0])) {
            throw new RuntimeException("{$campo} deve essere il testo base64 dell'immagine (non un oggetto).");
        }

        return self::salvaUna($file instanceof UploadedFile ? $file : null, $file ? null : ($testi[0] ?? null), $cartella, $larghezzaMax);
    }

    /** @return list<string> percorsi salvati, al massimo $max (file «foto[]» oppure «foto_base64[]») */
    public static function salvaTante(Request $request, string $campo, string $cartella, int $max): array
    {
        $file = array_values(array_filter((array) $request->file($campo, [])));
        $b64 = self::testi($request, $campo);
        foreach ($b64 as $x) {
            if (! is_string($x)) {
                throw new RuntimeException("Ogni voce di {$campo} / {$campo}_base64 deve essere il testo base64 dell'immagine (non un oggetto).");
            }
        }
        if (count($file) + count($b64) > $max) {
            throw new RuntimeException("Al massimo {$max} immagini.");
        }
        $percorsi = [];
        foreach ($file as $f) {
            $percorsi[] = self::salvaUna($f, null, $cartella, 1600);
        }
        foreach ($b64 as $s) {
            $percorsi[] = self::salvaUna(null, $s, $cartella, 1600);
        }

        return $percorsi;
    }

    private static function salvaUna(?UploadedFile $file, ?string $base64, string $cartella, int $larghezzaMax): string
    {
        $temp = null;
        if ($file) {
            if (! $file->isValid()) {
                throw new RuntimeException('Il file dell\'immagine non è arrivato intero.');
            }
            $percorso = $file->getRealPath();
            $byte = (int) $file->getSize();
        } else {
            $s = (string) $base64;
            if (str_starts_with($s, 'data:')) {
                $s = substr($s, (int) strpos($s, ',') + 1);
            }
            if (strlen($s) > (int) ceil(self::MAX_BYTE * 4 / 3) + 8) {
                throw new RuntimeException('Immagine troppo grande: al massimo 5 MB.');
            }
            $dati = base64_decode(preg_replace('/\s+/', '', $s), true);
            if ($dati === false || $dati === '') {
                throw new RuntimeException('Il testo base64 dell\'immagine non è valido.');
            }
            $temp = tempnam(sys_get_temp_dir(), 'opimg');
            file_put_contents($temp, $dati);
            $percorso = $temp;
            $byte = strlen($dati);
        }

        try {
            if ($byte > self::MAX_BYTE) {
                throw new RuntimeException('Immagine troppo grande: al massimo 5 MB.');
            }
            $info = @getimagesize($percorso);
            if (! $info || ! in_array($info['mime'] ?? '', self::TIPI, true)) {
                throw new RuntimeException('Serve un\'immagine JPG, PNG o WebP.');
            }
            if ($info[0] < 200 || $info[1] < 200 || $info[0] > 10000 || $info[1] > 10000) {
                throw new RuntimeException('L\'immagine deve essere almeno 200×200 pixel (e al massimo 10000).');
            }

            return ImageOptimizer::toWebp($percorso, $info['mime'], $cartella, $larghezzaMax);
        } finally {
            if ($temp) {
                @unlink($temp);
            }
        }
    }
}
