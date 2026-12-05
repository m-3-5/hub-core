<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\Lingua;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Symfony\Component\Finder\Finder;
use Tests\TestCase;

/**
 * Sito e app in più lingue (config/lingue.php): ogni frase scritta con __('...') deve avere la traduzione
 * in ogni lingua diversa dall'italiano. Per aggiungere lo spagnolo basta lang/es.json: questo test dice cosa manca.
 */
class LingueTest extends TestCase
{
    use RefreshDatabase;

    /** Frasi italiane usate nel codice con __('...') o @lang('...'). */
    private function frasiNelCodice(): array
    {
        $frasi = [];
        $finder = (new Finder)->files()->in([base_path('resources/views'), base_path('app'), base_path('config')])->name(['*.php']);
        foreach ($finder as $file) {
            $testo = $file->getContents();
            preg_match_all("/(?:__|@lang|trans)\\(\\s*'((?:[^'\\\\]|\\\\.)*)'/u", $testo, $m);
            foreach ($m[1] as $frase) {
                $frase = str_replace(["\\'", '\\\\'], ["'", '\\'], $frase);
                // chiavi dei file PHP di Laravel (validation.required, auth.failed...): hanno già le loro traduzioni
                if (preg_match('/^[a-z_]+\.[a-z_.]+$/', $frase)) {
                    continue;
                }
                $frasi[$frase][] = $file->getRelativePathname();
            }
        }
        // titoli delle pagine dell'app: @section('title', '...'), tradotti in layouts/app.blade.php
        foreach ((new Finder)->files()->in(base_path('resources/views'))->name('*.blade.php') as $file) {
            preg_match_all("/@section\('title',\s*'((?:[^'\\]|\\.)*)'\)/u", $file->getContents(), $m);
            foreach ($m[1] as $frase) {
                $frasi[str_replace("\'", "'", $frase)][] = $file->getRelativePathname();
            }
        }
        // nomi e descrizioni dei moduli (config/hub.php), tradotti in HubModules::tutti()
        foreach (config('hub.modules') as $modulo) {
            $frasi[$modulo['label']][] = 'config/hub.php';
            if (! empty($modulo['description'])) {
                $frasi[$modulo['description']][] = 'config/hub.php';
            }
        }
        // testi delle schede della home (config/welcome.php), tradotti nel WelcomeController
        foreach (config('welcome.slides') as $slide) {
            foreach (['title', 'text', 'cta'] as $campo) {
                $frasi[$slide[$campo]][] = 'config/welcome.php';
            }
        }

        return $frasi;
    }

    public function test_ogni_frase_ha_la_traduzione_in_ogni_lingua(): void
    {
        $frasi = $this->frasiNelCodice();
        $this->assertNotEmpty($frasi);

        foreach (Lingua::codici() as $codice) {
            if ($codice === Lingua::predefinita()) {
                continue;
            }
            $file = lang_path($codice.'.json');
            $this->assertFileExists($file, "Manca lang/{$codice}.json");
            $traduzioni = json_decode(file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);

            $mancano = array_diff_key($frasi, $traduzioni);
            $this->assertSame([], array_map(fn ($dove) => array_values(array_unique($dove)), $mancano), "Frasi senza traduzione in lang/{$codice}.json");

            foreach ($traduzioni as $it => $tradotta) {
                $this->assertNotSame('', trim((string) $tradotta), "Traduzione vuota in {$codice}: {$it}");
                // i segnaposto (:nome) devono restare uguali, se no la frase perde il dato
                preg_match_all('/:[a-z_]+/', $it, $a);
                preg_match_all('/:[a-z_]+/', $tradotta, $b);
                $this->assertEqualsCanonicalizing(array_unique($a[0]), array_unique($b[0]), "Segnaposto diversi in {$codice}: {$it}");
            }
        }
    }

    public function test_le_lingue_hanno_le_stesse_frasi(): void
    {
        $chiavi = null;
        foreach (Lingua::codici() as $codice) {
            if ($codice === Lingua::predefinita()) {
                continue;
            }
            $ora = array_keys(json_decode(file_get_contents(lang_path($codice.'.json')), true));
            sort($ora);
            if ($chiavi !== null) {
                $this->assertSame($chiavi, $ora, "lang/{$codice}.json non ha le stesse frasi delle altre lingue");
            }
            $chiavi = $ora;
        }
    }

    public function test_la_home_parla_tre_lingue_con_il_selettore(): void
    {
        $attese = [
            'it' => ['Tutto sotto mano', 'Accedi'],
            'en' => ['Everything at hand', 'Log in'],
            'fr' => ['Tout sous la main', 'Se connecter'],
        ];
        foreach ($attese as $codice => $testi) {
            $r = $this->get('/?lingua='.$codice);
            $r->assertOk()
                ->assertSee('<html lang="'.$codice.'">', false)
                ->assertSee('hreflang="en"', false)
                ->assertSee('hreflang="fr"', false)
                ->assertSee('class="ui-lang"', false)
                ->assertCookie(config('lingue.cookie'), $codice);
            foreach ($testi as $t) {
                $r->assertSee($t);
            }
        }
    }

    public function test_senza_scelta_vale_la_lingua_del_browser_poi_italiano(): void
    {
        $this->get('/', ['Accept-Language' => 'fr-FR,fr;q=0.9'])->assertSee('<html lang="fr">', false)->assertSee('Tout sous la main');
        $this->get('/', ['Accept-Language' => 'de-DE'])->assertSee('<html lang="it">', false);
        $this->get('/')->assertSee('<html lang="it">', false)->assertSee('Tutto sotto mano');
    }

    public function test_la_scelta_resta_nel_cookie(): void
    {
        $this->withCookie(config('lingue.cookie'), 'en')
            ->get('/', ['Accept-Language' => 'fr'])
            ->assertSee('<html lang="en">', false);
    }

    public function test_chi_e_entrato_ritrova_la_sua_lingua_anche_nelle_email(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->get('/?lingua=fr')->assertOk();
        $this->assertSame('fr', $user->fresh()->lingua);
        $this->assertSame('fr', $user->fresh()->preferredLocale());

        // da un altro telefono, senza cookie: vale la lingua salvata sull'account
        $this->actingAs($user->fresh())->get('/', ['Accept-Language' => 'it'])->assertSee('<html lang="fr">', false);
    }

    public function test_una_lingua_che_non_esiste_non_cambia_niente(): void
    {
        $this->get('/?lingua=xx')->assertOk()->assertSee('<html lang="it">', false);
    }

    public function test_canonico_e_alternativi_per_google(): void
    {
        $this->get('/?lingua=en')
            ->assertSee('<link rel="canonical" href="'.url('/').'?lingua=en">', false)
            ->assertSee('hreflang="x-default" href="'.url('/').'"', false);
        $this->get('/')->assertSee('<link rel="canonical" href="'.url('/').'">', false);
    }
}
