<?php

namespace M35\HubSitebuilder\Http\Controllers\Admin;

use App\Models\Tenant;
use App\Support\PayPerUse;
use App\Support\PendingPublication;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Validator;
use Illuminate\View\View;
use M35\HubSitebuilder\Notifications\SiteEditLinkNotification;
use M35\HubSitebuilder\Services\SiteArtLibrary;
use M35\HubSitebuilder\Services\SiteContent;
use M35\HubSitebuilder\Services\SiteCopyWriter;
use M35\HubSitebuilder\Services\SiteGuard;
use M35\HubSitebuilder\Services\SiteAddons;
use M35\HubSitebuilder\Services\SiteOwners;
use M35\HubSitebuilder\Services\SiteTranslations;

class SiteBuilderController extends Controller
{
    public function show(Tenant $tenant): View|RedirectResponse
    {
        if ($locked = $this->premiumOnly($tenant)) {
            return $locked;
        }

        $site = $tenant->generatedSite;

        return view('hub-sitebuilder::admin.wizard', [
            'tenant' => $tenant,
            'site' => $site,
            'hasRealEmail' => SiteOwners::for($tenant)->isNotEmpty(),
        ]);
    }

    public function generate(Request $request, Tenant $tenant, SiteGuard $guard, SiteTranslations $translations): RedirectResponse
    {
        if ($locked = $this->premiumOnly($tenant)) {
            return $locked;
        }

        // Controllo IA di testi e foto + eventuale sfondo: può superare i 30 secondi predefiniti.
        if (function_exists('set_time_limit')) {
            set_time_limit(180);
        }

        $validated = $request->validate([
            ...SiteContent::rules(),
            'phone' => ['nullable', 'string', 'max:30', 'regex:/^[0-9+()\s.\-]{6,30}$/'],
        ], ['phone.regex' => 'Controlla il numero di telefono: usa solo cifre.', ...SiteContent::messages()]);
        // Troppi contenuti rifiutati in un giorno: ci si ferma e decide Max (niente prove a ripetizione per passare il filtro).
        if (SiteGuard::locked($tenant) && ! auth()->user()?->isSuperAdmin()) {
            return back()->withInput()->withErrors(['tagline' => __('Per oggi non posso controllare altri testi o foto: Max è stato avvisato e guarda il tuo sito di persona.')]);
        }

        if ($bloccato = \App\Support\ModificheTitolare::bloccato($tenant, $request->user())) {
            return back()->withInput()->withErrors(['tagline' => $bloccato]);
        }
        // Strada C: com'era il sito prima, per chi ha preso una scheda (storico, Annulla e modifiche che aspettano Max).
        $sorvegliato = \App\Support\ModificheTitolare::sorvegliato($tenant);
        $primaDiSalvare = $sorvegliato ? \App\Support\ModificheTitolare::foto($tenant) : null;

        $answers = SiteContent::answers($validated);
        // La lingua del sito: si sceglie finché non è online (poi si aggiungono altre lingue); di base quella del titolare.
        if (! $tenant->generatedSite?->published_at) {
            $answers['lingua'] = SiteTranslations::forNewSite($request->input('lingua') ?: ($tenant->generatedSite?->answers['lingua'] ?? null));
        }
        if (($answers['cta_label'] ?? '') === 'Contattaci' && SiteTranslations::base($answers) !== 'it') {
            $answers['cta_label'] = SiteTranslations::ui(SiteTranslations::base($answers), 'Contatti');
        }
        $newFiles = [];
        $images = [];
        $oldMedia = $tenant->generatedSite?->answers['media'] ?? [];

        // Passi facoltativi (foto, dove e quando, altro): solo dalla creazione guidata.
        if (($validated['more'] ?? null) === '1') {
            // le sedi in più si scrivono in «Orari e indirizzo»: la creazione guidata non le cancella
            $answers['info'] = array_merge(array_intersect_key($tenant->generatedSite?->answers['info'] ?? [], array_flip(['sede_nome', 'sedi'])), SiteContent::info($validated));
            $stored = SiteContent::storeMedia($tenant, $request, $tenant->generatedSite?->answers['media'] ?? []);
            $answers['media'] = $stored['media'];
            $newFiles = $stored['new'];
            // Si controllano solo le foto nuove: quelle di prima sono già state approvate.
            $images = SiteContent::imagesForCheck($newFiles);
        }

        // Solo siti seri: niente spam né contenuti vietati. Se il controllo non risponde, non si pubblica.
        $check = $guard->check($tenant, $answers, $images);

        if (! $check['ok']) {
            \Illuminate\Support\Facades\Storage::disk('public')->delete($newFiles);
            if (! $check['unavailable']) {
                SiteGuard::refused($tenant, $check['reason']);
            }

            return back()->withInput()->withErrors(['tagline' => $check['unavailable']
                ? $check['reason']
                : 'Non posso pubblicare questo sito: '.$check['reason']]);
        }

        // Telefono e indirizzo servono ai pulsanti, ai contatti e alla mappa del sito.
        if (filled($validated['phone'] ?? null)) {
            $tenant->update(['phone' => trim($validated['phone'])]);
        }

        if (($validated['more'] ?? null) === '1') {
            $tenant->update(['address' => SiteCopyWriter::clean($validated['address'] ?? '', 200) ?: null]);
        }

        // Il disegno moderno in alto (a tema, coi colori del sito) si crea una volta sola, alla prima messa online:
        // le foto vere vanno in «Chi siamo» e nella galleria. Si può rifare gratis dal riepilogo.
        $hero = null;
        if (! $tenant->generatedSite?->hero_svg_path) {
            // Figura pronta per settore, già coi colori del sito: immediata, senza chiamare l'IA.
            $art = SiteArtLibrary::make($tenant, $answers, SiteContent::heroDir($tenant));
            $hero = $art ? ['svg_path' => $art, 'video_path' => null] : null;
        }
        // «Paghi quello che pubblichi»: il sito costa 1 € una volta sola, alla prima messa online (le modifiche no).
        if (isset($answers['extras']) && empty($answers['extras']['style'])) {
            $answers['extras']['style'] = $tenant->settings['brand']['font'] ?? SiteArtLibrary::style(SiteArtLibrary::sector($tenant, $answers));
        }
        $firstTime = ! $tenant->generatedSite?->published_at;
        // Prima volta: si salva l'anteprima. Online ci va il titolare, dopo averla guardata (SiteReviewController).
        // Finché Max sta facendo le modifiche chieste non si pubblica mai da qui.
        $draft = $firstTime && ($request->input('intent') === 'anteprima' || $tenant->generatedSite?->isWithMax());
        $site = SiteContent::save($tenant, $answers, $hero, $draft);

        $inAttesa = $primaDiSalvare && ! $firstTime && ! $draft
            && \App\Support\ModificheTitolare::dopo($tenant, $primaDiSalvare, $request->user());

        // Foto e logo sostituiti o tolti: via dal disco (non per chi ha preso una scheda: servono per annullare).
        if (isset($answers['media']) && ! $sorvegliato) {
            $kept = array_filter([$answers['media']['logo'] ?? null, ...($answers['media']['photos'] ?? [])]);
            $gone = array_diff(array_filter([$oldMedia['logo'] ?? null, ...($oldMedia['photos'] ?? [])]), $kept);
            \Illuminate\Support\Facades\Storage::disk('public')->delete(array_values($gone));
        }

        if ($draft) {
            return redirect()->route('admin.sitebuilder.show', $tenant);
        }
        if ($inAttesa) {
            return redirect()->route('admin.sitebuilder.show', $tenant)->with('success', __('Modifica inviata a Max: va online appena la controlla. Ti scriviamo per email.'));
        }

        // Manca la carta: il sito resta salvato ma non online; dopo aver salvato la carta va online da solo.
        if ($firstTime && ! PayPerUse::charge($tenant, PayPerUse::SITE, $site->id, 'Sito web di '.$tenant->name)) {
            $site->update(['status' => 'awaiting_card', 'published_at' => null]);

            return PendingPublication::redirect($tenant, PayPerUse::SITE, $site->id);
        }

        // Lingue già pagate: si ritraducono da sole (gratis) se i testi sono cambiati.
        $translations->refresh($site->fresh());
        app(SiteAddons::class)->refresh($tenant, $site->fresh());

        // Il link segreto per modificare il sito parte alla prima pubblicazione, solo se c'è una email vera.
        $linkSent = false;

        if (! $site->edit_link_sent_at) {
            $linkSent = $this->sendEditLink($tenant, $site);
        }

        $message = 'Sito creato! Eccolo qui: '.route('site.public.show', $tenant);

        if ($tenant->isGuestPending()) {
            $message .= ' — sarà visibile al pubblico appena confermi la tua email.';
        } elseif ($linkSent) {
            $message .= ' — ti abbiamo scritto un link segreto per modificarlo quando vuoi.';
        }

        return redirect()->route('admin.sitebuilder.show', $tenant)->with('success', $message);
    }

