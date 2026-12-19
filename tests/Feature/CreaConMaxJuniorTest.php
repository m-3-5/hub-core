<?php

namespace Tests\Feature;

use App\Models\Operatore\Operatore;
use App\Models\Operatore\OperatoreApprovazione;
use App\Models\Operatore\OperatoreConsenso;
use App\Models\Operatore\OperatoreToken;
use App\Models\Promo;
use App\Models\RichiestaMaxJunior;
use App\Models\Tenant;
use App\Models\Ticket;
use App\Models\User;
use App\Support\TokenMaxJunior;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/** «Crea con Max Junior», Aiuto e assistenza, chiave che segue i consensi, lingua e conferma prezzo (Max e Max Junior 19/12/2026). */
class CreaConMaxJuniorTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $t;

    private User $u;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        config(['services.hub_billing.pay_per_use.enabled' => true]);
        $this->t = Tenant::create(['name' => 'Forno Prova', 'type' => 'azienda', 'slug' => 'forno-prova']);
        $this->t->forceFill(['guest_verified_at' => now(), 'settings' => ['ppu_credit' => ['cents' => 1500, 'gift' => true]]])->save();
        $this->u = User::factory()->create();
        $this->t->users()->attach($this->u->id, ['role' => 'owner']);
    }

    private function consenso(): void
    {
        OperatoreConsenso::create(['tenant_id' => $this->t->id, 'user_id' => $this->u->id, 'nome_titolare' => 'Mario Prova', 'versione' => OperatoreConsenso::VERSIONE, 'lingua' => 'it', 'testo' => 'x', 'accettato_il' => now()]);
    }

    public function test_aiuto_e_assistenza_si_apre_dal_menu_senza_403(): void
    {
        $this->actingAs($this->u)->get(route('admin.aiuto.show', $this->t).'?lingua=it')->assertOk()
            ->assertSee('Aiuto e assistenza')->assertSee('Scrivi a Max')->assertSee('Attiva Max Junior');
        $this->actingAs($this->u)->get(route('admin.promos.index', $this->t).'?lingua=it')->assertOk()
            ->assertSee(route('admin.aiuto.show', $this->t), false)->assertSee('Crea con Max Junior')->assertSee('id="mj-crea"', false);
    }

    public function test_con_consenso_e_token_c_e_solo_max_junior_e_la_richiesta_arriva(): void
    {
        $this->consenso();
        $this->actingAs($this->u)->get(route('app.home', $this->t).'?lingua=it')->assertOk()
            ->assertSee('Crea con Max Junior')->assertDontSee('id="max-fab"', false);

        $this->actingAs($this->u)->post(route('admin.aiuto.richiesta', $this->t), ['tipo' => 'promo', 'testo' => 'Promo sul pane di grano duro'])
            ->assertSessionHas('success');
        $this->assertSame(1, RichiestaMaxJunior::where('tenant_id', $this->t->id)->where('stato', 'nuova')->count());
        $this->assertSame(0, Ticket::count());
    }

    public function test_token_finiti_torna_max_automatico_e_il_messaggio_va_a_max(): void
    {
        $this->consenso();
        TokenMaxJunior::assicuraRegalo($this->t);
        TokenMaxJunior::scala($this->t, TokenMaxJunior::saldo($this->t)['totale'], 'prova');
        $this->assertSame(1, Ticket::where('context_type', 'max-junior-token')->count()); // avviso a Max una volta

        $this->actingAs($this->u)->get(route('app.home', $this->t).'?lingua=it')->assertOk()->assertSee('id="max-fab"', false);
        $this->actingAs($this->u)->get(route('admin.aiuto.show', $this->t).'?lingua=it')->assertSee('Token di Max Junior finiti')->assertSee('Crea una promo da solo');

        $this->actingAs($this->u)->post(route('admin.aiuto.richiesta', $this->t), ['tipo' => 'sito', 'testo' => 'Mi serve una mano col sito']);
        $this->assertSame(0, RichiestaMaxJunior::count());
        $this->assertSame(1, Ticket::where('context_type', 'max-junior')->count());
    }

    public function test_la_chiave_che_segue_i_consensi_vede_chi_attiva_e_perde_chi_revoca(): void
    {
        $op = Operatore::create(['nome' => 'Max Junior']);
        [$token, $chiaro] = OperatoreToken::emetti($op, 'MJ', ['attivita:leggi', 'approvazioni:leggi'], [999], 30);
        $max = User::factory()->create(['is_super_admin' => true]);
        $this->actingAs($max)->post(route('admin.operatori.segui', $token))->assertSessionHas('success');
        $this->assertTrue($token->fresh()->segueConsensi());
        $api = fn () => $this->withHeaders(['Authorization' => 'Bearer '.$chiaro, 'Accept' => 'application/json']);

        $api()->getJson('/api/operatore/v1/attivita/forno-prova')->assertNotFound();
        $this->consenso();
        RichiestaMaxJunior::create(['tenant_id' => $this->t->id, 'tipo' => 'promo', 'testo' => 'Promo pane', 'stato' => 'nuova']);
        $api()->getJson('/api/operatore/v1/attivita/forno-prova')->assertOk();
        $r = $api()->getJson('/api/operatore/v1/richieste')->assertOk()->assertJsonPath('data.0.testo', 'Promo pane')->json('data.0');
        $api()->withHeader('Idempotency-Key', 'r1')->patchJson('/api/operatore/v1/richieste/'.$r['id'], ['stato' => 'in_lavoro'])->assertOk()->assertJsonPath('stato', 'in_lavoro');

        OperatoreConsenso::revoca($this->t->id, null);
        $api()->getJson('/api/operatore/v1/attivita/forno-prova')->assertNotFound();
        $api()->getJson('/api/operatore/v1/richieste')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_il_titolare_approva_la_bozza_di_max_junior(): void
    {
        $this->consenso();
        $op = Operatore::create(['nome' => 'Max Junior']);
        $promo = Promo::create(['tenant_id' => $this->t->id, 'title' => 'Pane caldo', 'slug' => 'pane-caldo', 'status' => 'draft']);
        $a = OperatoreApprovazione::create(['tenant_id' => $this->t->id, 'operatore_id' => $op->id, 'tipo' => 'promo', 'oggetto_id' => $promo->id, 'stato' => 'in_attesa']);

        $this->actingAs($this->u)->get(route('admin.aiuto.show', $this->t).'?lingua=it')->assertSee('Pane caldo')->assertSee('data-conferma="Pubblicare costa', false);
        $this->actingAs($this->u)->post(route('admin.aiuto.approva', [$this->t, $a]))->assertSessionHasNoErrors();
        $this->assertSame('approvata', $a->fresh()->stato);
        $this->assertFalse($promo->fresh()->isDraft());
    }

    public function test_un_account_vero_non_prende_la_lingua_dal_cookie_rimasto(): void
    {
        $this->actingAs($this->u)->withCookie('inm35_lingua', 'fr')->get(route('app.home', $this->t))->assertOk()->assertSee('<html lang="it"', false);
    }
}
