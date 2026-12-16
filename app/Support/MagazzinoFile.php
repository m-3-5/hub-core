<?php

namespace App\Support;

use App\Models\Tenant;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

/**
 * Fase 7 (Max 16/12/2026): «file sempre aggiornato». Il negozio mette il suo Excel/CSV in un link
 * (Google Drive, Fogli Google, Dropbox o il suo sito) e inm35 lo rilegge ogni notte (comando magazzino:notte).
 * In tenant->settings['magazzino_file']: url, mappa delle colonne, ultimo esito.
 */
class MagazzinoFile
{
    public const MAX_BYTE = 10 * 1024 * 1024;

    /** Link di condivisione → link che scarica davvero il file. */
    public static function normalizza(string $url): string
    {
        $url = trim($url);
        if (preg_match('~docs\.google\.com/spreadsheets/d/([\w-]+)~', $url, $m)) {
            return 'https://docs.google.com/spreadsheets/d/'.$m[1].'/export?format=xlsx';
        }
        if (preg_match('~drive\.google\.com/(?:file/d/|open\?id=|uc\?(?:.*&)?id=)([\w-]+)~', $url, $m)) {
            return 'https://drive.google.com/uc?export=download&id='.$m[1];
        }
        if (preg_match('~^https://(www\.)?dropbox\.com/~', $url)) {
            $url = preg_replace('~([?&])dl=0~', '$1dl=1', $url);

            return str_contains($url, 'dl=1') ? $url : $url.(str_contains($url, '?') ? '&' : '?').'dl=1';
        }

        return $url;
    }

    /** Solo https verso indirizzi pubblici (niente rete interna del server). */
    public static function sicuro(string $url): bool
    {
        $p = parse_url($url);
        if (($p['scheme'] ?? '') !== 'https' || empty($p['host']) || isset($p['user']) || isset($p['port']) && (int) $p['port'] !== 443) {
            return false;
        }
        $ip = filter_var($p['host'], FILTER_VALIDATE_IP) ? [$p['host']] : (gethostbynamel($p['host']) ?: []);

        return $ip !== [] && collect($ip)->every(fn ($i) => filter_var($i, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false);
    }

    /** Scarica e legge il file: righe come ListinoFile::leggi. */
    public static function leggi(string $url): array
    {
        if (! self::sicuro($url)) {
            throw new RuntimeException(__('Il link deve iniziare con https:// ed essere pubblico.'));
        }
        try {
            $r = Http::timeout(25)->withHeaders(['User-Agent' => 'inm35.it Magazzino/1.0 (+https://inm35.it)'])
                ->withOptions(['allow_redirects' => ['max' => 5, 'protocols' => ['https'], 'on_redirect' => function ($req, $res, $uri) {
                    if (! self::sicuro((string) $uri)) {
                        throw new RuntimeException('redirect');
                    }
                }]])->get($url);
        } catch (Throwable) {
            throw new RuntimeException(__('Non riusciamo ad aprire il link: controllate che sia pubblico («chiunque abbia il link»).'));
        }
        $corpo = $r->body();
        if (! $r->successful() || $corpo === '' || strlen($corpo) > self::MAX_BYTE) {
            throw new RuntimeException(__('Non riusciamo ad aprire il link: controllate che sia pubblico («chiunque abbia il link»).'));
        }
        if (str_contains(strtolower($r->header('Content-Type')), 'text/html')) {
            throw new RuntimeException(__('Il link apre una pagina, non il file: condividete il file Excel o CSV.'));
        }
        $tmp = tempnam(sys_get_temp_dir(), 'magf');
        $percorso = $tmp.(str_starts_with($corpo, "PK\x03\x04") ? '.xlsx' : '.csv');
        file_put_contents($percorso, $corpo);
        try {
            return ListinoFile::leggi($percorso, basename($percorso));
        } finally {
            @unlink($percorso);
            @unlink($tmp);
        }
    }

    /** Rilegge il file collegato e aggiorna il magazzino. Ritorna l'esito (testo) o lancia RuntimeException. */
    public static function rileggi(Tenant $tenant): string
    {
        $cfg = $tenant->settings['magazzino_file'] ?? null;
        if (! $cfg || empty($cfg['url'])) {
            throw new RuntimeException('nessun file');
        }
        try {
            $righe = self::leggi($cfg['url']);
            if (count($righe) < 2) {
                throw new RuntimeException(__('Il file sembra vuoto.'));
            }
            $esito = Magazzino::esito(ListinoFile::salva($tenant, array_slice($righe, 1), $cfg['mappa'], 'File automatico'));
            self::ricorda($tenant, ['ultimo' => now()->toIso8601String(), 'esito' => $esito, 'errore' => null]);

            return $esito;
        } catch (RuntimeException $e) {
            self::ricorda($tenant, ['ultimo' => now()->toIso8601String(), 'errore' => $e->getMessage()]);
            throw $e;
        }
    }

    public static function ricorda(Tenant $tenant, ?array $dati): void
    {
        $s = $tenant->settings ?? [];
        if ($dati === null) {
            unset($s['magazzino_file']);
        } else {
            $s['magazzino_file'] = array_merge($s['magazzino_file'] ?? [], $dati);
        }
        $tenant->settings = $s;
        $tenant->save();
    }
}
