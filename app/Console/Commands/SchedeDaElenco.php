<?php

namespace App\Console\Commands;

use App\Support\ElencoAziende;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

/**
 * Trasforma un elenco di aziende (CSV con «;») nei file database/data/schede/{paese}.json, un file per paese,
 * già puliti: doppioni uniti, chiuse e persone tolte, niente fatturato, email o partita IVA (Max 20/12/2026).
 * Poi si caricano con «schede:importa {paese}».
 * Esempio: php artisan schede:da-elenco "C:\...\01_chiaromonte.csv"
 */
class SchedeDaElenco extends Command
{
    protected $signature = 'schede:da-elenco
        {csv* : uno o più file CSV con separatore «;»}
        {--file= : nome del file da scrivere (es. senise-elenco); di base il nome del paese}
        {--salta= : file schede già esistenti, separati da virgola (es. senise,senise-elenco): le attività che ci sono già non si ripetono}
        {--anche-senza-contatti : tieni anche le attività senza telefono, via o sito}';

    protected $description = 'Pulisce un elenco CSV di aziende e scrive i file delle schede, un file per paese';

    public function handle(): int
    {
        $righe = [];
        foreach ((array) $this->argument('csv') as $percorso) {
            if (! is_file($percorso)) {
                $this->error('File non trovato: '.$percorso);

                return self::FAILURE;
            }
            $righe = [...$righe, ...self::leggi($percorso)];
        }

        // Uno o più file già fatti, separati da virgola (es. senise,senise-elenco): le attività che ci sono già non si ripetono.
        $esistenti = [];
        foreach (array_filter(array_map('trim', explode(',', (string) $this->option('salta')))) as $salta) {
            $f = base_path('database/data/schede/'.basename($salta).'.json');
            $esistenti = [...$esistenti, ...(is_file($f) ? (array) (json_decode((string) file_get_contents($f), true)['attivita'] ?? []) : [])];
        }

        $pulitore = new ElencoAziende;
        $perPaese = $pulitore->pulisci($righe, $esistenti, (bool) $this->option('anche-senza-contatti'));

        foreach ($perPaese as $comune => $voci) {
            $nome = $this->option('file') && count($perPaese) === 1 ? basename($this->option('file')) : Str::slug($comune);
            $file = base_path('database/data/schede/'.$nome.'.json');
            file_put_contents($file, json_encode([
                'comune' => $comune,
                'raccolte_il' => now()->toDateString(),
                'nota' => 'Dagli elenchi di aziende raccolti da Max (M 3.5) da fonti pubbliche. '.($this->option('anche-senza-contatti')
                    ? 'Solo attività attive, anche senza contatti (Max 21/12/2026: il titolare li aggiunge prendendo la scheda);'
                    : 'Solo attività attive con almeno un contatto di lavoro;')." doppioni uniti; niente persone senza insegna, fatturato, email o partita IVA. «fonte»: il sito dell'attività, oppure «segnalata» (elenco di Max). Tutto da verificare.",
                'esclusioni' => [],
                'attivita' => $voci,
            ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)."\n");
            $this->info($comune.': '.count($voci).' schede → '.$file);
        }

        $this->line('Righe lette: '.count($righe).'. Doppioni uniti: '.$pulitore->doppioni.'.');
        foreach ($pulitore->scartate as $perche => $n) {
            $this->line('Tolte ('.$perche.'): '.$n);
        }

        return self::SUCCESS;
    }

    /** @return list<array<string, string>> */
    public static function leggi(string $percorso): array
    {
        $h = fopen($percorso, 'r');
        $intestazione = null;
        $righe = [];
        while (($r = fgetcsv($h, 0, ';', '"', '')) !== false) {
            if ($intestazione === null) {
                $intestazione = array_map(fn ($c) => trim(preg_replace('/^\xEF\xBB\xBF/', '', (string) $c)), $r);

                continue;
            }
            if (count($r) === count($intestazione)) {
                $righe[] = array_combine($intestazione, array_map(fn ($c) => trim((string) $c), $r));
            }
        }
        fclose($h);

        return $righe;
    }
}
