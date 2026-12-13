<?php

namespace App\Console\Commands;

use App\Support\RicercaLocale;
use App\Support\RicercaWeb;
use Illuminate\Console\Command;

/**
 * Prova la ricerca nel paese passo passo, per capire perché una ricerca non trova niente (13/12/2026).
 * Esempio nel pannello Artisan di Plesk (spazi con _ ): ricerca:prova elettricista Senise
 * Usa la mappa libera (gratis) e, se serve, Gemini come una ricerca vera: conta nel tetto del giorno.
 */
class RicercaProva extends Command
{
    protected $signature = 'ricerca:prova {testo : cosa si cerca (spazi con _)} {comune : il paese (spazi con _)}';

    protected $description = 'Mostra passo passo cosa trova la ricerca nel paese';

    public function handle(): int
    {
        $testo = str_replace('_', ' ', (string) $this->argument('testo'));
        $comune = str_replace('_', ' ', (string) $this->argument('comune'));
        $radici = RicercaLocale::radici($testo);
        $this->line('Parole: '.implode(', ', $radici));
        $this->line('Tipi di attività: '.(implode(', ', RicercaWeb::categorie($radici)) ?: 'nessuno'));
        $this->line('Grande città: '.(RicercaWeb::grande($comune) ? 'sì' : 'no'));
        if (! RicercaWeb::grande($comune)) {   // una grande città intera non si scarica: si cerca solo nel raggio
            $this->line('Attività del paese sulla mappa: '.count(RicercaWeb::puntiDelPaese($comune, 40)));
            $this->line('Attività nei dintorni (15 km): '.count(RicercaWeb::puntiDeiDintorni($comune)));
        }
        $this->line('Gemini: '.(config('hub.ricerca.gemini') && config('services.gemini.api_key') ? 'acceso' : 'SPENTO o senza chiave'));

        $r = RicercaWeb::trova($testo, $comune, null, null, RicercaWeb::grande($comune) ? 2.0 : null);
        if (! $r['trovate']) {
            $this->warn('Nessun risultato.');
        }
        foreach (RicercaWeb::$errori as $e) {
            $this->error('Errore: '.$e);
        }
        foreach ($r['trovate'] as $t) {
            $this->line('- ['.($t['zona'] ?? '?').'] '.$t['nome'].' · '.($t['categoria'] ?? '').' · '.($t['comune'] ?? ''));
        }

        return self::SUCCESS;
    }
}
