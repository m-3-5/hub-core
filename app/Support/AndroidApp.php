<?php

namespace App\Support;

use Illuminate\Http\Request;

/**
 * L'app Android (TWA su Google Play) apre il sito con ?app=android.
 * Lì niente pagamenti digitali con la carta (ricariche, pacchetti, 1 €, abbonamenti):
 * Google vuole il suo sistema di pagamento. Sul sito resta tutto com'è.
 */
class AndroidApp
{
    public const COOKIE = 'inm35_app';

    public const VALUE = 'android';

    /** Route che possono portare a Stripe anche nell'app: vendite di cose vere (oggetti, servizi), permesse da Google. */
    public const ALLOWED_PAYMENT_ROUTES = ['classifieds.buy'];

    public static function active(?Request $request = null): bool
    {
        $request ??= request();

        return $request->query('app') === self::VALUE || $request->cookie(self::COOKIE) === self::VALUE;
    }

    /** È un rimando a una pagina di pagamento Stripe? */
    public static function isPaymentRedirect(string $url): bool
    {
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));

        return $host === 'stripe.com' || str_ends_with($host, '.stripe.com');
    }
}
