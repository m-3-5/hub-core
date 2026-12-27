<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\RichiestaTitolare;
use App\Support\VerificaTitolare;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Solo Max: le richieste «Sei il titolare?» con Approva / Rifiuta (il link arriva su WhatsApp e per email). */
class RichiesteTitolareController extends Controller
{
    public function index(Request $request): View
    {
        abort_unless($request->user()->isSuperAdmin(), 403);

        return view('admin.titolari.index', [
            'richieste' => RichiestaTitolare::with(['scheda', 'tenant', 'user'])->latest()->limit(100)->get(),
        ]);
    }

    public function show(Request $request, RichiestaTitolare $richiesta): View
    {
        abort_unless($request->user()->isSuperAdmin(), 403);

        return view('admin.titolari.show', ['r' => $richiesta->load(['scheda', 'tenant', 'user'])]);
    }

    public function approva(Request $request, RichiestaTitolare $richiesta): RedirectResponse
    {
        abort_unless($request->user()->isSuperAdmin(), 403);
        abort_unless($richiesta->registrata(), 422, 'Deve prima finire la registrazione.');
        VerificaTitolare::approva($richiesta);

        return redirect()->route('admin.titolari.show', $richiesta)->with('success', '✅ Approvata: la scheda ora è di '.$richiesta->tenant->name.'.');
    }

    public function rifiuta(Request $request, RichiestaTitolare $richiesta): RedirectResponse
    {
        abort_unless($request->user()->isSuperAdmin(), 403);
        VerificaTitolare::rifiuta($richiesta);

        return redirect()->route('admin.titolari.show', $richiesta)->with('success', '❌ Rifiutata: la scheda resta libera.');
    }
}
