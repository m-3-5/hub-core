<?php

namespace App\Console\Commands;

use App\Support\TraduzioniContenuti;
use Illuminate\Console\Command;

/** Ogni notte: le traduzioni chieste gratis a Max («chiedi a Max») le fa l'IA, senza addebito; e si ritraduce ciò che il cliente ha cambiato (Max 16/12/2026). */
class TraduzioniRichieste extends Command
{
    protected $signature = 'traduzioni:richieste {--limite=50}';

    protected $description = 'Fa le traduzioni gratis chieste dai clienti (promo, servizi, prodotti, articoli)';

    public function handle(TraduzioniContenuti $traduzioni): int
    {
        if (! config('hub.traduzioni_notte', true)) {
            $this->info('Spento (hub.traduzioni_notte).');

            return self::SUCCESS;
        }
        $this->info('Traduzioni fatte: '.$traduzioni->evadiRichieste(null, (int) $this->option('limite')));
        $this->info('Ritradotte perché cambiate: '.$traduzioni->aggiornaCambiate((int) $this->option('limite')));

        return self::SUCCESS;
    }
}
