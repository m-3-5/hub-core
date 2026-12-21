<?php

namespace Tests\Feature;

use App\Models\Tenant;
use App\Models\User;
use App\Support\Lingua;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Symfony\Component\Finder\Finder;
use Tests\TestCase;

/**
 * Sito e app in più lingue (config/lingue.php): ogni frase scritta con __('...') deve avere la traduzione
 * in ogni lingua diversa dall'italiano. Per aggiungere lo spagnolo basta lang/es.json: questo test dice cosa manca.
 */
class LingueTest extends TestCase
{
    use RefreshDatabase;

    /** Frasi italiane usate nel codice con __('...') o @lang('...'). */
    private function frasiNelCodice(): array
    {
        $frasi = [];
        $finder = (new Finder)->files()->in([base_path('resources/views'), base_path('app'), base_path('config'), base_path('packages')])->name(['*.php']);
        foreach ($finder as $file) {
            $testo = $file->getContents();
            preg_match_all("/(?:__|@lang|trans)\\(\\s*'((?:[^'\\\\]|\\\\.)*)'/u", $testo, $m);
            foreach ($m[1] as $frase) {
                $frase = str_replace(["\\'", '\\\\'], ["'", '\\'], $frase);
                // chiavi dei file PHP di Laravel (validation.required, auth.failed...): hanno già le loro traduzioni
                if (preg_match('/^[a-z_]+\.[a-z_.]+$/', $frase)) {
                    continue;
                }
                $frasi[$frase][] = $file->getRelativePathname();
            }
        }
        // nomi e descrizioni dei moduli (config/hub.php), tradotti in HubModules::tutti()
        foreach (config('hub.modules') as $modulo) {
            $frasi[$modulo['label']][] = 'config/hub.php';
            if (! empty($modulo['description'])) {
                $frasi[$modulo['description']][] = 'config/hub.php';
            }
        }
        // etichette fisse degli annunci (categorie, stati, campi), tradotte dove si mostrano
        $annunci = \App\Models\ClassifiedAd::class;
        $etichette = array_merge(
            array_values($annunci::CATEGORIES),
            array_column($annunci::PRIVATE_TYPES, 'label'),
            array_values($annunci::STATUS_LABELS),
            array_column($annunci::CATEGORY_META, 'hint'),
            array_column($annunci::INPUT_FEATURES, 'label'),
            array_column($annunci::INPUT_FEATURES, 'placeholder'),
            array_column($annunci::TEXT_FEATURES, 'label'),
            ...array_map('array_values', array_column($annunci::TEXT_FEATURES, 'options')),
            ...[array_values($annunci::PRICE_UNITS)],
            ...[array_values($annunci::FEATURE_LABELS)],
        );
        foreach ($etichette as $frase) {
            if (! str_starts_with($frase, 'https://')) {
                $frasi[$frase][] = 'app/Models/ClassifiedAd.php';
            }
        }
        // stili dei caratteri del profilo (App\Support\BrandFonts), tradotti dove si mostrano
        foreach (\App\Support\BrandFonts::PRESETS as $preset) {
            $frasi[$preset['label']][] = 'app/Support/BrandFonts.php';
            $frasi[$preset['description']][] = 'app/Support/BrandFonts.php';
        }
        // opzioni del costruttore del sito (SiteAddons::ADDONS), tradotte dove si mostrano
        foreach (\M35\HubSitebuilder\Services\SiteAddons::ADDONS as [, $titolo, $testo]) {
            $frasi[$titolo][] = 'packages/hub-sitebuilder/src/Services/SiteAddons.php';
            $frasi[$testo][] = 'packages/hub-sitebuilder/src/Services/SiteAddons.php';
        }
        // pacchetti della pagina «siti web» (config/landing.php), tradotti nel LandingController
        foreach (config('landing.plans') as $piano) {
            foreach (array_merge([$piano['name'], $piano['tagline'], $piano['prefix']], $piano['features']) as $frase) {
                if (trim($frase) !== '') {
                    $frasi[$frase][] = 'config/landing.php';
                }
            }
        }
        $frasi[config('landing.start.terms')][] = 'config/landing.php';
        // testi delle schede della home (config/welcome.php), tradotti nel WelcomeController
        foreach (config('welcome.slides') as $slide) {
            foreach (['title', 'text', 'cta'] as $campo) {
                $frasi[$slide[$campo]][] = 'config/welcome.php';
            }
        }

        return $frasi;
    }

