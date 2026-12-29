<?php

namespace App\Http\Controllers;

use App\Models\Tenant;
use App\Models\User;
use App\Notifications\QuickSiteCodeNotification;
use App\Services\GuestAccount;
use App\Support\PayPerUse;
use App\Support\PendingPublication;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\View;
use M35\HubSitebuilder\Notifications\SiteEditLinkNotification;
use M35\HubSitebuilder\Services\SiteArtLibrary;
use M35\HubSitebuilder\Services\SiteCompletion;
use M35\HubSitebuilder\Services\SiteContent;
use M35\HubSitebuilder\Services\SiteCopyWriter;
use M35\HubSitebuilder\Services\SiteTranslations;
use M35\HubSitebuilder\Services\SiteGuard;
use App\Support\VerificaTitolare;
use M35\HubSitebuilder\Services\SiteOwners;

/**
 * Percorso veloce dal QR dei manifesti e dei volantini (/crea-sito?ref=locandina-… o volantino-…), 4 schermate:
 * 1. «Cosa fai?» → l'IA scrive il sito (da ospite, senza registrarsi);
 * 2. anteprima vera del sito + «Pubblicalo gratis: registrati»;
 * 3. Google, oppure email + codice di 6 cifre (niente password);
 * 4. il sito va online da solo (1 € dai 15 € in regalo) e si vede il link da condividere.
 * Il ref resta salvato nell'attività (settings.source) per contare chi arriva da ogni manifesto.
 */
class QuickSiteController extends Controller
{
    /** Assistenza WhatsApp scritta sul manifesto. */
    public const WHATSAPP = '393487564418';

    public const WHATSAPP_LABEL = '348 756 4418';

    private const CODE_MINUTES = 30;

    private const CODE_TRIES = 5;

    /**
     * Manifesti, volantini e campagne a pagamento: locandina-senise, volantino-rossano, facebook-gennaio,
     * google-siti, instagram-…, campagna-…. Il ref dice da dove arriva ognuno (settings.source).
     */
    public static function isPosterRef(?string $ref): bool
    {
        return $ref !== null && (bool) preg_match('/^(locandina|volantino|facebook|instagram|google|campagna)-[a-z0-9_-]+$/', $ref);
    }

    /** Schermata 1 (o 2 se l'ospite ha già un'anteprima). Chiamata da SiteStartController per i ref dei manifesti. */
    public function start(Request $request, string $ref): View|RedirectResponse
    {
        $tenant = $this->guestTenant($request);
        if ($tenant?->generatedSite && ! $request->boolean('riscrivi')) {
            return redirect()->route('quick-site.preview');
        }

        return view('quick-site.start', [
            'ref' => $ref,
            'tenant' => $tenant,
            'info' => $tenant?->settings['quick_site'] ?? [],
            // Riscrivendo restano orari, social, logo e foto già dati.
            'more' => $tenant?->generatedSite?->answers['info'] ?? [],
            'media' => $tenant?->generatedSite?->answers['media'] ?? [],
            // In che lingua l'IA scriverà il sito (si cambia con i tasti IT · EN · FR in alto)
            'linguaSito' => $tenant?->generatedSite?->published_at ? SiteTranslations::base($tenant->generatedSite) : SiteTranslations::forNewSite(),
        ]);
    }

