<?php

namespace App\Support;

use App\Models\Tenant;
use App\Services\GeminiTextClient;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * Mestieri e servizi da spuntare: quelli approvati da Max (config/mestieri.php) più quelli proposti dall'IA e approvati.
 * Un mestiere: [icona, nome, [chiave => [nome servizio, parole della gente]]].
 */
class Mestieri
{
    /** @return array<string, array{0: string, 1: string, 2: array<string, array{0: string, 1: string}>}> */
    public static function tutti(bool $ancheDaApprovare = false): array
    {
        $lista = config('mestieri', []);
        try {
            $proposti = DB::table('mestieri_proposti')->whereIn('stato', $ancheDaApprovare ? ['approvato', 'da_approvare'] : ['approvato'])->get();
        } catch (Throwable) {
            $proposti = collect();
        }
        foreach ($proposti as $p) {
            $lista[$p->chiave] ??= ['🧰', $p->nome, (array) json_decode($p->servizi, true)];
        }

        return $lista;
    }

    /** Il testo che la ricerca guarda per i servizi spuntati: nomi e parole della gente, più «Altro». */
    public static function testoServizi(Tenant $t): string
    {
        $m = self::tutti(true)[$t->mestiere] ?? null;
        $testo = $m ? $m[1].' ' : '';
        foreach ((array) $t->servizi as $k) {
            if (isset($m[2][$k])) {
                $testo .= $m[2][$k][0].' '.$m[2][$k][1].' ';
            }
        }

        return $testo.$t->servizi_altro;
    }

    /** «Senise, Chiaromonte» → «|senise|chiaromonte|» (senza la provincia tra parentesi). */
    public static function comuniDaTesto(?string $testo): ?string
    {
        $nomi = collect(preg_split('/[,;\n]+/', (string) $testo))
            ->map(fn ($c) => Str::lower(trim((string) preg_replace('/\s*\(.*$/', '', $c))))
            ->filter(fn ($c) => mb_strlen($c) >= 2)->unique()->take(40)->values();

        return $nomi->isEmpty() ? null : '|'.$nomi->implode('|').'|';
    }

    public static function comuniInTesto(?string $serviti): string
    {
        return collect(explode('|', (string) $serviti))->filter()->map(fn ($c) => Str::title($c))->implode(', ');
    }

    /**
     * Mestiere non in elenco: l'IA (Gemini) propone 6-10 servizi con le parole della gente. Resta «da approvare» per Max.
     * null se l'IA non è configurata o non risponde: l'azienda usa «Altro».
     */
    public static function proponi(string $nome, ?Tenant $tenant = null): ?string
    {
        $nome = trim(Str::limit(strip_tags($nome), 60, ''));
        $chiave = Str::slug($nome, '_');
        if ($chiave === '' || isset(config('mestieri')[$chiave])) {
            return $chiave ?: null;
        }
        if (DB::table('mestieri_proposti')->where('chiave', $chiave)->exists()) {
            return $chiave;
        }

        $client = app(GeminiTextClient::class);
        if (! $client->isConfigured()) {
            return null;
        }
        try {
            $risposta = $client->generate(
                'Mestiere o professione: «'.$nome.'». Elenca da 6 a 10 servizi tipici che un cliente di un piccolo paese italiano cerca da questo mestiere. '
                .'Rispondi solo JSON: {"servizi":[{"nome":"nome breve del servizio","parole":"4-8 parole o frasi che la gente scrive per cercarlo, separate da virgola"}]}',
                'Scrivi in italiano semplice. Niente marchi, niente prezzi.', null, true, 0.2, 30, 2
            );
            $dati = json_decode($risposta, true);
            $servizi = [];
            foreach (array_slice((array) ($dati['servizi'] ?? []), 0, 10) as $s) {
                $n = trim(Str::limit((string) ($s['nome'] ?? ''), 60, ''));
                if ($n !== '') {
                    $servizi[Str::slug($n, '_')] = [$n, trim(Str::limit((string) ($s['parole'] ?? ''), 200, ''))];
                }
            }
            if (count($servizi) < 3) {
                return null;
            }
            DB::table('mestieri_proposti')->insert([
                'chiave' => $chiave, 'nome' => Str::ucfirst($nome), 'servizi' => json_encode($servizi, JSON_UNESCAPED_UNICODE),
                'stato' => 'da_approvare', 'tenant_id' => $tenant?->id, 'created_at' => now(), 'updated_at' => now(),
            ]);

            return $chiave;
        } catch (Throwable $e) {
            Log::warning('Mestiere proposto dall\'IA non riuscito', ['nome' => $nome, 'message' => $e->getMessage()]);

            return null;
        }
    }
}