    public function test_ogni_frase_ha_la_traduzione_in_ogni_lingua(): void
    {
        $frasi = $this->frasiNelCodice();
        $this->assertNotEmpty($frasi);

        foreach (Lingua::codici() as $codice) {
            if ($codice === Lingua::predefinita()) {
                continue;
            }
            $file = lang_path($codice.'.json');
            $this->assertFileExists($file, "Manca lang/{$codice}.json");
            $traduzioni = json_decode(file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);

            $mancano = array_diff_key($frasi, $traduzioni);
            $this->assertSame([], array_map(fn ($dove) => array_values(array_unique($dove)), $mancano), "Frasi senza traduzione in lang/{$codice}.json");

            foreach ($traduzioni as $it => $tradotta) {
                $this->assertNotSame('', trim((string) $tradotta), "Traduzione vuota in {$codice}: {$it}");
                // i segnaposto (:nome) devono restare uguali, se no la frase perde il dato
                preg_match_all('/:[a-z_]+/', $it, $a);
                preg_match_all('/:[a-z_]+/', $tradotta, $b);
                $this->assertEqualsCanonicalizing(array_unique($a[0]), array_unique($b[0]), "Segnaposto diversi in {$codice}: {$it}");
            }
        }
    }

    public function test_le_lingue_hanno_le_stesse_frasi(): void
    {
        $chiavi = null;
        foreach (Lingua::codici() as $codice) {
            if ($codice === Lingua::predefinita()) {
                continue;
            }
            $ora = array_keys(json_decode(file_get_contents(lang_path($codice.'.json')), true));
            sort($ora);
            if ($chiavi !== null) {
                $this->assertSame($chiavi, $ora, "lang/{$codice}.json non ha le stesse frasi delle altre lingue");
            }
            $chiavi = $ora;
        }
    }

    public function test_la_home_parla_cinque_lingue_con_il_selettore(): void
    {
        $attese = [
            'it' => ['Tutto sotto mano', 'Accedi'],
            'en' => ['Everything at hand', 'Log in'],
            'fr' => ['Tout sous la main', 'Se connecter'],
            'es' => ['Todo a mano', 'Entrar'],
            'de' => ['Alles griffbereit', 'Anmelden'],
        ];
        foreach ($attese as $codice => $testi) {
            $r = $this->get('/?lingua='.$codice);
            $r->assertOk()
                ->assertSee('<html lang="'.$codice.'">', false)
                ->assertSee('hreflang="en"', false)
                ->assertSee('hreflang="fr"', false)
                ->assertSee('class="ui-lang"', false)
                ->assertCookie(config('lingue.cookie'), $codice);
            foreach ($testi as $t) {
                $r->assertSee($t);
            }
        }
    }

    public function test_senza_scelta_vale_la_lingua_del_browser_poi_italiano(): void
    {
        $this->get('/', ['Accept-Language' => 'fr-FR,fr;q=0.9'])->assertSee('<html lang="fr">', false)->assertSee('Tout sous la main');
        $this->get('/', ['Accept-Language' => 'de-DE'])->assertSee('<html lang="de">', false)->assertSee('Alles griffbereit');
        $this->get('/', ['Accept-Language' => 'ja-JP'])->assertSee('<html lang="it">', false);
        $this->get('/')->assertSee('<html lang="it">', false)->assertSee('Tutto sotto mano');
    }

