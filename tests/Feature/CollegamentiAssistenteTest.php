<?php

namespace Tests\Feature;

use App\Models\Operatore\Operatore;
use App\Models\Operatore\OperatoreApprovazione;
use App\Models\Operatore\OperatoreToken;
use App\Models\Promo;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Pezzo 5: «Collega il tuo assistente IA» — chiave del titolare solo per la sua attività, solo bozze, approva lui, revoca subito. */
class CollegamentiAssistenteTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;

    private User $titolare;

    protected function setUp(): void
    {
        parent::setUp();
        $this->tenant = Tenant::create(['name' => 'Panificio Prova', 'type' => 'azienda', 'slug' => 'panificio-prova']);
        $this->titolare = User::factory()->create();
        $this->tenant->users()->attach($this->titolare->id, ['role' => 'owner']);
    }

    private function creaChiave(array $scope = ['attivita:leggi', 'promo:leggi', 'promo:bozza']): string
    {
        $html = $this->actingAs($this->titolare)->post(route('admin.collegamenti.crea', $this->tenant), [
            'nome' => 'Il mio assistente', 'giorni' => 30, 'scope' => $scope, 'capito' => '1',
        ])->assertOk()->assertSee('Copiala adesso')->getContent();
        preg_match('/inm35op_[A-Za-z0-9]{48}/', $html, $m);
        $this->assertNotEmpty($m);

        return $m[0];
    }

    private function api(string $chiaro): static
    {
        return $this->withHeaders(['Authorization' => 'Bearer '.$chiaro, 'Accept' => 'application/json']);
    }

    public function test_la_pagina_spiega_cosa_puo_e_non_puo_fare(): void
    {
        $this->actingAs($this->titolare)->get(route('admin.collegamenti.show', $this->tenant))->assertOk()
            ->assertSee('Collega il tuo assistente IA')->assertSee('Per esperti')
            ->assertSee('Max Junior è la strada consigliata')->assertSee('scrivere ai tuoi clienti');
        $this->actingAs($this->titolare)->get(route('admin.profile.edit', $this->tenant))->assertSee(route('admin.collegamenti.show', $this->tenant));
    }

    public function test_la_chiave_vede_solo_la_sua_attivita_senza_consenso_e_senza_ticket(): void
    {
        Tenant::create(['name' => 'Altra', 'type' => 'azienda', 'slug' => 'altra-attivita']);
        $chiaro = $this->creaChiave();
        $token = OperatoreToken::latest('id')->first();
        $this->assertSame([$this->tenant->id], $token->tenant_ids);
        $this->assertNotContains('ticket:leggi', $token->scope);
        $this->assertContains('approvazioni:richiedi', $token->scope);

        $this->api($chiaro)->getJson('/api/operatore/v1/attivita')->assertOk()
            ->assertSee('panificio-prova')->assertDontSee('altra-attivita');
        $this->api($chiaro)->getJson('/api/operatore/v1/attivita/altra-attivita')->assertNotFound();
        $this->api($chiaro)->getJson('/api/operatore/v1/ticket')->assertForbidden();

        // Anche se nel database qualcuno aggiungesse un permesso o un'altra attività, la chiave del titolare resta limitata.
        $token->update(['scope' => array_merge($token->scope, ['ticket:leggi']), 'tenant_ids' => [$this->tenant->id, 999]]);
        $this->api($chiaro)->getJson('/api/operatore/v1/ticket')->assertForbidden();
    }

    public function test_la_bozza_la_approva_il_titolare_e_non_consuma_token(): void
    {
        $chiaro = $this->creaChiave();
        $promo = $this->api($chiaro)->withHeader('Idempotency-Key', 'c-1')
            ->postJson('/api/operatore/v1/attivita/panificio-prova/promo', ['titolo' => 'Pane di grano duro', 'token_stima' => 50])
            ->assertStatus(201)->assertJsonMissingPath('token')->json();
        $this->api($chiaro)->withHeader('Idempotency-Key', 'c-2')
            ->postJson('/api/operatore/v1/approvazioni', ['tipo' => 'promo', 'attivita' => 'panificio-prova', 'oggetto_id' => $promo['id']])
            ->assertStatus(201);
        $this->assertTrue(Promo::find($promo['id'])->isDraft());

        $a = OperatoreApprovazione::latest('id')->first();
        $this->actingAs($this->titolare)->get(route('admin.collegamenti.show', $this->tenant))->assertSee('Pane di grano duro')->assertSee('Approva e pubblica');
        $this->actingAs($this->titolare)->post(route('admin.collegamenti.approva', [$this->tenant, $a]))->assertSessionHasNoErrors();
        $this->assertSame('approvata', $a->fresh()->stato);
        $this->assertFalse(Promo::find($promo['id'])->isDraft());
    }

    public function test_revoca_immediata_e_niente_accesso_per_altri(): void
    {
        $chiaro = $this->creaChiave();
        $token = OperatoreToken::latest('id')->first();

        $estraneo = User::factory()->create();
        $this->actingAs($estraneo)->post(route('admin.collegamenti.crea', $this->tenant), ['nome' => 'x', 'giorni' => 7, 'scope' => ['attivita:leggi'], 'capito' => '1'])->assertForbidden();
        $this->actingAs($estraneo)->post(route('admin.collegamenti.revoca', [$this->tenant, $token]))->assertForbidden();

        $this->actingAs($this->titolare)->post(route('admin.collegamenti.revoca', [$this->tenant, $token]))->assertRedirect();
        $this->api($chiaro)->getJson('/api/operatore/v1/me')->assertStatus(401)->assertJsonPath('error.code', 'token_revocato');
    }

    public function test_senza_spunta_niente_chiave_e_massimo_tre(): void
    {
        $this->actingAs($this->titolare)->post(route('admin.collegamenti.crea', $this->tenant), ['nome' => 'x', 'giorni' => 30, 'scope' => ['attivita:leggi']])->assertSessionHasErrors('capito');
        $this->creaChiave();
        $this->creaChiave();
        $this->creaChiave();
        $this->actingAs($this->titolare)->post(route('admin.collegamenti.crea', $this->tenant), ['nome' => 'x', 'giorni' => 30, 'scope' => ['attivita:leggi'], 'capito' => '1'])->assertSessionHasErrors('nome');
        $this->assertSame(1, Operatore::where('tenant_id', $this->tenant->id)->count());
    }

    public function test_super_admin_crea_la_chiave_per_un_attivita_ma_approva_il_titolare(): void
    {
        // bug 24/12/2026: a Max (Super Admin) la pagina diceva «crea una chiave qui sotto» ma il modulo non c'era
        $max = User::factory()->create(['is_super_admin' => true]);
        $this->actingAs($max)->get(route('admin.collegamenti.show', $this->tenant))->assertOk()
            ->assertSee('Crea la chiave')->assertSee('Le bozze le approva il titolare')
            ->assertSee('value="prodotti:bozza" checked', false)->assertSee('value="richieste:aggiorna" checked', false);
        $html = $this->actingAs($max)->post(route('admin.collegamenti.crea', $this->tenant), [
            'nome' => 'Junior Beauty', 'giorni' => 30, 'scope' => ['attivita:leggi', 'promo:bozza', 'prodotti:bozza', 'richieste:leggi', 'richieste:aggiorna'], 'capito' => '1',
        ])->assertOk()->assertSee('Copiala adesso')->getContent();
        preg_match('/inm35op_[A-Za-z0-9]{48}/', $html, $m);
        $token = OperatoreToken::latest('id')->first();
        $this->assertSame([$this->tenant->id], $token->tenant_ids);
        $this->assertContains('approvazioni:richiedi', $token->scope);
        $this->assertContains('prodotti:bozza', $token->scope);

        // la bozza arriva, ma la approva solo il titolare
        $promo = $this->api($m[0])->withHeaders(['Idempotency-Key' => 'sa1'])->postJson('/api/operatore/v1/attivita/panificio-prova/promo', ['titolo' => 'Pane di Natale'])->assertStatus(201)->json('id');
        $this->api($m[0])->withHeaders(['Idempotency-Key' => 'sa2'])->postJson('/api/operatore/v1/approvazioni', ['tipo' => 'promo', 'attivita' => 'panificio-prova', 'oggetto_id' => $promo])->assertStatus(201);
        $id = OperatoreApprovazione::latest('id')->value('id');
        $this->actingAs($max)->get(route('admin.collegamenti.show', $this->tenant))->assertSee('La decide il titolare');
        $this->actingAs($max)->post(route('admin.collegamenti.approva', [$this->tenant, $id]))->assertForbidden();
        $this->actingAs($this->titolare)->post(route('admin.collegamenti.approva', [$this->tenant, $id]))->assertRedirect();
        $this->assertSame('approvata', OperatoreApprovazione::find($id)->stato);

        // chi non è né titolare né Max non vede il modulo
        $this->actingAs(User::factory()->create())->get(route('admin.collegamenti.show', $this->tenant))->assertDontSee('Crea la chiave');
    }
}
