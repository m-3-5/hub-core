<?php

namespace App\Console\Commands;

use App\Models\AttivitaTrovata;
use App\Support\RicercaWeb;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Fase 4 del piano di Max (14/12/2026): le attività di una regione dal file gratuito di OpenStreetMap, senza chiedere
 * alla mappa a ogni ricerca (i server gratuiti erano giù). Il file lo prepara scripts/osm/estrai_attivita.py sul PC:
 * una riga per attività, {"comune": "...", "el": {tag della mappa}}, compresso (.jsonl.gz). Pochi KB per regione.
 * Ogni attività diventa (o arricchisce) un profilo nascosto «Probabilmente ha»: mai pubblico finché non si verifica.
 * Si può rilanciare quando si aggiorna il file: i dati nuovi riempiono solo i campi vuoti, niente doppioni.
 */
class RicercaImporta extends Command
{
    protected $signature = 'ricerca:importa {file : es. database/data/osm/basilicata.jsonl.gz} {--prova : conta soltanto, non salva}';

    protected $description = 'Carica le attività di una regione dal file della mappa libera (profili nascosti per la ricerca)';

    public function handle(): int
    {
        $file = (string) $this->argument('file');
        $percorso = is_file($file) ? $file : base_path($file);
        if (! is_file($percorso)) {
            $this->error('File non trovato: '.$file);

            return self::FAILURE;
        }

        $f = gzopen($percorso, 'r');
        $righe = $salvate = 0;
        $comuni = [];
        $blocco = [];
        $salva = function (array $blocco) use (&$salvate) {
            DB::transaction(function () use ($blocco, &$salvate) {
                foreach ($blocco as [$p, $comune]) {
                    AttivitaTrovata::registra($p, $comune, $p['osm']);
                    $salvate++;
                }
            });
        };
        while (($riga = gzgets($f)) !== false) {
            $r = json_decode($riga, true);
            if (! is_array($r) || blank($r['comune'] ?? null) || ! ($p = RicercaWeb::puntoDa((array) ($r['el'] ?? [])))) {
                continue;
            }
            $righe++;
            $comuni[$r['comune']] = true;
            if ($this->option('prova')) {
                continue;
            }
            $blocco[] = [$p, (string) $r['comune']];
            if (count($blocco) >= 200) {
                $salva($blocco);
                $blocco = [];
            }
        }
        gzclose($f);
        if ($blocco) {
            $salva($blocco);
        }

        $this->info("Attività nel file: {$righe} in ".count($comuni).' comuni'.($this->option('prova') ? ' (prova: niente salvato).' : ", salvate: {$salvate}."));

        return self::SUCCESS;
    }
}
