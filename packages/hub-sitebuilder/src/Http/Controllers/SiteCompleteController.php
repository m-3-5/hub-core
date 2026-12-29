<?php

namespace M35\HubSitebuilder\Http\Controllers;

use App\Models\Tenant;
use App\Support\ModificheTitolare;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\View;
use M35\HubSitebuilder\Http\Controllers\Admin\SiteReviewController;
use M35\HubSitebuilder\Models\GeneratedSite;
use M35\HubSitebuilder\Services\SiteArtLibrary;
use M35\HubSitebuilder\Services\SiteCompletion;
use M35\HubSitebuilder\Services\SiteContent;
use M35\HubSitebuilder\Services\SiteCopyWriter;
use M35\HubSitebuilder\Services\SiteGuard;
use M35\HubSitebuilder\Services\SiteOwners;
use M35\HubSitebuilder\Services\SiteTranslations;

/**
 * «Completa il tuo sito» dopo la pubblicazione: una cosa per schermata, dall'app o dal link segreto per email.
 * Foto, orari/indirizzo e marchi si salvano senza far riscrivere i testi all'IA e senza costi:
 * SiteGuard controlla solo le cose nuove (foto, loghi, nomi, indirizzo). Il resto dei dati del sito non si tocca.
 */
class SiteCompleteController extends Controller
{
    /** Strada C: chi ha preso una scheda e cambia dati da controllare. */
    private const ATTESA = 'Modifica inviata a Max: va online appena la controlla. Ti scriviamo per email.';

    // ── Dall'app (titolare registrato) ──────────────────────────────────────────

    public function index(Tenant $tenant): View
    {
        $site = $this->liveSite($tenant);

        return view('hub-sitebuilder::complete.index', [
            'tenant' => $tenant,
            'site' => $site,
            'items' => SiteCompletion::items($tenant, $site),
            'back' => route('admin.sitebuilder.show', $tenant),
        ]);
    }

    public function show(Tenant $tenant, string $part): View
    {
        abort_unless(in_array($part, SiteCompletion::PARTS, true), 404);

        return $this->page($tenant, $this->liveSite($tenant), $part, null);
    }

    public function save(Request $request, Tenant $tenant, string $part, SiteGuard $guard): RedirectResponse
    {
        abort_unless(in_array($part, SiteCompletion::PARTS, true) && $part !== 'vendi', 404);
        if ($bloccato = ModificheTitolare::bloccato($tenant, $request->user())) {
            return back()->withInput()->withErrors(['complete' => $bloccato]);
        }
        $prima = $part !== 'max' && ModificheTitolare::sorvegliato($tenant) ? ModificheTitolare::foto($tenant) : null;
        $errore = $this->store($request, $tenant, $this->liveSite($tenant), $part, $guard);
        if ($errore) {
            return $errore;
        }
        $attesa = $prima && ModificheTitolare::dopo($tenant, $prima, $request->user());

        return redirect()->route('admin.site-complete.index', $tenant)->with('success', $attesa ? __(self::ATTESA) : $this->okMessage($part));
    }

    // ── Dal link segreto per email (nessun account) ─────────────────────────────

    public function showByToken(string $token, string $part): View
    {
        abort_unless(in_array($part, SiteCompletion::TOKEN_PARTS, true), 404);
        $site = $this->tokenSite($token);

        return $this->page($site->tenant, $site, $part, $token);
    }

    public function saveByToken(Request $request, string $token, string $part, SiteGuard $guard): RedirectResponse
    {
        abort_unless(in_array($part, SiteCompletion::TOKEN_PARTS, true), 404);
        $site = $this->tokenSite($token);
        $prima = $part !== 'max' && ModificheTitolare::sorvegliato($site->tenant) ? ModificheTitolare::foto($site->tenant) : null;
        $errore = $this->store($request, $site->tenant, $site, $part, $guard);
        if ($errore) {
            return $errore;
        }
        $attesa = $prima && ModificheTitolare::dopo($site->tenant, $prima, null, 'link');

        return redirect()->route('site.edit.show', $token)->with('saved', $attesa ? __(self::ATTESA) : $this->okMessage($part));
    }