    public function test_la_scelta_resta_nel_cookie(): void
    {
        $this->withCookie(config('lingue.cookie'), 'en')
            ->get('/', ['Accept-Language' => 'fr'])
            ->assertSee('<html lang="en">', false);
    }

    public function test_chi_e_entrato_ritrova_la_sua_lingua_anche_nelle_email(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->get('/?lingua=fr')->assertOk();
        $this->assertSame('fr', $user->fresh()->lingua);
        $this->assertSame('fr', $user->fresh()->preferredLocale());

        // da un altro telefono, senza cookie: vale la lingua salvata sull'account
        $this->actingAs($user->fresh())->get('/', ['Accept-Language' => 'it'])->assertSee('<html lang="fr">', false);
    }

    public function test_una_lingua_che_non_esiste_non_cambia_niente(): void
    {
        $this->get('/?lingua=xx')->assertOk()->assertSee('<html lang="it">', false);
    }

    public function test_canonico_e_alternativi_per_google(): void
    {
        $this->get('/?lingua=en')
            ->assertSee('<link rel="canonical" href="'.url('/').'?lingua=en">', false)
            ->assertSee('hreflang="x-default" href="'.url('/').'"', false);
        $this->get('/')->assertSee('<link rel="canonical" href="'.url('/').'">', false);
    }
    public function test_la_home_dell_app_e_la_griglia_dei_servizi_in_tre_lingue(): void
    {
        $tenant = Tenant::create(['name' => 'Ferramenta Rossi', 'slug' => 'ferramenta-rossi', 'type' => 'azienda', 'plan' => 'demo', 'guest_verified_at' => now(), 'subscription_status' => 'trialing', 'trial_ends_at' => now()->addDays(20)]);
        $user = User::factory()->create();
        $user->tenants()->attach($tenant, ['role' => 'admin']);

        $attese = [
            'it' => ['Cosa vuoi fare?', 'Preventivi', 'Il tuo lavoro in breve', 'Esci'],
            'en' => ['What would you like to do?', 'Quotes', 'Your work at a glance', 'Log out'],
            'fr' => ['Que voulez-vous faire ?', 'Devis', 'Votre travail en un coup', 'Se déconnecter'],
        ];
        foreach ($attese as $codice => $testi) {
            $r = $this->actingAs($user)->get(route('app.home', $tenant).'?lingua='.$codice)->assertOk()->assertSee('<html lang="'.$codice.'">', false)->assertSee('ui-lang', false);
            foreach ($testi as $t) {
                $r->assertSee($t);
            }
        }

        // senza account: la griglia per provare l'app
        $this->app['auth']->guard()->logout();
        $this->get(route('app.index').'?lingua=en')->assertOk()->assertSee('All services')->assertSee('Start now');
    }

    public function test_le_guide_si_aprono_in_tre_lingue(): void
    {
        $pagine = [
            '/guida/app' => ['Crea una promo', 'Create a promo', 'Créer une promo'],
            '/cosa-puoi-fare' => ['Hai bisogno di aiuto?', 'Need help?', "Besoin d'aide ?"],
            '/guida/facebook' => ['Dove va il post', 'Where the post goes', 'Où va le post'],
            '/privacy' => ['I tuoi diritti', 'Your rights', 'Vos droits'],
            '/condizioni-economiche' => ['Quanto costa Hub Core', 'What Hub Core costs', 'Combien coûte Hub Core'],
            '/condizioni-acquisto' => ['Chi è chi', 'Who is who', 'Qui est qui'],
            '/guide/pagamenti' => ['Utile a tutti', 'Useful for everyone', 'Utile à tous'],
        ];
        foreach (['stripe', 'paypal', 'bonifico', 'carte-e-conti-online', 'pagamenti-protetti'] as $slug) {
            $pagine['/guide/pagamenti/'.$slug] = ['Altre guide', 'Other guides', 'Autres guides'];
        }
        foreach ($pagine as $url => [$it, $en, $fr]) {
            foreach (['it' => $it, 'en' => $en, 'fr' => $fr] as $lingua => $frase) {
                $this->get($url.'?lingua='.$lingua)->assertOk()->assertSee($frase);
            }
        }
    }

