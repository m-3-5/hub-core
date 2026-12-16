<?php

namespace App\Http\Controllers;

use App\Models\AttivitaTrovata;
use App\Models\Tenant;
use App\Services\GuestAccount;
use App\Support\BozzaSito;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use M35\HubSitebuilder\Services\SiteCopyWriter;

/** Fase 4 (Max 16/12/2026): bozza del sito preparata da Max e link privato per il titolare. */
class BozzaSitoController extends Controller
{
    /** «🌐 Prepara la bozza del sito» in «Attività trovate» (solo Max). */
    public function prepara(Request $request, AttivitaTrovata $attivita, SiteCopyWriter $writer): RedirectResponse
    {
        abort_unless($request->user()->isSuperAdmin(), 403);
        if (function_exists('set_time_limit')) {
            set_time_limit(180);
        }
        $tenant = BozzaSito::prepara($attivita, $writer);

        return $tenant
            ? back()->with('success', $attivita->nome.': bozza pronta. Guardala e poi manda il link privato al titolare.')
            : back()->with('warning', 'L\'IA non risponde in questo momento: riprova tra un minuto.');
    }

    /** Il titolare apre il link privato: entra come ospite di quella bozza e la vede, poi la prende con Google o col codice email. */
    public function apri(Request $request, Tenant $tenant): RedirectResponse
    {
        abort_unless($tenant->isGuestPending() && filled($tenant->settings['bozza_da'] ?? null), 404);
        $ospite = $tenant->users()->get()->first(fn ($u) => GuestAccount::isGuestUser($u));
        abort_unless($ospite, 404);

        // Max (o chiunque sia già dentro con un altro account) non viene buttato fuori: vede la bozza da amministratore.
        if ($request->user() && ! GuestAccount::isGuestUser($request->user())) {
            return redirect()->route('site.public.show', $tenant);
        }
        Auth::login($ospite, remember: true);
        $request->session()->regenerate();

        return redirect()->route('quick-site.preview');
    }
}
