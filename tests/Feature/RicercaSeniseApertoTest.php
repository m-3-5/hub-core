<?php

namespace Tests\Feature;

use App\Http\Controllers\RegistrationController;
use App\Support\MappaLocale;
use App\Support\Orari;
use App\Support\RicercaLocale;
use App\Support\RicercaWeb;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use M35\HubSitebuilder\Models\GeneratedSite;
use Tests\TestCase;

/**
 * «Piramide che impara» (15/12/2026): le frasi vere che la gente cerca a Senise (Google Ads e Trends)
 * e «chi è aperto adesso»: prima chi è aperto, poi chi non ha orari, in fondo chi è chiuso. Niente Gemini.
 */
class RicercaSeniseApertoTest extends TestCase
{
    use RefreshDatabase;

    private const SECRET = 'segreto-di-prova';

    private string $cartella;

    protected function setUp(): void
    {
        parent::setUp();
        $this->cartella = sys_get_temp_dir().'/osm-senise-'.uniqid();
        config([
            'hub.annunci_condivisi.secret' => self::SECRET,
            'hub.ricerca.web' => true,
            'hub.ricerca.gemini' => false,   // niente spese nei test
            'hub.ricerca.popola_da_solo' => false,
            'hub.ricerca.mappa_cartella' => $this->cartella,
        ]);
        Http::fake(['*' => Http::response('giù', 504)]);   // niente rete: solo i file per comune
        Notification::fake();
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->cartella);
        MappaLocale::dimentica();
        parent::tearDown();
    }

    private function chiama(array $body)
    {
        $json = json_encode($body);
        $ts = (string) time();

        return $this->call('POST', '/api/annunci-condivisi/cerca', [], [], [], [
            'CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json',
            'HTTP_X_HUB_TIMESTAMP' => $ts, 'HTTP_X_HUB_SIGNATURE' => 'sha256='.hash_hmac('sha256', $ts.'.'.$json, self::SECRET),
        ], $json);
    }

    /** Senise con tre farmacie (una h24, una che chiude alle 20, una senza orari), un gommista, una pizzeria e un rivenditore di legna. */
    private function senise(): void
    {
        $el = fn (int $id, array $tags, float $lat = 40.145, float $lon = 16.288) => ['comune' => 'Senise', 'el' => ['type' => 'node', 'id' => $id, 'lat' => $lat, 'lon' => $lon, 'tags' => $tags]];
        $righe = [
            $el(1, ['name' => 'Farmacia Mattino', 'amenity' => 'pharmacy', 'opening_hours' => 'Mo-Sa 08:30-13:00,16:30-20:00; Su,PH off']),
            $el(2, ['name' => 'Farmacia Senza Orari', 'amenity' => 'pharmacy']),
            $el(3, ['name' => 'Farmacia Notte e Giorno', 'amenity' => 'pharmacy', 'opening_hours' => '24/7'], 40.150, 16.290),
            $el(4, ['name' => 'Gomme Sinni', 'shop' => 'tyres', 'opening_hours' => 'Mo-Fr 08:00-12:30,15:00-19:00; Sa 08:00-12:30']),
            $el(5, ['name' => 'Pizzeria Il Forno', 'amenity' => 'restaurant', 'cuisine' => 'pizza', 'opening_hours' => 'Tu-Su 19:00-00:30']),
            $el(6, ['name' => 'Legna e Pellet Lucania', 'shop' => 'firewood']),
            $el(7, ['name' => 'Patronato INCA', 'office' => 'union']),
        ];
        $file = $this->cartella.'-basilicata.jsonl.gz';
        file_put_contents($file, gzencode(implode("\n", array_map('json_encode', $righe))."\n"));
        MappaLocale::caricaRegione($file);
        @unlink($file);
    }

    private static function tipi(string $frase): array
    {
        return RicercaWeb::categorie(RicercaLocale::radici($frase));
    }

    public function test_le_frasi_vere_di_senise_trovano_il_tipo_giusto(): void
    {
        $this->assertSame(['pharmacy'], self::tipi('farmacia di turno senise'));
        $this->assertSame(['tyres'], self::tipi('gommista aperto ora'));
        $this->assertContains('firewood', self::tipi('pellet consegna a domicilio'));
        $this->assertContains('firewood', self::tipi('bancale pellet in offerta'));
        $this->assertContains('firewood', self::tipi('legna al quintale prezzo'));
        $this->assertNotContains('bakery', self::tipi('legna al quintale prezzo'));   // non il pane cotto a legna
        $this->assertContains('fireplace', self::tipi('stufa a pellet'));
        $this->assertContains('restaurant', self::tipi('pizzeria asporto senise'));
        $this->assertContains('pizzeria', self::tipi('pizzeria senza glutine'));
        $this->assertContains('pizzeria', self::tipi('giro pizza'));
        $this->assertContains('dentist', self::tipi('apparecchio invisibile'));
        $this->assertSame(['dentist'], self::tipi('impianti dentali'));
        $this->assertSame(['dentist'], self::tipi('faccette denti'));
        $this->assertContains('deli', self::tipi('peperone crusco'));
        $this->assertSame(['fuel'], self::tipi('benzinaio gpl'));
        $this->assertSame(['hospital'], self::tipi('ospedale'));
        $this->assertSame(['employment_agency'], self::tipi('lavoro part time vicino a me'));
        $this->assertContains('supermarket', self::tipi('supermercato aperto domenica'));
        foreach (['caf', 'patronato', 'isee', 'caf patronato vicino a me'] as $f) {
            $this->assertContains('union', self::tipi($f), $f);
            $this->assertContains('tax_advisor', self::tipi($f), $f);
        }
        $this->assertNotContains('cafe', self::tipi('caf'));   // il CAF non è il caffè
        $this->assertContains('tax_advisor', self::tipi('spid'));
    }

    /** docs/tag/classifica-web.md: i tipi che erano sbagliati */
    public function test_i_tipi_sbagliati_della_classifica_web_sono_corretti(): void
    {
        $this->assertContains('car_repair', self::tipi('cambio automatico'));
        $this->assertNotContains('electrician', self::tipi('cambio automatico'));
        $this->assertContains('car_repair', self::tipi('diagnostic'));
        $this->assertSame(['car_repair'], self::tipi('car inspection'));
        $this->assertNotContains('pizzeria', self::tipi('scuri legno'));
        $this->assertSame(['hardware'], self::tipi('ferramenta mobili'));
        $this->assertSame([], self::tipi('home service'));
        foreach (['depilazione' => 'beauty', 'sourcils' => 'beauty', 'robinet' => 'plumber', 'debouchage' => 'plumber', 'poux' => 'hairdresser', 'irve' => 'electrician'] as $f => $tipo) {
            $this->assertContains($tipo, self::tipi($f), $f);
        }
    }

    public function test_aperto_adesso_e_di_turno_non_sono_cose_da_cercare_ma_un_ordine(): void
    {
        $this->assertSame(['farmaci'], RicercaLocale::radici('farmacia di turno senise'));
        $this->assertSame(['gommist'], RicercaLocale::radici('gommista aperto ora'));
        $this->assertSame(['pellet'], RicercaLocale::radici('pellet consegna a domicilio'));
        $this->assertTrue(Orari::vuoleAperto('farmacia di turno senise'));
        $this->assertTrue(Orari::vuoleAperto('Gommista APERTO ora'));
        $this->assertTrue(Orari::vuoleAperto('orari supermercato'));
        $this->assertTrue(Orari::vuoleAperto('pharmacie de garde'));
        $this->assertFalse(Orari::vuoleAperto('pizzeria asporto senise'));
        $this->assertFalse(Orari::vuoleAperto('apertura porte'));   // il fabbro, non un orario
    }

    public function test_orari_della_mappa_con_l_ora_italiana(): void
    {
        $ora = fn (string $quando) => CarbonImmutable::parse($quando, 'Europe/Rome');
        $mattino = Orari::daOsm('Mo-Sa 08:30-13:00,16:30-20:00; Su,PH off');

        $this->assertSame(['aperto' => true, 'orario' => 'Aperto ora · chiude alle 13:00'], Orari::stato($mattino, $ora('2026-12-15 10:00')));
        $this->assertSame(['aperto' => false, 'orario' => 'Chiuso ora · apre alle 16:30'], Orari::stato($mattino, $ora('2026-12-15 14:00')));
        $this->assertSame(['aperto' => false, 'orario' => 'Chiuso ora · apre domani alle 08:30'], Orari::stato($mattino, $ora('2026-12-15 21:00')));
        $this->assertFalse(Orari::stato($mattino, $ora('2026-12-25 10:00'))['aperto']);   // Natale: PH off
        $this->assertFalse(Orari::stato($mattino, $ora('2027-03-29 10:00'))['aperto']);   // lunedì di Pasqua 2027
        // l'ora in UTC del server non conta: alle 09:00 UTC in Italia sono le 10:00
        $this->assertTrue(Orari::stato($mattino, CarbonImmutable::parse('2026-12-15 09:00', 'UTC'))['aperto']);

        // oltre la mezzanotte: la pizzeria del martedì è ancora aperta mercoledì alle 00:15
        $pizzeria = Orari::daOsm('Tu-Su 19:00-00:30');
        $this->assertSame(['aperto' => true, 'orario' => 'Aperto ora · chiude alle 00:30'], Orari::stato($pizzeria, $ora('2026-12-16 00:15')));
        $this->assertFalse(Orari::stato($pizzeria, $ora('2026-12-14 20:00'))['aperto']);   // lunedì chiuso

        $this->assertSame(['aperto' => true, 'orario' => 'Aperto ora · 24 ore su 24'], Orari::stato(Orari::daOsm('24/7'), $ora('2026-12-15 03:00')));
        // scritti male o «su appuntamento»: meglio «orari non indicati» che un orario sbagliato
        foreach (['"su prenotazione"', 'sunrise-sunset', 'Feb-Mar: Th-Tu 10:00-17:00', '', null] as $strano) {
            $this->assertSame(['aperto' => null, 'orario' => 'Orari non indicati'], Orari::stato(Orari::daOsm($strano)));
        }
    }

    public function test_farmacia_di_turno_senise_prima_chi_e_aperto_poi_senza_orari_poi_chiuse(): void
    {
        $this->senise();
        $this->travelTo(CarbonImmutable::parse('2026-12-15 22:00', 'Europe/Rome'));

        $r = $this->chiama(['q' => 'farmacia di turno senise', 'comune' => 'Senise'])->assertOk()
            ->assertJsonPath('aperto_ora', true)
            ->assertJsonCount(3, 'trovate')
            ->assertJsonPath('trovate.0.nome', 'Farmacia Notte e Giorno')->assertJsonPath('trovate.0.aperto', true)->assertJsonPath('trovate.0.orario', 'Aperto ora · 24 ore su 24')
            ->assertJsonPath('trovate.1.nome', 'Farmacia Senza Orari')->assertJsonPath('trovate.1.aperto', null)->assertJsonPath('trovate.1.orario', 'Orari non indicati')
            ->assertJsonPath('trovate.2.nome', 'Farmacia Mattino')->assertJsonPath('trovate.2.aperto', false)->assertJsonPath('trovate.2.orario', 'Chiuso ora · apre domani alle 08:30');

        // La seconda volta escono dai profili nascosti: gli orari si riprendono dalla mappa con lo stesso nome, stesso ordine
        $this->chiama(['q' => 'farmacia aperta adesso', 'comune' => 'Senise'])->assertOk()
            ->assertJsonPath('trovate.0.nome', 'Farmacia Notte e Giorno')->assertJsonPath('trovate.0.orario', 'Aperto ora · 24 ore su 24')
            ->assertJsonPath('trovate.2.nome', 'Farmacia Mattino')->assertJsonPath('trovate.2.aperto', false);
    }

    public function test_gommista_aperto_ora_e_senza_la_parola_aperto_l_etichetta_resta(): void
    {
        $this->senise();
        $this->travelTo(CarbonImmutable::parse('2026-12-15 10:00', 'Europe/Rome'));   // martedì mattina

        $this->chiama(['q' => 'gommista aperto ora', 'comune' => 'Senise'])->assertOk()
            ->assertJsonPath('aperto_ora', true)->assertJsonCount(1, 'trovate')
            ->assertJsonPath('trovate.0.nome', 'Gomme Sinni')->assertJsonPath('trovate.0.aperto', true)->assertJsonPath('trovate.0.orario', 'Aperto ora · chiude alle 12:30');

        // «pizzeria asporto senise» non chiede chi è aperto, ma la scritta c'è lo stesso (alle 10 è chiusa)
        $this->chiama(['q' => 'pizzeria asporto senise', 'comune' => 'Senise'])->assertOk()
            ->assertJsonPath('aperto_ora', false)
            ->assertJsonPath('trovate.0.nome', 'Pizzeria Il Forno')->assertJsonPath('trovate.0.orario', 'Chiuso ora · apre alle 19:00');
    }

    public function test_pellet_consegna_a_domicilio_e_caf_trovano_le_attivita_della_mappa(): void
    {
        $this->senise();

        $this->chiama(['q' => 'pellet consegna a domicilio', 'comune' => 'Senise'])->assertOk()
            ->assertJsonPath('trovate.0.nome', 'Legna e Pellet Lucania')->assertJsonPath('trovate.0.categoria', 'Legna')
            ->assertJsonPath('trovate.0.orario', 'Orari non indicati');
        $this->chiama(['q' => 'legna al quintale', 'comune' => 'Senise'])->assertOk()->assertJsonPath('trovate.0.nome', 'Legna e Pellet Lucania');
        $this->chiama(['q' => 'caf patronato isee', 'comune' => 'Senise'])->assertOk()
            ->assertJsonPath('trovate.0.nome', 'Patronato INCA')->assertJsonPath('trovate.0.categoria', 'Patronato');
    }

    public function test_vicino_a_me_con_la_posizione_prima_la_piu_vicina(): void
    {
        $this->senise();
        $this->travelTo(CarbonImmutable::parse('2026-12-15 10:00', 'Europe/Rome'));

        // chi cerca è accanto alla Farmacia Notte e Giorno: a parità di «aperto», la più vicina prima
        $r = $this->chiama(['q' => 'farmacia vicino a me', 'comune' => 'Senise', 'lat' => 40.150, 'lon' => 16.290])->assertOk()
            ->assertJsonPath('trovate.0.nome', 'Farmacia Notte e Giorno')->assertJsonPath('trovate.0.distanza', '50 m');
        $this->assertNotNull($r->json('trovate.1.distanza'));
    }

    public function test_attivita_iscritta_con_gli_orari_del_sito_esce_aperta_prima(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-15 18:00', 'Europe/Rome'));   // martedì sera
        $azienda = function (string $nome, string $email, ?array $schedule) {
            [$t] = RegistrationController::createAccount('azienda', $nome, $nome, $email, null, null, 'test');
            $t->update(['comune' => 'Senise', 'settore' => 'Pizzeria', 'cosa_facciamo' => 'pizza da asporto e forno a legna']);
            if ($schedule) {
                GeneratedSite::create(['tenant_id' => $t->id, 'status' => 'published', 'published_at' => now(), 'answers' => ['info' => ['schedule' => $schedule]]]);
            }

            return $t;
        };
        $azienda('Pizzeria Chiusa', 'chiusa@example.com', ['days' => [1, 2, 3, 4, 5], 'ranges' => [['12:00', '15:00']]]);
        $azienda('Pizzeria Sconosciuta', 'sconosciuta@example.com', null);
        $azienda('Pizzeria Aperta', 'aperta@example.com', ['days' => [2], 'ranges' => [['17:00', '23:30']]]);

        // in ordine di nome sarebbero Aperta, Chiusa, Sconosciuta: con «aperta ora» la chiusa va in fondo
        $this->chiama(['q' => 'pizzeria aperta ora', 'comune' => 'Senise', 'salva' => false])->assertOk()
            ->assertJsonPath('aperto_ora', true)
            ->assertJsonPath('attivita.0.nome', 'Pizzeria Aperta')->assertJsonPath('attivita.0.orario', 'Aperto ora · chiude alle 23:30')
            ->assertJsonPath('attivita.1.nome', 'Pizzeria Sconosciuta')->assertJsonPath('attivita.1.orario', 'Orari non indicati')
            ->assertJsonPath('attivita.2.nome', 'Pizzeria Chiusa')->assertJsonPath('attivita.2.aperto', false);
    }
}
