<?php

namespace App\Http\Controllers;

use App\Models\AttivitaTrovata;
use App\Support\QuantoTiCercano;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Fase 2 (Max 16/12/2026): pagina pubblica «Quanto ti cercano?».
 *  - /quanto-ti-cercano/{paese}   quanto si cerca nel paese, per tipo di attività (si può condividere)
 *  - /quanto-ti-cercano/a/{id}    la pagina di un'attività non iscritta, solo col link firmato che manda Max
 */
class QuantoTiCercanoController extends Controller
{
    public function paese(string $paese): View
    {
        $p = QuantoTiCercano::paese($paese);
        abort_unless($p, 404);

        return view('quanto-ti-cercano.paese', ['p' => $p, 'gruppi' => collect($p['gruppi'])->sortByDesc('frasi')]);
    }

    public function show(Request $request, AttivitaTrovata $attivita): View
    {
        abort_if(in_array($attivita->stato, AttivitaTrovata::FUORI, true), 404);

        return view('quanto-ti-cercano.show', ['a' => $attivita, 'd' => QuantoTiCercano::domanda($attivita)]);
    }
}
