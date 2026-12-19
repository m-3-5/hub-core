<?php

namespace App\Console\Commands;

use App\Models\AttivitaTrovata;
use Illuminate\Console\Command;

/**
 * Carica le attività trovate sul web per un paese (database/data/schede/{paese}.json) come schede «da verificare».
 * Ogni voce porta la sua fonte (fonti: web:{indirizzo}). Non tocca le schede tolte o già prese da un titolare.
 * Esempio: php artisan schede:importa senise
 */
class SchedeImporta extends Command
{
    protected $signature = 'schede:importa {paese : nome del file in database/data/schede, es. senise}';

    protected $description = 'Carica le attività trovate sul web di un paese come schede da verificare';

    public function handle(): int
    {
        $file = base_path('database/data/schede/'.basename((string) $this->argument('paese')).'.json');
        $dati = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;
        if (! is_array($dati) || empty($dati['comune']) || ! is_array($dati['attivita'] ?? null)) {
            $this->error('File mancante o non valido: '.$file);

            return self::FAILURE;
        }

        $nuove = $gia = 0;
        foreach ($dati['attivita'] as $x) {
            if (blank($x['nome'] ?? null) || blank($x['fonte'] ?? null)) {
                continue;
            }
            $esisteva = AttivitaTrovata::where('chiave', AttivitaTrovata::chiave($x['nome'], $dati['comune']))->exists();
            // «segnalata»: Max conosce l'attività ma non c'è una pagina pubblica da citare (si vede «Segnalata a inm35.it»).
            AttivitaTrovata::registra($x, $dati['comune'], $x['fonte'] === 'segnalata' ? 'segnalata' : 'web:'.$x['fonte']);
            $esisteva ? $gia++ : $nuove++;
        }

        $this->info($dati['comune'].': '.$nuove.' schede nuove, '.$gia.' già presenti (completate solo nei campi vuoti).');

        return self::SUCCESS;
    }
}
