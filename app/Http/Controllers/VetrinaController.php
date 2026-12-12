<?php

namespace App\Http\Controllers;

use App\Models\ProdottoMagazzino;
use App\Models\Tenant;
use App\Support\Magazzino;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Vetrina pubblica del negozio: solo i prodotti che il negozio ha messo «in vetrina» (pacchetti Premium e Business, o accesa da Max). */
class VetrinaController extends Controller
{
    public function show(Request $request, Tenant $tenant): View
    {
        abort_if($tenant->type === 'privato' || ! Magazzino::vetrinaAttiva($tenant), 404);
        $categoria = (string) $request->query('categoria', '');
        $base = ProdottoMagazzino::query()->where('tenant_id', $tenant->id)->where('in_vetrina', true);
        $prodotti = (clone $base)->when($categoria !== '', fn ($q) => $q->where('categoria', $categoria))->orderBy('nome')->paginate(48)->withQueryString();
        abort_if($prodotti->total() === 0 && $categoria === '', 404);

        return view('magazzino.vetrina', [
            't' => $tenant,
            'prodotti' => $prodotti,
            'categoria' => $categoria,
            'categorie' => (clone $base)->whereNotNull('categoria')->distinct()->orderBy('categoria')->pluck('categoria'),
        ]);
    }
}
