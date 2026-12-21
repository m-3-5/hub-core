<?php

namespace Tests\Feature;

use App\Models\Operatore\Operatore;
use App\Models\Operatore\OperatoreConsenso;
use App\Models\Operatore\OperatoreToken;
use App\Models\Tenant;
use App\Models\User;
use App\Support\TokenMaxJunior;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Token Max Junior (Max 19/12/2026): saldo separato, regalo 100 per 90 giorni, si scala alla consegna, mai sotto zero. */
class TokenMaxJuniorTest extends TestCase
{
    use RefreshDatabase;

    private function tenant(bool $verificata = true): Tenant
    {
        return Tenant::create(['name' => 'Prova Token', 'slug' => 'prova-max-junior', 'type' => 'azienda', 'guest_verified_at' => $verificata ? now() : null]);
    }

    public function test_il_regalo_arriva_una_volta_solo_alle_attivita_verificate_e_scade_dopo_90_giorni(): void
    {
        $ospite = Tenant::create(['name' => 'Ospite', 'slug' => 'ospite', 'type' => 'azienda', 'guest_verified_at' => null]);
        TokenMaxJunior::assicuraRegalo($ospite);
        $this->assertSame(0, TokenMaxJunior::saldo($ospite)['totale']);

        $t = $this->tenant();
        TokenMaxJunior::assicuraRegalo($t);
        TokenMaxJunior::assicuraRegalo($t);
        $this->assertSame(100, TokenMaxJunior::saldo($t)['totale']);

        $this->travel(91)->days();
        $this->assertSame(0, TokenMaxJunior::saldo($t)['totale']);
        TokenMaxJunior::assicuraRegalo($t);
        $this->assertSame(0, TokenMaxJunior::saldo($t)['totale'], 'il regalo non si ripete');
    }

    public function test_si_usa_prima_il_regalo_i_pagati_non_scadono_e_mai_sotto_zero(): void
    {
        $t = $this->tenant();
        TokenMaxJunior::assicuraRegalo($t);
        \App\Models\TokenMaxJunior::create(['tenant_id' => $t->id, 'tipo' => 'ricarica', 'token' => 220, 'descrizione' => 'prova']);

        $this->assertTrue(TokenMaxJunior::scala($t, 150, 'Bozza'));
        $s = TokenMaxJunior::saldo($t);
        $this->assertSame([0, 170, 170], [$s['regalo'], $s['pagati'], $s['totale']]);

        $this->assertFalse(TokenMaxJunior::scala($t, 171, 'Troppo'));
        $this->assertSame(170, TokenMaxJunior::saldo($t)['totale']);

        $this->travel(200)->days();
        $this->assertSame(170, TokenMaxJunior::saldo($t)['totale']);
    }

    public function test_l_api_chiede_stima_e_tetto_scala_alla_consegna_e_si_ferma_se_non_bastano(): void
    {
        $t = $this->tenant();
        OperatoreConsenso::create(['tenant_id' => $t->id, 'nome_titolare' => 'Prova', 'versione' => OperatoreConsenso::VERSIONE, 'lingua' => 'it', 'testo' => 'prova', 'prova' => true, 'accettato_il' => now()]);
        [, $chiaro] = OperatoreToken::emetti(Operatore::create(['nome' => 'Max Junior']), 'Prova', OperatoreToken::SCOPE, [$t->id], 90);
        $api = fn () => $this->withHeaders(['Authorization' => 'Bearer '.$chiaro, 'Accept' => 'application/json', 'Idempotency-Key' => (string) \Illuminate\Support\Str::uuid()]);

        $api()->getJson('/api/operatore/v1/attivita/prova-max-junior')->assertOk()->assertJsonPath('token_max_junior', 100);

        $api()->postJson('/api/operatore/v1/attivita/prova-max-junior/promo', ['titolo' => 'Pane caldo', 'token_stima' => 30, 'token_tetto' => 40, 'token_usati' => 25])
            ->assertStatus(201)->assertJsonPath('token.scalati', 25)->assertJsonPath('token.saldo', 75);

        $api()->postJson('/api/operatore/v1/attivita/prova-max-junior/promo', ['titolo' => 'Troppo grande', 'token_stima' => 50, 'token_tetto' => 80])
            ->assertStatus(402)->assertJsonPath('error.code', 'token_finiti');
        $this->assertSame(1, $t->promos()->count(), 'senza token non si crea niente');

        // senza stima funziona come prima: niente scalato
        $api()->postJson('/api/operatore/v1/attivita/prova-max-junior/promo', ['titolo' => 'Come prima'])->assertStatus(201)->assertJsonMissingPath('token');
        $this->assertSame(75, TokenMaxJunior::saldo($t)['totale']);
    }

    public function test_in_pagamenti_ci_sono_due_saldi_separati_e_le_ricariche_token_non_si_vendono(): void
    {
        config(['services.hub_billing.pay_per_use.enabled' => true]);
        $t = $this->tenant();
        $u = User::factory()->create();
        $u->tenants()->attach($t, ['role' => 'admin']);

        $this->actingAs($u)->get(route('admin.credit.show', $t).'?lingua=it')->assertOk()
            ->assertSee('Credito € per pubblicare')
            ->assertSee('Token Max Junior per farti aiutare')
            ->assertSee('100 in regalo, scadono il', false)
            ->assertSee('consigliata')
            ->assertSee('Le ricariche dei token si apriranno dopo la verifica di IVA e fatturazione')
            ->assertSee('I 15 € in regalo non scadono.');
    }

    public function test_il_cerchio_intorno_all_avatar_si_riempie_con_i_token_usati(): void
    {
        $t = $this->tenant();
        $user = User::factory()->create();
        $user->tenants()->attach($t, ['role' => 'admin']);

        // la prima volta arriva il regalo: cerchio vuoto, 100 su 100, con la scadenza
        $this->actingAs($user)->get(route('app.home', $t))->assertOk()
            ->assertSee('--ct-usato: 0', false)->assertSee('100 <small>/ 100</small>', false)
            ->assertSee('scadono il '.now()->addDays(90)->timezone(config('app.timezone'))->format('d/m/Y'));

        \App\Models\TokenMaxJunior::create(['tenant_id' => $t->id, 'tipo' => 'ricarica', 'token' => 100, 'descrizione' => 'prova']);
        TokenMaxJunior::scala($t, 150, 'Bozza');
        $c = TokenMaxJunior::cerchio($t);
        $this->assertSame([200, 50, 75, 0, 50], [$c['capienza'], $c['restano'], $c['usati_pct'], $c['regalo'], $c['pagati']]);

        TokenMaxJunior::scala($t, 50, 'Bozza');
        $this->get(route('app.home', $t))->assertOk()->assertSee('ct--finiti', false)->assertSee('Token finiti');
    }

    public function test_senza_token_niente_cerchio(): void
    {
        $ospite = $this->tenant(false);
        $this->assertNull(TokenMaxJunior::cerchio($ospite));
    }
}
