<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Fase 8 (Max 14/12/2026): un solo accesso tra piramide35.com e inm35.it.
 * Chi è già dentro su un sito passa all'altro con un tocco, senza codice né password.
 * Il passaggio è un biglietto firmato con il segreto degli annunci condivisi (ANNUNCI_CONDIVISI_SEGRETO, uguale nei due .env):
 * vale 2 minuti, una volta sola, e in una sola direzione (p2h = da piramide a inm35.it, h2p = da inm35.it a piramide).
 * La stessa classe, con le stesse regole, c'è anche in piramide-app (App\Support\PonteInm35).
 */
class PontePiramide
{
    public const SECONDI = 120;

    public static function attivo(): bool
    {
        return (string) config('hub.annunci_condivisi.secret') !== '';
    }

    public static function crea(string $email, string $vai, string $verso): string
    {
        $dati = rtrim(strtr(base64_encode(json_encode([
            'e' => Str::lower(trim($email)),
            'v' => self::percorso($vai),
            't' => now()->getTimestamp(),
            'n' => Str::random(24),
            'd' => $verso,
        ])), '+/', '-_'), '=');

        return $dati.'.'.self::firma($dati);
    }

    /** @return array{email: string, vai: string}|null */
    public static function leggi(string $biglietto, string $verso): ?array
    {
        [$dati, $firma] = array_pad(explode('.', $biglietto, 2), 2, '');
        if (! self::attivo() || $dati === '' || ! hash_equals(self::firma($dati), $firma)) {
            return null;
        }
        $v = json_decode((string) base64_decode(strtr($dati, '-_', '+/')), true);
        if (! is_array($v) || ($v['d'] ?? '') !== $verso || ! filter_var($v['e'] ?? null, FILTER_VALIDATE_EMAIL)
            || abs(now()->getTimestamp() - (int) ($v['t'] ?? 0)) > self::SECONDI) {
            return null;
        }
        // Una volta sola: il secondo clic sullo stesso biglietto non vale
        if (! Cache::add('ponte:'.hash('sha256', (string) ($v['n'] ?? '')), 1, self::SECONDI * 5)) {
            return null;
        }

        return ['email' => $v['e'], 'vai' => self::percorso($v['v'] ?? null)];
    }

    /** Solo indirizzi interni del sito di arrivo («/qualcosa»), mai verso altri siti. */
    public static function percorso(?string $vai): string
    {
        $vai = (string) $vai;

        return str_starts_with($vai, '/') && ! str_starts_with($vai, '//') && ! str_contains($vai, '\\') && strlen($vai) <= 500 ? $vai : '/app';
    }

    private static function firma(string $dati): string
    {
        return hash_hmac('sha256', 'ponte|'.$dati, (string) config('hub.annunci_condivisi.secret'));
    }
}