    /** L'IA scrive frase, servizi, «chi siamo» e pulsante da poche parole (solo proposte: l'utente le rivede). */
    public function suggest(Request $request, Tenant $tenant, SiteCopyWriter $writer): JsonResponse
    {
        if ($this->premiumOnly($tenant)) {
            return response()->json(['ok' => false, 'message' => __('Il sito web è incluso nel livello Premium.')], 403);
        }

        // Risposta JSON anche in errore (l'app rende JSON solo per /api/*).
        $validator = Validator::make($request->all(), [
            'description' => ['required', 'string', 'min:10', 'max:600'],
            'city' => ['nullable', 'string', 'max:80'],
        ], [
            'description.required' => 'Scrivi qualche parola sulla tua attività.',
            'description.min' => 'Scrivi qualche parola in più (almeno 10 lettere).',
        ]);

        if ($validator->fails()) {
            return response()->json(['ok' => false, 'message' => $validator->errors()->first()], 422);
        }

        // Fino a 3 modelli di Gemini, uno dopo l'altro se il primo è lento: servono più dei 30 secondi predefiniti.
        if (function_exists('set_time_limit')) {
            set_time_limit(120);
        }

        $data = $validator->validated();
        $lang = $tenant->generatedSite?->published_at ? SiteTranslations::base($tenant->generatedSite) : SiteTranslations::forNewSite($request->input('lingua'));
        $copy = $writer->write($tenant, strip_tags($data['description']), isset($data['city']) ? strip_tags($data['city']) : null, $lang);

        if (! $copy) {
            return response()->json(['ok' => false, 'message' => __('L\'IA non risponde in questo momento: scrivi tu i testi, oppure riprova tra un minuto.')]);
        }

        return response()->json(['ok' => true, ...$copy]);
    }