    /** L'IA scrive il sito e lo salva come anteprima (la vede solo chi l'ha creato). */
    public function create(Request $request, SiteCopyWriter $writer, SiteGuard $guard): RedirectResponse
    {
        // Le stesse domande facoltative della creazione guidata: logo, foto, indirizzo, orari, social, partita IVA.
        $optional = array_intersect_key(SiteContent::rules(), array_flip([
            'address', 'hours', 'facebook', 'instagram', 'vat', 'logo', 'photos', 'photos.*', 'days', 'days.*', 'open1', 'close1', 'open2', 'close2',
        ]));
        $validated = $request->validate([
            'ref' => ['nullable', 'string', 'max:40'],
            'name' => ['required', 'string', 'max:120'],
            'description' => ['required', 'string', 'min:10', 'max:600'],
            'comune' => ['nullable', 'string', 'max:80'],
            'phone' => ['nullable', 'string', 'max:30', 'regex:/^[0-9+()\s.\-]{6,30}$/'],
            ...$optional,
            // Il logo è obbligatorio (Max): fa sembrare il sito davvero dell'attività. Riscrivendo resta quello già dato.
            'logo' => [empty($this->guestTenant($request)?->generatedSite?->answers['media']['logo']) ? 'required' : 'nullable', ...array_diff($optional['logo'], ['nullable'])],
        ], [
            'logo.required' => __('Scegli il logo: anche una foto dell\'insegna o del biglietto da visita va bene.'),
            'name.required' => __('Scrivi il nome della tua attività.'),
            'description.required' => __('Scrivi in due righe cosa fai.'),
            'description.min' => __('Scrivi qualche parola in più (almeno 10 lettere).'),
            'phone.regex' => __('Controlla il numero di telefono: usa solo cifre.'),
            'facebook.regex' => __('Scrivi l\'indirizzo della pagina Facebook (es. facebook.com/latuaattivita).'),
            'instagram.regex' => __('Scrivi il nome Instagram (es. @latuaattivita).'),
            'vat.regex' => __('Controlla la partita IVA: 11 cifre in Italia, oppure il numero IVA del tuo paese (es. FR12345678901).'),
            'photos.max' => __('Al massimo 6 foto.'),
            'photos.*.image' => __('Una delle foto non è un\'immagine.'),
            'photos.*.max' => __('Una delle foto è troppo pesante (max 8 MB).'),
            'logo.image' => __('Il logo deve essere un\'immagine.'),
            'logo.max' => __('Il logo è troppo pesante (max 4 MB).'),
        ]);

        if (function_exists('set_time_limit')) {
            set_time_limit(180);
        }

        $ref = RegistrationController::cleanSource($validated['ref'] ?? null);
        $ref = self::isPosterRef($ref) ? $ref : 'locandina';
        $name = trim(strip_tags($validated['name']));
        $description = trim(strip_tags($validated['description']));
        $comune = filled($validated['comune'] ?? null) ? trim(strip_tags($validated['comune'])) : null;
        $phone = filled($validated['phone'] ?? null) ? trim($validated['phone']) : null;

        $tenant = $this->guestTenant($request);
        if ($tenant && SiteGuard::locked($tenant)) {
            return back()->withInput()->withErrors(['description' => __('Per oggi non posso scrivere altri siti: scrivici su WhatsApp e ti aiutiamo noi.')]);
        }

        // La lingua del sito (Max 18/12/2026): quella scelta su inm35.it o del browser; un sito già online la tiene.
        $lingua = $tenant?->generatedSite?->published_at ? SiteTranslations::base($tenant->generatedSite) : SiteTranslations::forNewSite();

        // Prima i testi (con un'attività non ancora salvata): se l'IA non risponde non resta niente nel database.
        $copy = $writer->write($tenant ? $tenant->fill(['name' => $name]) : new Tenant(['name' => $name, 'type' => 'azienda']), $description, $comune, $lingua);
        if (! $copy) {
            return back()->withInput()->withErrors(['description' => __('L\'IA non risponde in questo momento: riprova tra un minuto.')]);
        }

        $tenant = $tenant
            ? tap($tenant)->update(['name' => $name, 'phone' => $phone, 'settings' => [...$tenant->settings, 'quick_site' => compact('description', 'comune')]])
            : $this->createGuest($name, $description, $comune, $phone, $ref);

        $answers = [
            'tagline' => $copy['tagline'],
            'services' => $copy['services'],
            'cta_label' => $copy['cta_label'],
            'extra' => $copy['about'] ?: null,
            'extras' => $copy['extras'],
            'lingua' => $lingua,
        ];

        // Logo e foto dal telefono (facoltativi): si controllano solo quelli nuovi, come nella creazione guidata.
        $disk = Storage::disk('public');
        $oldMedia = $tenant->generatedSite?->answers['media'] ?? [];
        $stored = SiteContent::storeMedia($tenant, $request, $oldMedia);
        $answers['info'] = SiteContent::info($validated);
        $answers['media'] = $stored['media'];

        // Solo siti seri: se il controllo non risponde non si va avanti (come nella creazione guidata).
        $check = $guard->check($tenant, $answers, SiteContent::imagesForCheck($stored['new']));
        if (! $check['ok']) {
            $disk->delete($stored['new']);
            if (! $check['unavailable']) {
                SiteGuard::refused($tenant, $check['reason']);
            }

            return back()->withInput()->withErrors(['description' => $check['unavailable'] ? $check['reason'] : __('Non posso creare questo sito: :motivo', ['motivo' => $check['reason']])]);
        }

        // Foto e logo sostituiti: via dal disco.
        $kept = array_filter([$answers['media']['logo'] ?? null, ...($answers['media']['photos'] ?? [])]);
        $disk->delete(array_values(array_diff(array_filter([$oldMedia['logo'] ?? null, ...($oldMedia['photos'] ?? [])]), $kept)));

        // Il sito prende i colori del logo; l'indirizzo serve alla mappa e ai contatti.
        $color = $request->hasFile('logo') && $answers['media']['logo'] ? SiteContent::logoColor($disk->path($answers['media']['logo'])) : null;
        $tenant->update(array_filter([
            'address' => SiteCopyWriter::clean($validated['address'] ?? '', 200) ?: null,
            'primary_color' => $color,
        ]));
        if (empty($answers['extras']['style'])) {
            $answers['extras']['style'] = SiteArtLibrary::style(SiteArtLibrary::sector($tenant, $answers));
        }

        // La figura in alto, a tema e coi colori del sito (si rifà se il logo ha cambiato i colori).
        $hero = null;
        $oldArt = $tenant->generatedSite?->hero_svg_path;
        if (! $oldArt || $color) {
            $art = SiteArtLibrary::make($tenant, $answers, SiteContent::heroDir($tenant));
            $hero = $art ? ['svg_path' => $art, 'video_path' => null] : null;
        }

        SiteContent::save($tenant, $answers, $hero, draft: true);
        if ($hero && $oldArt && $oldArt !== $hero['svg_path']) {
            $disk->delete($oldArt);
        }

        return redirect()->route('quick-site.preview');
    }

