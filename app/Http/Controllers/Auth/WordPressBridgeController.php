<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\Tenant;
use App\Models\User;
use App\Support\TenantBridge;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class WordPressBridgeController extends Controller
{
    public function __invoke(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'tenant' => ['required', 'string'],
            'wp_user' => ['required', 'string', 'max:100'],
            'ts' => ['required', 'integer'],
            'sig' => ['required', 'string'],
        ]);

        $tenant = Tenant::where('slug', $validated['tenant'])->firstOrFail();

        // La chiave del tenant (TenantBridge); senza chiave propria vale HUB_BRIDGE_SECRET.
        $secret = TenantBridge::secret($tenant);

        if (! $secret) {
            abort(503, 'Bridge non configurato.');
        }

        if (abs(time() - (int) $validated['ts']) > 300) {
            abort(403, 'Link scaduto.');
        }

        $payload = $validated['tenant'].'|'.strtolower($validated['wp_user']).'|'.$validated['ts'];
        $expected = hash_hmac('sha256', $payload, $secret);

        if (! hash_equals($expected, $validated['sig'])) {
            abort(403, 'Firma non valida.');
        }

        $user = User::findByWpUsername($validated['wp_user']);

        // Con la chiave di un solo tenant si entra solo come utente di quel tenant: mai come super admin.
        $superAdminAllowed = $user?->isSuperAdmin() && ! TenantBridge::hasOwnSecret($tenant);

        if (! $user || (! $superAdminAllowed && ! $user->belongsToTenant($tenant))) {
            abort(403, 'Utente non autorizzato per questa attività.');
        }

        Auth::login($user);
        $request->session()->regenerate();

        $dest = $request->string('dest')->toString();

        $destinations = [
            'promos' => 'admin.promos.index',
            'services' => 'admin.services.index',
            'products' => 'admin.products.index',
            'quotes' => 'admin.quotes.index',
        ];

        if (isset($destinations[$dest])) {
            return redirect()->route($destinations[$dest], $tenant);
        }

        return redirect()->route('app.home', $tenant);
    }
}