    public function test_accesso_registrazione_e_buono_in_tre_lingue(): void
    {
        $pagine = [
            '/admin/login' => ['Accedi alla tua attività', 'Log in to your business', 'Accédez à votre activité'],
            '/admin/password/dimenticata' => ['Recupera accesso', 'Recover access', 'Récupérer'],
            '/entra' => ['Mandami il link', 'Send me the link', 'Envoyez-moi le lien'],
            '/registrati' => ['Come vuoi usare inm35.it?', 'How do you want to use inm35.it?', 'Comment voulez-vous utiliser inm35.it ?'],
            '/buono' => ['Hai un codice buono?', 'Have a voucher code?', 'Vous avez un code bon ?'],
        ];
        foreach ($pagine as $url => [$it, $en, $fr]) {
            foreach (['it' => $it, 'en' => $en, 'fr' => $fr] as $lingua => $frase) {
                $this->get($url.'?lingua='.$lingua)->assertOk()->assertSee($frase);
            }
        }
        // la chat pubblica di Max saluta nella lingua della pagina
        $this->get('/guida/app?lingua=fr')->assertSee('Je suis Max', false);
    }

    public function test_le_pagine_del_cliente_si_aprono_in_tre_lingue(): void
    {
        $tenant = Tenant::create(['name' => 'Ferramenta Rossi', 'slug' => 'ferramenta-rossi-2', 'type' => 'azienda', 'plan' => 'demo', 'guest_verified_at' => now(), 'subscription_status' => 'trialing', 'trial_ends_at' => now()->addDays(20)]);
        $user = User::factory()->create();
        $user->tenants()->attach($tenant, ['role' => 'admin']);

        $pagine = [
            route('admin.wizard.show', [$tenant, 'promo']) => ['Come vuoi cominciare?', 'How do you want to start?', 'Comment voulez-vous commencer ?'],
            route('admin.credit.show', $tenant) => ['Ricarica il credito', 'Top up your credit', 'Recharger le crédit'],
            route('admin.profile.edit', $tenant) => ['Salva profilo', 'Save profile', 'Enregistrer le profil'],
            route('admin.facebook.show', $tenant) => ['Pubblica da Facebook', 'Publish from Facebook', 'Publier depuis Facebook'],
            route('admin.promos.index', $tenant) => ['Nuova promo', 'New promo', 'Nouvelle promo'],
            route('magazzino.index', $tenant) => ['Cerca nel magazzino', 'Search the stock', 'Chercher dans le stock'],
            route('magazzino.nuovo', $tenant) => ['Dati del prodotto', 'Product details', 'Données du produit'],
            route('magazzino.scansiona', $tenant) => ['Oppure scrivi il codice', 'Or type the code', 'Ou écrivez le code'],
            route('magazzino.prenotazioni', $tenant) => ['Ancora nessuna prenotazione.', 'No bookings yet.', 'Encore aucune réservation.'],
        ];
        foreach ($pagine as $url => [$it, $en, $fr]) {
            foreach (['it' => $it, 'en' => $en, 'fr' => $fr] as $lingua => $frase) {
                $this->actingAs($user)->get($url.'?lingua='.$lingua)->assertOk()->assertSee($frase);
            }
        }
    }

