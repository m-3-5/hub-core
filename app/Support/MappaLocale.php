<?php

namespace App\Support;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

/**
 * Sistema misto (Max 14/12/2026): tutte le attività della mappa libera stanno in file piccoli, uno per comune, NON nel database.
 * Si apre solo il file del paese cercato. Nel database (AttivitaTrovata) entra solo chi conta: chi viene trovato in una ricerca,
 * chi riceve un suggerimento, chi crea la scheda.
 *
 * I file nascono da quelli delle regioni (database/data/osm/{regione}.jsonl.gz, preparati sul PC da scripts/osm/estrai_attivita.py)
 * con `php artisan ricerca:importa`: storage/app/osm/{regione}/{comune}.json.gz + un indice dei comuni con il loro centro.
 * Circa 45 byte per attività compressa: tutta Italia ≈ 25 MB.
 */
class MappaLocale
{
    /** @var array<string, array<int, array{r: string, n: string, lat: float, lon: float}>>|null */
    private static ?array $indice = null;

    private static ?string $indiceDi = null;

    /** @var array<string, array> i comuni già aperti in questa richiesta */
    private static array $aperti = [];

    public static function cartella(): string
    {
        $c = (string) config('hub.ricerca.mappa_cartella', 'storage/app/osm');

        return preg_match('#^([a-zA-Z]:)?[/\\\\]#', $c) ? $c : base_path($c);
    }

    public static function chiave(string $comune): string
    {
        return Str::slug(trim($comune));
    }

    /** slug del comune → dove sta e il suo centro (un nome può esistere in due regioni) */
    public static function indice(): array
    {
        if (self::$indice === null || self::$indiceDi !== self::cartella()) {
            self::$indiceDi = self::cartella();
            self::$aperti = [];
            $f = self::cartella().'/indice.json';
            self::$indice = is_file($f) ? (array) json_decode((string) file_get_contents($f), true) : [];
        }

        return self::$indice;
    }

    public static function dimentica(): void
    {
        self::$indice = null;
        self::$aperti = [];
    }

    public static function ha(string $comune): bool
    {
        return isset(self::indice()[self::chiave($comune)]);
    }

    /** Il centro del comune (media delle sue attività), o null se non lo conosciamo. */
    public static function centro(string $comune): ?array
    {
        $c = self::indice()[self::chiave($comune)][0] ?? null;

        return $c ? [(float) $c['lat'], (float) $c['lon']] : null;
    }

    /**
     * Le attività del paese, già pronte per la ricerca (come RicercaWeb::puntoDa). null = paese non caricato (si usa la mappa in rete).
     *
     * @return array<int, array>|null
     */
    public static function punti(string $comune): ?array
    {
        $k = self::chiave($comune);
        if (! isset(self::indice()[$k])) {
            return null;
        }
        if (! isset(self::$aperti[$k])) {
            $punti = [];
            foreach (self::indice()[$k] as $dove) {
                $f = self::cartella().'/'.$dove['r'].'/'.$k.'.json.gz';
                foreach (is_file($f) ? (array) json_decode((string) gzdecode((string) file_get_contents($f)), true) : [] as $el) {
                    if ($p = RicercaWeb::puntoDa((array) $el)) {
                        $punti[] = ['citta' => $dove['n']] + $p;   // il comune lo sappiamo dai confini: vale più di addr:city
                    }
                }
            }
            self::$aperti[$k] = $punti;
        }

        return self::$aperti[$k];
    }

    /**
     * Le attività entro $km da un punto (o dal centro del paese), dalla più vicina, con i metri. Apre solo i comuni vicini.
     *
     * @return array<int, array>|null null = paese non caricato
     */
    public static function intorno(string $comune, float $km, ?float $lat = null, ?float $lon = null, bool $ancheIlPaese = true): ?array
    {
        $centro = $lat !== null && $lon !== null ? [$lat, $lon] : self::centro($comune);
        if (! $centro || ! self::ha($comune)) {
            return null;
        }
        $metri = $km * 1000;
        $mio = self::chiave($comune);
        $punti = [];
        foreach (self::indice() as $k => $posti) {
            if (! $ancheIlPaese && $k === $mio) {
                continue;
            }
            // un comune si apre solo se il suo centro è abbastanza vicino (i comuni italiani sono larghi al massimo una ventina di km)
            if (self::metri($centro[0], $centro[1], (float) $posti[0]['lat'], (float) $posti[0]['lon']) > $metri + 20000) {
                continue;
            }
            foreach ((array) self::punti($posti[0]['n']) as $p) {
                if (isset($p['lat'], $p['lon']) && ($m = self::metri($centro[0], $centro[1], (float) $p['lat'], (float) $p['lon'])) <= $metri) {
                    $punti[] = $p + ['metri' => $m];
                }
            }
        }
        usort($punti, fn ($a, $b) => $a['metri'] <=> $b['metri']);

        return $punti;
    }

    /**
     * Divide il file di una regione in un file per comune e aggiorna l'indice. Niente database.
     *
     * @return array{attivita: int, comuni: int}
     */
    public static function caricaRegione(string $percorso): array
    {
        $regione = Str::slug(Str::before(basename($percorso), '.'));
        $per = [];
        $nomi = [];
        $f = gzopen($percorso, 'r');
        while (($riga = gzgets($f)) !== false) {
            $r = json_decode($riga, true);
            $el = (array) ($r['el'] ?? []);
            if (blank($r['comune'] ?? null) || blank($el['tags']['name'] ?? null)) {
                continue;
            }
            $k = self::chiave((string) $r['comune']);
            $nomi[$k] ??= (string) $r['comune'];
            $per[$k][] = $el;
        }
        gzclose($f);

        $dir = self::cartella().'/'.$regione;
        File::deleteDirectory($dir);
        File::ensureDirectoryExists($dir);
        $indice = self::indice();
        // tolgo la regione dall'indice e la rimetto aggiornata
        foreach ($indice as $k => $posti) {
            $indice[$k] = array_values(array_filter($posti, fn ($p) => $p['r'] !== $regione));
            if (! $indice[$k]) {
                unset($indice[$k]);
            }
        }
        $totale = 0;
        foreach ($per as $k => $elementi) {
            file_put_contents($dir.'/'.$k.'.json.gz', gzencode(json_encode($elementi, JSON_UNESCAPED_UNICODE), 9));
            $conPunto = array_filter($elementi, fn ($e) => isset($e['lat'], $e['lon']));
            $n = max(1, count($conPunto));
            $indice[$k][] = ['r' => $regione, 'n' => $nomi[$k],
                'lat' => round(array_sum(array_column($conPunto, 'lat')) / $n, 5), 'lon' => round(array_sum(array_column($conPunto, 'lon')) / $n, 5)];
            $totale += count($elementi);
        }
        ksort($indice);
        file_put_contents(self::cartella().'/indice.json', json_encode($indice, JSON_UNESCAPED_UNICODE));
        self::dimentica();

        return ['attivita' => $totale, 'comuni' => count($per)];
    }

    public static function metri(float $lat1, float $lon1, float $lat2, float $lon2): int
    {
        $r = 6371000;
        $dLat = deg2rad($lat2 - $lat1);
        $dLon = deg2rad($lon2 - $lon1);
        $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLon / 2) ** 2;

        return (int) round($r * 2 * atan2(sqrt($a), sqrt(1 - $a)));
    }
}
