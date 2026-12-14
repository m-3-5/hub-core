<?php

namespace App\Console\Commands;

use App\Support\MappaLocale;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

/**
 * Fase 4, sistema misto (Max 14/12/2026): i file delle regioni (database/data/osm/*.jsonl.gz, preparati sul PC da
 * scripts/osm/estrai_attivita.py dal file gratuito di OpenStreetMap) diventano un file piccolo per comune in storage/app/osm.
 * Niente database: la ricerca apre solo il file del paese cercato, e nel database entra solo chi viene trovato.
 *
 *  - ricerca:importa                 → le regioni nuove o cambiate (lo fa da solo lo scheduler dopo ogni deploy)
 *  - ricerca:importa {file} --tutto  → quella regione, anche se non è cambiata
 */
class RicercaImporta extends Command
{
    public const CARTELLA = 'database/data/osm';

    protected $signature = 'ricerca:importa {file? : es. database/data/osm/basilicata.jsonl.gz} {--tutto : rifai anche le regioni non cambiate}';

    protected $description = 'Divide i file delle regioni della mappa libera in un file per comune (per la ricerca, senza database)';

    public function handle(): int
    {
        $file = (string) $this->argument('file');
        if ($file !== '') {
            $percorso = is_file($file) ? $file : base_path($file);
            if (! is_file($percorso)) {
                $this->error('File non trovato: '.$file);

                return self::FAILURE;
            }
            $file = [$percorso];
        } else {
            $file = glob(base_path(self::CARTELLA.'/*.jsonl.gz')) ?: [];
        }

        foreach ($file as $percorso) {
            $chiave = 'osm-regione:'.basename($percorso);
            $impronta = md5_file($percorso);
            if (! $this->option('tutto') && Cache::get($chiave) === $impronta && is_dir(MappaLocale::cartella())) {
                continue;
            }
            $r = MappaLocale::caricaRegione($percorso);
            Cache::forever($chiave, $impronta);
            $this->info(basename($percorso).": {$r['attivita']} attività in {$r['comuni']} comuni.");
        }

        return self::SUCCESS;
    }
}