    // ── Comune ──────────────────────────────────────────────────────────────────

    private function page(Tenant $tenant, GeneratedSite $site, string $part, ?string $token): View
    {
        $answers = $site->answers ?? [];

        return view('hub-sitebuilder::complete.'.$part, [
            'tenant' => $tenant,
            'site' => $site,
            'token' => $token,
            'answers' => $answers,
            'media' => $answers['media'] ?? [],
            'info' => $answers['info'] ?? [],
            'action' => $token ? route('site.edit.complete.save', [$token, $part]) : route('admin.site-complete.save', [$tenant, $part]),
            'back' => $token ? route('site.edit.show', $token) : route('admin.site-complete.index', $tenant),
        ]);
    }

    /** Salva una parte: null se è andato bene, altrimenti la risposta con l'errore. */
    private function store(Request $request, Tenant $tenant, GeneratedSite $site, string $part, SiteGuard $guard): ?RedirectResponse
    {
        if ($part === 'max') {
            return $this->askMax($request, $site);
        }

        if (SiteGuard::locked($tenant) && ! auth()->user()?->isSuperAdmin()) {
            return back()->withInput()->withErrors(['complete' => __('Per oggi non posso controllare altre foto o testi: Max è stato avvisato e guarda il tuo sito di persona.')]);
        }

        if (function_exists('set_time_limit')) {
            set_time_limit(120);
        }

        return match ($part) {
            'foto' => $this->savePhotos($request, $tenant, $site, $guard),
            'orari' => $this->saveHours($request, $tenant, $site, $guard),
            'marchi' => $this->saveBrands($request, $tenant, $site, $guard),
        };
    }

    /** Foto e logo: si tengono quelle scelte, si aggiungono le nuove (max 6), il logo si cambia. I testi restano. */
    private function savePhotos(Request $request, Tenant $tenant, GeneratedSite $site, SiteGuard $guard): ?RedirectResponse
    {
        $old = $site->answers['media'] ?? [];
        $oldPhotos = $old['photos'] ?? [];

        $request->validate([
            'keep' => ['nullable', 'array'],
            'keep.*' => ['string', 'in:'.implode(',', $oldPhotos ?: ['-'])],
            'photos' => ['nullable', 'array', 'max:6'],
            'photos.*' => ['image', 'mimes:jpg,jpeg,png,webp', 'max:8192'],
            'logo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
        ], SiteContent::messages() + ['logo.image' => __('Il logo deve essere un\'immagine.')]);

        $keep = array_values(array_intersect($oldPhotos, (array) $request->input('keep', [])));
        $disk = Storage::disk('public');
        $dir = 'sites/'.$tenant->slug.'/media';
        $new = [];
        $photos = $keep;

        foreach (array_slice($request->file('photos', []), 0, max(0, 6 - count($keep))) as $file) {
            $photos[] = $new[] = $file->store($dir, 'public');
        }

        $logo = $old['logo'] ?? null;
        $newLogo = null;
        if ($request->hasFile('logo')) {
            $logo = $newLogo = $new[] = $request->file('logo')->store($dir, 'public');
        }

        if (! $new && $photos === $oldPhotos) {
            return back()->withErrors(['complete' => __('Scegli almeno una foto o un logo nuovo.')]);
        }

        // Solo le immagini nuove passano dal controllo (testi e foto di prima sono già stati approvati).
        if ($new && ($refused = $this->check($guard, $tenant, ['tagline' => $site->answers['tagline'] ?? ''], SiteContent::imagesForCheck($new)))) {
            $disk->delete($new);

            return $refused;
        }

        $answers = $site->answers;
        $answers['media'] = ['logo' => $logo, 'photos' => array_values($photos)];
        $this->persist($site, $answers);

        // Via dal disco le foto tolte e il logo sostituito.
        if (! ModificheTitolare::sorvegliato($tenant)) { // chi ha preso una scheda: le foto di prima servono per annullare
            $disk->delete(array_values(array_diff(array_filter([$old['logo'] ?? null, ...$oldPhotos]), array_filter([$logo, ...$photos]))));
        }

        // Logo nuovo: il sito prende i suoi colori, e la figura in alto si rifà con quei colori (gratis, senza IA).
        if ($newLogo && ($color = SiteContent::logoColor($disk->path($newLogo))) && $color !== $tenant->primary_color) {
            $tenant->update(['primary_color' => $color]);
            if ($art = SiteArtLibrary::make($tenant->fresh(), $answers, SiteContent::heroDir($tenant))) {
                SiteContent::replaceArt($site->fresh(), $art);
            }
        }

        return null;
    }

