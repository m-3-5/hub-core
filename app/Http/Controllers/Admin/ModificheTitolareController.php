<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ModificaTitolare;
use App\Models\SegnalazioneTitolare;
use App\Support\ModificheTitolare;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Solo Max (strada C, 29/12/2026): modifiche di chi ha preso una scheda, con Accetta / Rifiuta / Annulla, e le segnalazioni. */
class ModificheTitolareController extends Controller
{
    public function index(Request $request): View
    {
        abort_unless($request->user()->isSuperAdmin(), 403);

        return view('admin.modifiche.index', [
            'segnalazioni' => SegnalazioneTitolare::with(['scheda', 'tenant'])->where('stato', 'aperta')->latest()->get(),
            'attesa' => ModificaTitolare::with('tenant')->where('stato', 'in_attesa')->oldest()->get(),
            'storico' => ModificaTitolare::with('tenant')->where('stato', '!=', 'in_attesa')->latest()->limit(60)->get(),
        ]);
    }

    public function show(Request $request, ModificaTitolare $modifica): View
    {
        abort_unless($request->user()->isSuperAdmin(), 403);

        return view('admin.modifiche.show', ['m' => $modifica->load(['tenant', 'richiesta.scheda']), 'avviso' => ModificheTitolare::linkAvviso($modifica)]);
    }

    public function decidi(Request $request, ModificaTitolare $modifica, string $azione): RedirectResponse
    {
        abort_unless($request->user()->isSuperAdmin(), 403);
        match ($azione) {
            'approva' => ModificheTitolare::approva($modifica),
            'rifiuta' => ModificheTitolare::rifiuta($modifica),
            'annulla' => ModificheTitolare::annulla($modifica),
        };
        $msg = ['approva' => '✅ Accettata: è online.', 'rifiuta' => '❌ Rifiutata: il sito resta com\'era.', 'annulla' => '↩️ Annullata: il sito è tornato com\'era prima.'][$azione];

        return redirect()->route('admin.modifiche.show', $modifica)->with('success', $msg);
    }

    public function segnalazione(Request $request, SegnalazioneTitolare $segnalazione, string $azione): RedirectResponse
    {
        abort_unless($request->user()->isSuperAdmin(), 403);
        abort_unless($segnalazione->stato === 'aperta', 422);
        $azione === 'vera' ? ModificheTitolare::togliScheda($segnalazione) : ModificheTitolare::segnalazioneFalsa($segnalazione);

        return redirect()->route('admin.modifiche.index')->with('success', $azione === 'vera'
            ? '🚩 Scheda tolta: torna libera e il sito è nascosto.'
            : '👍 Segnalazione chiusa: le modifiche tornano normali.');
    }
}
