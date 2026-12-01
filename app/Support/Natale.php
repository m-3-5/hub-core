<?php

namespace App\Support;

/** Decorazioni di Natale: dal 1° dicembre al 6 gennaio (ora italiana), solo sulle pagine di inm35.it. */
class Natale
{
    public static function show(): bool
    {
        $today = now('Europe/Rome')->format('m-d');

        return config('hub.natale', true)
            && ($today >= '12-01' || $today <= '01-06')
            && self::ourPage((string) request()->route()?->getName());
    }

    /** Le pagine dei clienti (sito, promo, prodotti, ordini) restano com'è giusto che siano: le loro. Niente neve nemmeno dove si paga. */
    private static function ourPage(string $route): bool
    {
        foreach (['welcome', 'app.', 'guides.', 'terms.', 'pricing.', 'search', 'site.start', 'classifieds.board', 'promo.hub-archive', 'registration.', 'guest.', 'voucher.', 'landing.', 'admin.login', 'admin.dashboard', 'admin.promos.', 'admin.services.', 'admin.products.', 'admin.sitebuilder.', 'admin.classifieds.', 'admin.profile.'] as $prefix) {
            if ($route === $prefix || (str_ends_with($prefix, '.') && str_starts_with($route, $prefix))) {
                return true;
            }
        }

        return false;
    }
}