    /** «Il tuo sito in altre lingue»: 1 € per lingua, una volta sola. Senza carta si chiede la carta e poi si traduce da solo. */
    public function languages(Request $request, Tenant $tenant, SiteTranslations $translations): RedirectResponse
    {
        $site = $tenant->generatedSite;

        abort_unless($site && $site->isPublished(), 404);

        $validated = $request->validate([
            'langs' => ['required', 'array', 'min:1'],
            'langs.*' => ['string', 'in:'.implode(',', SiteTranslations::others($site))],
        ], ['langs.required' => 'Scegli almeno una lingua.']);

        $new = array_values(array_diff(array_unique($validated['langs']), SiteTranslations::active($site)));

        if (! $new) {
            return back()->with('success', __('Queste lingue sono già online.'));
        }

        if (function_exists('set_time_limit')) {
            set_time_limit(180);
        }

        // Non basta il credito (né c'è la carta): si ricordano le lingue scelte e si va a «Pagamenti».
        if (! PayPerUse::canPay($tenant, count($new) * PayPerUse::priceCents($tenant, 'lang_x'))) {
            $answers = $site->answers;
            $answers['i18n']['wanted'] = $new;
            $site->forceFill(['answers' => $answers])->save();

            return PendingPublication::redirect($tenant, 'site_langs', $site->id);
        }

        $r = $translations->activate($tenant, $site, $new);

        if (! $r['done']) {
            return back()->withErrors(['tagline' => __('L\'IA non è riuscita a tradurre adesso: riprova tra un minuto. Non ti abbiamo addebitato niente.')]);
        }

        $msg = 'Fatto! Il tuo sito ora è anche in '.SiteTranslations::names($r['done']).'.';
        if ($r['failed']) {
            $msg .= ' Non è riuscita la traduzione in '.SiteTranslations::names($r['failed']).': riprova tra un minuto (non è addebitata).';
        }

        return back()->with('success', $msg);
    }

    /** Sito online / offline con un tasto: offline resta salvato e lo vede solo il titolare. */
    public function visibility(Tenant $tenant): RedirectResponse
    {
        $site = $tenant->generatedSite;
        abort_unless($site && $site->isPublished(), 404);

        $answers = $site->answers ?? [];
        $max = (bool) auth()->user()?->isSuperAdmin();
        if ($tenant->isClosing()) {
            return back()->withErrors(['tagline' => __('Hai chiesto di eliminare l\'account: prima annulla l\'eliminazione.')]);
        }
        if ($site->isBlocked() && ! $max) {
            return back()->withErrors(['tagline' => __('Abbiamo messo offline questo sito: scrivi a Max per sapere perché e rimetterlo online.')]);
        }
        if ($site->isOffline()) {
            unset($answers['offline_at'], $answers['blocked_at']);
            $msg = 'Il tuo sito è di nuovo online.';
        } else {
            $answers[$max ? 'blocked_at' : 'offline_at'] = now()->toIso8601String();
            $msg = 'Il tuo sito è offline: lo vedi solo tu. Lo rimetti online quando vuoi.';
        }
        $site->forceFill(['answers' => $answers])->save();

        return back()->with('success', $msg);
    }

