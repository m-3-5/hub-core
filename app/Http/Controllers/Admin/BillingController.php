<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Tenant;
use App\Services\HubBillingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use RuntimeException;

class BillingController extends Controller
{
    public function show(Tenant $tenant): View|RedirectResponse
    {
        // Col nuovo sistema niente abbonamento: chi non ne ha uno attivo va alla pagina «Pagamenti».
        if (\App\Support\PayPerUse::enabled() && ! $tenant->hasActiveSubscription()) {
            return redirect()->route('admin.credit.show', $tenant);
        }

        return view('admin.billing.show', [
            'tenant' => $tenant,
            'monthlyPrice' => config('services.hub_billing.monthly_price_eur'),
            'annualPrice' => config('services.hub_billing.annual_price_eur'),
            'tiers' => config('services.hub_billing.tiers'),
            'configured' => (bool) config('services.hub_billing.secret_key'),
            'modules' => $this->modulesWithStatus($tenant),
        ]);
    }

    public function toggleModule(Tenant $tenant, string $module): RedirectResponse
    {
        $moduleConfig = config('hub.modules.'.$module);

        abort_unless($moduleConfig && $moduleConfig['active'] && $module !== 'billing', 404);

        $settings = $tenant->settings ?? [];
        $currentlyEnabled = $settings['modules'][$module] ?? $moduleConfig['active'];
        $settings['modules'][$module] = ! $currentlyEnabled;

        $tenant->forceFill(['settings' => $settings])->save();

        return redirect()
            ->route('admin.billing.show', $tenant)
            ->with('status', (! $currentlyEnabled ? __('Modulo «:nome» attivato.', ['nome' => __($moduleConfig['label'])]) : __('Modulo «:nome» disattivato.', ['nome' => __($moduleConfig['label'])])));
    }

    /** @return array<int, array<string, mixed>> */
    private function modulesWithStatus(Tenant $tenant): array
    {
        $enabledOverrides = $tenant->settings['modules'] ?? [];

        $activationCharges = $tenant->moduleCharges()
            ->where('charge_type', 'activation')
            ->get()
            ->keyBy('module');

        $ledgerKeys = ['services' => 'servizi', 'promo' => 'promo'];

        return collect(config('hub.modules'))
            ->reject(fn (array $m) => $m['key'] === 'billing')
            ->map(function (array $m) use ($enabledOverrides, $activationCharges, $ledgerKeys) {
                $ledgerKey = $ledgerKeys[$m['key']] ?? null;
                $charge = $ledgerKey ? $activationCharges->get($ledgerKey) : null;

                return [
                    ...$m,
                    'buildable' => $m['active'],
                    'enabled' => (bool) ($enabledOverrides[$m['key']] ?? $m['active']),
                    'activation_paid' => $charge?->paid,
                ];
            })
            ->values()
            ->all();
    }

    /** Offerta di lancio per chi ha finito la prima settimana (o la anticipa): 1 € ora, poi prova e canone. */
    public function launchCheckout(Request $request, Tenant $tenant): RedirectResponse
    {
        $tier = $request->validate(['tier' => ['nullable', 'in:silver,premium']])['tier'] ?? $tenant->tier();
        $secretKey = config('services.hub_billing.secret_key');

        if (! $secretKey) {
            return back()->withErrors(['billing' => __('Fatturazione hub non ancora configurata.')]);
        }

        abort_if($tenant->isFreeTier() || $tenant->hasActiveSubscription(), 404);

        try {
            $session = (new HubBillingService($secretKey))
                ->createLaunchOfferCheckoutSession($tenant, $tenant->settings['first_module'] ?? 'promo', existingAccount: true, tier: $tier);
        } catch (RuntimeException $e) {
            return back()->withErrors(['billing' => $e->getMessage()]);
        }

        return redirect()->away($session['url']);
    }

    public function checkout(Request $request, Tenant $tenant): RedirectResponse
    {
        $validated = $request->validate([
            'interval' => ['required', 'in:month,year'],
            'tier' => ['nullable', 'in:silver,premium'],
        ]);

        $secretKey = config('services.hub_billing.secret_key');

        if (! $secretKey) {
            return back()->withErrors(['billing' => __('Fatturazione hub non ancora configurata.')]);
        }

        try {
            $session = (new HubBillingService($secretKey))->createCheckoutSession($tenant, $validated['interval'], $validated['tier'] ?? $tenant->tier());
        } catch (RuntimeException $e) {
            return back()->withErrors(['billing' => $e->getMessage()]);
        }

        return redirect()->away($session['url']);
    }
}
