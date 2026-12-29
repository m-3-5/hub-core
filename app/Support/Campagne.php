<?php

namespace App\Support;

use App\Http\Controllers\QuickSiteController;
use App\Http\Controllers\RegistrationController;
use App\Models\RichiestaTitolare;
use App\Models\Tenant;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Il conteggio delle campagne (Max 29/12/2026): chi arriva da un link di campagna (?ref=google-senise, ?ref=facebook-gennaio,
 * oppure ?utm_source=google&utm_campaign=senise) viene ricordato fino alla registrazione, anche se prima guarda le schede.
 * Si contano le visite (una per persona e campagna, solo il numero), gli iscritti, i siti online e le schede chieste e prese.
 * Niente cookie di pubblicità: è il nostro conto, non serve il banner.
 */
class Campagne
{
    private const SESSIONE = 'campagna';

    /** Il nome della campagna dal link, o null: «google-senise», da ?ref= o da utm_source + utm_campaign. */
    public static function dalLink(Request $request): ?string
    {
        $ref = RegistrationController::cleanSource($request->query('ref'));
        if ($ref === null && filled($request->query('utm_source'))) {
            $ref = RegistrationController::cleanSource(Str::limit(Str::slug($request->query('utm_source').'-'.$request->query('utm_campaign', 'campagna')), 40, ''));
        }

        return QuickSiteController::isPosterRef($ref) && $ref !== 'campagna-scheda' ? $ref : null;
    }

    public static function ricorda(Request $request): void
    {
        $ref = self::dalLink($request);
        if ($ref === null || preg_match('/bot|crawl|spider|slurp|preview|facebookexternalhit|whatsapp|curl|wget|python|headless/i', (string) $request->userAgent())) {
            return;
        }
        $request->session()->put(self::SESSIONE, $ref);
        $contate = (array) $request->session()->get('campagne_contate', []);
        if (in_array($ref, $contate, true)) {
            return;
        }
        $request->session()->put('campagne_contate', array_slice([...$contate, $ref], -10));
        try {
            $oggi = now('Europe/Rome')->toDateString();
            $n = DB::table('visite_campagne')->where('ref', $ref)->where('giorno', $oggi)->increment('visite', 1, ['updated_at' => now()]);
            if ($n === 0) {
                DB::table('visite_campagne')->insertOrIgnore(['ref' => $ref, 'giorno' => $oggi, 'visite' => 1, 'created_at' => now(), 'updated_at' => now()]);
            }
        } catch (\Throwable $e) {
            report($e); // il conteggio non deve mai fermare la pagina
        }
    }

    /** La campagna da cui è arrivato chi sta navigando, se c'è. */
    public static function attuale(?Request $request = null): ?string
    {
        $request ??= request();

        return $request->hasSession() ? $request->session()->get(self::SESSIONE) : null;
    }

    /**
     * Una riga per campagna negli ultimi $giorni: visite, iscritti, siti online, schede chieste e prese.
     *
     * @return list<array{ref: string, visite: int, iscritti: int, siti: int, richieste: int, prese: int}>
     */
    public static function risultati(int $giorni): array
    {
        $da = now()->subDays($giorni)->startOfDay();
        $righe = [];
        $riga = function (string $ref) use (&$righe) {
            return $righe[$ref] ??= ['ref' => $ref, 'visite' => 0, 'iscritti' => 0, 'siti' => 0, 'richieste' => 0, 'prese' => 0];
        };
        foreach (DB::table('visite_campagne')->where('giorno', '>=', $da->toDateString())->selectRaw('ref, SUM(visite) as n')->groupBy('ref')->get() as $v) {
            $riga($v->ref);
            $righe[$v->ref]['visite'] = (int) $v->n;
        }
        foreach (Tenant::where('created_at', '>=', $da)->whereNotNull('settings')->with('generatedSite')->get() as $t) {
            $ref = $t->settings['source'] ?? null;
            if (! is_string($ref) || ! QuickSiteController::isPosterRef($ref)) {
                continue;
            }
            $riga($ref);
            $righe[$ref]['iscritti']++;
            if ($t->generatedSite?->isPublished()) {
                $righe[$ref]['siti']++;
            }
        }
        foreach (RichiestaTitolare::where('created_at', '>=', $da)->whereNotNull('campagna')->get(['campagna', 'stato']) as $r) {
            $riga($r->campagna);
            $righe[$r->campagna]['richieste']++;
            if ($r->stato === 'approvata') {
                $righe[$r->campagna]['prese']++;
            }
        }

        return collect($righe)->sortByDesc(fn ($r) => [$r['iscritti'], $r['visite']])->values()->all();
    }
}
