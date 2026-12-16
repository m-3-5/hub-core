<?php

namespace App\Console\Commands;

use App\Models\ProdottoMagazzino;
use App\Models\Tenant;
use App\Support\FotoProdotti;
use App\Support\Magazzino;
use App\Support\MagazzinoFile;
use Illuminate\Console\Command;
use RuntimeException;

/** Fase 7 (Max 16/12/2026): ogni notte rilegge i file collegati dei magazzini e mette le foto dal codice a barre. */
class MagazzinoNotte extends Command
{
    protected $signature = 'magazzino:notte {--senza-foto : solo i file}';

    protected $description = 'Rilegge i file sempre aggiornati dei magazzini e aggiunge le foto da Open Food Facts';

    public function handle(): int
    {
        $file = 0;
        foreach (Tenant::query()->where('settings', 'like', '%magazzino_file%')->get() as $t) {
            if (empty($t->settings['magazzino_file']['url']) || ! Magazzino::attivo($t)) {
                continue;
            }
            try {
                $this->line($t->slug.': '.MagazzinoFile::rileggi($t));
                $file++;
            } catch (RuntimeException $e) {
                $this->warn($t->slug.': '.$e->getMessage());
            }
        }

        $foto = 0;
        if (! $this->option('senza-foto') && config('hub.magazzino_live.open_food_facts')) {
            $prodotti = ProdottoMagazzino::query()->whereNull('foto')->whereNull('foto_fonte')->whereNotNull('codice')
                ->with('tenant')->orderBy('id')->limit(500)->get()->filter(fn ($p) => FotoProdotti::codiceValido($p->codice))
                ->take((int) config('hub.magazzino_live.foto_per_notte', 100));
            foreach ($prodotti as $p) {
                $foto += FotoProdotti::completa($p) ? 1 : 0;
                usleep(700_000);   // gentili con Open Food Facts (massimo ~100 richieste al minuto)
            }
        }
        $this->info("File riletti: {$file}. Foto aggiunte: {$foto}.");

        return self::SUCCESS;
    }
}
