<?php

namespace App\Support;

use App\Models\Tenant;

/**
 * Quanto costa pubblicare la prossima promo, il prossimo prodotto o servizio, detto prima di pubblicare
 * (report di test 12/12/2026: «costo non mostrato prima di pubblicare»).
 */
class PublishCost
{
    /**
     * null quando il credito non c'entra (credito spento, abbonati, staff, ospiti).
     *
     * @return array{cents:int, title:string, sub:string, ok:bool}|null
     */
    public static function for(Tenant $tenant, string $kind): ?array
    {
        if (! PayPerUse::enabled() || PayPerUse::exempt($tenant) || $tenant->isGuestPending() || ! isset(PayPerUse::KINDS[$kind])) {
            return null;
        }

        $cents = PayPerUse::priceCents($tenant, $kind);
        $credit = PayPerUse::spendableCents($tenant);
        $ok = $cents === 0 || PayPerUse::canPay($tenant, $cents);

        if ($cents === 0) {
            $left = PayPerUse::includedLeft($tenant, $kind);
            $title = Packages::current($tenant)
                ? __('Gratis: è incluso nel tuo pacchetto')
                : ($left === 1 ? __('Gratis: incluso col sito (è l\'ultimo)') : __('Gratis: incluso col sito (ne hai ancora :n)', ['n' => $left]));

            return ['cents' => 0, 'title' => $title, 'sub' => __('Credito: :credito', ['credito' => PayPerUse::euro($credit)]), 'ok' => true];
        }

        return [
            'cents' => $cents,
            'title' => __('Costa :prezzo, dal tuo credito', ['prezzo' => PayPerUse::euro($cents)]),
            'sub' => $ok
                ? __('Credito: :credito · dopo: :dopo', ['credito' => PayPerUse::euro($credit), 'dopo' => PayPerUse::euro($credit - $cents)])
                : __('Credito finito: ricarica e va online da solo'),
            'ok' => $ok,
        ];
    }
}
