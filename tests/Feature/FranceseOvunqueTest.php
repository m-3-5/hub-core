<?php

namespace Tests\Feature;

use App\Models\ClassifiedAd;
use App\Models\Promo;
use App\Models\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * In francese (o inglese) niente scritte italiane rimaste (Max 18/12/2026): elenco delle funzioni, tasti «Condividi»,
 * «Crea il mio sito», riquadri dell'app, scadenza delle promo, prezzi a scalare, suggerimenti degli annunci.
 */
class FranceseOvunqueTest extends TestCase
{
    use RefreshDatabase;

    public function test_cosa_puoi_fare_e_tutto_in_francese(): void
    {
        $this->get('/cosa-puoi-fare?lingua=fr')->assertOk()
            ->assertSee('Votre vitrine avec prix et photos, aussi sur votre site.')
            ->assertSee('Partager ce guide')
            ->assertDontSee('La tua vetrina con prezzo e foto')
            ->assertDontSee('Vendo, cerco, lavoro, affitti')
            ->assertDontSee('Condividi questa guida');
    }

    public function test_ogni_riga_dell_elenco_funzioni_e_degli_annunci_ha_la_traduzione(): void
    {
        $file = file_get_contents(resource_path('views/guides/features.blade.php'));
        preg_match_all("/\\['[^']+', '((?:[^'\\\\]|\\\\.)*)', '((?:[^'\\\\]|\\\\.)*)'/u", $file, $m);
        $frasi = array_map(fn ($f) => str_replace("\\'", "'", $f), [...$m[1], ...$m[2]]);
        $frasi = [...$frasi, ...array_column(ClassifiedAd::CATEGORY_META, 'hint')];
        $this->assertGreaterThan(20, count($frasi));

        foreach (['fr', 'en'] as $lingua) {
            $traduzioni = json_decode(file_get_contents(lang_path($lingua.'.json')), true);
            foreach ($frasi as $frase) {
                $this->assertArrayHasKey($frase, $traduzioni, "Manca in {$lingua}: {$frase}");
            }
        }
    }

    public function test_crea_sito_app_e_annunci_in_francese(): void
    {
        $this->get('/crea-sito?lingua=fr')->assertOk()->assertSee('Créer mon site pour 1 €')->assertDontSee('Crea il mio sito a 1 €');
        $this->get('/app?lingua=fr')->assertOk()->assertSee('Annonces')->assertDontSee('>Annunci<', false);
        $this->get('/annunci?lingua=fr')->assertOk()->assertSee('Partager cette page')->assertDontSee('Condividi questa pagina');
    }

    public function test_scadenza_delle_promo_e_prezzi_a_scalare_in_francese(): void
    {
        app()->setLocale('fr');
        $promo = new Promo(['status' => 'published', 'ends_at' => now()->subDay(), 'always_active' => false]);
        $this->assertStringStartsWith('Expirée le ', $promo->expiryLabel());
        $this->assertSame('Toujours valable', (new Promo(['always_active' => true]))->expiryLabel());

        app()->setLocale('it');
        $this->get('/condizioni-economiche?lingua=fr')->assertOk()
            ->assertSee('publié dans le même mois')->assertDontSee('pubblicato nello stesso mese');
    }

    public function test_in_italiano_resta_tutto_come_prima(): void
    {
        $this->get('/cosa-puoi-fare?lingua=it')->assertOk()->assertSee('La tua vetrina con prezzo e foto, anche nel tuo sito.');
        $this->get('/crea-sito?lingua=it')->assertOk()->assertSee('Crea il mio sito a 1 €');
        $this->assertSame('Sempre valida', (new Promo(['always_active' => true]))->expiryLabel());
    }
}