    /** Schermata 2 e 3: il sito vero in anteprima, con il tasto per registrarsi e pubblicarlo. */
    public function preview(Request $request): View|RedirectResponse
    {
        $tenant = $this->guestTenant($request);
        if (! $tenant?->generatedSite) {
            return $this->doneOrStart($request);
        }

        // Da Google si torna qui sotto: GoogleLoginController::claimGuest → GuestClaimController::afterClaim.
        $request->session()->put('guest_claim', ['user' => $request->user()->id, 'site' => true]);
        $pending = Cache::get($this->codeKey($request->user()));

        return view('quick-site.preview', [
            'tenant' => $tenant,
            'ref' => $tenant->settings['source'] ?? 'locandina',
            'codeEmail' => $pending['email'] ?? null,
            'googleEnabled' => GoogleLoginController::configured(),
        ]);
    }

    /** Manda il codice di 6 cifre all'email scritta. */
    public function sendCode(Request $request): RedirectResponse
    {
        $tenant = $this->guestTenant($request);
        abort_unless($tenant?->generatedSite, 404);

        $request->validate(['email' => ['required', 'email', 'max:190']], [
            'email.required' => __('Scrivi la tua email.'),
            'email.email' => __('Controlla l\'email: sembra scritta male.'),
        ]);
        $contact = GuestAccount::parseContact((string) $request->input('email'));
        if (! $contact || $contact[0] !== 'email') {
            return back()->withInput()->withErrors(['email' => __('Controlla l\'email: sembra scritta male.')]);
        }

        $code = (string) random_int(100000, 999999);

        try {
            Notification::route('mail', $contact[1])->notify(new QuickSiteCodeNotification($code, $tenant->name));
        } catch (\Throwable $e) {
            report($e);

            return back()->withInput()->withErrors(['email' => __('Non riesco a mandare l\'email a questo indirizzo: controlla che sia scritto bene.')]);
        }

        Cache::put($this->codeKey($request->user()), ['email' => $contact[1], 'hash' => Hash::make($code), 'tries' => 0], now()->addMinutes(self::CODE_MINUTES));

        return redirect()->route('quick-site.preview', ['passo' => 'codice'])->with('success', __('Ti abbiamo scritto il codice: guarda nella posta.'));
    }

