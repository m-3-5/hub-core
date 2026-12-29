<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\Campagne;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** I risultati di ogni campagna (solo Max, 29/12/2026): visite, iscritti, siti online, schede chieste e prese. */
class CampagneController extends Controller
{
    public function __invoke(Request $request): View
    {
        abort_unless($request->user()->isSuperAdmin(), 403);
        $giorni = in_array((int) $request->query('giorni'), [7, 30, 90, 365], true) ? (int) $request->query('giorni') : 30;

        return view('admin.campagne.index', ['giorni' => $giorni, 'righe' => Campagne::risultati($giorni)]);
    }
}
