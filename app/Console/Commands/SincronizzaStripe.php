<?php

namespace App\Console\Commands;

use App\Models\Tenant;
use Illuminate\Console\Command;
use M35\HubPayments\Models\PayableOrder;
use M35\HubPayments\Support\StripeHistory;
use Throwable;

/**
 * Allinea l'hub con Stripe: pagamenti, tentativi rifiutati, casse scadute, rimborsi, clienti e bonifici.
 *   --storico       tutto dall'inizio del conto Stripe (senza email)
 *   --giorni=N      solo gli ultimi N giorni (con le email se N <= 3: recupera avvisi persi)
 *   --ordine=ID     un solo ordine
 */
class SincronizzaStripe extends Command
{
    protected $signature = 'pagamenti:sincronizza-stripe {tenant? : slug dell\'attività (vuoto = tutte)} {--storico} {--giorni=3} {--ordine=}';

    protected $description = 'Importa e riallinea da Stripe pagamenti, rifiutati, scaduti, rimborsi, clienti e bonifici';

    public function handle(): int
    {
        if ($orderId = $this->option('ordine')) {
            $order = PayableOrder::findOrFail((int) $orderId);
            $history = StripeHistory::for($order->tenant);

            if (! $history) {
                $this->error('Stripe non collegato per '.$order->tenant->slug);

                return self::FAILURE;
            }

            $order = $history->order($order);
            $this->info('Ordine '.$order->id.': '.PayableOrder::OUTCOMES[$order->outcome()].($order->failure_reason ? ' · '.$order->failure_reason : ''));

            return self::SUCCESS;
        }

        $storico = (bool) $this->option('storico');
        $days = max(1, (int) $this->option('giorni'));
        $tenants = Tenant::query()->when($this->argument('tenant'), fn ($q, $slug) => $q->where('slug', $slug))->get();
        $failed = false;

        foreach ($tenants as $tenant) {
            $history = StripeHistory::for($tenant, notify: ! $storico && $days <= 3);

            if (! $history) {
                continue;
            }

            try {
                $stats = $history->run($storico ? null : now()->subDays($days));
                $this->line('OK '.$tenant->slug.' · '.collect($stats)->map(fn ($n, $k) => "$k $n")->implode(', '));
            } catch (Throwable $e) {
                $failed = true;
                $this->warn('ERRORE '.$tenant->slug.': '.$e->getMessage());
            }
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
