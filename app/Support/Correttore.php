<?php

namespace App\Support;

use App\Models\AttivitaTrovata;
use App\Models\Tenant;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Errori di battitura nella ricerca (Max 20/12/2026: «un motore di ricerca serio, che capisce gli errori»). Senza IA:
 * ogni parola che la ricerca non conosce viene sostituita con la parola conosciuta più vicina («farmaca» → farmacia,
 * «idraulco» → idraulico, «parucchiere» → parrucchiere). Vocabolario: tutte le parole dei tipi di attività e dei sinonimi
 * (RicercaWeb::vocabolario) più i nomi, i settori e i servizi delle attività e delle schede del paese.
 * Si usa solo quando la frase scritta non trova niente.
 */
class Correttore
{
    /** @var array<string, true>|null le parole fisse dei tipi di attività e dei sinonimi */
    private static ?array $base = null;

    /** La frase corretta, oppure null se non c'era niente da correggere (o niente di abbastanza vicino). */
    public static function correggi(string $testo, ?string $comune = null): ?string
    {
        $parole = preg_split('/\s+/', trim(Str::lower(Str::ascii($testo))), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        if ($parole === []) {
            return null;
        }
        $voc = self::vocabolario($comune);
        $cambiata = false;
        foreach ($parole as $i => $p) {
            $w = preg_replace('/[^a-z0-9]/', '', $p);
            if (strlen($w) < 5 || ctype_digit($w) || isset($voc[$w]) || RicercaLocale::parolaVuota($w) || self::iniziaUnaParola($w, $voc)) {
                continue;
            }
            if (($vicina = self::vicina($w, $voc)) !== null) {
                $parole[$i] = $vicina;
                $cambiata = true;
            }
        }

        return $cambiata ? implode(' ', $parole) : null;
    }

    /** La parola del vocabolario più vicina: 1 lettera di differenza (2 per le parole lunghe), a parità quella con lo stesso inizio. */
    private static function vicina(string $w, array $voc): ?string
    {
        $max = strlen($w) >= 8 ? 2 : 1;
        $migliore = null;
        $punti = PHP_INT_MAX;
        foreach (array_keys($voc) as $v) {
            $v = (string) $v;
            if (abs(strlen($v) - strlen($w)) > $max) {
                continue;
            }
            $d = levenshtein($w, $v);
            // due lettere scambiate («hotle», «farmacai») contano come un errore solo
            if ($d > 1 && $d <= 2 * $max) {
                $d = self::distanza($w, $v);
            }
            if ($d > $max) {
                continue;
            }
            // a parità: più lettere iniziali in comune, poi la parola più lunga (si salta più spesso una lettera che sbagliarla)
            $p = $d * 1000 - strspn($w ^ $v, "\0") * 10 - strlen($v);
            if ($p < $punti) {
                [$migliore, $punti] = [$v, $p];
            }
        }

        return $migliore;
    }

    /** Distanza tra due parole contando come un errore solo anche due lettere vicine scambiate (Damerau, versione semplice). */
    private static function distanza(string $a, string $b): int
    {
        $n = strlen($a);
        $m = strlen($b);
        $d = [];
        for ($i = 0; $i <= $n; $i++) {
            $d[$i][0] = $i;
        }
        for ($j = 0; $j <= $m; $j++) {
            $d[0][$j] = $j;
        }
        for ($i = 1; $i <= $n; $i++) {
            for ($j = 1; $j <= $m; $j++) {
                $costo = $a[$i - 1] === $b[$j - 1] ? 0 : 1;
                $d[$i][$j] = min($d[$i - 1][$j] + 1, $d[$i][$j - 1] + 1, $d[$i - 1][$j - 1] + $costo);
                if ($i > 1 && $j > 1 && $a[$i - 1] === $b[$j - 2] && $a[$i - 2] === $b[$j - 1]) {
                    $d[$i][$j] = min($d[$i][$j], $d[$i - 2][$j - 2] + 1);
                }
            }
        }

        return $d[$n][$m];
    }

    /** «panif», «elettric»: l'inizio di una parola conosciuta (anche senza l'ultima vocale, come fa la ricerca) non è un errore. */
    private static function iniziaUnaParola(string $w, array $voc): bool
    {
        $radice = strlen($w) > 4 ? preg_replace('/[aeiou]$/', '', $w) : $w;
        foreach (array_keys($voc) as $v) {
            if (str_starts_with((string) $v, $radice)) {
                return true;
            }
        }

        return false;
    }

    /** @return array<string, true> le parole conosciute: quelle fisse (preparate una volta) più quelle di oggi del paese */
    private static function vocabolario(?string $comune): array
    {
        self::$base ??= self::parole(RicercaWeb::vocabolario());
        $paese = mb_strtolower(trim((string) $comune));
        if ($paese === '') {
            return self::$base;
        }

        $testi = [];
        $simile = str_replace(['%', '_'], '', $paese).'%';
        foreach (Tenant::query()->whereRaw('LOWER(comune) LIKE ?', [$simile])->get(['id', 'name', 'settore', 'cosa_facciamo', 'parole_imparate']) as $t) {
            $testi[] = $t->name.' '.$t->settore.' '.$t->cosa_facciamo.' '.$t->parole_imparate;
        }
        foreach (AttivitaTrovata::query()->whereRaw('LOWER(comune) = ?', [$paese])->whereNotIn('stato', AttivitaTrovata::FUORI)->get(['nome', 'categoria', 'prodotti']) as $a) {
            $testi[] = $a->nome.' '.$a->categoria.' '.$a->paroleProdotti();
        }
        // I nomi dei prodotti dei magazzini del paese («tasselli», «tachipirina»)
        $testi[] = DB::table('prodotti_ricerca')->join('tenants', 'tenants.id', '=', 'prodotti_ricerca.tenant_id')
            ->whereRaw('LOWER(tenants.comune) LIKE ?', [$simile])->limit(5000)->pluck('prodotti_ricerca.nome')->implode(' ');

        return self::$base + self::parole($testi);
    }

    /** @return array<string, true> */
    private static function parole(array $testi): array
    {
        $voc = [];
        foreach (preg_split('/[^a-z0-9]+/', Str::lower(Str::ascii(implode(' ', $testi))), -1, PREG_SPLIT_NO_EMPTY) ?: [] as $p) {
            if (strlen($p) >= 4 && ! ctype_digit($p)) {
                $voc[$p] = true;
            }
        }

        return $voc;
    }
}
