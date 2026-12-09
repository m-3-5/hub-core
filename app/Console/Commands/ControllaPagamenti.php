<?php

namespace App\Console\Commands;

use App\Models\Tenant;
use Illuminate\Console\Command;
use M35\HubPayments\Models\PayableOrder;
use M35\HubPayments\Services\StripePaymentLinkService;
use M35\HubPayments\Support\StripeHistory;
use M35\HubPayments\Support\TenantStripeConfig;
use M35\HubPayments\Support\TenantStripeWebhook;
use Throwable;

/**
 * Controllo dei pagamenti di ogni attività: chiave Stripe, webhook (acceso e con tutti gli eventi),
 * problemi aperti, ultimo allineamento. Con --ripara: riaccende e aggiorna il webhook e riallinea gli ultimi 30 giorni.
 */
class ControllaPagamenti extends Command
{
    protected $signature = 'pagamenti:controlla {tenant? : slug dell\'attività (vuoto = tutte)} {--ripara}';

    protected $description = 'Controlla Stripe, webhook e pagamenti in sospeso; con --ripara sistema quello che si può';

    public function handle(): int
    {
        $tenants = Tenant::query()->when($this->argument('tenant'), fn ($q, $slug) => $q->where('slug', $slug))->get();
        $problems = 0;

        foreach ($tenants as $tenant) {
            $key = TenantStripeConfig::secretKey($tenant);

            if (! $key) {
                continue;
            }

            $this->line('— '.$tenant->slug);
            $stripe = new StripePaymentLinkService($key);

            try {
                $stripe->retrieve('/v1/balance');
                $this->line('  chiave Stripe: ok');
            } catch (Throwable $e) {
                $problems++;
                $this->warn('  chiave Stripe NON valida: '.$e->getMessage());

                continue;
            }

            $endpointId = $tenant->settings['stripe']['webhook_endpoint_id'] ?? null;

            if (! is_string($endpointId) || $endpointId === '') {
                $problems++;
                $this->warn('  webhook: non collegato dall\'hub (Impostazioni Stripe dell\'attività)');
            } else {
                try {
                    $endpoint = $stripe->retrieve('/v1/webhook_endpoints/'.$endpointId);
                    $missing = array_diff(TenantStripeWebhook::EVENTS, $endpoint['enabled_events'] ?? []);
                    $disabled = ($endpoint['status'] ?? 'enabled') !== 'enabled';

                    if ($disabled || ($missing && ! in_array('*', $endpoint['enabled_events'] ?? [], true))) {
                        $problems++;
                        $this->warn('  webhook: '.($disabled ? 'SPENTO da Stripe ' : '').($missing ? 'mancano '.implode(', ', $missing) : ''));

                        if ($this->option('ripara')) {
                            $disabled && $stripe->enableWebhookEndpoint($endpointId);
                            $stripe->updateWebhookEndpointEvents($endpointId, TenantStripeWebhook::EVENTS);
                            $this->info('  webhook: riacceso e aggiornato');
                        }
                    } else {
                        $this->line('  webhook: ok');
                    }
                } catch (Throwable $e) {
                    $problems++;
                    $this->warn('  webhook non trovato su Stripe: '.$e->getMessage());
                }
            }

            $open = PayableOrder::query()->where('tenant_id', $tenant->id)->outcome('problems')->count();
            $stuck = PayableOrder::query()->where('tenant_id', $tenant->id)->where('status', 'pending')->where('created_at', '<', now()->subDay())->count();
            $this->line('  pagamenti da seguire: '.$open.($stuck ? ' (di cui '.$stuck.' rimasti «in attesa» senza esito da Stripe)' : ''));
            $this->line('  ultimo allineamento con Stripe: '.($tenant->settings['stripe']['synced_at'] ?? 'mai (lanciare pagamenti:sincronizza-stripe --storico)'));

            if ($this->option('ripara')) {
                try {
                    $stats = StripeHistory::for($tenant)->run(now()->subDays(30));
                    $this->info('  riallineati gli ultimi 30 giorni: '.collect($stats)->map(fn ($n, $k) => "$k $n")->implode(', '));
                } catch (Throwable $e) {
                    $problems++;
                    $this->warn('  riallineamento non riuscito: '.$e->getMessage());
                }
            }
        }

        $this->info($problems ? 'Problemi trovati: '.$problems.($this->option('ripara') ? '' : ' (prova con --ripara)') : 'Tutto in ordine.');

        return self::SUCCESS;
    }
}
