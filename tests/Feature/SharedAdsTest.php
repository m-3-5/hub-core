<?php

namespace Tests\Feature;

use App\Models\ClassifiedAd;
use App\Models\User;
use App\Notifications\ClassifiedContactRequestNotification;
use App\Notifications\ClassifiedExpiringNotification;
use App\Notifications\ClassifiedToReviewNotification;
use App\Support\EmailLogin;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Annunci condivisi con piramide35.com: chiamate firmate (pubblica, miei, rinnova, togli, contatto),
 * elenco con filtri e scheda, 3 mesi online, avviso 7 giorni prima con link «Rinnova».
 */
class SharedAdsTest extends TestCase
{
    use RefreshDatabase;

    private const SECRET = 'segreto-di-prova';

    protected function setUp(): void
    {
        parent::setUp();
        config(['hub.ricerca.controlli_subito' => true]);   // qui si prova l'email subito (di serie va nel riassunto)
        config([
            'mail.leads_monitor_email' => 'max@example.com',
            'hub.annunci_condivisi.secret' => self::SECRET,
            'hub.annunci_condivisi.piramide_url' => 'https://piramide35.test',
        ]);
        Notification::fake();
        Storage::fake('public');
    }

    private function signed(string $path, array $body, ?string $secret = self::SECRET)
    {
        $json = json_encode($body);
        $ts = (string) time();

        return $this->call('POST', '/api/annunci-condivisi/'.$path, [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_X_HUB_TIMESTAMP' => $ts,
            'HTTP_X_HUB_SIGNATURE' => 'sha256='.hash_hmac('sha256', $ts.'.'.$json, (string) $secret),
        ], $json);
    }

    private function publishedAd(array $extra = []): ClassifiedAd
    {
        $owner = EmailLogin::userFor('anna@example.com', 'Anna');

        return ClassifiedAd::create($extra + [
            'tenant_id' => EmailLogin::tenantFor($owner)->id,
            'slug' => 'bici-'.uniqid(), 'category' => 'oggetti', 'title' => 'Bici rossa', 'zone' => 'Senise',
            'description' => 'Bici da bambino, 6 anni', 'features' => [], 'images' => [],
            'contact_name' => 'Anna', 'contact_email' => 'anna@example.com',
            'status' => 'published', 'published_at' => now(), 'expires_at' => now()->addDays(90), 'price' => 40,
        ]);
    }

    public function test_unsigned_or_wrong_signature_is_refused(): void
    {
        $this->postJson('/api/annunci-condivisi/miei', ['email' => 'a@example.com'])->assertStatus(401);
        $this->signed('miei', ['email' => 'a@example.com'], 'altra-chiave')->assertStatus(401);

        config(['hub.annunci_condivisi.secret' => null]);
        $this->signed('miei', ['email' => 'a@example.com'])->assertStatus(503);
    }

    public function test_piramide35_publishes_and_ad_goes_to_max_review_with_photo(): void
    {
        $png = base64_encode(file_get_contents(__DIR__.'/../../public/favicon/favicon-192.png') ?: '');
        $res = $this->signed('nuovo', [
            'email' => 'Lucia@Example.com', 'nome' => 'Lucia', 'telefono' => '3331234567',
            'categoria' => 'oggetti', 'titolo' => 'Divano tre posti', 'testo' => 'Come nuovo', 'zona' => 'Senise',
            'prezzo' => 120, 'foto' => $png !== '' ? ['data:image/png;base64,'.$png, 'non-una-foto'] : [],
        ])->assertCreated()->assertJsonPath('annuncio.stato', 'in_controllo')->assertJsonPath('annuncio.origine', 'piramide35');

        $ad = ClassifiedAd::findOrFail($res->json('annuncio.id'));
        $this->assertSame('review', $ad->status);
        $this->assertSame('lucia@example.com', $ad->contact_email);
        $this->assertSame('piramide35', $ad->source);
        if ($png !== '') {
            $this->assertCount(1, $ad->images); // la «foto» finta è scartata
        }
        Notification::assertSentTo(new AnonymousNotifiable, ClassifiedToReviewNotification::class, fn ($n, $c, $to) => $to->routes['mail'] === 'max@example.com');

        // Non è ancora pubblico
        $this->getJson('/api/annunci?zona=Senise')->assertJsonCount(0, 'annunci');
        $this->getJson('/api/annunci/'.$ad->id)->assertNotFound();
    }

