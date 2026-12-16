<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Tenant;
use App\Support\PayPerUse;
use App\Support\TraduzioniContenuti;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use M35\HubSitebuilder\Services\SiteTranslations;

/** «Traduci» promo, servizi/prodotti e articoli (Max 16/12/2026): subito con l'IA a 0,20 € + IVA, o gratis chiedendo a Max. */
class TraduzioniController extends Controller
{
    public function index(Tenant $tenant): View
    {
        return view('admin.traduzioni.index', [
            'tenant' => $tenant,
            'elenco' => TraduzioniContenuti::elenco($tenant),
            'lingue' => TraduzioniContenuti::lingue($tenant),
            'linguaSito' => TraduzioniContenuti::linguaDi($tenant),
            'prezzo' => PayPerUse::euro(TraduzioniContenuti::prezzoCents()),
            'credito' => PayPerUse::spendableCents($tenant),
            'isMax' => (bool) auth()->user()?->isSuperAdmin(),
        ]);
    }

    public function traduci(Request $request, Tenant $tenant, TraduzioniContenuti $traduzioni): RedirectResponse
    {
        $d = $this->dati($request, $tenant);
        if (function_exists('set_time_limit')) {
            set_time_limit(90);
        }

        return match ($traduzioni->traduciOra($tenant, $d['tipo'], $d['oggetto'], $d['lingua'])) {
            'fatta' => back()->with('success', __('Fatto! Tradotto in :primo.', ['primo' => SiteTranslations::names([$d['lingua']])])),
            'credito' => redirect()->route('admin.credit.show', $tenant)->withErrors(['credito' => __('Il credito non basta per la traduzione: ricarica da 5 €, oppure chiedila gratis a Max.')]),
            'ia' => back()->withErrors(['tipo' => __('L\'IA non è riuscita a tradurre adesso: riprova tra un minuto. Non ti abbiamo addebitato niente.')]),
            default => back()->withErrors(['tipo' => __('Questo contenuto non c\'è più.')]),
        };
    }

    public function chiedi(Request $request, Tenant $tenant): RedirectResponse
    {
        $d = $this->dati($request, $tenant);

        return TraduzioniContenuti::chiediAMax($tenant, $d['tipo'], $d['oggetto'], $d['lingua'])
            ? back()->with('success', __('Richiesta inviata a Max: la traduzione arriva gratis entro un giorno.'))
            : back()->withErrors(['tipo' => __('Questo contenuto non c\'è più.')]);
    }

    /** Solo Max: fa subito (gratis per il cliente) le richieste in coda di questa attività. */
    public function evadi(Tenant $tenant, TraduzioniContenuti $traduzioni): RedirectResponse
    {
        abort_unless(auth()->user()?->isSuperAdmin(), 403);
        if (function_exists('set_time_limit')) {
            set_time_limit(300);
        }

        return back()->with('success', __('Traduzioni fatte: :primo.', ['primo' => $traduzioni->evadiRichieste($tenant)]));
    }

    /** @return array{tipo: string, oggetto: string, lingua: string} */
    private function dati(Request $request, Tenant $tenant): array
    {
        return $request->validate([
            'tipo' => ['required', Rule::in(array_keys(TraduzioniContenuti::TIPI))],
            'oggetto' => ['required', 'string', 'max:80'],
            'lingua' => ['required', Rule::in(TraduzioniContenuti::lingue($tenant))],
        ]);
    }
}
