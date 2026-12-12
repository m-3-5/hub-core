<?php

namespace M35\HubPayments\Support;

use App\Models\Tenant;

/**
 * Pagina del sito dell'attività che mostra l'esito del pagamento letto da Stripe (per Beauty: /ordine/grazie).
 * Si imposta con `php artisan pagamenti:aggiorna-link {attività} --ritorno=URL`; senza, resta la pagina di Stripe.
 */
class PaymentReturnPage
{
    public static function url(Tenant $tenant): ?string
    {
        $url = $tenant->settings['payments']['return_url'] ?? null;

        return is_string($url) && $url !== '' && TenantReturnHosts::allows($tenant, $url) ? $url : null;
    }

    public static function store(Tenant $tenant, ?string $url): void
    {
        $settings = $tenant->settings ?? [];
        $settings['payments']['return_url'] = $url ?: null;
        $tenant->forceFill(['settings' => $settings])->save();
    }
}
