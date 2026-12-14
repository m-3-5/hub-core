<?php

namespace App\Console\Commands;

use App\Support\ClassificaRicerche;
use Illuminate\Console\Command;

/**
 * La classifica delle cose cercate (senza le prove di Max): le più cercate, quelle senza risultato
 * e il tipo di attività a cui la ricerca le manda. Tipo vuoto = tag da aggiungere.
 */
class ClassificaRicercheCommand extends Command
{
    protected $signature = 'ricerca:classifica {--giorni=30 : quanti giorni indietro} {--quante=20 : quante righe per elenco}';

    protected $description = 'Classifica delle parole cercate, per scegliere i tag da aggiungere';

    public function handle(): int
    {
        $c = ClassificaRicerche::calcola((int) $this->option('giorni'), (int) $this->option('quante'));
        $this->info("Ultimi {$c['giorni']} giorni: {$c['totale']} ricerche, {$c['senza']} senza risultato.");
        if (! $c['totale']) {
            return self::SUCCESS;
        }
        $tipi = fn (array $t) => $t ? implode(', ', $t) : '— MANCA';

        $this->newLine();
        $this->line('Parole più cercate');
        $this->table(['Parola', 'Volte', 'Senza risultato', 'Tipo'], array_map(fn ($p) => [$p['esempio'], $p['volte'], $p['senza'], $tipi($p['tipi'])], $c['parole']));

        $this->line('Frasi più cercate');
        $this->table(['Frase', 'Volte', 'Senza risultato', 'Tipo'], array_map(fn ($f) => [$f['testo'], $f['volte'], $f['senza'], $tipi($f['tipi'])], $c['frasi']));

        $this->line('Mai trovate (tag da aggiungere)');
        $this->table(['Frase', 'Volte', 'Tipo'], array_map(fn ($f) => [$f['testo'], $f['volte'], $tipi($f['tipi'])], $c['mancanti']));

        return self::SUCCESS;
    }
}
