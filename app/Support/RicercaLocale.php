<?php

namespace App\Support;

use App\Http\Controllers\Api\ClassifiedFeedController;
use App\Models\ClassifiedAd;
use App\Models\Promo;
use App\Models\Tenant;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Ricerca interna nel comune: il cittadino non sfoglia cataloghi, chiede «c'è?».
 * Ordine: 1) aziende ed enti del comune (nome, settore, «cosa facciamo», parole imparate, servizi/prodotti anche non pubblicati,
 * promo); 2) annunci dei privati del comune. Della scheda escono solo nome, contatti e la cosa trovata: mai il catalogo.
 */
class RicercaLocale
{
    /** Parole che non dicono cosa si cerca. */
    private const VUOTE = ['cerco', 'cerchiamo', 'cercasi', 'vorrei', 'voglio', 'serve', 'servono', 'mi', 'un', 'una', 'uno', 'il', 'lo', 'la', 'le', 'gli', 'i',
        'di', 'da', 'del', 'della', 'dei', 'per', 'che', 'chi', 'con', 'in', 'a', 'al', 'alla', 'e', 'o', 'qualcuno', 'qualcosa', 'dove', 'posso', 'comprare',
        'trovare', 'avere', 'fare', 'fa', 'fate', 'buongiorno', 'ciao', 'salve', 'grazie', 'senise', 'paese', 'zona', 'vicino', 'non', 'sono', 'ho', 'c', 'ce',
        'looking', 'for', 'need', 'the', 'an', 'je', 'cherche', 'besoin', 'de', 'des', 'du', 'une'];

    /**
     * Radici delle parole utili (minuscole, senza accenti, senza l'ultima vocale: «trapani» e «trapano» → «trapan»).
     *
     * @return array<int, string>
     */
    public static function radici(string $testo): array
    {
        $parole = preg_split('/[^a-z0-9]+/', Str::lower(Str::ascii($testo)), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $radici = [];
        foreach ($parole as $p) {
            if (strlen($p) < 3 || in_array($p, self::VUOTE, true)) {
                continue;
            }
            $radici[] = strlen($p) > 4 ? preg_replace('/[aeiou]$/', '', $p) : $p;
        }

        return array_slice(array_values(array_unique($radici)), 0, 6);
    }

    /**
     * @return array{attivita: array<int, array>, annunci: array<int, array>}
     */
    public static function cerca(string $testo, ?string $comune): array
    {
        $radici = self::radici($testo);
        if (! $radici) {
            return ['attivita' => [], 'annunci' => []];
        }

        $attivita = [];
        foreach (self::aziendeDel($comune) as $t) {
            if ($cosa = self::trovaIn($t, $radici)) {
                $attivita[] = [
                    'id' => $t->id,
                    'nome' => $t->name,
                    'tipo' => $t->type === 'ente' ? 'ente' : 'azienda',
                    'settore' => $t->settore,
                    'comune' => $t->comune,
                    'telefono' => $t->phone,
                    'sito' => $t->website,
                    'cosa' => $cosa,
                ];
            }
            if (count($attivita) >= 8) {
                break;
            }
        }

        $annunci = ClassifiedAd::published()->with('tenant')->latest('published_at')
            ->when($comune, fn ($q) => $q->whereRaw('LOWER(zone) LIKE ?', [self::prefisso($comune)]))
            ->where(function ($q) use ($radici) {
                foreach ($radici as $r) {
                    $q->orWhereRaw('LOWER(title) LIKE ?', ['%'.$r.'%'])->orWhereRaw('LOWER(description) LIKE ?', ['%'.$r.'%']);
                }
            })
            ->limit(6)->get()->map(fn (ClassifiedAd $ad) => ClassifiedFeedController::card($ad))->all();

        return ['attivita' => $attivita, 'annunci' => $annunci];
    }

    /**
     * Le aziende del comune a cui chiedere «ce l'hai?»: hanno acceso l'avviso e fanno qualcosa di vicino a quello che si cerca
     * (stesso settore o una parola in comune). Se nessuna ha parole in comune, nessuna domanda: meglio niente che spam.
     *
     * @return Collection<int, Tenant>
     */
    public static function daInterpellare(string $testo, ?string $comune): Collection
    {
        $radici = self::radici($testo);
        if (! $radici || ! $comune) {
            return collect();
        }

        return self::aziendeDel($comune)->filter(fn (Tenant $t) => $t->riceve_domande
            && self::contiene(Str::lower(Str::ascii($t->settore.' '.$t->cosa_facciamo.' '.$t->parole_imparate.' '.$t->name)), $radici, true))
            ->values();
    }

    /** @return Collection<int, Tenant> */
    private static function aziendeDel(?string $comune): Collection
    {
        if (! $comune) {
            return collect();
        }

        return Tenant::query()->where('type', '!=', 'privato')->whereNotNull('comune')
            ->whereRaw('LOWER(comune) LIKE ?', [self::prefisso($comune)])
            ->orderBy('name')->limit(500)->get();
    }

    /** Cosa ha trovato in quell'azienda («Trapano», «idraulico»…) o null. Guarda anche i servizi e prodotti non pubblicati. */
    private static function trovaIn(Tenant $t, array $radici): ?string
    {
        $servizio = DB::table('payable_services')->where('tenant_id', $t->id)->where('status', 'active')
            ->where(function ($q) use ($radici) {
                foreach ($radici as $r) {
                    $q->orWhereRaw('LOWER(title) LIKE ?', ['%'.$r.'%'])->orWhereRaw('LOWER(description) LIKE ?', ['%'.$r.'%']);
                }
            })->value('title');
        if ($servizio) {
            return $servizio;
        }

        $promo = Promo::query()->active()->where('tenant_id', $t->id)
            ->where(function ($q) use ($radici) {
                foreach ($radici as $r) {
                    $q->orWhereRaw('LOWER(title) LIKE ?', ['%'.$r.'%'])->orWhereRaw('LOWER(description) LIKE ?', ['%'.$r.'%']);
                }
            })->value('title');
        if ($promo) {
            return $promo;
        }

        $scheda = Str::lower(Str::ascii($t->name.' '.$t->settore.' '.$t->cosa_facciamo.' '.$t->parole_imparate));

        return self::contiene($scheda, $radici) ? ($t->settore ?: $t->name) : null;
    }

    /** Almeno metà delle radici (o almeno una, se $basta) sono nel testo: «vorrei del metano per la macchina» trova il distributore; serve sempre la parola più precisa. */
    private static function contiene(string $testo, array $radici, bool $basta = false): bool
    {
        $dentro = array_filter($radici, fn ($r) => str_contains($testo, $r));

        if ($basta) {
            return count($dentro) > 0;
        }
        // La parola più lunga (la più precisa: «saldatrice», non «elettrica») deve esserci sempre
        $principale = collect($radici)->sortByDesc(fn ($r) => strlen($r))->first();

        return in_array($principale, $dentro, true) && count($dentro) >= max(1, (int) ceil(count($radici) / 2));
    }

    private static function prefisso(string $comune): string
    {
        // «Senise (PZ)» e «Senise» sono lo stesso paese
        return str_replace(['%', '_'], '', mb_strtolower(trim((string) preg_replace('/\s*\(.*$/', '', $comune)))).'%';
    }
}