    public function test_servizi_prodotti_ordini_e_sito_in_tre_lingue(): void
    {
        $tenant = Tenant::create(['name' => 'Ferramenta Rossi', 'slug' => 'ferramenta-rossi-3', 'type' => 'azienda', 'plan' => 'demo', 'guest_verified_at' => now(), 'subscription_status' => 'trialing', 'trial_ends_at' => now()->addDays(20)]);
        $user = User::factory()->create();
        $user->tenants()->attach($tenant, ['role' => 'admin']);

        // pagina => frase italiana che deve comparire tradotta
        $pagine = [
            route('admin.services.index', $tenant) => 'Nuovo servizio',
            route('admin.products.index', $tenant) => 'Nuovo prodotto',
            route('admin.services.create', $tenant) => 'Prezzo (€) *',
            route('admin.orders.index', $tenant) => 'Ordini',
            route('admin.quotes.index', $tenant) => 'Nuovo preventivo',
            route('admin.payout.setup', $tenant) => 'Bonifico bancario',
        ];
        foreach ($pagine as $url => $frase) {
            $this->actingAs($user)->get($url.'?lingua=it')->assertOk()->assertSee($frase);
            foreach (['en', 'fr'] as $lingua) {
                $tradotta = __($frase, [], $lingua);
                $this->assertNotSame($frase, $tradotta, $frase.' non tradotta in '.$lingua);
                $this->actingAs($user)->get($url.'?lingua='.$lingua)->assertOk()->assertSee($tradotta)->assertDontSee($frase);
            }
        }
    }

    public function test_il_costruttore_del_sito_in_tre_lingue(): void
    {
        $tenant = Tenant::create(['name' => 'Salone Anna', 'slug' => 'salone-anna-lingue', 'type' => 'azienda', 'plan' => 'demo', 'guest_verified_at' => now(), 'subscription_status' => 'active', 'settings' => ['tier' => 'premium']]);
        $user = User::factory()->create();
        $user->tenants()->attach($tenant, ['role' => 'admin']);

        foreach (['Cosa fa :primo?' => ['primo' => 'Salone Anna'], 'Scrivi una frase (almeno 3 lettere).' => [], 'Lun,Mar,Mer,Gio,Ven,Sab,Dom' => []] as $frase => $valori) {
            $this->actingAs($user)->get(route('admin.sitebuilder.show', $tenant).'?lingua=it')->assertOk()->assertSee(__($frase, $valori, 'it'));
            foreach (['en', 'fr'] as $lingua) {
                $this->actingAs($user)->get(route('admin.sitebuilder.show', $tenant).'?lingua='.$lingua)->assertOk()
                    ->assertSee(__($frase, $valori, $lingua))->assertDontSee(__($frase, $valori, 'it'));
            }
        }
    }

    public function test_i_consigli_della_settimana_sono_tradotti(): void
    {
        $tenant = Tenant::create(['name' => 'Bar Sole', 'slug' => 'bar-sole-lingue', 'type' => 'azienda', 'plan' => 'demo', 'guest_verified_at' => now(), 'subscription_status' => 'active']);
        $tradotte = ['en' => json_decode(file_get_contents(lang_path('en.json')), true), 'fr' => json_decode(file_get_contents(lang_path('fr.json')), true)];

        foreach (\App\Support\MarketingEmails::catalog($tenant) as $chiave => [$varianti]) {
            foreach ($varianti as [$titolo, $testo]) {
                foreach ($tradotte as $lingua => $frasi) {
                    $this->assertArrayHasKey($titolo, $frasi, "consiglio $chiave senza titolo in $lingua");
                    $this->assertArrayHasKey($testo, $frasi, "consiglio $chiave senza testo in $lingua");
                }
            }
        }
    }

    /** @return list<string> oggetti delle email partite (mailer «array» dei test) */
    private function oggettiEmail(): array
    {
        return collect(app('mailer')->getSymfonyTransport()->messages())
            ->map(fn ($m) => $m->getOriginalMessage()->getSubject())->values()->all();
    }

