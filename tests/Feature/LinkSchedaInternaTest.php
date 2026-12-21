<?php

namespace Tests\Feature;

use App\Http\Controllers\RegistrationController;
use App\Support\LinkEsterno;
use App\Support\RicercaLocale;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Max 21/12/2026: il nome porta alla scheda dentro inm35.it; il tasto per uscire dice dove va (Sito ufficiale, Facebook…). */
class LinkSchedaInternaTest extends TestCase
{
    use RefreshDatabase;

    public function test_il_tasto_esterno_dice_se_e_un_sito_o_un_social(): void
    {
        $this->assertSame('sito', LinkEsterno::tipo('https://piramide35.com')['tipo']);
        $this->assertSame('Facebook', LinkEsterno::tipo('https://www.facebook.com/m35srl')['nome']);
        $this->assertSame('Instagram', LinkEsterno::tipo('https://instagram.com/x')['nome']);
        $this->assertNull(LinkEsterno::tipo('javascript:alert(1)'));
        $this->assertNull(LinkEsterno::tipo(null));
        // Un indirizzo di inm35.it non è esterno
        $this->assertNull(LinkEsterno::tipo(rtrim(config('app.url'), '/').'/p/qualcuno'));

        $tasto = LinkEsterno::tasto('https://piramide35.com');
        $this->assertStringContainsString('Sito ufficiale ↗', $tasto);
        $this->assertStringContainsString('target="_blank"', $tasto);
        $this->assertStringContainsString('rel="noopener nofollow"', $tasto);
        $this->assertStringContainsString('Facebook ↗', LinkEsterno::tasto('https://facebook.com/x'));
        $this->assertStringContainsString('border-radius:50%', LinkEsterno::tasto('https://facebook.com/x'));
    }

    public function test_m35_col_sito_esterno_porta_alla_sua_pagina_su_inm35(): void
    {
        [$tenant] = RegistrationController::createAccount('azienda', 'M 3.5 S.R.L.', 'M 3.5 S.R.L.', 'm35@example.com', null, null, 'test');
        $tenant->update(['comune' => 'Senise', 'website' => 'https://piramide35.com', 'settore' => 'Impianti elettrici', 'cosa_facciamo' => 'impianti elettrici']);
        $tenant = $tenant->fresh();

        $this->assertSame(route('promo.archive', $tenant), RicercaLocale::link($tenant));

        $r = RicercaLocale::cerca('elettricista', 'Senise');
        $at = $r['attivita'][0] ?? [];
        $this->assertSame(route('promo.archive', $tenant), $at['link'] ?? null);
        $this->assertSame(route('promo.archive', $tenant), $at['scheda'] ?? null);
        $this->assertSame('https://piramide35.com', $at['sito'] ?? null);

        // La pagina delle promo ha il tasto per uscire
        $this->get(route('promo.archive', $tenant))->assertOk()
            ->assertSee('href="https://piramide35.com"', false)->assertSee('Sito ufficiale ↗', false);
    }
}
