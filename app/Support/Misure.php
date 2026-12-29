<?php

namespace App\Support;

/**
 * Misura degli annunci (Max 29/12/2026): Google Ads e Pixel di Facebook, solo con il consenso.
 *
 * Senza codici in configurazione non parte niente e non c'è banner (solo cookie tecnici). Con i codici:
 * banner Accetta / Rifiuta; i codici si caricano solo dopo «Accetta» (nessuna chiamata a Google o Facebook prima).
 * Le conversioni (iscrizione, sito online, scheda chiesta) si mettono in coda nella sessione e partono alla pagina
 * dopo, se c'è il consenso: solo il nome dell'evento, mai nome, email o telefono.
 */
class Misure
{
    public const COOKIE = 'inm35_consenso';

    public const TIPI = ['iscrizione', 'sito_online', 'scheda_chiesta'];

    public static function googleAdsId(): ?string
    {
        $id = trim((string) config('hub.misure.google_ads_id'));

        return preg_match('/^AW-\d{6,15}$/', $id) ? $id : null;
    }

    public static function pixelId(): ?string
    {
        $id = trim((string) config('hub.misure.meta_pixel_id'));

        return preg_match('/^\d{8,20}$/', $id) ? $id : null;
    }

    public static function attive(): bool
    {
        return self::googleAdsId() !== null || self::pixelId() !== null;
    }

    /** L'etichetta Google Ads della conversione, già nella forma «AW-…/etichetta». */
    public static function invioGoogle(string $tipo): ?string
    {
        $id = self::googleAdsId();
        $et = trim((string) config('hub.misure.google_ads_etichette.'.$tipo));

        return $id && preg_match('/^[A-Za-z0-9_-]{4,40}$/', $et) ? $id.'/'.$et : null;
    }

    /** Una conversione da mandare alla prossima pagina (se le misure sono attive). */
    public static function segna(string $tipo): void
    {
        if (! self::attive() || ! in_array($tipo, self::TIPI, true) || ! app()->bound('request') || ! request()->hasSession()) {
            return;
        }
        $coda = (array) request()->session()->get('conversioni', []);
        request()->session()->put('conversioni', array_values(array_unique([...$coda, $tipo])));
    }

    /** @return list<string> le conversioni in coda (e la coda si svuota) */
    public static function daMandare(): array
    {
        return request()->hasSession() ? array_values(array_intersect((array) request()->session()->pull('conversioni', []), self::TIPI)) : [];
    }
}
