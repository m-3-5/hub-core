<?php

namespace App\Console\Commands;

use App\Models\Tenant;
use Illuminate\Console\Command;

/** Solo lettura (20/12/2026): chi entra in un'attività (email e ruolo) e se Max Junior ha il consenso. Non cambia niente. */
class TitolariAttivita extends Command
{
    protected $signature = 'hub:titolari {slug : Slug dell\'attività, es. m-35-srl}';

    protected $description = 'Mostra le email collegate a un\'attività e il consenso a Max Junior (non modifica nulla)';

    public function handle(): int
    {
        $tenant = Tenant::where('slug', $this->argument('slug'))->first();
        if (! $tenant) {
            $this->error('Attività non trovata.');

            return self::FAILURE;
        }

        $this->info("«{$tenant->name}» ({$tenant->slug})");
        $utenti = $tenant->users()->get();
        if ($utenti->isEmpty()) {
            $this->line(' - Nessun account collegato.');
        }
        foreach ($utenti as $u) {
            $this->line(' - '.$u->email.' · ruolo '.($u->pivot->role ?? '?').($u->getAttribute('is_super_admin') ? ' · super admin' : '').($u->google_id ?? null ? ' · Google' : ''));
        }
        if (filled($tenant->settings['email_contatto'] ?? null)) {
            $this->line('Email contatto attività: '.$tenant->settings['email_contatto']);
        }
        $consenso = \App\Models\Operatore\OperatoreConsenso::valido($tenant->id);
        $this->line('Consenso Max Junior: '.($consenso ? 'sì, da '.$consenso->nome_titolare.' il '.$consenso->accettato_il->format('d/m/Y') : 'no'));
        $this->line('Il super admin può darlo qui: '.(in_array($tenant->slug, (array) config('hub.attivita_titolare_max', []), true) ? 'sì' : 'no'));

        return self::SUCCESS;
    }
}