    /** Orari e indirizzo: solo questi. L'indirizzo (testo libero) passa dal controllo, gli orari no (sono solo ore). */
    private function saveHours(Request $request, Tenant $tenant, GeneratedSite $site, SiteGuard $guard): ?RedirectResponse
    {
        $rules = array_intersect_key(SiteContent::rules(), array_flip([
            'address', 'sede_nome', 'sedi', 'sedi.*.nome', 'sedi.*.indirizzo', 'hours', 'days', 'days.*', 'open1', 'close1', 'open2', 'close2',
            'same_hours', 'week', 'week.*.open', 'week.*.open1', 'week.*.close1', 'week.*.open2', 'week.*.close2',
        ]));
        $validated = $request->validate($rules);

        $address = SiteCopyWriter::clean($validated['address'] ?? '', 200) ?: null;
        $note = SiteCopyWriter::clean($validated['hours'] ?? '', 300) ?: null;
        $info = $site->answers['info'] ?? [];

        $sedi = SiteContent::sediDaForm($validated);
        $sediTesto = collect($sedi['sedi'])->map(fn ($r) => trim(($r['nome'] ?? '').' '.$r['indirizzo']))->implode("\n");
        $changedText = ($address !== null && $address !== $tenant->address) || ($note !== null && $note !== ($info['hours'] ?? null))
            || $sedi['sede_nome'] !== ($info['sede_nome'] ?? null) || $sedi['sedi'] !== ($info['sedi'] ?? []);
        if ($changedText && ($refused = $this->check($guard, $tenant, ['tagline' => $site->answers['tagline'] ?? '', 'extra' => trim('Indirizzo: '.$address.' '.$sedi['sede_nome']."\nAltre sedi: ".$sediTesto."\nNote sugli orari: ".$note)]))) {
            return $refused;
        }

        $answers = $site->answers;
        $answers['info'] = array_merge($info, ['schedule' => SiteContent::schedule($validated), 'hours' => $note], $sedi);
        $this->persist($site, $answers);
        $tenant->update(['address' => $address]);
        // Lingue già pagate: la nota sugli orari si ritraduce da sola (gratis; non fa niente se non è cambiata).
        if ($note !== ($info['hours'] ?? null)) {
            app(SiteTranslations::class)->refresh($site->fresh());
        }

        return null;
    }

    /** Marchi: nomi (come nella creazione guidata) e, se c'è, il logo di ognuno. */
    private function saveBrands(Request $request, Tenant $tenant, GeneratedSite $site, SiteGuard $guard): ?RedirectResponse
    {
        $oldLogos = (array) ($site->answers['brand_logos'] ?? []);

        $request->validate([
            'brand' => ['nullable', 'array', 'max:30'],
            'brand.*.name' => ['nullable', 'string', 'max:40'],
            'brand.*.keep' => ['nullable', 'string', 'in:'.implode(',', array_values($oldLogos) ?: ['-'])],
            'brand.*.logo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
        ], [
            'brand.*.logo.image' => __('Uno dei loghi non è un\'immagine.'),
            'brand.*.logo.max' => __('Uno dei loghi è troppo pesante (max 4 MB).'),
            'brand.*.name.max' => __('Il nome di un marchio è troppo lungo.'),
        ]);

        $disk = Storage::disk('public');
        $dir = 'sites/'.$tenant->slug.'/brands';
        $brands = [];
        $logos = [];
        $new = [];

        foreach ((array) $request->input('brand', []) as $i => $row) {
            $name = Str::limit(trim(strip_tags((string) ($row['name'] ?? ''))), 40, '');
            $key = Str::lower($name);
            if ($name === '' || isset($logos[$key]) || in_array($key, array_map([Str::class, 'lower'], $brands), true)) {
                continue;
            }
            $brands[] = $name;

            $file = $request->file("brand.$i.logo");
            if ($file && count($logos) < SiteCompletion::MAX_BRAND_LOGOS) {
                $logos[$key] = $new[] = $file->store($dir, 'public');
            } elseif (filled($row['keep'] ?? null) && in_array($row['keep'], $oldLogos, true) && count($logos) < SiteCompletion::MAX_BRAND_LOGOS) {
                $logos[$key] = $row['keep'];
            }
        }

        $brands = array_slice($brands, 0, 30);
        $oldNames = array_map([Str::class, 'lower'], $site->answers['brands'] ?? []);
        $newNames = array_values(array_diff(array_map([Str::class, 'lower'], $brands), $oldNames));

        // Controllo dei nomi nuovi e dei loghi nuovi: niente marchi inventati per fare spam, niente immagini non adatte.
        if (($newNames || $new) && ($refused = $this->check($guard, $tenant, ['tagline' => $site->answers['tagline'] ?? '', 'brands' => $brands],
            SiteContent::imagesForCheck($new)))) {
            $disk->delete($new);

            return $refused;
        }

        $answers = $site->answers;
        $answers['brands'] = $brands;
        $answers['brand_logos'] = $logos;
        $this->persist($site, $answers);
        if (! ModificheTitolare::sorvegliato($tenant)) {
            $disk->delete(array_values(array_diff(array_values($oldLogos), array_values($logos))));
        }

        return null;
    }

