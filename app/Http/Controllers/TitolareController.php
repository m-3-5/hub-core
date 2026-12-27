<?php

namespace App\Http\Controllers;

use App\Models\RichiestaTitolare;
use App\Support\VerificaTitolare;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Il codice WhatsApp di «Sei il titolare?» (Max 27/12/2026): lo scrive chi ha aperto la richiesta. */
class TitolareController extends Controller
{
    public function codice(Request $request, RichiestaTitolare $richiesta): RedirectResponse
    {
        $this->sua($request, $richiesta);
        $esito = VerificaTitolare::controlla($richiesta, (string) $request->validate(['codice' => ['required', 'string', 'max:12']])['codice']);

        return $esito === true
            ? back()->with('titolare_ok', __('Fatto! La scheda di :nome ora è tua.', ['nome' => $richiesta->scheda->nome]))
            : back()->withErrors(['codice' => $esito]);
    }

    public function nuovoCodice(Request $request, RichiestaTitolare $richiesta): RedirectResponse
    {
        $this->sua($request, $richiesta);

        return VerificaTitolare::mandaCodice($richiesta)
            ? back()->with('titolare_info', __('Ti abbiamo mandato un nuovo codice su WhatsApp.'))
            : back()->withErrors(['codice' => __('Aspetta un paio di minuti e riprova, oppure lascia fare a noi: ti avvisiamo per email.')]);
    }

    private function sua(Request $request, RichiestaTitolare $r): void
    {
        abort_unless($r->user_id && $r->user_id === $request->user()->id, 403);
    }
}
