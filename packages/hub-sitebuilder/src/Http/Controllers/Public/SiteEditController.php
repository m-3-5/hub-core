<?php

namespace M35\HubSitebuilder\Http\Controllers\Public;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\View\View;
use M35\HubSitebuilder\Models\GeneratedSite;
use M35\HubSitebuilder\Services\SiteContent;
use M35\HubSitebuilder\Services\SiteGuard;

/** Modifica del sito con il link segreto arrivato per email: nessun account, la email vera è la chiave. */
class SiteEditController extends Controller
{
    public function show(string $token): View
    {
        $site = $this->site($token);

        return view('hub-sitebuilder::public.edit', [
            'site' => $site,
            'tenant' => $site->tenant,
            'token' => $token,
            'answers' => $site->answers ?? [],
        ]);
    }

    public function update(Request $request, string $token, SiteGuard $guard): RedirectResponse
    {
        $site = $this->site($token);
        $tenant = $site->tenant;

        $validated = $request->validate(SiteContent::rules());
        $answers = SiteContent::answers($validated);

        if (SiteGuard::locked($tenant)) {
            return back()->withInput()->withErrors(['tagline' => __('Per oggi non posso controllare altri testi: Max è stato avvisato.')]);
        }

        $check = $guard->check($tenant, $answers);

        if (! $check['ok']) {
            if (! $check['unavailable']) {
                SiteGuard::refused($tenant, $check['reason']);
            }

            return back()->withInput()->withErrors(['tagline' => $check['unavailable']
                ? $check['reason']
                : 'Non posso pubblicare questo sito: '.$check['reason']]);
        }

        $primaDiSalvare = \App\Support\ModificheTitolare::sorvegliato($tenant) ? \App\Support\ModificheTitolare::foto($tenant) : null;
        $site = SiteContent::save($tenant, $answers, draft: ! $site->isPublished());
        if ($primaDiSalvare && \App\Support\ModificheTitolare::dopo($tenant, $primaDiSalvare, null, 'link')) {
            return redirect()->route('site.edit.show', $token)->with('saved', __('Modifica inviata a Max: va online appena la controlla. Ti scriviamo per email.'));
        }
        // Lingue già pagate: si ritraducono da sole (gratis).
        app(\M35\HubSitebuilder\Services\SiteTranslations::class)->refresh($site->fresh());
        app(\M35\HubSitebuilder\Services\SiteAddons::class)->refresh($tenant, $site->fresh());

        return redirect()->route('site.edit.show', $token)->with('saved', true);
    }

    private function site(string $token): GeneratedSite
    {
        $site = GeneratedSite::findByEditToken($token);

        abort_unless($site && $site->tenant, 404);

        return $site;
    }
}