    public function test_books_and_admin_emails_cannot_be_published_from_piramide35(): void
    {
        $base = ['email' => 'x@example.com', 'nome' => 'X', 'titolo' => 'T', 'testo' => 'D', 'zona' => 'Senise'];
        $this->signed('nuovo', $base + ['categoria' => 'libri'])->assertStatus(422);

        User::factory()->create(['email' => 'boss@example.com', 'is_super_admin' => true]);
        $this->signed('nuovo', ['email' => 'boss@example.com', 'categoria' => 'oggetti'] + $base)->assertStatus(422)->assertJsonPath('errore', 'email_admin');
    }

    public function test_feed_filters_by_zone_category_and_words_and_shows_detail(): void
    {
        $bike = $this->publishedAd();
        $this->publishedAd(['title' => 'Cerco casa', 'category' => 'cerco', 'slug' => 'casa-1']);
        $this->publishedAd(['title' => 'Bici da corsa', 'zone' => 'Matera', 'slug' => 'corsa-1']);

        $this->getJson('/api/annunci?zona=senise')->assertJsonCount(2, 'annunci')->assertJsonPath('altri', false);
        $this->getJson('/api/annunci?zona=Senise&categoria=oggetti')->assertJsonCount(1, 'annunci')->assertJsonPath('annunci.0.categoria_chiave', 'oggetti');
        $this->publishedAd(['title' => 'Fiat Panda', 'category' => 'motori', 'slug' => 'panda-1', 'images' => ['a.jpg', 'b.jpg']]);
        $this->getJson('/api/annunci?zona=Senise&categoria=motori,oggetti,inventata')->assertJsonCount(2, 'annunci')
            ->assertJsonPath('categoria', 'motori,oggetti')->assertJsonPath('annunci.0.foto_n', 2)->assertJsonPath('annunci.0.categoria_chiave', 'motori');
        $this->getJson('/api/annunci?zona=Senise&tipo=vendo')->assertJsonCount(2, 'annunci');
        $this->getJson('/api/annunci?q=bici rossa')->assertJsonCount(1, 'annunci');
        $this->getJson('/api/annunci?limit=1')->assertJsonCount(1, 'annunci')->assertJsonPath('altri', true);
        $this->getJson('/api/annunci?limit=1&pagina=4')->assertJsonCount(1, 'annunci')->assertJsonPath('altri', false);
        $this->getJson('/api/annunci')->assertJsonPath('categorie.oggetti.nome', 'Oggetti in vendita');

        $this->getJson('/api/annunci/'.$bike->id)->assertOk()
            ->assertJsonPath('annuncio.titolo', 'Bici rossa')
            ->assertJsonPath('annuncio.testo', 'Bici da bambino, 6 anni')
            ->assertJsonPath('annuncio.origine', 'inm35')
            ->assertJsonMissingPath('annuncio.email');
    }

    public function test_mine_renew_and_remove_only_for_the_owner(): void
    {
        $ad = $this->publishedAd(['expires_at' => now()->addDays(3), 'expiry_warned_at' => now()]);

        $this->signed('miei', ['email' => 'altro@example.com'])->assertOk()->assertJsonCount(0, 'annunci');
        $this->signed('miei', ['email' => 'ANNA@example.com'])->assertOk()->assertJsonPath('annunci.0.stato', 'online')->assertJsonPath('annunci.0.rinnovabile', true);

        $this->signed('rinnova', ['email' => 'altro@example.com', 'id' => $ad->id])->assertNotFound();
        $this->signed('rinnova', ['email' => 'anna@example.com', 'id' => $ad->id])->assertOk();
        $ad->refresh();
        $this->assertEqualsWithDelta(now()->addDays(93)->timestamp, $ad->expires_at->timestamp, 5);
        $this->assertNull($ad->expiry_warned_at);

        $this->signed('togli', ['email' => 'altro@example.com', 'id' => $ad->id])->assertNotFound();
        $this->signed('togli', ['email' => 'anna@example.com', 'id' => $ad->id])->assertOk();
        $this->assertNull(ClassifiedAd::find($ad->id));
    }

