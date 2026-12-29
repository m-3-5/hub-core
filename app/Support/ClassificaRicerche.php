<?php

namespace App\Support;

use App\Models\RichiestaRicerca;
use Illuminate\Support\Str;

/**
 * La classifica delle cose cercate dai cittadini (Max 14/12/2026): serve a scegliere i tag da aggiungere.
 * Conta le frasi intere e le singole parole (radici, come le usa la ricerca), senza le prove di Max.
 * Per ognuna dice quante volte non ha trovato niente e a che tipo di attività la manda la ricerca:
 * tipo vuoto = nessun tag la conosce, è un tag da aggiungere.
 */
class ClassificaRicerche
{
    /**
     * @return array{giorni:int, totale:int, senza:int, frasi:array<int, array{testo:string, volte:int, senza:int, tipi:array<int,string>}>, parole:array<int, array<string, mixed>>, mancanti:array<int, array<string, mixed>>}
     */
    public static function calcola(int $giorni = 30, int $quante = 20): array
    {
        $max = CreditNotices::maxEmail();
        $ricerche = RichiestaRicerca::query()
            ->where('created_at', '>=', now()->subDays(max(1, $giorni)))
            ->when($max, fn ($q) => $q->where(fn ($w) => $w->whereNull('email')->orWhereRaw('LOWER(email) != ?', [Str::lower($max)])))
            ->get(['testo', 'trovati', 'trovate', 'comune']);

        $frasi = [];
        $parole = [];
        $gruppi = [];
        foreach ($ricerche as $r) {
            $testo = trim(preg_replace('/\s+/', ' ', Str::lower((string) $r->testo)));
            if ($testo === '') {
                continue;
            }
            $vuota = ! $r->haRisultato();
            $frasi[$testo] ??= ['testo' => $testo, 'volte' => 0, 'senza' => 0];
            $frasi[$testo]['volte']++;
            $frasi[$testo]['senza'] += $vuota ? 1 : 0;

            // Senza risultato, raggruppate per significato (Junior 28/12/2026): «pizza takeaway», «pizza à emporter» e
            // «pizzeria asporto» sono la stessa richiesta, in italiano: lì si aggiungono parole e aziende.
            if ($vuota && ($chiave = self::significato($testo)) !== '') {
                $gruppi[$chiave] ??= ['significato' => RicercaLingue::inItaliano($testo) ?? $testo, 'volte' => 0, 'esempi' => [], 'comuni' => []];
                $gruppi[$chiave]['volte']++;
                $gruppi[$chiave]['esempi'][$testo] = true;
                if ($r->comune) {
                    $gruppi[$chiave]['comuni'][$r->comune] = ($gruppi[$chiave]['comuni'][$r->comune] ?? 0) + 1;
                }
            }

            foreach (RicercaLocale::radici($testo) as $radice) {
                $parole[$radice] ??= ['radice' => $radice, 'esempio' => self::parolaDi($testo, $radice), 'volte' => 0, 'senza' => 0];
                $parole[$radice]['volte']++;
                $parole[$radice]['senza'] += $vuota ? 1 : 0;
            }
        }

        $ordina = fn (array $righe) => collect($righe)->sortBy([['volte', 'desc'], ['senza', 'desc']])->take($quante)->values();

        return [
            'giorni' => $giorni,
            'totale' => $ricerche->count(),
            'senza' => $ricerche->reject->haRisultato()->count(),
            'frasi' => $ordina($frasi)->map(fn ($f) => $f + ['tipi' => RicercaWeb::categorie(RicercaLocale::radici($f['testo']))])->all(),
            'parole' => $ordina($parole)->map(fn ($p) => $p + ['tipi' => RicercaWeb::categorie([$p['radice']])])->all(),
            'senza_gruppi' => collect($gruppi)->sortByDesc('volte')->take($quante)
                ->map(fn ($g) => ['esempi' => array_keys($g['esempi'])] + $g + ['tipi' => RicercaWeb::categorie(RicercaLocale::radici($g['significato']))])->values()->all(),
            // le frasi che non hanno mai trovato niente: i primi tag da scrivere
            'mancanti' => collect($frasi)->filter(fn ($f) => $f['senza'] === $f['volte'])->sortByDesc('volte')->take($quante)
                ->map(fn ($f) => $f + ['tipi' => RicercaWeb::categorie(RicercaLocale::radici($f['testo']))])->values()->all(),
        ];
    }

    /** La chiave del significato: le radici della frase in italiano, in ordine («pizza takeaway» = «asporto pizzeri»). */
    public static function significato(string $testo): string
    {
        $radici = RicercaLocale::radici(RicercaLingue::inItaliano($testo) ?? $testo);
        sort($radici);

        return implode(' ', $radici);
    }

    /** La parola intera da cui viene la radice, per leggerla meglio («elettricist» → elettricista). */
    private static function parolaDi(string $testo, string $radice): string
    {
        foreach (preg_split('/[^a-z0-9]+/', Str::lower(Str::ascii($testo)), -1, PREG_SPLIT_NO_EMPTY) ?: [] as $p) {
            if (str_starts_with($p, $radice)) {
                return $p;
            }
        }

        return $radice;
    }
}