    /** Cambia la figura in alto (gratis, senza IA): quella scelta nella galleria o quella adatta al settore. */
    public function art(Request $request, Tenant $tenant): RedirectResponse
    {
        $site = $tenant->generatedSite;
        abort_unless($site && ($site->isPublished() || $site->isPreview()), 404);

        $request->validate(['figura' => ['nullable', 'string', 'in:'.implode(',', array_keys(SiteArtLibrary::all()))]]);
        $path = SiteArtLibrary::make($tenant, $site->answers ?? [], SiteContent::heroDir($tenant), $request->input('figura'));
        if (! $path) {
            return back()->withErrors(['tagline' => __('Non trovo una figura adatta: scegline una dalla galleria.')]);
        }

        SiteContent::replaceArt($site, $path);

        return back()->with('success', __('Fatto! Nuova figura in alto sul tuo sito.'));
    }

    /** Miniatura di una figura della galleria, coi colori del sito. */
    public function figure(Tenant $tenant, string $sector, string $file): \Illuminate\Http\Response
    {
        $key = $sector.'/'.$file;
        abort_unless(isset(SiteArtLibrary::all()[$key]), 404);

        $types = ['svg' => 'image/svg+xml', 'webp' => 'image/webp', 'png' => 'image/png', 'jpg' => 'image/jpeg'];

        return response(SiteArtLibrary::content($key, $tenant->primary_color), 200, ['Content-Type' => $types[pathinfo($file, PATHINFO_EXTENSION)], 'Cache-Control' => 'private, max-age=3600']);
    }

    /** Opzioni del sito a 1 € l'una (SEO, IA, indicizza): automatiche. Senza carta si chiede la carta e poi si attiva da sola. */
    public function addon(Tenant $tenant, string $name, SiteAddons $addons): RedirectResponse
    {
        $site = $tenant->generatedSite;

        abort_unless($site && $site->isPublished() && isset(SiteAddons::ADDONS[$name]), 404);

        if (SiteAddons::active($site, $name)) {
            return back()->with('success', __('Questa opzione è già attiva.'));
        }

        if (! PayPerUse::canPay($tenant, PayPerUse::priceCents($tenant, 'addon_'.$name))) {
            return PendingPublication::redirect($tenant, 'addon_'.$name, $site->id);
        }

        if (function_exists('set_time_limit')) {
            set_time_limit(120);
        }

        return $addons->activate($tenant, $site, $name)
            ? back()->with('success', __('Fatto! «:nome» è attiva sul tuo sito.', ['nome' => __(SiteAddons::ADDONS[$name][1])]))
            : back()->withErrors(['tagline' => __('L\'IA non è riuscita adesso: riprova tra un minuto. Non ti abbiamo addebitato niente.')]);
    }

    /** Nuovo link segreto per modificare il sito (il precedente smette di funzionare). */
    public function editLink(Tenant $tenant): RedirectResponse
    {
        $site = $tenant->generatedSite;

        abort_unless($site, 404);

        if (! $this->sendEditLink($tenant, $site)) {
            return back()->withErrors(['tagline' => __('Serve una email vera del titolare: aggiungila dal Profilo e riprova. Il link arriva solo a quella.')]);
        }

        return back()->with('success', __('Ti abbiamo scritto un nuovo link segreto per modificare il sito. Quello di prima non funziona più.'));
    }

    /** Il sito con Max è incluso nel livello Premium (e durante la prova). */
    private function premiumOnly(Tenant $tenant): ?RedirectResponse
    {
        if ($tenant->hasPremiumFeatures() || auth()->user()?->isSuperAdmin()) {
            return null;
        }

        return redirect()->route('admin.billing.show', $tenant)->withErrors(['billing' => __('Il sito web con Max è incluso nel livello Premium: passa a Premium per usarlo.')]);
    }

    private function sendEditLink(Tenant $tenant, $site): bool
    {
        $owners = SiteOwners::for($tenant);

        if ($owners->isEmpty()) {
            return false;
        }

        $token = $site->issueEditToken();
        Notification::send($owners, new SiteEditLinkNotification($tenant, $token));

        return true;
    }
}