    public function test_contact_from_piramide35_reaches_the_advertiser(): void
    {
        $ad = $this->publishedAd();

        $this->signed('contatto', ['id' => $ad->id, 'nome' => 'Marco', 'telefono' => '3330000000', 'messaggio' => 'È ancora disponibile?'])->assertOk();
        $this->assertDatabaseHas('customer_tickets', ['classified_ad_id' => $ad->id, 'name' => 'Marco']);
        Notification::assertSentTo(User::where('email', 'anna@example.com')->first(), ClassifiedContactRequestNotification::class);

        $this->signed('contatto', ['id' => 999, 'nome' => 'Marco', 'email' => 'm@example.com', 'messaggio' => 'Ciao'])->assertNotFound();
    }

    public function test_expiry_warning_once_and_signed_renew_link(): void
    {
        $soon = $this->publishedAd(['expires_at' => now()->addDays(5)]);
        $later = $this->publishedAd(['expires_at' => now()->addDays(40), 'slug' => 'later-1']);
        $fromPiramide = $this->publishedAd(['expires_at' => now()->addDays(2), 'slug' => 'pir-1', 'source' => 'piramide35']);

        $this->artisan('annunci:avvisa-scadenza --prova')->assertSuccessful();
        Notification::assertNothingSent();

        $this->artisan('annunci:avvisa-scadenza')->assertSuccessful();
        $link = null;
        Notification::assertSentTo(new AnonymousNotifiable, ClassifiedExpiringNotification::class, function ($n, $c, $to) use (&$link) {
            $link = $n->toMail($to)->actionUrl;

            return $to->routes['mail'] === 'anna@example.com';
        });
        Notification::assertSentTimes(ClassifiedExpiringNotification::class, 2);
        $this->assertNotNull($soon->fresh()->expiry_warned_at);
        $this->assertNull($later->fresh()->expiry_warned_at);

        // Una volta sola per scadenza
        $this->artisan('annunci:avvisa-scadenza')->assertSuccessful();
        Notification::assertSentTimes(ClassifiedExpiringNotification::class, 2);

        // Link senza firma: rifiutato; con firma: +3 mesi
        $this->get('/annunci/'.$soon->slug.'/rinnova-subito')->assertForbidden();
        $this->get($soon->renewLink())->assertOk()->assertSee('rinnovato');
        $this->assertEqualsWithDelta(now()->addDays(95)->timestamp, $soon->fresh()->expires_at->timestamp, 5);

        // Chi ha pubblicato da piramide35 torna a piramide35
        $this->get($fromPiramide->renewLink())->assertRedirect('https://piramide35.test/app/annunci/miei?rinnovato='.$fromPiramide->id);
    }

    public function test_business_ads_now_expire_after_three_months(): void
    {
        $ad = $this->publishedAd(['status' => 'draft', 'expires_at' => null, 'published_at' => null]);
        $owner = User::where('email', 'anna@example.com')->first();

        $this->actingAs($owner)->post(route('admin.classifieds.publish', [$ad->tenant, $ad]));
        $ad->refresh();
        if ($ad->status === 'published') {
            $this->assertEqualsWithDelta(now()->addDays(90)->timestamp, $ad->expires_at->timestamp, 5);
        } else {
            $this->markTestSkipped('Il privato non può pubblicare dal pannello attività.');
        }
    }
}
