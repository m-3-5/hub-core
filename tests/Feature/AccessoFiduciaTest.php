<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Accesso con fiducia (segnalazioni di Max Junior, 19/12/2026): lingua, mostra password, privacy, dati M 3.5, chat che parte chiusa. */
class AccessoFiduciaTest extends TestCase
{
    use RefreshDatabase;

    public function test_l_accesso_ha_lingue_mostra_password_privacy_e_dati_della_societa(): void
    {
        $this->get(route('admin.login').'?lingua=it')->assertOk()
            ->assertSee('Ciao! Entra e ti aiuto io.')
            ->assertDontSee('Bentornato')
            ->assertSee('class="ui-lang-row"', false)
            ->assertSee('class="pw-eye"', false)
            ->assertSee(route('privacy'), false)
            ->assertSee('M 3.5 S.R.L.')->assertSee('01999520768')
            ->assertSee('Entri col cellulare e non ricordi la password?');
    }

    public function test_l_accesso_in_francese_e_tutto_in_francese(): void
    {
        $this->get(route('admin.login').'?lingua=fr')->assertOk()
            ->assertSee('Bonjour ! Connectez-vous, je vous aide.')
            ->assertSee('Afficher')
            ->assertDontSee('Entri col cellulare');
    }

    public function test_la_chat_pubblica_parte_sempre_chiusa(): void
    {
        $html = $this->get('/?lingua=it')->assertOk()->assertSee('pmax-fab__txt', false)->getContent();
        $this->assertStringNotContainsString('setTimeout(open', $html);
        $this->assertStringContainsString('class="pmax-panel" id="pmax-panel" role="dialog" aria-label="Chat con Max Junior" hidden', $html);
    }
}