    private function askMax(Request $request, GeneratedSite $site): ?RedirectResponse
    {
        $validated = $request->validate([
            'change_message' => ['required', 'string', 'min:5', 'max:1500'],
            'topics' => ['nullable', 'array'],
            'topics.*' => ['string', 'in:'.implode(',', SiteReviewController::TOPICS)],
        ], [
            'change_message.required' => __('Scrivi a Max cosa vuoi cambiare.'),
            'change_message.min' => __('Scrivi a Max qualche parola in più.'),
        ]);

        // Senza un'email vera Max non saprebbe a chi rispondere.
        if (SiteOwners::for($site->tenant)->isEmpty()) {
            return back()->withInput()->withErrors(['change_message' => __('Prima conferma la tua email: così Max può avvisarti quando ha finito.')]);
        }

        SiteReviewController::sendToMax($site, $validated['change_message'], $validated['topics'] ?? []);

        return null;
    }

    /** Controllo di serietà: null se va bene, altrimenti si torna indietro con il motivo (e si conta il rifiuto). */
    private function check(SiteGuard $guard, Tenant $tenant, array $answers, array $images = []): ?RedirectResponse
    {
        $check = $guard->check($tenant, $answers, $images);
        if ($check['ok']) {
            return null;
        }
        if (! $check['unavailable']) {
            SiteGuard::refused($tenant, $check['reason']);
        }

        return back()->withInput()->withErrors(['complete' => $check['unavailable']
            ? $check['reason']
            : __('Non posso metterlo sul sito: :motivo', ['motivo' => $check['reason']])]);
    }

    /** Salva i dati cambiati e basta: stato, testi, lingue e opzioni restano come sono. */
    private function persist(GeneratedSite $site, array $answers): void
    {
        $site->forceFill(['answers' => $answers, 'last_edited_at' => now(), 'warned_at' => null, 'delete_after' => null])->save();
    }

    private function okMessage(string $part): string
    {
        return $part === 'max'
            ? __('Richiesta inviata a Max: ti scrive per email appena ha fatto.')
            : __('Fatto! Il sito è già aggiornato.');
    }

    /** Il sito deve esserci (online, offline o anteprima): prima della pubblicazione si completa dalla creazione guidata. */
    private function liveSite(Tenant $tenant): GeneratedSite
    {
        $site = $tenant->generatedSite;
        abort_unless($site && ($site->isPublished() || $site->isPreview()) && filled($site->answers['tagline'] ?? null), 404);

        return $site;
    }

    private function tokenSite(string $token): GeneratedSite
    {
        $site = GeneratedSite::findByEditToken($token);
        abort_unless($site && $site->tenant && filled($site->answers['tagline'] ?? null), 404);

        return $site;
    }
}
