<?php

namespace App\Console\Commands;

use App\Support\SitoFattoDaNoi;
use Illuminate\Console\Command;

/** Ogni giorno: avvisi di rinnovo del «sito fatto da noi» (30 e 7 giorni prima, poi alla scadenza). */
class SitoNoiRinnovi extends Command
{
    protected $signature = 'hub:sito-noi-rinnovi';

    protected $description = 'Manda gli avvisi di rinnovo del sito fatto da noi';

    public function handle(): int
    {
        $this->info('Avvisi mandati: '.SitoFattoDaNoi::avvisiRinnovo());

        return self::SUCCESS;
    }
}
