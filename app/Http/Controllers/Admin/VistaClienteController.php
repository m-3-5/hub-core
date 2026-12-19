<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Tenant;
use App\Support\VistaCliente;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** «Passa alla tua attività» / «Prova come azienda» e «Torna al tuo admin». Vedi App\Support\VistaCliente. */
class VistaClienteController extends Controller
{
    public function entra(Request $request, ?Tenant $tenant = null): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user && $user->getAttribute('is_super_admin'), 403);

        $tenant ??= VistaCliente::attivitaDiMax();
        if (! $tenant) {
            return back()->with('warning', __('Non trovo la tua attività: controlla HUB_ATTIVITA_DI_MAX.'));
        }

        VistaCliente::attiva($user, $tenant);

        return redirect()->route('app.home', $tenant);
    }

    public function esci(Request $request): RedirectResponse
    {
        $tenant = VistaCliente::tenant($request->user());
        VistaCliente::spegni();

        return $tenant && $request->user()?->isSuperAdmin()
            ? redirect()->route('admin.tenants.show', $tenant)
            : redirect()->route('admin.dashboard');
    }
}
