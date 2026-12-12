<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Tenant;
use App\Services\TenantBrandManager;
use App\Support\BrandFonts;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ProfileController extends Controller
{
    public function edit(Tenant $tenant, TenantBrandManager $brand): View
    {
        return view('admin.profile.edit', [
            'tenant' => $tenant,
            'brandColor' => $brand->color($tenant) ?? $tenant->primary_color ?? '#6366f1',
            'brandLogoUrl' => $brand->logoUrl($tenant),
            'brandFont' => $brand->font($tenant),
            'fontPresets' => BrandFonts::PRESETS,
            'tagline' => $tenant->settings['tagline'] ?? null,
        ]);
    }

    public function update(Request $request, Tenant $tenant, TenantBrandManager $brand): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'address' => ['nullable', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:60'],
            'website' => ['nullable', 'url', 'max:255'],
            'brand_color' => ['nullable', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'brand_font' => ['required', Rule::in(array_keys(BrandFonts::PRESETS))],
            'logo' => ['nullable', 'image', 'max:5120'],
            'tagline' => ['nullable', 'string', 'max:160'],
            'comune' => ['nullable', 'string', 'max:80'],
            'settore' => ['nullable', 'string', 'max:80'],
            'cosa_facciamo' => ['nullable', 'string', 'max:3000'],
            'riceve_domande' => ['nullable', 'boolean'],
        ]);

        $settings = $tenant->settings ?? [];
        $settings['tagline'] = trim((string) ($validated['tagline'] ?? '')) ?: null;

        $tenant->update([
            'name' => $validated['name'],
            'address' => $validated['address'] ?? null,
            // Ricerca nel comune: dove lavori, che settore, cosa vendi e fai (anche senza pubblicarlo) e se vuoi le domande dei clienti
            'comune' => trim((string) ($validated['comune'] ?? '')) ?: null,
            'settore' => trim((string) ($validated['settore'] ?? '')) ?: null,
            'cosa_facciamo' => trim((string) ($validated['cosa_facciamo'] ?? '')) ?: null,
            'riceve_domande' => $request->boolean('riceve_domande'),
            'phone' => $validated['phone'] ?? null,
            'website' => $validated['website'] ?? null,
            'primary_color' => $validated['brand_color'] ?? $tenant->primary_color,
            'settings' => $settings,
        ]);

        if (! empty($validated['brand_color'])) {
            $brand->storeColor($tenant, $validated['brand_color']);
        }

        if ($request->hasFile('logo')) {
            $brand->storeLogo($tenant, $request->file('logo'));
        }

        $brand->storeFont($tenant, $validated['brand_font']);

        return redirect()
            ->route('admin.profile.edit', $tenant)
            ->with('success', __('Profilo aggiornato.'));
    }
}
