<?php

namespace Tests\Feature;

use App\Models\ChatJuniorMessaggio;
use App\Models\Operatore\Operatore;
use App\Models\Operatore\OperatoreApprovazione;
use App\Models\Operatore\OperatoreConsenso;
use App\Models\Operatore\OperatoreToken;
use App\Models\Promo;
use App\Models\RichiestaMaxJunior;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use M35\HubPayments\Models\PayableService;
use M35\HubSitebuilder\Models\GeneratedSite;
use Tests\TestCase;

/** Max Junior manda foto e logo nelle bozze (20/12/2026): controllate, in WebP, online solo col sì. */
class ImmaginiBozzeTest extends TestCase
{
    use RefreshDatabase;

    /** Attività verificata: riceve i token di benvenuto di Max Junior (con zero token niente bozze, 20/12/2026). */
    private static function verificata(array $dati): Tenant
    {
        $t = Tenant::create($dati);
        $t->forceFill(['guest_verified_at' => now()])->save();

        return $t;
    }

    private Tenant $t;

    private string $chiaro;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.hub_billing.pay_per_use.enabled' => true]);
        Storage::fake('public');
        Notification::fake();
        $this->t = self::verificata(['name' => 'Oggetti fatti a mano', 'type' => 'azienda', 'slug' => 'oggetti-fatti-a-mano']);
        OperatoreConsenso::create(['tenant_id' => $this->t->id, 'nome_titolare' => 'Prova', 'versione' => OperatoreConsenso::VERSIONE, 'lingua' => 'it', 'testo' => 'x', 'prova' => true, 'accettato_il' => now()]);
        $op = Operatore::create(['nome' => 'Max Junior']);
        [, $this->chiaro] = OperatoreToken::emetti($op, 'Muse', OperatoreToken::SCOPE, [OperatoreToken::TUTTE_COL_CONSENSO], 90);
    }

    private function png(int $w = 400, int $h = 300): string
    {
        $im = imagecreatetruecolor($w, $h);
        imagefill($im, 0, 0, imagecolorallocate($im, 200, 80, 40));
        ob_start();
        imagepng($im);
        imagedestroy($im);

        return base64_encode((string) ob_get_clean());
    }

    private function api(string $chiave): static
    {
        $this->app['auth']->forgetGuards();

        return $this->withHeaders(['Authorization' => 'Bearer '.$this->chiaro, 'Accept' => 'application/json', 'Idempotency-Key' => $chiave]);
    }

    public function test_promo_con_immagine_in_base64_e_immagini_sbagliate_rifiutate(): void
    {
        $r = $this->api('p1')->postJson('/api/operatore/v1/attivita/oggetti-fatti-a-mano/promo', [
            'titolo' => 'Sottovasi a uncinetto', 'immagine_base64' => 'data:image/png;base64,'.$this->png(),
        ])->assertStatus(201);
        $promo = Promo::find($r->json('id'));
        $this->assertStringEndsWith('.webp', $promo->image_path);
        Storage::disk('public')->assertExists($promo->image_path);
        $r->assertJsonPath('immagine_url', $promo->imageUrl());

        $this->api('p2')->postJson('/api/operatore/v1/attivita/oggetti-fatti-a-mano/promo', ['titolo' => 'Piccola', 'immagine_base64' => $this->png(100, 100)])
            ->assertStatus(422)->assertJsonPath('error.code', 'immagine_non_valida');
        $this->api('p3')->postJson('/api/operatore/v1/attivita/oggetti-fatti-a-mano/promo', ['titolo' => 'Non immagine', 'immagine_base64' => base64_encode('<?php echo 1;')])
            ->assertStatus(422)->assertJsonPath('error.code', 'immagine_non_valida');
        $this->assertSame(1, Promo::count()); // niente promo a metà

        // la bozza si può cambiare con un'altra immagine
        $this->api('p4')->patchJson('/api/operatore/v1/attivita/oggetti-fatti-a-mano/promo/'.$promo->id, ['immagine_base64' => $this->png(600, 450)])->assertOk();
        $this->assertNotSame($promo->image_path, $promo->fresh()->image_path);
    }

    public function test_promo_con_immagine_gia_sul_sito_per_indirizzo(): void
    {
        // Max Junior 21/12/2026: aveva messo la foto sul sito e mandava immagine_url, che veniva ignorato
        Storage::disk('public')->put('sites/oggetti-fatti-a-mano/media/abc123.webp', 'x');
        $url = Storage::disk('public')->url('sites/oggetti-fatti-a-mano/media/abc123.webp');
        $r = $this->api('u1')->postJson('/api/operatore/v1/attivita/oggetti-fatti-a-mano/promo', ['titolo' => 'Con foto del sito', 'immagine_url' => $url])
            ->assertStatus(201);
        $promo = Promo::find($r->json('id'));
        $this->assertStringStartsWith('promos/oggetti-fatti-a-mano/', $promo->image_path);
        Storage::disk('public')->assertExists($promo->image_path);
        Storage::disk('public')->assertExists('sites/oggetti-fatti-a-mano/media/abc123.webp'); // copiata, l'originale resta

        // anche in PATCH; altri siti, altre attività e file che non ci sono: errore chiaro
        Storage::disk('public')->put('sites/oggetti-fatti-a-mano/media/def456.webp', 'y');
        $this->api('u2')->patchJson('/api/operatore/v1/attivita/oggetti-fatti-a-mano/promo/'.$promo->id, ['immagine_url' => Storage::disk('public')->url('sites/oggetti-fatti-a-mano/media/def456.webp')])->assertOk();
        $this->assertNotSame($promo->image_path, $promo->fresh()->image_path);
        foreach (['https://altro.example/storage/sites/oggetti-fatti-a-mano/media/abc123.webp', Storage::disk('public')->url('sites/altra-attivita/media/abc123.webp'),
            Storage::disk('public')->url('sites/oggetti-fatti-a-mano/media/manca.webp'), Storage::disk('public')->url('sites/oggetti-fatti-a-mano/../../.env')] as $i => $u) {
            $this->api('u9'.$i)->postJson('/api/operatore/v1/attivita/oggetti-fatti-a-mano/promo', ['titolo' => 'Non va bene', 'immagine_url' => $u])
                ->assertStatus(422)->assertJsonPath('error.code', 'immagine_non_valida');
        }
        $this->assertSame(1, Promo::count());
    }

    public function test_prodotto_con_foto_in_file_nasce_con_la_foto_dopo_il_si_e_si_vede_dove_si_approva_e_in_chat(): void
    {
        $this->app['auth']->forgetGuards();
        $a = $this->withHeaders(['Authorization' => 'Bearer '.$this->chiaro, 'Accept' => 'application/json', 'Idempotency-Key' => 'pr1'])
            ->post('/api/operatore/v1/attivita/oggetti-fatti-a-mano/prodotti/bozza', [
                'tipo' => 'prodotto', 'titolo' => 'Sottovaso uncinetto', 'prezzo' => '12', 'immagine' => UploadedFile::fake()->image('sottovaso.jpg', 800, 600),
            ])->assertStatus(201)->json();
        $this->assertNotNull($a['bozza']['immagine_url']);
        $this->assertSame(0, PayableService::count());

        // Il titolare la vede con la foto in «Bozze da approvare»
        $titolare = User::factory()->create();
        $this->t->users()->attach($titolare->id, ['role' => 'owner']);
        $this->actingAs($titolare)->get(route('admin.aiuto.show', $this->t))->assertOk()->assertSee($a['bozza']['immagine_url'], false);

        // Junior dice «pronta»: in chat arriva la foto
        $r = RichiestaMaxJunior::create(['tenant_id' => $this->t->id, 'tipo' => 'prodotto', 'testo' => 'Sottovaso', 'stato' => 'in_lavoro']);
        $this->api('pr2')->patchJson('/api/operatore/v1/richieste/'.$r->id, ['stato' => 'pronta', 'approvazione_id' => $a['id']])->assertOk();
        $m = ChatJuniorMessaggio::where('richiesta_id', $r->id)->latest('id')->first();
        $this->assertSame($a['id'], $m->azioni[0]['bozza']); // la scheda della bozza (21/12/2026)
        $this->actingAs($titolare)->getJson(route('admin.chat-junior.index', $this->t))
            ->assertJsonPath('messaggi.0.azioni.0.bozza.media.url', $a['bozza']['immagine_url']);

        // Col sì nasce il prodotto con la foto
        $this->actingAs(User::factory()->create(['is_super_admin' => true]))->post(route('admin.operatori.approva', $a['id']))->assertSessionHasNoErrors();
        $p = PayableService::sole();
        $this->assertSame(OperatoreApprovazione::find($a['id'])->dati['immagine_path'], $p->cover_image_path);
    }

    public function test_foto_e_logo_nella_bozza_del_sito_mai_sul_sito_online(): void
    {
        $site = GeneratedSite::create(['tenant_id' => $this->t->id, 'status' => 'draft', 'answers' => ['tagline' => 'Fatto a mano con amore']]);

        $this->api('s1')->postJson('/api/operatore/v1/attivita/oggetti-fatti-a-mano/sito/immagini', [
            'foto_base64' => [$this->png(), $this->png(500, 400)], 'logo_base64' => $this->png(300, 300),
        ])->assertOk()->assertJsonCount(2, 'foto_url')->assertJsonPath('logo_url', fn ($u) => is_string($u) && str_ends_with($u, '.webp'));
        $media = $site->fresh()->answers['media'];
        $this->assertCount(2, $media['photos']);
        Storage::disk('public')->assertExists($media['logo']);

        $this->api('s2')->postJson('/api/operatore/v1/attivita/oggetti-fatti-a-mano/sito/immagini', ['foto_base64' => array_fill(0, 7, $this->png())])
            ->assertStatus(422)->assertJsonPath('error.code', 'immagine_non_valida');
        $this->api('s3')->postJson('/api/operatore/v1/attivita/oggetti-fatti-a-mano/sito/immagini', [])->assertStatus(422);

        $site->update(['status' => 'published', 'published_at' => now()]);
        $this->api('s4')->postJson('/api/operatore/v1/attivita/oggetti-fatti-a-mano/sito/immagini', ['logo_base64' => $this->png()])
            ->assertStatus(409)->assertJsonPath('error.code', 'sito_pubblicato');
    }
}
