<?php

namespace App\Console\Commands;

use App\Models\ClosedAccount;
use App\Models\Tenant;
use App\Support\AccountClosure;
use Illuminate\Console\Command;

/** Ogni notte: cancella per sempre gli account chiesti da più di 30 giorni e le fatture conservate da più di 10 anni. */
class CloseAccounts extends Command
{
    protected $signature = 'hub:chiudi-account {--prova : mostra cosa farebbe senza cancellare}';

    protected $description = 'Elimina per sempre gli account con «Elimina account» chiesto da più di 30 giorni';

    public function handle(): int
    {
        $due = Tenant::query()->whereNotNull('closing_requested_at')->where('delete_after', '<=', now())->get();

        foreach ($due as $tenant) {
            if ($this->option('prova')) {
                $this->line($tenant->slug.': '.(AccountClosure::openReports($tenant) > 0 ? 'aspetta (chat segnalata aperta)' : 'da eliminare'));

                continue;
            }

            $this->line($tenant->slug.': '.AccountClosure::finalize($tenant));
        }

        $old = ClosedAccount::query()->where('keep_until', '<', now());
        $this->info('Account: '.$due->count().' · fatture oltre 10 anni: '.(clone $old)->count());
        if (! $this->option('prova')) {
            $old->delete();
        }

        return self::SUCCESS;
    }
}
