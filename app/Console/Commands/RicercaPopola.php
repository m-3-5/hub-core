<?php

namespace App\Console\Commands;

use App\Models\AttivitaTrovata;
use App\Support\RicercaWeb;
use Illuminate\Console\Command;

/**
 * Riempie i profili nascosti di uno o più paesi con tutte le attività della mappa libera (OpenStreetMap): gratis, niente Gemini.
 * Così la ricerca nel paese trova subito qualcosa anche dove nell'app non c'è ancora nessuno. Idea di Max del 13/12/2026.
 * Esempio: php artisan ricerca:popola Senise Noepoli Francavilla --dintorni
 */
class RicercaPopola extends Command
{
    protected $signature = 'ricerca:popola {comuni* : nomi dei paesi (gli spazi si scrivono _ : Francavilla_in_Sinni)} {--dintorni : anche le attività nel raggio di 15 km}';

    protected $description = 'Profili nascosti dalle attività della mappa libera di uno o più paesi (gratis)';

    private function pausa(int $secondi): void
    {
        if (! app()->runningUnitTests()) {
            sleep($secondi);
        }
    }

    public function handle(): int
    {
        $primo = true;
        foreach ($this->argument('comuni') as $comune) {
            $comune = trim(str_replace('_', ' ', $comune));   // nel pannello Artisan di Plesk le virgolette non funzionano
            // La mappa libera è gratis ma rifiuta le domande troppo ravvicinate: pausa tra un paese e l'altro e un secondo tentativo
            if (! $primo) {
                $this->pausa(5);
            }
            $primo = false;
            $punti = RicercaWeb::puntiDelPaese($comune, 60);
            if (! $punti) {
                $this->pausa(20);
                $punti = RicercaWeb::puntiDelPaese($comune, 60);
            }
            if (! $punti) {
                $this->warn("{$comune}: la mappa non ha risposto o non ha attività con nome.");

                continue;
            }
            $prima = AttivitaTrovata::count();
            foreach ($punti as $p) {
                AttivitaTrovata::registra($p, $comune, $p['osm']);
            }
            $this->info("{$comune}: ".count($punti).' attività sulla mappa, '.(AttivitaTrovata::count() - $prima).' profili nuovi.');

            if ($this->option('dintorni')) {
                $this->pausa(5);
                $vicini = RicercaWeb::puntiDeiDintorni($comune);
                if (! $vicini) {
                    $this->pausa(20);
                    $vicini = RicercaWeb::puntiDeiDintorni($comune);
                }
                foreach ($vicini as $p) {
                    if (filled($p['citta'] ?? null)) {   // nei dintorni si salva solo chi ha il paese scritto sulla mappa
                        AttivitaTrovata::registra($p, (string) $p['citta'], $p['osm']);
                    }
                }
                $this->info("  dintorni: ".count($vicini).' attività nel raggio di 15 km.');
            }
        }

        return self::SUCCESS;
    }
}
