<?php

namespace App\Support;

use Illuminate\Http\Request;

/** Lingue del sito: elenco, scelta della lingua per una richiesta, link per cambiarla. */
class Lingua
{
    /** @return array<string, array{nome: string, sigla: string, og: string}> */
    public static function disponibili(): array
    {
        return (array) config('lingue.disponibili', []);
    }

    /** @return list<string> */
    public static function codici(): array
    {
        return array_keys(self::disponibili());
    }

    /** Le lingue accettate dalle API (le nostre + quelle dell'app di piramide35). @return list<string> */
    public static function accettate(): array
    {
        return array_values(array_unique([...self::codici(), ...(array) config('lingue.dalle_app', [])]));
    }

    /** Lingua per email e avvisi: la sua se l'abbiamo, l'inglese per le altre lingue straniere, null = non si sa (italiano). */
    public static function perEmail(?string $codice): ?string
    {
        if ($l = self::valida($codice)) {
            return $l;
        }

        return in_array($codice, self::accettate(), true) && $codice !== self::predefinita() ? 'en' : null;
    }

    public static function predefinita(): string
    {
        return (string) config('lingue.predefinita', 'it');
    }

    public static function valida(?string $codice): ?string
    {
        $codice = strtolower(substr(trim((string) $codice), 0, 5));

        return isset(self::disponibili()[$codice]) ? $codice : null;
    }

    /**
     * Ordine: ?lingua= nel link, account di chi è entrato, cookie della scelta fatta, lingua del browser, italiano.
     */
    public static function perRichiesta(Request $request): string
    {
        return self::valida($request->query(config('lingue.parametro', 'lingua')))
            ?? self::valida($request->user()?->lingua)
            // il cookie solo per chi non ha un account vero: un account nasce in italiano e cambia lingua solo se la sceglie lui
            // (segnalazione di Max Junior 19/12/2026: account nuovo arrivato in francese per un cookie rimasto da una prova)
            ?? (($u = $request->user()) && ! \App\Services\GuestAccount::isGuestUser($u) ? null : self::valida($request->cookie(config('lingue.cookie', 'inm35_lingua'))))
            // la lingua del browser solo per chi non ha un account vero (visitatori e ospiti appena creati):
            // un account senza lingua salvata resta in italiano, anche se il browser è in un'altra lingua
            ?? (($u = $request->user()) && ! \App\Services\GuestAccount::isGuestUser($u) ? null : self::valida($request->getPreferredLanguage(self::codici())))
            ?? self::predefinita();
    }

    /** Lo stesso indirizzo della pagina, nella lingua scelta. */
    public static function url(string $codice, ?Request $request = null): string
    {
        $request ??= request();
        // si tengono i filtri della pagina (ricerca, pagina, categoria...), ma solo valori semplici: niente codice strano nei link
        $query = array_filter($request->query(), fn ($v) => is_scalar($v) && preg_match('/^[\pL\pN _.,@+\-]{0,120}$/u', (string) $v));
        $query[config('lingue.parametro', 'lingua')] = $codice;

        return $request->url().'?'.http_build_query($query);
    }

    /** Indirizzo canonico della pagina nella lingua in uso (l'italiano resta senza parametro). */
    public static function canonica(string $base, ?string $codice = null): string
    {
        $codice ??= app()->getLocale();
        if ($codice === self::predefinita() || ! self::valida($codice)) {
            return $base;
        }

        return $base.(str_contains($base, '?') ? '&' : '?').config('lingue.parametro', 'lingua').'='.$codice;
    }

    public static function og(?string $codice = null): string
    {
        $codice ??= app()->getLocale();

        return self::disponibili()[$codice]['og'] ?? 'it_IT';
    }
}