    /** Codice giusto: l'email è sua. Diventa titolare e il sito va online da solo. */
    public function confirm(Request $request, GuestAccount $accounts): RedirectResponse
    {
        $tenant = $this->guestTenant($request);
        abort_unless($tenant?->generatedSite, 404);

        $guest = $request->user();
        $key = $this->codeKey($guest);
        $pending = Cache::get($key);
        $back = redirect()->route('quick-site.preview', ['passo' => 'codice']);

        if (! $pending) {
            return redirect()->route('quick-site.preview')->withErrors(['email' => __('Il codice è scaduto: scrivi di nuovo la tua email.')]);
        }

        $code = preg_replace('/\D/', '', (string) $request->input('code'));
        if ($code === '' || ! Hash::check($code, $pending['hash'])) {
            $pending['tries']++;
            if ($pending['tries'] >= self::CODE_TRIES) {
                Cache::forget($key);

                return redirect()->route('quick-site.preview')->withErrors(['email' => __('Troppi codici sbagliati: scrivi di nuovo la tua email e ne mandiamo uno nuovo.')]);
            }
            Cache::put($key, $pending, now()->addMinutes(self::CODE_MINUTES));

            return $back->withErrors(['code' => __('Codice sbagliato: controlla le 6 cifre nella email.')]);
        }

        Cache::forget($key);
        $email = $pending['email'];
        $existing = User::whereRaw('LOWER(email) = ?', [$email])->first();

        if (! $existing || $existing->is($guest)) {
            $accounts->claim($tenant, $guest, ['email', $email], null);
        } else {
            // Ha già un account con questa email: l'attività creata adesso passa a quell'account (come con Google).
            $existing->tenants()->syncWithoutDetaching([$tenant->id => ['role' => 'admin']]);
            $tenant->update(['guest_verified_at' => now(), 'guest_email_token' => null, 'guest_email_token_expires_at' => null]);
            Auth::login($existing, remember: true);
            $request->session()->regenerate();
        }

        $request->session()->forget('guest_claim');
        \App\Support\Misure::segna('iscrizione');

        return self::publish($request, $tenant->fresh());
    }

    /** Schermata 4: il sito è online. */
    public function done(Request $request): View|RedirectResponse
    {
        $id = $request->session()->get('quick_site_tenant');
        $tenant = $id ? $request->user()->tenants()->whereKey($id)->first() : null;
        // In attesa della verifica del titolare il sito è pronto ma non si vede: la pagina lo dice.
        $attesa = $tenant && $tenant->generatedSite?->isPublished() && $tenant->isWaitingOwnerCheck();
        if (! $attesa && ! $tenant?->generatedSite?->isLive()) {
            return redirect()->route('site.start');
        }

        return view('quick-site.done', [
            'tenant' => $tenant,
            'url' => route('site.public.show', $tenant),
            'credit' => PayPerUse::enabled() ? PayPerUse::spendableCents($tenant) : null,
            // «Completa il tuo sito»: foto, orari, marchi, vendite, promo e «Chiedi a Max», con ✓ quando fatti.
            'items' => SiteCompletion::items($tenant, $tenant->generatedSite),
            // «Sei il titolare?»: il riquadro del codice WhatsApp (o «lo controlliamo noi»)
            'attesa' => $attesa,
            'titolare' => \App\Models\RichiestaTitolare::with('scheda')->where('user_id', $request->user()->id)->find($request->session()->get('richiesta_titolare')),
        ]);
    }

