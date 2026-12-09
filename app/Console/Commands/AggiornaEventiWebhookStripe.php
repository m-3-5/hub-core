<?php

namespace App\Console\Commands;

use App\Models\Tenant;
use Illuminate\Console\Command;
use M35\HubPayments\Services\StripePaymentLinkService;
use M35\HubPayments\Support\TenantStripeConfig;
use M35\HubPayments\Support\TenantStripeWebhook;
use RuntimeException;

/** I webhook Stripe già collegati ricevono anche i pagamenti rifiutati e le casse scadute (TenantStripeWebhook::EVENTS). */
class AggiornaEventiWebhookStripe extends Command
{
    protected $signature = 'pagamenti:aggiorna-webhook';

    protected $description = 'Aggiorna gli eventi dei webhook Stripe di tutte le attività collegate (pagati, rifiutati, scaduti)';

    public function handle(): int
    {
        $updated = 0;

        foreach (Tenant::query()->get() as $tenant) {
            $endpointId = $tenant->settings['stripe']['webhook_endpoint_id'] ?? null;
            $key = TenantStripeConfig::secretKey($tenant);

            if (! is_string($endpointId) || $endpointId === '' || ! $key) {
                continue;
            }

            try {
                (new StripePaymentLinkService($key))->updateWebhookEndpointEvents($endpointId, TenantStripeWebhook::EVENTS);
                $this->line('OK '.$tenant->slug);
                $updated++;
            } catch (RuntimeException $e) {
                $this->warn('ERRORE '.$tenant->slug.': '.$e->getMessage());
            }
        }

        $this->info('Webhook aggiornati: '.$updated);

        return self::SUCCESS;
    }
}
