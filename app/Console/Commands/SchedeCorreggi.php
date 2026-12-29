<?php

namespace App\Console\Commands;

use App\Models\AttivitaTrovata;
use App\Support\ElencoAziende;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

/**
 * Le correzioni di Max alle schede (database/data/schede-correzioni.json, 29/12/2026): categoria e tipo giusti, parole sbagliate
 * tolte dai prodotti. «schede:importa» riempie solo i campi vuoti, quindi senza questo una scheda già caricata resterebbe sbagliata.
 * Si applicano anche da sole alla fine di ogni «schede:importa». Esempio: php artisan schede:correggi
 */
class SchedeCorreggi extends Command
{
    protected $signature = 'schede:correggi {--prova : mostra cosa cambierebbe, senza salvare}';

    protected $description = 'Applica le correzioni di Max (categoria, tipo, parole) alle schede già caricate';

    public function handle(): int
    {
        $n = self::applica($this->option('prova'), fn (string $riga) => $this->line($riga));
        $this->info(($this->option('prova') ? 'Da correggere: ' : 'Schede corrette: ').$n.'.');

        return self::SUCCESS;
    }

    /** @param  ?callable(string): void  $scrivi */
    public static function applica(bool $prova = false, ?callable $scrivi = null, ?string $soloComune = null): int
    {
        $file = base_path('database/data/schede-correzioni.json');
        $tutte = is_file($file) ? (array) json_decode((string) file_get_contents($file), true) : [];
        $n = 0;
        foreach ($tutte as $comune => $voci) {
            if (! is_array($voci) || ($soloComune !== null && mb_strtolower($comune) !== mb_strtolower($soloComune))) {
                continue;
            }
            $delPaese = AttivitaTrovata::whereRaw('LOWER(comune) = ?', [mb_strtolower($comune)])->get();
            foreach ($voci as $c) {
                $base = ElencoAziende::nomeBase((string) ($c['nome'] ?? ''));
                $a = $delPaese->firstWhere('chiave', AttivitaTrovata::chiave((string) ($c['nome'] ?? ''), $comune))
                    ?? ($base !== '' ? $delPaese->first(fn ($x) => ElencoAziende::nomeBase($x->nome) === $base) : null);
                if (! $a) {
                    continue;
                }
                foreach (['categoria', 'categoria_chiave'] as $campo) {
                    if (array_key_exists($campo, $c)) {
                        $a->{$campo} = $c[$campo];
                    }
                }
                $togli = array_map(fn ($p) => Str::lower(Str::ascii((string) $p)), (array) ($c['togli'] ?? []));
                if ($togli) {
                    $a->prodotti = array_values(array_filter((array) $a->prodotti, fn ($p) => ! in_array(Str::lower(Str::ascii((string) ($p['cosa'] ?? ''))), $togli, true)));
                }
                if ($a->isDirty()) {
                    $n++;
                    $scrivi && $scrivi($comune.': '.$a->nome.' → '.implode(', ', array_keys($a->getDirty())));
                    $prova || $a->save();
                }
            }
        }

        return $n;
    }
}
