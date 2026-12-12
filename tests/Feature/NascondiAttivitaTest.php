<?php

namespace Tests\Feature;

use App\Http\Controllers\RegistrationController;
use App\Models\ProdottoMagazzino;
use App\Models\Promo;
use App\Support\RicercaLocale;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** hub:nascondi-attivita: un account di prova sparisce da tutto ciò che è pubblico, e con --annulla torna com'era. */
class NascondiAttivitaTest extends TestCase
{
    use RefreshDatabase;

    public function test_nasconde_e_rimette_com_era(): void
    {
        [$t] = RegistrationController::createAccount('azienda', 'Prova Junior', 'Prova Junior', 'prova@example.com', null, null, 'test');
        $t->update(['comune' => 'Senise']);
        $promo = Promo::create(['tenant_id' => $t->id, 'title' => 'PROVA pizza', 'slug' => 'prova-pizza', 'status' => 'published', 'published_at' => now(), 'always_active' => true]);
        $p = ProdottoMagazzino::create(['tenant_id' => $t->id, 'nome' => 'Peperoni cruschi', 'quantita' => 2]);
        $this->assertNotEmpty(RicercaLocale::cerca('peperoni', 'Senise')['attivita']);

        $this->artisan('hub:nascondi-attivita', ['slug' => $t->slug])->assertSuccessful();
        $this->assertSame('draft', $promo->fresh()->status);
        $this->assertFalse($p->fresh()->trovabile);
        $this->assertNull($t->fresh()->comune);
        $this->assertEmpty(RicercaLocale::cerca('peperoni', 'Senise')['attivita']);

        $this->artisan('hub:nascondi-attivita', ['slug' => $t->slug, '--annulla' => true])->assertSuccessful();
        $this->assertSame('published', $promo->fresh()->status);
        $this->assertTrue($p->fresh()->trovabile);
        $this->assertSame('Senise', $t->fresh()->comune);
        $this->assertArrayNotHasKey('nascosta', $t->fresh()->settings ?? []);
    }
}