    public function test_le_email_arrivano_nella_lingua_di_chi_le_riceve(): void
    {
        $tenant = Tenant::create(['name' => 'Boulangerie Marie', 'slug' => 'boulangerie-marie', 'type' => 'azienda', 'plan' => 'demo', 'guest_verified_at' => now(), 'subscription_status' => 'active']);
        $francese = User::factory()->create(['lingua' => 'fr']);
        $italiano = User::factory()->create(['lingua' => null]);

        $voce = \App\Models\TenantUsageEntry::create(['tenant_id' => $tenant->id, 'amount_cents' => 100, 'reason' => 'use', 'status' => 'owed', 'description' => 'Promo «Croissant»']);
        $francese->notify(new \App\Notifications\RiassuntoMovimentiNotification($tenant, collect([$voce]), -100));
        $italiano->notify(new \App\Notifications\RiassuntoMovimentiNotification($tenant, collect([$voce]), -100));
        // le email per Max restano in italiano anche se chi le riceve ha scelto un'altra lingua
        $francese->notify(new \App\Notifications\NewTicketNotification(\App\Models\Ticket::create(['tenant_id' => $tenant->id, 'message' => 'Aide', 'status' => 'open'])));

        $oggetti = $this->oggettiEmail();
        $this->assertContains('Vos mouvements du jour — Boulangerie Marie', $oggetti);
        $this->assertContains('I movimenti di oggi — Boulangerie Marie', $oggetti);
        $this->assertContains('Nuovo ticket da Boulangerie Marie — rispondi entro 24 ore', $oggetti);
    }

    public function test_chi_si_registra_in_francese_riceve_le_email_in_francese(): void
    {
        $this->post(route('guest.start'), ['company_name' => 'Bar Italia', 'type' => 'azienda']);
        $this->assertNull(User::where('name', 'Bar Italia')->firstOrFail()->preferredLocale());

        auth()->logout(); // l'ospite resta dentro: si riparte da capo
        $this->post(route('guest.start').'?lingua=fr', ['company_name' => 'Chez Paul', 'type' => 'azienda']);
        $this->assertSame('fr', User::where('name', 'Chez Paul')->firstOrFail()->preferredLocale());
    }

    public function test_la_chat_di_max_risponde_nella_lingua_della_pagina(): void
    {
        config(['services.gemini.api_key' => null]); // senza IA: risposta di ripiego

        $this->postJson(route('max.chat'), ['message' => 'Combien ça coûte ?', 'lingua' => 'fr'])
            ->assertOk()->assertJsonPath('reply', __('Nessun canone mensile obbligatorio: paghi solo quello che pubblichi. Gli annunci sono gratis; promo, prodotti e servizi 1 € l\'uno (meno se ne pubblichi di più), si pagano col credito. La prima volta ti regaliamo 15 € (una volta per titolare), poi ricarichi da 5 €.', [], 'fr'))
            ->assertJsonPath('actions.0.label', '💶 Voir les prix');

        $this->postJson(route('max.chat'), ['message' => 'How much does it cost?', 'lingua' => 'en'])
            ->assertOk()->assertJsonPath('actions.0.label', '💶 See prices');

        $this->postJson(route('max.chat'), ['message' => 'Quanto costa?', 'lingua' => 'it'])
            ->assertOk()->assertJsonPath('actions.0.label', '💶 Vedi i prezzi');
    }

    public function test_tasto_torna_a_piramide_nella_lingua_giusta(): void
    {
        // Fase 8: il tasto passa dal ponte (/vai-a-piramide), così chi è dentro arriva già dentro anche su piramide35
        foreach (['it' => 'vai-a-piramide?vai=%2Fapp', 'en' => 'vai-a-piramide?vai=%2Fen%2Fapp', 'fr' => 'vai-a-piramide?vai=%2Ffr%2Fapp'] as $codice => $link) {
            $this->get('/app?lingua='.$codice.'&da=piramide')->assertOk()
                ->assertSee('inm35_da_piramide', false)
                ->assertSee($link, false);
        }
    }
}
