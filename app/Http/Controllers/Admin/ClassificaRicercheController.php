<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\ClassificaRicerche;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** La classifica delle parole cercate (solo Max): per scegliere i tag da aggiungere. */
class ClassificaRicercheController extends Controller
{
    public function __invoke(Request $request): View
    {
        abort_unless($request->user()->isSuperAdmin(), 403);
        $giorni = in_array((int) $request->query('giorni'), [7, 30, 90, 365], true) ? (int) $request->query('giorni') : 30;

        return view('admin.classifica-ricerche.index', ['c' => ClassificaRicerche::calcola($giorni)]);
    }
}
