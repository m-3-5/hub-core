<?php

namespace Tests\Feature;

use App\Models\Tenant;
use App\Models\Ticket;
use App\Models\User;
use App\Notifications\NewTicketNotification;
use App\Services\ContentModerator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use M35\HubSitebuilder\Notifications\SiteReadyNotification;
use M35\HubSitebuilder\Services\SiteArtLibrary;
use Tests\TestCase;

/** Anteprima prima di pubblicare, «Chiedi modifiche a Max», blocco dei contenuti vietati, figure pronte. */
class SitePreviewAndMaxTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;

    private User $owner;

    private User $max;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        Notification::fake();
        config(['services.hub_billing.pay_per_use.enabled' => true, 'services.hub_billing.pay_per_use.welcome_credit_cents' => 1500, 'services.hub_billing.pay_per_use.card_enabled' => false]);
        $this->tenant = Tenant::create(['name' => 'Salone Anna', 'slug' => 'salone-anna', 'type' => 'azienda', 'plan' => 'demo', 'subscription_status' => 'trialing', 'trial_ends_at' => now()->addDays(30), 'guest_verified_at' => now()]);
        $this->owner = User::factory()->create(['email' => 'anna@example.com']);
        $this->owner->tenants()->attach($this->tenant, ['role' => 'admin']);
        $this->max = User::factory()->create(['is_super_admin' => true]);
    }

    private function moderator(bool $ok = true): void
    {
        $this->mock(ContentModerator::class, fn ($m) => $m->shouldReceive('check')->andReturn(['allowed' => $ok, 'unavailable' => false, 'category' => $ok ? 'ok' : 'sessuale', 'reason' => $ok ? '' : 'Contenuto non adatto.']));
    }

    private function preview()
    {
        return $this->post(route('admin.sitebuilder.generate', $this->tenant), ['intent' => 'anteprima', 'tagline' => 'Il tuo prossimo taglio', 'services' => 'Taglio, Piega']);
    }

    private function site()
    {
        return $this->tenant->fresh()->generatedSite;
    }

    public function test_first_there_is_a_private_preview_free_then_it_goes_online(): void
    {
        $this->moderator();
        $this->actingAs($this->owner);
        $this->preview()->assertRedirect(route('admin.sitebuilder.show', $this->tenant));

        $this->assertSame('draft', $this->site()->status);
        $this->assertDatabaseMissing('tenant_usage_entries', ['item_type' => 'site']);
        $this->get(route('admin.sitebuilder.show', $this->tenant))->assertOk()->assertSee('Metti online')->assertSee('Chiedi modifiche a Max')->assertSee('<iframe', false);
        $this->get(route('site.public.show', $this->tenant))->assertOk()->assertSee('noindex', false);

        auth()->logout();
        $this->get(route('site.public.show', $this->tenant))->assertNotFound();

        $this->actingAs($this->owner)->post(route('admin.sitebuilder.publish', $this->tenant))->assertSessionHas('success');
        $this->assertSame('published', $this->site()->status);
        $this->assertDatabaseHas('tenant_usage_entries', ['tenant_id' => $this->tenant->id, 'item_type' => 'site', 'amount_cents' => 100, 'status' => 'credit']);
        auth()->logout();
        $this->get(route('site.public.show', $this->tenant))->assertOk();
    }

    public function test_asking_max_stops_the_publication_until_he_has_finished(): void
    {
        $this->moderator();
        $this->actingAs($this->owner);
        $this->preview();
        $this->post(route('admin.sitebuilder.ask-max', $this->tenant), ['change_message' => 'Vorrei il verde', 'topics' => ['Colori']])->assertSessionHas('success');

        $this->assertTrue($this->site()->isWithMax());
        $this->assertSame('Modifiche al sito: Colori', Ticket::sole()->context_label);
        Notification::assertSentTo($this->max, NewTicketNotification::class);

        $this->post(route('admin.sitebuilder.publish', $this->tenant))->assertSessionHasErrors('tagline');
        $this->preview(); // può ancora correggere, ma resta a Max
        $this->post(route('admin.sitebuilder.generate', $this->tenant), ['tagline' => 'Nuova frase', 'services' => 'Taglio']); // nemmeno senza «anteprima»
        $this->assertTrue($this->site()->isWithMax());
        $this->post(route('admin.sitebuilder.max-done', $this->tenant))->assertForbidden();

        $this->actingAs($this->max)->get(route('admin.tickets.index'))->assertOk()->assertSee('Apri il sito di Salone Anna');
        $this->get(route('admin.sitebuilder.show', $this->tenant))->assertOk()->assertSee('Ho finito: avvisa il cliente');
        $this->post(route('admin.sitebuilder.max-done', $this->tenant))->assertSessionHas('success');
        $this->assertSame('draft', $this->site()->status);
        $this->assertSame('answered', Ticket::sole()->status);
        Notification::assertSentTo($this->owner, SiteReadyNotification::class);
    }

    public function test_the_owner_can_change_their_mind_and_a_short_message_is_refused(): void
    {
        $this->moderator();
        $this->actingAs($this->owner);
        $this->preview();
        $this->post(route('admin.sitebuilder.ask-max', $this->tenant), ['change_message' => 'x'])->assertSessionHasErrors('change_message');
        $this->post(route('admin.sitebuilder.ask-max', $this->tenant), ['change_message' => 'Altre foto per favore']);
        $this->post(route('admin.sitebuilder.cancel-max', $this->tenant));
        $this->assertSame('draft', $this->site()->status);
    }

    public function test_forbidden_content_is_never_saved_and_after_three_tries_max_is_warned(): void
    {
        $this->moderator(false);
        $this->actingAs($this->owner);
        foreach (range(1, 4) as $n) {
            $this->preview()->assertSessionHasErrors('tagline');
        }
        $this->assertNull($this->site());
        $this->assertSame('site-abuse', Ticket::sole()->context_type);
        Notification::assertSentToTimes($this->max, NewTicketNotification::class, 1);
    }

    public function test_a_site_blocked_by_max_cannot_be_reopened_by_the_owner(): void
    {
        $this->moderator();
        $this->actingAs($this->owner);
        $this->preview();
        $this->post(route('admin.sitebuilder.publish', $this->tenant));

        $this->actingAs($this->max)->post(route('admin.sitebuilder.visibility', $this->tenant));
        $this->actingAs($this->owner->fresh())->post(route('admin.sitebuilder.visibility', $this->tenant))->assertSessionHasErrors('tagline');
        $this->preview(); // nemmeno salvando di nuovo
        $this->assertTrue($this->site()->isBlocked());
        auth()->logout();
        $this->get(route('site.public.show', $this->tenant))->assertNotFound();
    }

    public function test_the_page_never_has_a_form_inside_another_form(): void
    {
        $this->moderator();
        $this->actingAs($this->owner);
        $this->preview();
        foreach (['anteprima', 'online'] as $state) {
            $html = preg_replace('#<script.*?</script>#s', '', $this->get(route('admin.sitebuilder.show', $this->tenant))->assertOk()->getContent());
            $depth = 0;
            preg_match_all('#<(/?)form\b#i', $html, $m);
            foreach ($m[1] as $close) {
                $depth += $close ? -1 : 1;
                $this->assertContains($depth, [0, 1], 'modulo dentro un altro modulo: '.$state);
            }
            $this->post(route('admin.sitebuilder.publish', $this->tenant));
        }
    }

    public function test_the_right_figure_is_chosen_without_the_ai(): void
    {
        foreach ([
            ['C. & D. di Curci', ['Videocitofonia', 'Domotica', 'Impianti elettrici'], 'impianti'], ['Hair Fashion', ['Taglio', 'Barba'], 'capelli'],
            ['Bar Centrale', ['Caffè', 'Cornetti'], 'bar'], ['Barber Shop', ['Barba e capelli'], 'capelli'], ['Studio Benigno', ['Odontoiatria', 'Ortodonzia'], 'dentista'],
            ['Autoscuola San Rocco', ['Patente B', 'Patente A'], 'autoscuola'], ['ACI Senise', ['Bollo', 'Pratiche auto', 'Delegazione'], 'ufficio'],
            ['SOS Smartphone', ['Riparazione display'], 'tecnologia'], ['Da Gino', ['Pizza al forno', 'Cucina lucana'], 'ristorazione'],
        ] as [$name, $services, $sector]) {
            $this->assertSame($sector, SiteArtLibrary::sector(new Tenant(['name' => $name, 'type' => 'azienda']), ['services' => $services, 'tagline' => '']), $name);
        }
        $this->assertSame('persona', SiteArtLibrary::sector(new Tenant(['name' => 'Caterina', 'type' => 'privato']), ['services' => ['Ricordi'], 'tagline' => 'Ciao']));

        $this->assertSame(array_keys(SiteArtLibrary::SECTORS), array_values(array_unique(array_map(fn ($k) => explode('/', $k)[0], array_keys(SiteArtLibrary::all())))));
        foreach (array_keys(SiteArtLibrary::all()) as $key) {
            $svg = SiteArtLibrary::content($key, '#12805c');
            $this->assertStringNotContainsString('#c0000', $svg, $key);
            $this->assertNotFalse(simplexml_load_string($svg), $key);
        }
    }
}
