<?php

namespace App\Support;

use App\Models\Tenant;

class HubModules
{
    /** @return array<int, array{key: string, label: string, description: string, emoji: string, active: bool, fits_type: bool, url: ?string}> */
    public function forTenant(Tenant $tenant): array
    {
        $enabled = $tenant->settings['modules'] ?? null;
        $tenantType = $tenant->type ?: 'azienda';

        return collect(self::tutti())
            ->map(function (array $module) use ($tenant, $enabled, $tenantType) {
                $builtAndEnabled = (bool) ($enabled[$module['key']] ?? $module['active']);
                $fitsType = in_array($tenantType, $module['for_types'] ?? ['azienda', 'privato', 'ente'], true);
                // Il sito web con Max è un'esclusiva Premium (in prova c'è per tutti).
                $locked = $module['key'] === 'website' && $fitsType && ! $tenant->hasPremiumFeatures();
                $active = $builtAndEnabled && $fitsType && ! $locked;

                return [
                    ...$module,
                    'active' => $active,
                    'fits_type' => $fitsType,
                    'badge' => $locked ? 'Premium' : null,
                    'url' => $active ? $this->urlFor($module['key'], $tenant) : null,
                ];
            })
            ->values()
            ->all();
    }

    /** I moduli di config/hub.php con nome e descrizione nella lingua della pagina. */
    public static function tutti(): array
    {
        return collect(config('hub.modules'))
            ->map(fn (array $m) => ['label' => __($m['label']), 'description' => isset($m['description']) ? __($m['description']) : ''] + $m)
            ->values()
            ->all();
    }

    private function urlFor(string $key, Tenant $tenant): ?string
    {
        return match ($key) {
            'promo' => route('admin.promos.index', $tenant),
            'services' => route('admin.services.index', $tenant),
            'products' => route('admin.products.index', $tenant),
            'magazzino' => route('magazzino.index', $tenant),
            'quotes' => route('admin.quotes.index', $tenant),
            'classifieds' => route('admin.classifieds.index', $tenant),
            'website' => route('admin.sitebuilder.show', $tenant),
            'billing' => route('admin.billing.show', $tenant),
            default => null,
        };
    }
}
