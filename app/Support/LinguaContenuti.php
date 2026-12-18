<?php

namespace App\Support;

use App\Models\Tenant;
use M35\HubSitebuilder\Services\SiteTranslations;

/**
 * In che lingua l'IA scrive promo, prodotti, servizi e volantini di un'attività (Max 18/12/2026):
 * la lingua del suo sito, se ne ha uno; altrimenti quella in cui sta usando inm35.it; altrimenti l'italiano.
 * Così un negozio francese ha le promo in francese, come il suo sito.
 */
class LinguaContenuti
{
    public static function perAttivita(?Tenant $tenant): string
    {
        $site = $tenant?->generatedSite;
        if ($site && isset($site->answers['lingua'])) {
            return SiteTranslations::base($site);
        }

        return self::codice(app()->getLocale());
    }

    /** Il nome della lingua da scrivere nelle istruzioni per l'IA (che sono in italiano), es. «francese». */
    public static function nome(string $codice): string
    {
        return SiteTranslations::LANGS[self::codice($codice)][2] ?? 'italiano';
    }

    private static function codice(?string $codice): string
    {
        return isset(SiteTranslations::LANGS[$codice]) ? (string) $codice : 'it';
    }
}
