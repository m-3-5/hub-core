<?php

namespace Tests\Feature;

use App\Models\Promo;
use App\Models\Tenant;
use App\Models\Ticket;
use App\Models\User;
use App\Services\ContentModerator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use M35\HubSitebuilder\Models\GeneratedSite;
use M35\HubSitebuilder\Services\SiteContent;
use Tests\TestCase;

/** «Completa il tuo sito» dopo la pubblicazione: foto, orari e indirizzo, marchi, vendite, promo, Chiedi a Max. */
class SiteCompleteTest extends TestCase
{
    use RefreshDatabase;

    /** Quante volte è stato chiamato il controllo (e con quante immagini l'ultima volta). */
    private int $checks = 0;

    private int $lastImages = 0;

    private bool $allow = true;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.hub_billing.pay_per_use.enabled' => true]);
        Storage::fake('public');
        Notification::fake();
        $this->mock(ContentModerator::class, fn ($m) => $m->shouldReceive('check')->andReturnUsing(function ($text, $images = null) {
            $this->checks++;
            $this->lastImages = count($images ?? []);

            return $this->allow
                ? ['allowed' => true, 'unavailable' => false, 'category' => 'ok', 'reason' => '']
                : ['allowed' => false, 'unavailable' => false, 'category' => 'adult', 'reason' => 'immagine non adatta'];
        }));
    }

    /** @return array{0: Tenant, 1: User, 2: GeneratedSite} */
    private function siteOnline(): array
    {
        $tenant = Tenant::create(['name' => 'Elettrica Rossi', 'slug' => 'elettrica-rossi', 'type' => 'azienda', 'plan' => 'demo', 'guest_verified_at' => now(), 'phone' => '338 111 2222']);
        $user = User::factory()->create(['email' => 'rossi@example.com']);
        $user->tenants()->attach($tenant, ['role' => 'admin']);
        Storage::disk('public')->put('sites/elettrica-rossi/media/logo.png', 'x');
        Storage::disk('public')->put('sites/elettrica-rossi/media/a.jpg', 'x');
        $site = GeneratedSite::create(['tenant_id' => $tenant->id, 'status' => 'published', 'published_at' => now(), 'answers' => [
            'tagline' => 'Impianti elettrici a Senise', 'services' => ['Impianti', 'Citofoni'], 'cta_label' => 'Chiamaci', 'extra' => null,
            'extras' => ['faq' => [['q' => 'Fate preventivi?', 'a' => 'Sì, gratis.']]],
            'media' => ['logo' => 'sites/elettrica-rossi/media/logo.png', 'photos' => []],
            'info' => ['hours' => null, 'schedule' => null],
        ]]);

        return [$tenant->fresh(), $user, $site];
    }

    private function photo(string $name = 'foto.jpg'): UploadedFile
    {
        $img = imagecreatetruecolor(300, 200);
        imagefill($img, 0, 0, imagecolorallocate($img, 30, 120, 200));
        ob_start();
        imagejpeg($img);

        return UploadedFile::fake()->createWithContent($name, (string) ob_get_clean());
    }

    public function test_the_list_shows_every_button_and_ticks_what_is_done(): void
    {
        [$tenant, $user, $site] = $this->siteOnline();

        $page = $this->actingAs($user)->get(route('admin.site-complete.index', $tenant))->assertOk()
            ->assertSee('Completa il tuo sito')->assertSee('Foto e logo')->assertSee('Orari e indirizzo')->assertSee('Marchi che tratti')
            ->assertSee('Prodotti e servizi in vendita')->assertSee('Promo')->assertSee('Chiedi a Max')
            // Paghi quello che pubblichi: col sito 3 promo e 3 prodotti inclusi, poi 1 €.
            ->assertSee('Incluso col sito (ne restano 3)');
        $this->assertSame(0, substr_count($page->getContent(), 'cs-item done'));

        Promo::create(['tenant_id' => $tenant->id, 'title' => 'Sconto citofoni', 'slug' => 'sconto-citofoni', 'status' => 'published', 'published_at' => now(), 'starts_at' => now()->subDay(), 'ends_at' => now()->addWeek()]);
        $answers = $site->answers;
        $answers['brands'] = ['Bticino'];
        $site->update(['answers' => $answers]);

        $page = $this->get(route('admin.site-complete.index', $tenant))->assertOk();
        $this->assertSame(2, substr_count($page->getContent(), 'cs-item done'));

        // La stessa lista nella scheda del sito in app.
        $this->get(route('admin.sitebuilder.show', $tenant))->assertOk()->assertSee('Completa il tuo sito')->assertSee(route('admin.site-complete.show', [$tenant, 'foto']), false);
    }

    public function test_photos_are_added_and_removed_without_rewriting_the_texts(): void
    {
        [$tenant, $user, $site] = $this->siteOnline();
        $before = $site->answers;

        $this->actingAs($user)->get(route('admin.site-complete.show', [$tenant, 'foto']))->assertOk()->assertSee('Aggiungi foto')->assertSee('Gratis');
        $this->post(route('admin.site-complete.save', [$tenant, 'foto']), ['photos' => [$this->photo('a.jpg'), $this->photo('b.jpg')]])
            ->assertRedirect(route('admin.site-complete.index', $tenant));

        $answers = $site->fresh()->answers;
        $this->assertCount(2, $answers['media']['photos']);
        $this->assertSame($before['media']['logo'], $answers['media']['logo']);
        $this->assertSame($before['tagline'], $answers['tagline']);
        $this->assertSame($before['extras'], $answers['extras']);
        $this->assertSame('published', $site->fresh()->status);
        // Solo le due foto nuove sono passate dal controllo.
        $this->assertSame(1, $this->checks);
        $this->assertSame(2, $this->lastImages);

        // Si toglie una foto e si tiene l'altra: quella tolta sparisce dal disco.
        [$keep, $gone] = $answers['media']['photos'];
        $this->post(route('admin.site-complete.save', [$tenant, 'foto']), ['keep' => [$keep]])->assertRedirect();
        $this->assertSame([$keep], $site->fresh()->answers['media']['photos']);
        Storage::disk('public')->assertMissing($gone);
        $this->assertSame(1, $this->checks);
    }

    public function test_a_refused_photo_is_not_saved(): void
    {
        [$tenant, $user, $site] = $this->siteOnline();
        $this->allow = false;

        $this->actingAs($user)->from(route('admin.site-complete.show', [$tenant, 'foto']))
            ->post(route('admin.site-complete.save', [$tenant, 'foto']), ['photos' => [$this->photo()]])
            ->assertSessionHasErrors('complete');

        $this->assertSame([], $site->fresh()->answers['media']['photos']);
        $this->assertCount(2, Storage::disk('public')->allFiles('sites/elettrica-rossi/media'));
    }

    public function test_hours_can_be_the_same_every_day_or_day_by_day(): void
    {
        [$tenant, $user, $site] = $this->siteOnline();

        $this->actingAs($user)->get(route('admin.site-complete.show', [$tenant, 'orari']))->assertOk()->assertSee('Stesso orario tutti i giorni');

        $this->post(route('admin.site-complete.save', [$tenant, 'orari']), [
            'address' => 'Via Roma 1, Senise', 'same_hours' => '0',
            'week' => [
                1 => ['open' => '1', 'open1' => '09:00', 'close1' => '13:00', 'open2' => '16:00', 'close2' => '20:00'],
                2 => ['open' => '1', 'open1' => '09:00', 'close1' => '13:00', 'open2' => '16:00', 'close2' => '20:00'],
                3 => ['open' => '1', 'open1' => '09:00', 'close1' => '13:00', 'open2' => '16:00', 'close2' => '20:00'],
                6 => ['open' => '1', 'open1' => '09:00', 'close1' => '13:00'],
                7 => ['open' => '0', 'open1' => '10:00', 'close1' => '12:00'],
            ],
        ])->assertRedirect(route('admin.site-complete.index', $tenant));

        $schedule = $site->fresh()->answers['info']['schedule'];
        $this->assertSame([1, 2, 3, 6], $schedule['days']);
        $this->assertSame([['09:00', '13:00']], $schedule['week'][6]);
        $this->assertSame('Lun-Mer 9:00-13:00 e 16:00-20:00, Sab 9:00-13:00', SiteContent::scheduleText($schedule));
        $this->assertSame('Via Roma 1, Senise', $tenant->fresh()->address);
        $this->assertSame('Impianti elettrici a Senise', $site->fresh()->answers['tagline']);

        $this->get(route('site.public.show', $tenant))->assertOk()->assertSee('Lun-Mer 9:00-13:00 e 16:00-20:00, Sab 9:00-13:00')->assertSee('"week"', false);

        // Stessi orari ogni giorno aperto: si salva nella forma semplice.
        $this->post(route('admin.site-complete.save', [$tenant, 'orari']), [
            'address' => 'Via Roma 1, Senise', 'same_hours' => '1', 'days' => [1, 2, 3, 4, 5], 'open1' => '08:30', 'close1' => '18:00',
        ])->assertRedirect();
        $this->assertSame(['days' => [1, 2, 3, 4, 5], 'ranges' => [['08:30', '18:00']]], $site->fresh()->answers['info']['schedule']);
    }

    public function test_piu_sedi_tutte_nel_sito_nella_mappa_e_nel_footer(): void
    {
        [$tenant, $user, $site] = $this->siteOnline();

        $this->actingAs($user)->get(route('admin.site-complete.show', [$tenant, 'orari']))->assertOk()->assertSee('Hai altre sedi?');
        $this->post(route('admin.site-complete.save', [$tenant, 'orari']), [
            'address' => 'Via Soldato Belfi Giuseppe, 11, 85038 Senise (PZ)', 'sede_nome' => 'Sede legale', 'same_hours' => '1',
            'sedi' => [
                ['nome' => 'Sede operativa e direzione', 'indirizzo' => 'Contrada Metuoio, Strada Silvio C, 1, 85038 Senise (PZ)'],
                ['nome' => '', 'indirizzo' => ''],
                ['nome' => 'Ufficio amministrativo', 'indirizzo' => 'Via Giacomo Peroni, 386, 00131 Roma (RM)'],
            ],
        ])->assertRedirect(route('admin.site-complete.index', $tenant));

        $info = $site->fresh()->answers['info'];
        $this->assertSame('Sede legale', $info['sede_nome']);
        $this->assertCount(2, $info['sedi']);

        $pagina = $this->get(route('site.public.show', $tenant))->assertOk()
            ->assertSee('Sede operativa e direzione')->assertSee('Ufficio amministrativo')->assertSee('Via Giacomo Peroni, 386, 00131 Roma (RM)')
            ->assertSee('maps?q='.rawurlencode('Contrada Metuoio, Strada Silvio C, 1, 85038 Senise (PZ)'), false);
        // nel footer e nei contatti: ogni sede col suo link a Google Maps (2 volte a sede)
        $this->assertSame(2, substr_count($pagina->getContent(), 'query='.rawurlencode('Via Giacomo Peroni, 386, 00131 Roma (RM)')));
    }

    public function test_brands_get_names_and_checked_logos(): void
    {
        [$tenant, $user, $site] = $this->siteOnline();

        $this->actingAs($user)->post(route('admin.site-complete.save', [$tenant, 'marchi']), ['brand' => [
            ['name' => 'Bticino', 'logo' => $this->photo('bticino.jpg')],
            ['name' => 'Urmet'],
            ['name' => 'bticino'],
            ['name' => ''],
        ]])->assertRedirect(route('admin.site-complete.index', $tenant));

        $answers = $site->fresh()->answers;
        $this->assertSame(['Bticino', 'Urmet'], $answers['brands']);
        $this->assertArrayHasKey('bticino', $answers['brand_logos']);
        $this->assertSame(1, $this->lastImages);
        $logo = $answers['brand_logos']['bticino'];

        $this->get(route('site.public.show', $tenant))->assertOk()->assertSee('Marchi trattati')->assertSee('alt="Bticino"', false)->assertSee('Urmet');

        // Si tiene il logo di prima e si toglie Urmet: niente controllo per le cose già approvate.
        $checks = $this->checks;
        $this->post(route('admin.site-complete.save', [$tenant, 'marchi']), ['brand' => [['name' => 'Bticino', 'keep' => $logo]]])->assertRedirect();
        $this->assertSame(['Bticino'], $site->fresh()->answers['brands']);
        $this->assertSame($logo, $site->fresh()->answers['brand_logos']['bticino']);
        $this->assertSame($checks, $this->checks);

        // Un percorso inventato non passa.
        $this->post(route('admin.site-complete.save', [$tenant, 'marchi']), ['brand' => [['name' => 'Bticino', 'keep' => '../../.env']]])->assertSessionHasErrors();

        // La creazione guidata che riscrive il sito tiene i loghi.
        SiteContent::save($tenant, ['tagline' => 'Nuova frase', 'services' => ['Impianti'], 'cta_label' => 'Chiamaci', 'extra' => null]);
        $this->assertSame($logo, $site->fresh()->answers['brand_logos']['bticino']);
    }

    public function test_sell_page_explains_costs_and_both_ways_to_get_paid(): void
    {
        [$tenant, $user] = $this->siteOnline();

        $this->actingAs($user)->get(route('admin.site-complete.show', [$tenant, 'vendi']))->assertOk()
            ->assertSee(route('admin.wizard.show', [$tenant, 'product']), false)
            ->assertSee(route('admin.wizard.show', [$tenant, 'service']), false)
            ->assertSee('Paghi solo quello che pubblichi')
            ->assertSee('Paghiamo noi per te')->assertSee('3% + 0,30 €')
            ->assertSee('Sul tuo conto Stripe')->assertSee(route('admin.payout.setup', $tenant), false);
    }

    public function test_ask_max_opens_a_ticket_and_the_site_stays_online(): void
    {
        [$tenant, $user, $site] = $this->siteOnline();

        $this->actingAs($user)->post(route('admin.site-complete.save', [$tenant, 'max']), ['change_message' => 'Vorrei il verde al posto del blu.', 'topics' => ['Colori']])
            ->assertRedirect(route('admin.site-complete.index', $tenant));

        $ticket = Ticket::sole();
        $this->assertSame('site-changes', $ticket->context_type);
        $this->assertSame('Modifiche al sito: Colori', $ticket->context_label);
        $this->assertSame('published', $site->fresh()->status);
    }

    public function test_the_secret_email_link_gives_photos_hours_brands_and_max(): void
    {
        [$tenant, , $site] = $this->siteOnline();
        $token = $site->issueEditToken();

        $this->get(route('site.edit.show', $token))->assertOk()->assertSee('Completa il tuo sito')
            ->assertSee(route('site.edit.complete', [$token, 'orari']), false)
            // Prodotti e promo si fanno nell'app (si pagano col credito).
            ->assertSee(route('admin.wizard.show', [$tenant, 'promo']), false);

        $this->get(route('site.edit.complete', [$token, 'marchi']))->assertOk()->assertSee('Aggiungi un marchio');
        $this->get(route('site.edit.complete', [$token, 'vendi']))->assertNotFound();

        $this->post(route('site.edit.complete.save', [$token, 'orari']), ['address' => 'Via Po 3', 'same_hours' => '1', 'days' => [1, 2], 'open1' => '09:00', 'close1' => '12:00'])
            ->assertRedirect(route('site.edit.show', $token));
        $this->assertSame('Via Po 3', $tenant->fresh()->address);
        $this->get(route('site.edit.show', $token))->assertSee('Fatto! Il sito è già aggiornato.');

        $this->get(route('site.edit.complete', ['token-sbagliato-'.str_repeat('x', 40), 'foto']))->assertNotFound();
    }

    public function test_other_tenants_cannot_open_the_pages(): void
    {
        [$tenant] = $this->siteOnline();
        $stranger = User::factory()->create();

        $this->actingAs($stranger)->get(route('admin.site-complete.show', [$tenant, 'foto']))->assertForbidden();
    }
}
