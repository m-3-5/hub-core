<?php

namespace Tests\Feature;

use App\Models\ContentReport;
use App\Models\CustomerTicket;
use App\Models\Tenant;
use App\Models\User;
use App\Notifications\ContentReportNotification;
use App\Support\BuyerChat;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/** Regole di Google Play sui contenuti degli utenti: «🚩 Segnala» su annunci/promo/siti, «🚫 Blocca» nella chat, privacy nella registrazione. */
class ContentReportAndChatBlockTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['hub.ricerca.controlli_subito' => true]);   // qui si prova l'email subito (di serie va nel riassunto)
        Notification::fake();
    }

    private function seller(): array
    {
        $tenant = Tenant::create(['name' => 'Bici Rossi', 'slug' => 'bici-rossi', 'type' => 'privato', 'plan' => 'demo', 'subscription_status' => 'free']);
        $user = User::factory()->create(['email' => 'venditore@example.com']);
        $user->tenants()->attach($tenant);
        $ad = $tenant->classifiedAds()->create([
            'slug' => 'bici', 'category' => 'vendo', 'title' => 'Bici da corsa', 'zone' => 'Senise', 'description' => 'Bella',
            'contact_phone' => '3330000000', 'status' => 'published', 'published_at' => now(),
        ]);

        return [$tenant, $user, $ad];
    }

    public function test_anyone_can_report_a_published_ad_and_max_gets_it(): void
    {
        [$tenant, , $ad] = $this->seller();
        $max = User::factory()->create(['email' => 'max@example.com', 'is_super_admin' => true]);

        $this->get($ad->publicUrl())->assertOk()->assertSee(route('content-report.create', ['tipo' => 'annuncio', 'id' => $ad->id]));
        $this->get(route('content-report.create', ['tipo' => 'annuncio', 'id' => $ad->id]))->assertOk()->assertSee('Bici da corsa');

        $this->post(route('content-report.store'), ['tipo' => 'annuncio', 'id' => (string) $ad->id, 'reason' => 'truffa', 'details' => 'Chiede una ricarica'])
            ->assertRedirect(route('content-report.create', ['tipo' => 'annuncio', 'id' => $ad->id]));

        $report = ContentReport::sole();
        $this->assertSame($tenant->id, $report->tenant_id);
        $this->assertSame('truffa', $report->reason);
        $this->assertSame($ad->publicUrl(), $report->url);
        Notification::assertSentOnDemand(ContentReportNotification::class, fn ($n, $c, $to) => $to->routes['mail'] === 'max@example.com');

        // Max la vede e la chiude
        $this->actingAs($max)->get(route('admin.segnalazioni.index'))->assertOk()->assertSee('Bici da corsa')->assertSee('Chiede una ricarica');
        $this->actingAs($max)->post(route('admin.segnalazioni.content-close', $report))->assertRedirect();
        $this->assertNotNull($report->fresh()->closed_at);
    }

    public function test_reports_need_a_published_item_a_valid_reason_and_ignore_bots(): void
    {
        [$tenant, $user, $ad] = $this->seller();

        $ad->update(['status' => 'draft']);
        $this->get(route('content-report.create', ['tipo' => 'annuncio', 'id' => $ad->id]))->assertNotFound();
        $this->get(route('content-report.create', ['tipo' => 'boh', 'id' => '1']))->assertNotFound();
        $ad->update(['status' => 'published']);

        $this->post(route('content-report.store'), ['tipo' => 'annuncio', 'id' => (string) $ad->id, 'reason' => 'inventato'])->assertSessionHasErrors('reason');
        $this->post(route('content-report.store'), ['tipo' => 'annuncio', 'id' => (string) $ad->id, 'reason' => 'altro', 'website' => 'http://spam'])->assertRedirect();
        $this->assertSame(0, ContentReport::count());

        // Un cliente non vede le segnalazioni di Max
        $this->actingAs($user)->post(route('admin.segnalazioni.content-close', ContentReport::create([
            'tenant_id' => $tenant->id, 'kind' => 'sito', 'title' => 'x', 'url' => 'http://x', 'reason' => 'altro',
        ])))->assertForbidden();
    }

    public function test_site_can_be_reported_by_slug(): void
    {
        [$tenant] = $this->seller();

        $this->get(route('content-report.create', ['tipo' => 'sito', 'id' => $tenant->slug]))->assertOk()->assertSee('Bici Rossi');
        $this->post(route('content-report.store'), ['tipo' => 'sito', 'id' => $tenant->slug, 'reason' => 'falso', 'email' => 'chi@example.com'])->assertRedirect();
        $this->assertSame('chi@example.com', ContentReport::sole()->reporter_email);
    }

    public function test_buyer_can_block_a_chat_and_only_the_blocker_can_unblock(): void
    {
        [$tenant, $user, $ad] = $this->seller();
        $ticket = BuyerChat::start($tenant, ['name' => 'Luca', 'email' => 'luca@example.com', 'message' => 'Ciao'], ['classified_ad_id' => $ad->id]);
        $token = $ticket->ensureChatToken();

        $this->post(route('chat.block', $token))->assertRedirect()->assertSessionHas('ok');
        $ticket->refresh();
        $this->assertTrue($ticket->isBlocked());
        $this->assertSame('cliente', $ticket->blocked_by);
        $this->get(route('chat.show', $token))->assertOk()->assertSee(__('Sblocca la chat'))->assertDontSee(__('Scrivi un messaggio…'));

        // Nessuno dei due può scrivere
        $this->post(route('chat.write', $token), ['body' => 'Ancora io'])->assertSessionHasErrors('body');
        $this->actingAs($user)->post(route('admin.customer-tickets.write', [$tenant, $ticket]), ['body' => 'Rispondo'])->assertSessionHasErrors('body');
        $this->assertSame(1, $ticket->messages()->count());

        // Il venditore non può sbloccare al posto del cliente
        $this->actingAs($user)->post(route('admin.customer-tickets.block', [$tenant, $ticket]))->assertSessionHasErrors('body');
        $this->assertTrue($ticket->fresh()->isBlocked());

        // Max può ancora scrivere (segnalazioni)
        BuyerChat::write($ticket->fresh(), 'max', 'Controlliamo noi');
        $this->assertSame(2, $ticket->messages()->count());

        auth()->logout();
        $this->post(route('chat.block', $token))->assertRedirect();
        $this->assertFalse($ticket->fresh()->isBlocked());
    }

    public function test_seller_can_block_from_the_app(): void
    {
        [$tenant, $user, $ad] = $this->seller();
        $ticket = BuyerChat::start($tenant, ['name' => 'Luca', 'email' => 'luca@example.com', 'message' => 'Ciao'], ['classified_ad_id' => $ad->id]);

        $this->actingAs($user)->get(route('admin.customer-tickets.show', [$tenant, $ticket]))->assertOk()->assertSee(__('🚫 Blocca questa chat'));
        $this->actingAs($user)->post(route('admin.customer-tickets.block', [$tenant, $ticket]))->assertRedirect()->assertSessionHas('success');
        $this->assertSame('venditore', $ticket->fresh()->blocked_by);
        $this->get(route('chat.show', $ticket->fresh()->ensureChatToken()))->assertSee(__('Questa chat è stata bloccata. Non si possono più mandare messaggi.'));
    }

    public function test_registration_links_the_privacy_page(): void
    {
        $this->get('/registrati')->assertOk()->assertSee(route('privacy'), false)->assertSee(__('Leggi la privacy'));
    }

    public function test_old_closed_reports_are_deleted_by_the_nightly_cleanup(): void
    {
        [$tenant] = $this->seller();
        $old = ContentReport::create(['tenant_id' => $tenant->id, 'kind' => 'sito', 'title' => 'x', 'url' => 'http://x', 'reason' => 'altro', 'closed_at' => now()->subMonths(13)]);
        $open = ContentReport::create(['tenant_id' => $tenant->id, 'kind' => 'sito', 'title' => 'y', 'url' => 'http://y', 'reason' => 'altro']);

        $this->artisan('hub:pulisci-chat')->assertSuccessful();

        $this->assertNull(ContentReport::find($old->id));
        $this->assertNotNull(ContentReport::find($open->id));
    }
}
