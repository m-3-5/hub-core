<?php

namespace App\Console\Commands;

use App\Models\AttivitaTrovata;
use App\Support\ElencoAziende;
use Illuminate\Console\Command;

/**
 * Carica le attività trovate sul web per un paese (database/data/schede/{paese}.json) come schede «da verificare».
 * Ogni voce porta la sua fonte (fonti: web:{indirizzo}). Non tocca le schede tolte o già prese da un titolare.
 * Una voce che c'è già nel paese con un nome scritto diverso («Farmacia Dott. Mele» / «Farmacia Mele») o con lo stesso
 * telefono completa quella scheda invece di farne un'altra (20/12/2026).
 * Esempio: php artisan schede:importa senise senise-elenco chiaromonte   (oppure: php artisan schede:importa --tutti)
 */
class SchedeImporta extends Command
{
    protected $signature = 'schede:importa
        {paese?* : uno o più file in database/data/schede, es. senise chiaromonte}
        {--tutti : tutti i file della cartella database/data/schede}';

    protected $description = 'Carica le attività trovate sul web di uno o più paesi come schede da verificare';

    public function handle(): int
    {
        $paesi = $this->option('tutti')
            ? array_map(fn ($f) => basename($f, '.json'), glob(base_path('database/data/schede/*.json')) ?: [])
            : (array) $this->argument('paese');
        if ($paesi === []) {
            $this->error('Scrivi uno o più paesi (es. senise chiaromonte) oppure --tutti.');

            return self::FAILURE;
        }
        $esito = self::SUCCESS;
        foreach ($paesi as $paese) {
            if ($this->importa((string) $paese) !== self::SUCCESS) {
                $esito = self::FAILURE;
            }
        }

        return $esito;
    }

    private function importa(string $paese): int
    {
        $file = base_path('database/data/schede/'.basename($paese).'.json');
        $dati = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;
        if (! is_array($dati) || empty($dati['comune']) || ! is_array($dati['attivita'] ?? null)) {
            $this->error('File mancante o non valido: '.$file);

            return self::FAILURE;
        }

        // Le schede già nel paese, per riconoscere lo stesso posto scritto in un altro modo
        $presenti = AttivitaTrovata::whereRaw('LOWER(comune) = ?', [mb_strtolower($dati['comune'])])->get(['id', 'nome', 'telefono'])
            ->map(fn ($a) => ['nome' => $a->nome, 'base' => ElencoAziende::nomeBase($a->nome), 'tel' => ElencoAziende::numero((string) $a->telefono)])->all();

        $nuove = $gia = $saltate = 0;
        foreach ($dati['attivita'] as $x) {
            if (blank($x['nome'] ?? null) || blank($x['fonte'] ?? null)) {
                continue;
            }
            $base = ElencoAziende::nomeBase($x['nome']);
            $tel = ElencoAziende::numero((string) ($x['telefono'] ?? ''));
            // Stesso telefono conta solo con una parola del nome in comune: negli elenchi due attività diverse hanno a volte lo stesso numero
            $uguale = collect($presenti)->first(fn ($p) => ($base !== '' && $p['base'] === $base)
                || ($tel !== '' && $p['tel'] === $tel && ElencoAziende::parolaInComune($p['base'], $base)));
            if ($uguale) {
                $x['nome'] = $uguale['nome'];
            }
            $esisteva = AttivitaTrovata::where('chiave', AttivitaTrovata::chiave($x['nome'], $dati['comune']))->exists();
            // Una voce che completa soltanto (orari, posto) senza tipo, telefono, via, sito, social o servizi non fa una scheda nuova:
            // il 29/12/2026 «senise-orari» ne aveva create 6 vuote, perché online quelle attività hanno un altro nome
            if (! $esisteva && blank($x['categoria'] ?? null) && blank($x['telefono'] ?? null) && blank($x['indirizzo'] ?? null) && blank($x['sito'] ?? null)
                && blank($x['social'] ?? null) && blank($x['servizi'] ?? null)) {
                $saltate++;

                continue;
            }
            // «segnalata»: Max conosce l'attività ma non c'è una pagina pubblica da citare (si vede «Segnalata a inm35.it»).
            $a = AttivitaTrovata::registra($x, $dati['comune'], $x['fonte'] === 'segnalata' ? 'segnalata' : 'web:'.$x['fonte']);
            $esisteva ? $gia++ : $nuove++;
            if (! $esisteva) {
                $presenti[] = ['nome' => $a->nome, 'base' => $base, 'tel' => ElencoAziende::numero((string) $a->telefono)];
            }
        }

        $this->info($dati['comune'].': '.$nuove.' schede nuove, '.$gia.' già presenti (completate solo nei campi vuoti).'
            .($saltate ? ' Saltate '.$saltate.' (solo orari o posto, nessuna scheda da completare).' : ''));
        // Le correzioni di Max (categoria, tipo, parole sbagliate) valgono anche dopo l'import
        if ($corrette = SchedeCorreggi::applica(soloComune: $dati['comune'])) {
            $this->line('Corrette secondo database/data/schede-correzioni.json: '.$corrette.'.');
        }

        return self::SUCCESS;
    }
}
