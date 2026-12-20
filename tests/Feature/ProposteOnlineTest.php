<?php

namespace Tests\Feature;

use App\Models\Operatore\Operatore;
use App\Models\Operatore\OperatoreApprovazione;
use App\Models\Operatore\OperatoreConsenso;
use App\Models\Operatore\OperatoreToken;
use App\Models\Promo;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use M35\HubSitebuilder\Models\GeneratedSite;
use Tests\TestCase;

/** Versione migliorata di promo e sito già online (20/12/2026): a parte fino al sì, la vecchia salvata, «Torna a prima». */
class ProposteOnlineTest extends TestCase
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

    private User $titolare;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        Notification::fake();
        $this->t = self::verificata(['name' => 'Oggetti fatti a mano', 'type' => 'azienda', 'slug' => 'oggetti-fatti-a-mano']);
        OperatoreConsenso::create(['tenant_id' => $this->t->id, 'nome_titolare' => 'Prova', 'versione' => OperatoreConsenso::VERSIONE, 'lingua' => 'it', 'testo' => 'x', 'prova' => true, 'accettato_il' => now()]);
        $op = Operatore::create(['nome' => 'Max Junior']);
        [, $this->chiaro] = OperatoreToken::emetti($op, 'Muse', OperatoreToken::SCOPE, [OperatoreToken::TUTTE_COL_CONSENSO], 90);
        $this->titolare = User::factory()->create();
        $this->t->users()->attach($this->titolare->id, ['role' => 'owner']);
    }

    private function api(string $chiave): static
    {
        $this->app['auth']->forgetGuards();

        return $this->withHeaders(['Authorization' => 'Bearer '.$this->chiaro, 'Accept' => 'application/json', 'Idempotency-Key' => $chiave]);
    }

    private function png(): string
    {
        $im = imagecreatetruecolor(400, 300);
        ob_start();
        imagepng($im);

        return base64_encode((string) ob_get_clean());
    }

    public function test_promo_online_migliorata_solo_col_si_senza_doppioni_e_si_torna_a_prima(): void
    {
        $promo = $this->t->promos()->create(['title' => 'Sottovasi', 'slug' => 'sottovasi', 'description' => 'Fatti a mano.', 'status' => 'published', 'offers' => [], 'always_active' => true, 'published_at' => now()]);

        $r = $this->api('a1')->postJson("/api/operatore/v1/attivita/oggetti-fatti-a-mano/promo/{$promo->id}/proposta", [
            'titolo' => 'Sottovasi a uncinetto, colori a scelta', 'immagine_base64' => $this->png(), 'nota' => 'Titolo più chiaro',
        ])->assertStatus(201)->assertJsonPath('tipo', 'promo_modifica');
        $this->assertSame('Sottovasi', $promo->fresh()->title); // online non cambia niente

        // Seconda chiamata: aggiorna la stessa proposta, niente doppioni
        $this->api('a2')->postJson("/api/operatore/v1/attivita/oggetti-fatti-a-mano/promo/{$promo->id}/proposta", ['descrizione' => 'Cotone, 12 cm, fatti a mano a Senise.'])
            ->assertOk()->assertJsonPath('id', $r->json('id'));
        $this->assertSame(1, OperatoreApprovazione::where('tipo', 'promo_modifica')->count());
        $a = OperatoreApprovazione::find($r->json('id'));
        $this->assertSame(['titolo', 'immagine', 'descrizione'], array_keys($a->dati['dopo']));

        // Il titolare vede prima/dopo
        $this->actingAs($this->titolare)->get(route('admin.aiuto.show', $this->t))->assertOk()
            ->assertSee('Adesso online')->assertSee('Proposta di Junior')->assertSee('Sottovasi a uncinetto, colori a scelta')->assertSee('Sì, metti la nuova');

        // Sì: la nuova va online, la vecchia è salvata
        $this->actingAs($this->titolare)->post(route('admin.aiuto.approva', [$this->t, $a]))->assertSessionHasNoErrors();
        $promo->refresh();
        $this->assertSame('Sottovasi a uncinetto, colori a scelta', $promo->title);
        $this->assertSame('Cotone, 12 cm, fatti a mano a Senise.', $promo->description);
        $this->assertNotNull($promo->image_path);
        $this->assertSame('Sottovasi', $a->fresh()->dati['prima']['titolo']);

        // Torna a prima
        $this->actingAs($this->titolare)->get(route('admin.aiuto.show', $this->t))->assertSee('Torna a prima');
        $this->actingAs($this->titolare)->post(route('admin.aiuto.ripristina', [$this->t, $a]))->assertSessionHasNoErrors();
        $promo->refresh();
        $this->assertSame('Sottovasi', $promo->title);
        $this->assertSame('Fatti a mano.', $promo->description);
        $this->assertNull($promo->image_path);
        // Una volta sola
        $this->actingAs($this->titolare)->post(route('admin.aiuto.ripristina', [$this->t, $a]))->assertSessionHasErrors('approva');

        // Bozza: si usa PATCH, non la proposta
        $bozza = $this->t->promos()->create(['title' => 'Bozza', 'slug' => 'bozza', 'status' => 'draft', 'offers' => []]);
        $this->api('a3')->postJson("/api/operatore/v1/attivita/oggetti-fatti-a-mano/promo/{$bozza->id}/proposta", ['titolo' => 'Nuovo'])
            ->assertStatus(409)->assertJsonPath('error.code', 'promo_bozza');
    }

    public function test_sito_online_migliorato_rifiuto_tiene_il_vecchio_e_il_si_salva_la_versione_di_prima(): void
    {
        $site = GeneratedSite::create(['tenant_id' => $this->t->id, 'status' => 'published', 'published_at' => now(), 'answers' => [
            'tagline' => 'Fatto a mano', 'extra' => 'Siamo a Senise.', 'services' => [['name' => 'Uncinetto', 'line' => '', 'icon' => '🧶']], 'media' => ['logo' => null, 'photos' => []],
        ]]);

        $r = $this->api('s1')->postJson('/api/operatore/v1/attivita/oggetti-fatti-a-mano/sito/proposta', [
            'tagline' => 'Sottovasi e centrini fatti a mano a Senise', 'foto_base64' => [$this->png()],
        ])->assertStatus(201)->assertJsonPath('proposta.cambi.0.campo', 'tagline');
        $this->assertSame('Fatto a mano', $site->fresh()->answers['tagline']);

        // No: resta il vecchio
        $a = OperatoreApprovazione::find($r->json('id'));
        $this->actingAs($this->titolare)->post(route('admin.aiuto.rifiuta', [$this->t, $a]))->assertSessionHasNoErrors();
        $this->assertSame('Fatto a mano', $site->fresh()->answers['tagline']);

        // Nuova proposta, Max approva dal suo pannello
        $r = $this->api('s2')->postJson('/api/operatore/v1/attivita/oggetti-fatti-a-mano/sito/proposta', ['tagline' => 'Sottovasi e centrini fatti a mano', 'chi_siamo' => 'Lavoriamo a uncinetto dal 1990.'])->assertStatus(201);
        $max = User::factory()->create(['is_super_admin' => true]);
        $this->actingAs($max)->get(route('admin.operatori.approvazioni'))->assertOk()->assertSee('Sito migliorato')->assertSee('Lavoriamo a uncinetto dal 1990.');
        $this->actingAs($max)->post(route('admin.operatori.approva', $r->json('id')))->assertSessionHasNoErrors();
        $answers = $site->fresh()->answers;
        $this->assertSame('Sottovasi e centrini fatti a mano', $answers['tagline']);
        $this->assertSame('Lavoriamo a uncinetto dal 1990.', $answers['extra']);
        $this->assertSame('🧶', $answers['services'][0]['icon']); // quello non toccato resta

        $this->actingAs($max)->post(route('admin.operatori.ripristina', $r->json('id')))->assertSessionHasNoErrors();
        $this->assertSame('Fatto a mano', $site->fresh()->answers['tagline']);
        $this->assertSame('Siamo a Senise.', $site->fresh()->answers['extra']);

        // Sito ancora in bozza: si usa PATCH /sito/bozza
        $site->update(['status' => 'draft', 'published_at' => null]);
        $this->api('s3')->postJson('/api/operatore/v1/attivita/oggetti-fatti-a-mano/sito/proposta', ['tagline' => 'Altro'])->assertStatus(409)->assertJsonPath('error.code', 'sito_bozza');
        $this->api('s4')->postJson('/api/operatore/v1/attivita/oggetti-fatti-a-mano/sito/proposta', [])->assertStatus(409);
    }

    public function test_un_altra_attivita_non_puo_tornare_a_prima(): void
    {
        $promo = $this->t->promos()->create(['title' => 'Sottovasi', 'slug' => 'sottovasi', 'status' => 'published', 'offers' => [], 'always_active' => true, 'published_at' => now()]);
        $id = $this->api('x1')->postJson("/api/operatore/v1/attivita/oggetti-fatti-a-mano/promo/{$promo->id}/proposta", ['titolo' => 'Nuovo titolo'])->json('id');
        $this->actingAs($this->titolare)->post(route('admin.aiuto.approva', [$this->t, $id]));

        $altro = self::verificata(['name' => 'Altro', 'type' => 'azienda', 'slug' => 'altro']);
        $u = User::factory()->create();
        $altro->users()->attach($u->id, ['role' => 'owner']);
        $this->actingAs($u)->post(route('admin.aiuto.ripristina', [$altro, $id]))->assertNotFound();
        $this->assertSame('Nuovo titolo', $promo->fresh()->title);
    }
}
