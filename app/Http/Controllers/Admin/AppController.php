<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Tenant;
use App\Services\TenantBrandManager;
use App\Support\AppHomeTiles;
use App\Support\HubModules;
use App\Support\Packages;
use App\Support\PayPerUse;
use App\Support\TenantOverview;
use Illuminate\View\View;
use M35\HubPayments\Models\PayableService;
use M35\HubSitebuilder\Models\GeneratedSite;

class AppController extends Controller
{
    public function index(AppHomeTiles $tiles): View|\Illuminate\Http\RedirectResponse
    {
        $user = auth()->user();

        // App aperta senza account (anche dall'icona sul telefono): tutti i servizi, si prova subito da ospite.
        if (! $user) {
            return view('app.guest', [
                'tiles' => $tiles->forGuest(),
                'launchEur' => (int) config('services.hub_billing.launch_offer_price_eur', 1),
            ]);
        }

        $tenants = $user->accessibleTenants();
        // Collaudo 19/12/2026: con una sola attività non si chiede di sceglierla, si entra
        if ($tenants->count() === 1 && ! $user->isSuperAdmin()) {
            return redirect()->route('app.home', $tenants->first());
        }

        return view('app.index', compact('tenants', 'user'));
    }

    public function home(Tenant $tenant, HubModules $modules, TenantBrandManager $brand): View
    {
        $user = auth()->user();
        $hubModules = $modules->forTenant($tenant);
        $recentPromos = $tenant->promos()->published()->active()->latest('published_at')->limit(8)->get();
        $archivedPromos = $tenant->promos()->expired()->latest('ends_at')->limit(8)->get();
        $expiredCount = $archivedPromos->count();
        $recentServices = $tenant->type !== 'privato'
            ? PayableService::query()
                ->where('tenant_id', $tenant->id)
                ->where('type', 'service')
                ->where('status', '!=', 'archived')
                ->latest()
                ->limit(8)
                ->get()
            : collect();
        $brandHasColor = $brand->hasColor($tenant);
        $brandHasLogo = $brand->hasLogo($tenant);
        $newCustomerTicketsCount = $tenant->customerTickets()->where('status', 'new')->count();

        $overview = TenantOverview::summaries(collect([$tenant]))[$tenant->id];

        // Riquadro grande «Sito web a 1 €» (aziende, enti e anche privati)
        $website = collect($hubModules)->firstWhere('key', 'website');
        $showSite = $website && $website['fits_type'];
        $hasSite = $showSite && class_exists(GeneratedSite::class)
            && GeneratedSite::query()->where('tenant_id', $tenant->id)->whereIn('status', ['ready', 'published'])->exists();
        $siteUrl = $showSite ? ($website['url'] ?? route('admin.billing.show', $tenant)) : null;
        $launchEur = (int) config('services.hub_billing.launch_offer_price_eur', 1);
        $tiles = app(AppHomeTiles::class)->forTenant($tenant);
        $credit = $this->credit($tenant);

        return view('app.home', compact(
            'credit',
            'tenant', 'user', 'hubModules', 'recentPromos', 'archivedPromos', 'expiredCount', 'recentServices',
            'brandHasColor', 'brandHasLogo', 'newCustomerTicketsCount', 'overview',
            'showSite', 'hasSite', 'siteUrl', 'launchEur', 'tiles',
        ));
    }

    /**
     * Riquadro «Il tuo credito» in alto nella home (report di test 12/12/2026: «credito invisibile»).
     * null quando il credito non c'entra (credito spento, abbonati, staff, ospiti).
     *
     * @return array{cents:int, sub:string, low:bool}|null
     */
    private function credit(Tenant $tenant): ?array
    {
        if (! PayPerUse::enabled() || PayPerUse::exempt($tenant) || $tenant->isGuestPending()) {
            return null;
        }

        $cents = PayPerUse::spendableCents($tenant);
        $low = $cents < 100; // meno di una pubblicazione

        if ($low) {
            $sub = __('Ricarica per continuare a pubblicare');
        } elseif ($plan = Packages::current($tenant)) {
            $sub = __('Pacchetto :nome attivo · storico e ricarica', ['nome' => $plan['label'] ?? '']);
        } elseif (PayPerUse::hasSite($tenant)) {
            $parts = [__(':n promo', ['n' => PayPerUse::includedLeft($tenant, 'promo')])];
            if ($tenant->type !== 'privato') {
                $parts[] = __(':n prodotti', ['n' => PayPerUse::includedLeft($tenant, 'product')]);
                $parts[] = __(':n servizi', ['n' => PayPerUse::includedLeft($tenant, 'service')]);
            }
            $sub = __('Ancora gratis col sito: :elenco', ['elenco' => implode(' · ', $parts)]);
        } else {
            $sub = __('Annunci gratis, il resto 1 € l\'uno · storico e ricarica');
        }

        return ['cents' => $cents, 'sub' => $sub, 'low' => $low];
    }
}
