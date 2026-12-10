<?php

namespace App\Console\Commands;

use App\Models\Tenant;
use Illuminate\Console\Command;
use M35\HubPayments\Models\PayableService;
use M35\HubPayments\Services\StripePaymentLinkService;
use M35\HubPayments\Support\PaymentReturnPage;
use M35\HubPayments\Support\TenantReturnHosts;
use M35\HubPayments\Support\TenantStripeConfig;
use Throwable;

/**
 * Link di pagamento già creati: tutti i metodi attivi su Stripe (non solo carta) e, se l'attività ha una pagina di esito,
 * ritorno lì dopo il pagamento invece della pagina generica di Stripe.
 *   php artisan pagamenti:aggiorna-link beauty-of-image --ritorno=https://beautyofimage.com/ordine/grazie
 */
class AggiornaLinkPagamento extends Command
{
    protected $signature = 'pagamenti:aggiorna-link {tenant? : slug dell\'attività (vuoto = tutte)} {--ritorno= : pagina di esito del sito dell\'attività}';

    protected $description = 'Apre i link di pagamento a tutti i metodi Stripe (Klarna, Scalapay...) e li fa tornare alla pagina di esito del sito';

    public function handle(): int
    {
        $tenants = Tenant::query()->when($this->argument('tenant'), fn ($q, $slug) => $q->where('slug', $slug))->get();

        if ($return = $this->option('ritorno')) {
            if ($tenants->count() !== 1) {
                $this->error('--ritorno vale per una sola attività: indica lo slug.');

                return self::FAILURE;
            }

            if (! TenantReturnHosts::allows($tenants->first(), $return)) {
                $this->error('Indirizzo non consentito: deve essere sul sito dell\'attività.');

                return self::FAILURE;
            }

            PaymentReturnPage::store($tenants->first(), $return);
            $this->line('Pagina di esito: '.$return);
        }

        foreach ($tenants as $tenant) {
            if (! TenantStripeConfig::secretKey($tenant)) {
                continue;
            }

            $stripe = StripePaymentLinkService::forTenant($tenant->fresh());
            $ok = 0;

            foreach (PayableService::query()->where('tenant_id', $tenant->id)->where('status', 'active')->whereNotNull('stripe_payment_link_id')->get() as $service) {
                try {
                    $stripe->refreshPaymentLink($service->stripe_payment_link_id);
                    $ok++;
                } catch (Throwable $e) {
                    $this->warn('  '.$service->id.' '.$service->title.': '.$e->getMessage());
                }
            }

            $this->info('OK '.$tenant->slug.': '.$ok.' link aggiornati'.(PaymentReturnPage::url($tenant->fresh()) ? ' (ritorno al sito)' : ''));
        }

        return self::SUCCESS;
    }
}