    /** Pubblica l'anteprima appena registrato (anche da Google): 1 € dal credito, poi la pagina «È online!». */
    public static function publish(Request $request, Tenant $tenant): RedirectResponse
    {
        $site = $tenant->generatedSite;
        $request->session()->put('quick_site_tenant', $tenant->id);
        // «Sei il titolare?»: se è partito da una scheda, apre la richiesta (codice WhatsApp o «Approva» di Max)
        VerificaTitolare::daSessione($request, $tenant);

        if (! $site) {
            return redirect()->route('app.home', $tenant);
        }

        if (! $site->isPublished()) {
            if (! PayPerUse::charge($tenant, PayPerUse::SITE, $site->id, 'Sito web di '.$tenant->name)) {
                // Regalo già avuto con un'altra attività: si ricarica e il sito va online da solo.
                $site->update(['status' => 'awaiting_card', 'published_at' => null]);

                return PendingPublication::redirect($tenant, PayPerUse::SITE, $site->id)
                    ->with('success', __('Fatto, sei registrato! Il regalo di benvenuto l\'hai già avuto: ricarica il credito e il sito va online da solo.'));
            }

            $site->update(['status' => 'published', 'published_at' => now()]);
            $info = $tenant->settings['quick_site'] ?? [];
            $tenant->update(array_filter([
                'comune' => $tenant->comune ?: ($info['comune'] ?? null),
                'cosa_facciamo' => $tenant->cosa_facciamo ?: ($info['description'] ?? null),
            ]));
        }

        // Il link segreto per modificarlo quando vuoi (solo a email vere).
        $owners = SiteOwners::for($tenant->fresh());
        if (! $site->edit_link_sent_at && $owners->isNotEmpty()) {
            try {
                Notification::send($owners, new SiteEditLinkNotification($tenant, $site->issueEditToken()));
            } catch (\Throwable $e) {
                report($e);
            }
        }

        return redirect()->route('quick-site.done');
    }

    private function createGuest(string $name, string $description, ?string $comune, ?string $phone, string $ref): Tenant
    {
        $tenant = Tenant::create([
            'name' => $name,
            'type' => 'azienda',
            'slug' => $this->uniqueSlug($name),
            'phone' => $phone,
            'plan' => 'demo',
            'subscription_status' => 'trialing',
            'trial_ends_at' => now()->addDays((int) config('services.hub_billing.free_days', 30)),
            'guest_verified_at' => null,
            'settings' => ['free_week' => true, 'first_module' => 'website', 'source' => $ref,
                // Comune e descrizione vanno nella scheda (e nella ricerca del comune) solo dopo la registrazione.
                'quick_site' => compact('description', 'comune')],
        ]);

        $user = User::create([
            'name' => $name,
            'email' => 'guest-'.Str::uuid().GuestAccount::GUEST_EMAIL_DOMAIN,
            'password' => Str::random(40),
        ]);
        $tenant->users()->attach($user->id, ['role' => 'admin']);

        Auth::login($user, remember: true);
        request()->session()->regenerate();

        return $tenant;
    }

    /** L'attività creata da ospite in questo percorso (solo finché non si è registrato). */
    private function guestTenant(Request $request): ?Tenant
    {
        $user = $request->user();
        if (! $user || ! GuestAccount::isGuestUser($user)) {
            return null;
        }

        return $user->tenants()->get()->first(fn (Tenant $t) => $t->isGuestPending() && ! empty($t->settings['quick_site']));
    }

    private function doneOrStart(Request $request): RedirectResponse
    {
        return $request->session()->has('quick_site_tenant')
            ? redirect()->route('quick-site.done')
            : redirect()->route('site.start', ['ref' => 'locandina']);
    }

    private function codeKey(User $user): string
    {
        return 'quick-site-code:'.$user->id;
    }

    private function uniqueSlug(string $name): string
    {
        $base = Str::slug($name) ?: 'attivita';
        $slug = $base;
        $i = 2;

        while (Tenant::where('slug', $slug)->exists()) {
            $slug = $base.'-'.$i++;
        }

        return $slug;
    }
}
