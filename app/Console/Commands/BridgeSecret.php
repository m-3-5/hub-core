<?php

namespace App\Console\Commands;

use App\Models\Tenant;
use App\Support\TenantBridge;
use Illuminate\Console\Command;

class BridgeSecret extends Command
{
    protected $signature = 'hub:bridge-secret {tenant : Slug dell\'azienda}
        {--generate : Crea una chiave nuova per questo tenant e la mostra una volta sola}
        {--clear : Toglie la chiave del tenant (torna valida HUB_BRIDGE_SECRET)}';

    protected $description = 'Chiave del ponte sito ↔ hub per un solo cliente (chiamate firmate e ingresso dei titolari)';

    public function handle(): int
    {
        $tenant = Tenant::where('slug', $this->argument('tenant'))->first();

        if (! $tenant) {
            $this->error('Azienda non trovata.');

            return self::FAILURE;
        }

        if ($this->option('clear')) {
            TenantBridge::clear($tenant);
            $this->info('Chiave del tenant tolta: per '.$tenant->slug.' torna valida HUB_BRIDGE_SECRET.');

            return self::SUCCESS;
        }

        if ($this->option('generate')) {
            if (TenantBridge::hasOwnSecret($tenant) && ! $this->confirm('Il tenant ha già una chiave: il sito collegato smetterà di funzionare finché non metti quella nuova. Continuo?')) {
                return self::FAILURE;
            }

            $secret = TenantBridge::set($tenant);
            $this->info('Chiave nuova per '.$tenant->slug.'. Copiala ORA nella configurazione del sito (non viene più mostrata):');
            $this->line($secret);
            $this->warn('Non incollarla in chat, email o GitHub.');

            return self::SUCCESS;
        }

        $this->line('Azienda: '.$tenant->name.' ('.$tenant->slug.')');
        $this->line('Chiave del ponte: '.(TenantBridge::hasOwnSecret($tenant) ? 'propria del tenant' : 'HUB_BRIDGE_SECRET (comune) — usa --generate per dargli la sua'));

        return self::SUCCESS;
    }
}
