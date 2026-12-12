<?php

namespace Tests\Feature;

use App\Models\CustomerTicket;
use App\Models\CustomerTicketAccess;
use App\Models\Tenant;
use App\Models\User;
use App\Notifications\ChatAlertNotification;
use App\Notifications\ChatMessageNotification;
use App\Notifications\ChatStartedNotification;
use App\Notifications\ClassifiedContactRequestNotification;
use App\Support\ScamCheck;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use M35\HubPayments\Models\PayableService;
use Tests\TestCase;

/** Chat in app tra chi compra e chi vende: contatti liberi, avvisi per le truffe, «Segnala un problema», Max legge solo le segnalate. */
class BuyerSellerChatTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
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

    private function maxUser(): User
    {
        return User::factory()->create(['email' => 'max@example.com', 'is_super_admin' => true]);
    }

    public function test_scam_check_finds_typical_scam_phrases_and_ignores_normal_ones(): void
    {
        $this->assertContains('ricarica', ScamCheck::scan('Pagami con una ricarica Postepay'));
        $this->assertContains('codice', ScamCheck::scan('Mandami il codice che ti arriva per SMS'));
        $this->assertContains('fuori', ScamCheck::scan('Possiamo pagare fuori dall\'app?'));
        $this->assertContains('link', ScamCheck::scan('Compila qui: https://bit.ly/abc123'));
        $this->assertContains('link', ScamCheck::scan('Conferma su https://subito-pagamento-sicuro.com/x'));
        $this->assertContains('anticipo', ScamCheck::scan('Il corriere ti paga alla consegna'));
        $this->assertContains('dati', ScamCheck::scan('Mi mandi la foto del documento?'));
        $this->assertSame([], ScamCheck::scan('Ciao, la bici è ancora disponibile? Posso passare sabato. Il mio numero è 333 1234567'));
        $this->assertSame([], ScamCheck::scan('Guarda il mio sito https://inm35.it/annunci e la mappa'));
    }

    public function test_contact_on_an_ad_opens_a_chat_and_both_sides_can_write(): void
    {
        [$tenant, $user, $ad] = $this->seller();

        // I contatti restano liberi
        $this->get($ad->publicUrl())->assertOk()->assertSee('tel:3330000000', false)->assertSee(__('💬 Scrivi in chat'));

        $this->post(route('classifieds.contact', [$tenant, $ad]), ['name' => 'Luca', 'email' => 'luca@example.com', 'message' => 'È disponibile?'])
            ->assertRedirect()->assertSessionHas('chat_url');

        $ticket = CustomerTicket::sole();
        $this->assertSame($ad->id, $ticket->classified_ad_id);
        $this->assertNotNull($ticket->chat_token);
        $this->assertCount(1, $ticket->messages);
        Notification::assertSentOnDemand(ChatStartedNotification::class, fn ($n, $c, $to) => $to->routes['mail'] === 'luca@example.com');
        Notification::assertSentTo($user, ClassifiedContactRequestNotification::class);

        // Il venditore risponde dall'app
        $this->actingAs($user)->get(route('admin.customer-tickets.show', [$tenant, $ticket]))->assertOk()->assertSee('È disponibile?');
        $this->actingAs($user)->post(route('admin.customer-tickets.write', [$tenant, $ticket]), ['body' => 'Sì, passa sabato'])->assertRedirect();
        Notification::assertSentOnDemand(ChatMessageNotification::class, fn ($n, $c, $to) => $to->routes['mail'] === 'luca@example.com');
        $this->assertSame('handled', $ticket->fresh()->status);

        // Il cliente rientra col link segreto e risponde
        auth()->logout();
        $this->get(route('chat.show', $ticket->chat_token))->assertOk()->assertSee('Sì, passa sabato')->assertSee(__('🚩 Segnala un problema'));
        $this->post(route('chat.write', $ticket->chat_token), ['body' => 'Perfetto, a sabato'])->assertRedirect();
        Notification::assertSentOnDemand(ChatMessageNotification::class, fn ($n, $c, $to) => $to->routes['mail'] === 'venditore@example.com');
        $this->assertSame(3, $ticket->messages()->count());
        $this->assertSame('new', $ticket->fresh()->status);

        // Senza link giusto non si entra
        $this->get('/chat/'.str_repeat('x', 48))->assertNotFound();
        $this->get('/chat/corto')->assertNotFound();
    }

    public function test_suspicious_message_warns_the_other_side_and_alerts_max_once(): void
    {
        [$tenant, $user, $ad] = $this->seller();
        $max = $this->maxUser();
        $this->post(route('classifieds.contact', [$tenant, $ad]), ['name' => 'Luca', 'email' => 'luca@example.com', 'message' => 'Ciao']);
        $ticket = CustomerTicket::sole();

        $this->actingAs($user)->post(route('admin.customer-tickets.write', [$tenant, $ticket]), ['body' => 'Pagami con ricarica Postepay e mandami il codice SMS']);
        $this->actingAs($user)->post(route('admin.customer-tickets.write', [$tenant, $ticket]), ['body' => 'Allora? Fai la ricarica']);
        auth()->logout();

        $ticket->refresh();
        $this->assertNotNull($ticket->suspicious_at);
        $this->assertEqualsCanonicalizing(['ricarica', 'codice'], $ticket->suspicious_reasons);
        Notification::assertSentOnDemandTimes(ChatAlertNotification::class, 1);

        // Il cliente vede il riquadro giallo; il venditore non lo vede sui suoi messaggi
        $this->get(route('chat.show', $ticket->chat_token))->assertSee(ScamCheck::label('ricarica'));
        $this->actingAs($user)->get(route('admin.customer-tickets.show', [$tenant, $ticket]))->assertDontSee(ScamCheck::label('ricarica'));

        // Max la trova tra le chat da guardare
        $this->actingAs($max)->get(route('admin.segnalazioni.index'))->assertOk()->assertSee('Bici Rossi');
    }

    public function test_report_button_sends_the_chat_to_max_and_his_reading_is_logged(): void
    {
        [$tenant, $user, $ad] = $this->seller();
        $max = $this->maxUser();
        $this->post(route('classifieds.contact', [$tenant, $ad]), ['name' => 'Luca', 'email' => 'luca@example.com', 'message' => 'Ciao']);
        $ticket = CustomerTicket::sole();

        // Una chat normale non è nell'elenco di Max e non si apre da lì
        $this->actingAs($max)->get(route('admin.segnalazioni.index'))->assertDontSee('Bici Rossi');
        $this->actingAs($max)->get(route('admin.segnalazioni.show', $ticket))->assertNotFound();
        auth()->logout();

        $this->post(route('chat.report', $ticket->chat_token), ['reason' => 'Mi chiede soldi prima'])->assertRedirect();
        $ticket->refresh();
        $this->assertSame('cliente', $ticket->reported_by);
        Notification::assertSentOnDemand(ChatAlertNotification::class, fn ($n, $c, $to) => $to->routes['mail'] === 'max@example.com');

        $this->actingAs($max)->get(route('admin.segnalazioni.show', $ticket))->assertOk()->assertSee('Mi chiede soldi prima');
        $this->assertSame(1, CustomerTicketAccess::where('customer_ticket_id', $ticket->id)->where('user_id', $max->id)->count());

        // Max scrive a tutti e due e chiude
        $this->actingAs($max)->post(route('admin.segnalazioni.write', $ticket), ['body' => 'Non pagate fuori, grazie.'])->assertRedirect();
        $this->assertSame('max', $ticket->messages()->get()->last()->sender);
        $this->actingAs($max)->post(route('admin.segnalazioni.close', $ticket))->assertRedirect(route('admin.segnalazioni.index'));
        $this->assertNotNull($ticket->fresh()->review_closed_at);

        // Altri utenti non vedono le segnalazioni
        $this->actingAs($user)->get(route('admin.segnalazioni.index'))->assertForbidden();
    }

    public function test_seller_can_report_too_and_max_from_tenant_panel_is_logged(): void
    {
        [$tenant, $user, $ad] = $this->seller();
        $max = $this->maxUser();
        $this->post(route('classifieds.contact', [$tenant, $ad]), ['name' => 'Luca', 'email' => 'luca@example.com', 'message' => 'Ciao']);
        $ticket = CustomerTicket::sole();

        $this->actingAs($user)->post(route('admin.customer-tickets.report', [$tenant, $ticket]), ['reason' => 'Vuole la mia carta'])->assertRedirect();
        $this->assertSame('venditore', $ticket->fresh()->reported_by);

        $this->actingAs($max)->get(route('admin.customer-tickets.show', [$tenant, $ticket]))->assertOk();
        $this->assertSame('pannello_attivita', CustomerTicketAccess::sole()->reason);
    }

    public function test_product_page_has_chat_button_and_chat_starts_from_it(): void
    {
        [$tenant, $user] = $this->seller();
        $service = PayableService::create([
            'tenant_id' => $tenant->id, 'type' => 'product', 'title' => 'Casco', 'slug' => 'casco', 'amount_cents' => 3000,
            'currency' => 'eur', 'payment_url' => 'https://buy.stripe.com/test_x', 'status' => 'active', 'published_to_site' => true,
        ]);

        $start = route('chat.create', [$tenant, 'servizio' => $service->id]);
        $this->get(route('chat.create', $tenant).'?servizio='.$service->id)->assertOk()->assertSee('Casco');

        $this->post(route('chat.store', $tenant), ['servizio' => $service->id, 'name' => 'Anna', 'email' => 'anna@example.com', 'message' => 'Che taglia?'])
            ->assertRedirect();
        $ticket = CustomerTicket::sole();
        $this->assertSame($service->id, $ticket->payable_service_id);
        Notification::assertSentOnDemand(ChatMessageNotification::class, fn ($n, $c, $to) => $to->routes['mail'] === 'venditore@example.com');
        $this->assertStringContainsString('/chat/nuova/bici-rossi', $start);
    }

    public function test_old_chats_are_deleted_after_twelve_months_unless_a_report_is_open(): void
    {
        [$tenant] = $this->seller();
        $old = $tenant->customerTickets()->create(['name' => 'A', 'email' => 'a@example.com', 'message' => 'x', 'status' => 'handled', 'last_message_at' => now()->subMonths(13)]);
        $reported = $tenant->customerTickets()->create(['name' => 'B', 'email' => 'b@example.com', 'message' => 'x', 'status' => 'handled', 'last_message_at' => now()->subMonths(13), 'reported_at' => now()->subMonths(13)]);
        $recent = $tenant->customerTickets()->create(['name' => 'C', 'email' => 'c@example.com', 'message' => 'x', 'status' => 'new', 'last_message_at' => now()->subMonth()]);

        $this->artisan('hub:pulisci-chat')->assertSuccessful();

        $this->assertNull(CustomerTicket::find($old->id));
        $this->assertNotNull(CustomerTicket::find($reported->id));
        $this->assertNotNull(CustomerTicket::find($recent->id));
    }
}
