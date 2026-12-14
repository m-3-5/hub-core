<?php

namespace Tests\Feature;

use App\Http\Controllers\RegistrationController;
use App\Models\AttivitaTrovata;
use App\Models\RichiestaRicerca;
use Illuminate\Http\Client\Request as RichiestaHttp;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Ricerca fuori dall'app (piano di Max del 13/12/2026): se nell'app non c'è niente, la mappa libera (OpenStreetMap)
 * e poi Gemini con la ricerca web. Le attività trovate diventano profili nascosti. Tetto al giorno e risposta salvata.
 */
class RicercaWebTest extends TestCase
{
    use RefreshDatabase;

    private const SECRET = 'segreto-di-prova';

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'hub.annunci_condivisi.secret' => self::SECRET,
            'hub.ricerca.web' => true,
            'hub.ricerca.gemini' => true,
            'hub.ricerca.gemini_al_giorno' => 2,
            'hub.ricerca.osm_url' => 'https://osm.test/api',
            'hub.ricerca.osm_riserva' => [],
            'hub.ricerca.popola_da_solo' => false,   // acceso solo nel suo test
            'services.gemini.api_key' => 'chiave-prova',
            'services.gemini.base_url' => 'https://gemini.test',
            'services.gemini.model' => 'gemini-2.5-flash',
            'services.gemini.fallback_models' => [],
        ]);
        Cache::put('gemini.model_catalog', ['text_models' => ['gemini-2.5-flash'], 'image_models' => []], now()->addDay());
        Notification::fake();
    }

    private function chiama(string $azione, array $body)
    {
        $json = json_encode($body);
        $ts = (string) time();

        return $this->call('POST', '/api/annunci-condivisi/'.$azione, [], [], [], [
            'CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json',
            'HTTP_X_HUB_TIMESTAMP' => $ts, 'HTTP_X_HUB_SIGNATURE' => 'sha256='.hash_hmac('sha256', $ts.'.'.$json, self::SECRET),
        ], $json);
    }

    private static function mappa(): array
    {
        return ['elements' => [
            ['type' => 'node', 'id' => 11, 'tags' => ['name' => 'Ottica Lucana', 'shop' => 'optician', 'addr:street' => 'Via Roma', 'addr:housenumber' => '5', 'phone' => '+39 0973 111111']],
            ['type' => 'node', 'id' => 12, 'tags' => ['name' => 'Farmacia Centrale', 'amenity' => 'pharmacy']],
            ['type' => 'way', 'id' => 13, 'tags' => ['shop' => 'bakery']],   // senza nome: si ignora
        ]];
    }

    private static function gemini(string $json): array
    {
        return ['candidates' => [[
            'content' => ['parts' => [['text' => "Ecco:\n```json\n".$json."\n```"]]],
            'groundingMetadata' => ['searchEntryPoint' => ['renderedContent' => '<div class="google">ricerche</div>']],
        ]]];
    }

    public function test_dalla_mappa_libera_con_parole_italiane_e_profilo_nascosto(): void
    {
        Http::fake(['osm.test/*' => Http::response(self::mappa()), 'gemini.test/*' => Http::response(self::gemini('[]'))]);

        $r = $this->chiama('cerca', ['q' => 'occhiali da vista', 'comune' => 'Senise'])->assertOk()
            ->assertJsonPath('trovato', false)
            ->assertJsonCount(1, 'trovate')
            ->assertJsonPath('trovate.0.nome', 'Ottica Lucana')->assertJsonPath('trovate.0.categoria', 'Ottico')
            ->assertJsonPath('trovate.0.indirizzo', 'Via Roma 5')->assertJsonPath('trovate.0.fonte', 'mappa')->assertJsonPath('trovate.0.da_verificare', true)
            ->assertJsonPath('trovate.0.zona', 'paese');

        $a = AttivitaTrovata::firstOrFail();
        $this->assertSame('nascosta', $a->stato);
        $this->assertSame(['osm:node/11'], $a->fonti);
        $this->assertSame([$a->id], RichiestaRicerca::find($r->json('richiesta_id'))->trovate);
        Http::assertNotSent(fn (RichiestaHttp $q) => str_contains($q->url(), 'gemini.test'));   // la mappa basta: Gemini non si paga

        // Seconda ricerca: la trova tra i profili nascosti (nessuna chiamata nuova), il profilo si arricchisce.
        // Dopo la prima risposta si sono caricati anche i dintorni: 2 chiamate alla mappa in tutto.
        $this->chiama('cerca', ['q' => 'ottico', 'comune' => 'Senise'])->assertJsonPath('trovate.0.nome', 'Ottica Lucana');
        Http::assertSentCount(2);
        $this->assertSame(2, $a->fresh()->volte_trovata);
        $this->assertSame(['ottico', 'occhiali da vista'], $a->fresh()->cose_cercate);
    }

    public function test_se_la_mappa_non_ha_niente_gemini_cerca_sul_web_una_volta_sola(): void
    {
        Http::fake([
            'osm.test/*' => Http::response(self::mappa()),
            'gemini.test/*' => Http::response(self::gemini('[{"nome": "Idraulica Sinisgalli", "categoria": "Idraulico", "indirizzo": null, "telefono": "348 1234567", "sito": null, "social": ["https://facebook.com/idraulica", "javascript:alert(1)"]}]')),
        ]);

        $this->chiama('cerca', ['q' => 'idraulico per una perdita', 'comune' => 'Senise'])->assertOk()
            ->assertJsonPath('trovate.0.nome', 'Idraulica Sinisgalli')->assertJsonPath('trovate.0.fonte', 'web')
            ->assertJsonPath('trovate.0.link', 'https://facebook.com/idraulica')->assertJsonPath('trovate.0.telefono', '348 1234567')
            ->assertJsonPath('google', '<div class="google">ricerche</div>');
        Http::assertSent(fn (RichiestaHttp $q) => str_contains($q->url(), 'gemini.test') && isset($q['tools'][0]['google_search'])
            && str_contains($q['contents'][0]['parts'][0]['text'], 'Escludi negozi solo online'));
        $this->assertSame(['https://facebook.com/idraulica'], AttivitaTrovata::first()->social);   // link non http tolti

        // La stessa ricerca (anche scritta diversa) non si paga due volte
        $this->chiama('cerca', ['q' => 'perdita idraulico', 'comune' => 'Senise'])->assertJsonPath('trovate.0.nome', 'Idraulica Sinisgalli');
        $this->assertSame(1, collect(Http::recorded())->filter(fn ($x) => str_contains($x[0]->url(), 'gemini.test'))->count());
    }

    public function test_i_dintorni_dopo_il_paese_e_i_profili_nascosti_si_ritrovano(): void
    {
        $vicini = ['elements' => [['type' => 'node', 'id' => 21, 'tags' => ['name' => 'Ottica del Sinni', 'shop' => 'optician', 'addr:city' => 'Francavilla in Sinni']]]];
        Http::fakeSequence('osm.test/*')->push(['elements' => []])->push($vicini);
        Http::fake(['gemini.test/*' => Http::response(self::gemini('[]'))]);

        // Prima volta: nel paese niente, i dintorni non sono ancora pronti (si caricano dopo la risposta)
        $this->chiama('cerca', ['q' => 'occhiali', 'comune' => 'Senise'])->assertOk()->assertJsonCount(0, 'trovate');
        // Seconda volta (altra parola, così non sono profili già noti): i dintorni sono pronti
        $this->chiama('cerca', ['q' => 'ottica', 'comune' => 'Senise'])->assertOk()
            ->assertJsonPath('trovate.0.nome', 'Ottica del Sinni')->assertJsonPath('trovate.0.zona', 'dintorni')->assertJsonPath('trovate.0.comune', 'Francavilla in Sinni');
    }

    public function test_popola_un_paese_dalla_mappa_e_la_ricerca_li_trova_senza_chiamate(): void
    {
        Http::fake(['osm.test/*' => Http::response(self::mappa())]);
        $this->artisan('ricerca:popola', ['comuni' => ['Senise']])->assertSuccessful()->expectsOutputToContain('2 profili nuovi');
        $this->assertSame(0, AttivitaTrovata::where('nome', 'Ottica Lucana')->value('volte_trovata'));

        Http::fake(['*' => Http::response([], 500)]);
        $this->chiama('cerca', ['q' => 'occhiali da vista', 'comune' => 'Senise'])->assertOk()->assertJsonPath('trovate.0.nome', 'Ottica Lucana');
        $this->chiama('cerca', ['q' => 'una farmacia di turno', 'comune' => 'Senise'])->assertOk()->assertJsonPath('trovate.0.nome', 'Farmacia Centrale');
        Http::assertNothingSent();

        // Smentita da Max o dai feedback: non esce più
        AttivitaTrovata::where('nome', 'Farmacia Centrale')->update(['stato' => 'non_esiste']);
        $this->chiama('cerca', ['q' => 'farmacia', 'comune' => 'Senise'])->assertJsonCount(0, 'trovate');
    }

    public function test_un_farmaco_trova_la_farmacia_con_reparto_mappa_e_email_salvata(): void
    {
        Http::fake(['osm.test/*' => Http::response(['elements' => [
            ['type' => 'node', 'id' => 31, 'lat' => 40.1441, 'lon' => 16.2873, 'tags' => ['name' => 'Farmacia Mele', 'amenity' => 'pharmacy', 'email' => 'info@farmaciamele.it', 'phone' => '0973 1']],
        ]])]);
        $this->artisan('ricerca:popola', ['comuni' => ['San_Giorgio_Lucano']])->assertSuccessful()->expectsOutputToContain('San Giorgio Lucano:');
        $this->artisan('ricerca:popola', ['comuni' => ['Senise']])->assertSuccessful();
        $a = AttivitaTrovata::where('nome', 'Farmacia Mele')->where('comune', 'Senise')->first();
        $this->assertSame(['info@farmaciamele.it', 'salute', 'pharmacy'], [$a->email, $a->tipo, $a->categoria_chiave]);

        $r = $this->chiama('cerca', ['q' => 'tachipirina 1000', 'comune' => 'Senise'])->assertOk()
            ->assertJsonPath('trovate.0.nome', 'Farmacia Mele')->assertJsonPath('trovate.0.reparto', 'Farmaci da banco');
        $this->assertStringContainsString('destination=40.1441', $r->json('trovate.0.mappa'));
        $this->assertStringNotContainsString('farmaciamele', $r->getContent());   // l'email non esce mai
    }

    public function test_ogni_mestiere_nascosto_ha_il_magazzino_di_base_e_si_trova(): void
    {
        Http::fake(['osm.test/*' => Http::response(['elements' => []]), 'gemini.test/*' => Http::response(self::gemini('[]'))]);
        AttivitaTrovata::registra(['nome' => 'Rossi Impianti', 'tipo' => 'servizio', 'categoria' => 'Elettricista', 'categoria_chiave' => 'electrician'], 'Senise', 'osm:node/71');
        AttivitaTrovata::registra(['nome' => 'Idro Sud', 'tipo' => 'servizio', 'categoria' => 'Idraulico', 'categoria_chiave' => 'plumber'], 'Senise', 'osm:node/72');
        AttivitaTrovata::registra(['nome' => 'Gelateria Neve', 'tipo' => 'cibo', 'categoria' => 'Gelateria', 'categoria_chiave' => 'ice_cream'], 'Senise', 'osm:node/73');

        // il magazzino di base non occupa spazio: viene dal tipo (config), non si copia per ogni attività
        $v = \App\Support\CatalogoGenerico::voce('electrician');
        $this->assertSame('Elettricista', $v['macro']);
        $this->assertArrayHasKey('Guasti e riparazioni', $v['reparti']);
        $this->assertNull(AttivitaTrovata::where('nome', 'Rossi Impianti')->first()->prodotti);

        $this->chiama('cerca', ['q' => 'mi è saltato il salvavita', 'comune' => 'Senise'])->assertOk()
            ->assertJsonPath('trovate.0.nome', 'Rossi Impianti')->assertJsonPath('trovate.0.reparto', 'Guasti e riparazioni');
        $this->chiama('cerca', ['q' => 'water intasato', 'comune' => 'Senise'])->assertOk()
            ->assertJsonPath('trovate.0.nome', 'Idro Sud')->assertJsonPath('trovate.0.reparto', 'Scarichi e disostruzioni');
        $this->chiama('cerca', ['q' => 'granita', 'comune' => 'Senise'])->assertOk()->assertJsonPath('trovate.0.nome', 'Gelateria Neve');
        $this->chiama('cerca', ['q' => 'salvavita', 'comune' => 'Senise'])->assertOk()->assertJsonMissing(['nome' => 'Gelateria Neve']);
    }

    public function test_scheda_di_max_per_paese_e_tipo_con_excel_e_stato(): void
    {
        $max = \App\Models\User::factory()->create(['is_super_admin' => true]);
        $a = AttivitaTrovata::registra(['nome' => 'Ferramenta Rossi', 'tipo' => 'negozio', 'categoria' => 'Ferramenta', 'categoria_chiave' => 'hardware', 'email' => 'f@r.it'], 'Senise', 'osm:node/1');

        $this->actingAs($max)->get(route('admin.attivita-trovate.index', ['comune' => 'Senise']))->assertOk()
            ->assertSee('Ferramenta Rossi')->assertSee('offline · non pubblica')->assertSee('Casa e fai da te')->assertSee('Negozi');
        $this->actingAs($max)->get(route('admin.attivita-trovate.csv', ['comune' => 'Senise']))->assertOk();
        $this->actingAs($max)->post(route('admin.attivita-trovate.stato', $a), ['stato' => 'non_esiste'])->assertRedirect();
        $this->assertSame('non_esiste', $a->fresh()->stato);

        $this->actingAs(\App\Models\User::factory()->create())->get(route('admin.attivita-trovate.index'))->assertForbidden();
    }

        public function test_feedback_del_cliente_e_magazzino_da_confermare(): void
    {
        Http::fake(['osm.test/*' => Http::response(self::mappa())]);
        $this->artisan('ricerca:popola', ['comuni' => ['Senise']])->assertSuccessful();
        $r = $this->chiama('cerca', ['q' => 'occhiali da sole polarizzati', 'comune' => 'Senise'])->assertOk();
        $rid = $r->json('richiesta_id');
        $aid = $r->json('trovate.0.id');
        $a = AttivitaTrovata::find($aid);

        $this->chiama('feedback', ['richiesta_id' => $rid, 'attivita_id' => $aid, 'trovata' => true])->assertOk();
        $this->chiama('feedback', ['richiesta_id' => $rid, 'attivita_id' => $aid, 'trovata' => true])->assertOk();   // una volta sola
        $this->chiama('feedback', ['richiesta_id' => $rid, 'attivita_id' => $aid, 'aveva' => true])->assertOk();
        $a->refresh();
        $this->assertSame(1, $a->feedback_si);
        $this->assertSame('occhiali da sole polarizzati', $a->prodotti[0]['cosa']);
        $this->assertSame('da_confermare', $a->prodotti[0]['stato']);

        // Un'attività che non era in quella ricerca: rifiutata
        $altra = AttivitaTrovata::registra(['nome' => 'Altro'], 'Senise', 'osm:node/9');
        $this->chiama('feedback', ['richiesta_id' => $rid, 'attivita_id' => $altra->id, 'trovata' => true])->assertNotFound();

        // Max conferma dalla sua scheda
        $max = \App\Models\User::factory()->create(['is_super_admin' => true]);
        $this->actingAs($max)->get(route('admin.attivita-trovate.index', ['comune' => 'Senise']))->assertSee('occhiali da sole polarizzati')->assertSee('da confermare');
        $this->actingAs($max)->post(route('admin.attivita-trovate.prodotto', $a), ['i' => 0, 'azione' => 'conferma'])->assertRedirect();
        $this->assertSame('confermato', $a->fresh()->prodotti[0]['stato']);
    }

    public function test_tre_no_e_nessun_si_la_toglie_dalle_ricerche(): void
    {
        $a = AttivitaTrovata::registra(['nome' => 'Bar Chiuso', 'categoria' => 'Bar'], 'Senise', 'osm:node/5');
        foreach (range(1, 3) as $n) {
            $rid = \App\Models\RichiestaRicerca::create(['testo' => 'bar', 'comune' => 'Senise', 'origine' => 'piramide35', 'trovate' => [$a->id]])->id;
            $this->chiama('feedback', ['richiesta_id' => $rid, 'attivita_id' => $a->id, 'trovata' => false])->assertOk();
        }
        $this->assertSame('non_esiste', $a->fresh()->stato);
    }

        public function test_la_prima_ricerca_riempie_il_paese_una_volta_sola(): void
    {
        config(['hub.ricerca.popola_da_solo' => true]);
        Http::fake(['osm.test/*' => Http::response(self::mappa()), 'gemini.test/*' => Http::response(self::gemini('[]'))]);

        $this->chiama('cerca', ['q' => 'occhiali da vista', 'comune' => 'Noepoli'])->assertOk();
        // anche la farmacia, che non c'entra con gli occhiali, ora è un profilo nascosto di Noepoli
        $this->assertSame(['Farmacia Centrale', 'Ottica Lucana'], AttivitaTrovata::where('comune', 'Noepoli')->orderBy('nome')->pluck('nome')->all());

        $this->chiama('cerca', ['q' => 'farmacia', 'comune' => 'Noepoli'])->assertOk()->assertJsonPath('trovate.0.nome', 'Farmacia Centrale');
        Http::assertSentCount(2);   // il paese e i dintorni, una volta sola: poi la copia salvata e i profili
    }

    public function test_grande_citta_prima_chiede_il_raggio_poi_cerca_solo_vicino(): void
    {
        Http::fake(['osm.test/*' => Http::response(['elements' => [
            ['type' => 'node', 'id' => 21, 'lat' => 41.9100, 'lon' => 12.5000, 'tags' => ['name' => 'Ottica Lontana', 'shop' => 'optician']],
            ['type' => 'node', 'id' => 22, 'lat' => 41.9003, 'lon' => 12.5001, 'tags' => ['name' => 'Ottica Sotto Casa', 'shop' => 'optician', 'addr:city' => 'Roma']],
        ]]), 'gemini.test/*' => Http::response(self::gemini('[]'))]);

        // 1) senza raggio: nessuna chiamata, nessuna ricerca salvata, solo la domanda
        $this->chiama('cerca', ['q' => 'occhiali da vista', 'comune' => 'Roma'])->assertOk()
            ->assertJsonPath('zona_ampia.km', 2)->assertJsonPath('zona_ampia.max', 10)->assertJsonPath('richiesta_id', null);
        Http::assertNothingSent();
        $this->assertSame(0, RichiestaRicerca::count());

        // 2) con posizione e 2 km: la mappa intorno alla persona, dalla più vicina, con la distanza
        $r = $this->chiama('cerca', ['q' => 'occhiali da vista', 'comune' => 'Roma', 'lat' => 41.9001, 'lon' => 12.4999, 'km' => 2])->assertOk();
        $r->assertJsonPath('raggio.km', 2)->assertJsonPath('raggio.da', 'te')
            ->assertJsonPath('trovate.0.nome', 'Ottica Sotto Casa')->assertJsonPath('trovate.0.zona', 'vicino')->assertJsonPath('trovate.0.distanza', '50 m')
            ->assertJsonPath('trovate.1.nome', 'Ottica Lontana');
        Http::assertSent(fn (RichiestaHttp $q) => str_contains((string) $q['data'], 'around:2000,41.9,12.5'));
        Http::assertSent(fn (RichiestaHttp $q) => str_contains((string) $q['data'], '~"^(optician)$"'));   // a Roma si chiede solo il tipo che serve
        $this->assertNotNull($r->json('richiesta_id'));
        $this->assertSame(2, AttivitaTrovata::where('comune', 'Roma')->count());   // solo quelle trovate, non la città intera

        // 3) km oltre il massimo: si ferma a 10
        $this->chiama('cerca', ['q' => 'occhiali da vista', 'comune' => 'Roma', 'km' => 40])->assertOk()->assertJsonPath('raggio.km', 10)->assertJsonPath('raggio.da', 'centro');
    }

        public function test_parole_vicine_e_altre_lingue_come_google(): void
    {
        $tipi = fn (string $q) => \App\Support\RicercaWeb::categorie(\App\Support\RicercaLocale::radici($q));
        $this->assertContains('electrician', $tipi('elettricista'));
        $this->assertContains('electrical', $tipi('elettricista'));
        $this->assertContains('electrician', $tipi('mi è saltata la corrente, salvavita'));
        $this->assertContains('electrician', $tipi('Je cherche un électricien'));
        $this->assertContains('pharmacy', $tipi('tachipirina'));
        $this->assertContains('pharmacy', $tipi('pharmacie'));
        $this->assertContains('plumber', $tipi('perdita del rubinetto'));
        $this->assertContains('hairdresser', $tipi('barbiere'));
        $this->assertSame(['optician'], $tipi('occhiali da vista'));
    }

    public function test_elettricista_trova_il_negozio_di_materiale_elettrico(): void
    {
        Http::fake(['osm.test/*' => Http::response(['elements' => [
            ['type' => 'node', 'id' => 41, 'tags' => ['name' => 'Iannicelli Giuseppe - Materiale elettrico', 'shop' => 'electrical']],
            ['type' => 'node', 'id' => 42, 'tags' => ['name' => 'Bar Sport', 'amenity' => 'bar']],
        ]]), 'gemini.test/*' => Http::response(self::gemini('[]'))]);

        $this->chiama('cerca', ['q' => 'elettricista', 'comune' => 'Senise'])->assertOk()
            ->assertJsonPath('trovate.0.nome', 'Iannicelli Giuseppe - Materiale elettrico')->assertJsonCount(1, 'trovate');
        // la volta dopo lo trova anche chi scrive «presa rotta», dal profilo già salvato
        $this->chiama('cerca', ['q' => 'presa rotta', 'comune' => 'Senise'])->assertOk()->assertJsonPath('trovate.0.nome', 'Iannicelli Giuseppe - Materiale elettrico');
    }

        public function test_ricerca_prova_mostra_i_passi(): void
    {
        Http::fake(['osm.test/*' => Http::response(self::mappa()), 'gemini.test/*' => Http::response(self::gemini('[]'))]);
        $this->artisan('ricerca:prova', ['testo' => 'occhiali_da_vista', 'comune' => 'Senise'])
            ->expectsOutputToContain('Tipi di attività: optician')
            ->expectsOutputToContain('Ottica Lucana')
            ->assertSuccessful();
    }

        public function test_se_la_mappa_e_piena_prova_il_server_di_riserva(): void
    {
        config(['hub.ricerca.osm_riserva' => ['https://vuota.test/api', 'https://riserva.test/api']]);
        Http::fake(['osm.test/*' => Http::response('pieno', 502), 'vuota.test/*' => Http::response('<html>pagina vuota</html>', 200), 'riserva.test/*' => Http::response(self::mappa()), 'gemini.test/*' => Http::response(self::gemini('[]'))]);
        $this->chiama('cerca', ['q' => 'occhiali da vista', 'comune' => 'Senise'])->assertOk()->assertJsonPath('trovate.0.nome', 'Ottica Lucana');
    }

        public function test_tetto_al_giorno_poi_gemini_si_ferma(): void
    {
        Http::fake(['osm.test/*' => Http::response(['elements' => []]), 'gemini.test/*' => Http::response(self::gemini('[]'))]);

        foreach (['dentista', 'veterinario', 'falegname'] as $q) {
            $this->chiama('cerca', ['q' => $q, 'comune' => 'Senise'])->assertOk()->assertJsonCount(0, 'trovate');
        }
        $this->assertSame(2, collect(Http::recorded())->filter(fn ($x) => str_contains($x[0]->url(), 'gemini.test'))->count());
    }

    public function test_chi_e_gia_nell_app_non_esce_tra_le_trovate_fuori_e_se_l_app_trova_niente_web(): void
    {
        Http::fake(['osm.test/*' => Http::response(self::mappa()), 'gemini.test/*' => Http::response(self::gemini('[]'))]);
        [$t] = RegistrationController::createAccount('azienda', 'Ottica Lucana', 'Ottica Lucana', 'ottica@example.com', null, null, 'test');
        $t->update(['comune' => 'Senise']);

        $this->chiama('cerca', ['q' => 'occhiali', 'comune' => 'Senise'])->assertOk()->assertJsonCount(0, 'trovate');
        $this->assertSame(0, AttivitaTrovata::count());
    }

    public function test_spento_o_mappa_giu_nessun_errore(): void
    {
        Http::fake(['osm.test/*' => Http::response('errore', 504), 'gemini.test/*' => Http::response([], 429)]);
        $this->chiama('cerca', ['q' => 'occhiali', 'comune' => 'Senise'])->assertOk()->assertJsonCount(0, 'trovate')->assertJsonPath('google', null);

        config(['hub.ricerca.web' => false]);
        Http::fake();
        $this->chiama('cerca', ['q' => 'occhiali', 'comune' => 'Senise'])->assertOk()->assertJsonCount(0, 'trovate');
    }

    public function test_avvisami_attacca_l_email_alla_richiesta_recente(): void
    {
        Http::fake(['*' => Http::response(['elements' => []])]);
        config(['hub.ricerca.web' => false]);
        $id = $this->chiama('cerca', ['q' => 'veterinario', 'comune' => 'Senise'])->json('richiesta_id');

        $this->chiama('avvisami', ['richiesta_id' => $id, 'email' => 'Anna@Example.com', 'lingua' => 'fr'])->assertOk()->assertJsonPath('ok', true);
        $this->assertSame('anna@example.com', RichiestaRicerca::find($id)->email);
        $this->assertSame('fr', RichiestaRicerca::find($id)->lingua);

        // Un'altra email non sostituisce quella già data; richieste vecchie o inesistenti no
        $this->chiama('avvisami', ['richiesta_id' => $id, 'email' => 'altro@example.com'])->assertStatus(422);
        RichiestaRicerca::whereKey($id)->update(['created_at' => now()->subDays(2), 'email' => null]);
        $this->chiama('avvisami', ['richiesta_id' => $id, 'email' => 'anna@example.com'])->assertNotFound();
        $this->chiama('avvisami', ['richiesta_id' => 99999, 'email' => 'anna@example.com'])->assertNotFound();
    }

    /** Tag lunghi dell'elettricista (Max 14/12/2026): le frasi della gente lo trovano, le parole comuni non lo tirano dentro. */
    public function test_tag_lunghi_dell_elettricista_senza_parole_comuni(): void
    {
        $tipi = fn (string $q) => \App\Support\RicercaWeb::categorie(\App\Support\RicercaLocale::radici($q));
        foreach (['mi è saltata la luce', 'salvavita', 'cambiare presa', 'wallbox', 'pannelli solari', 'videocitofono', 'citofono rotto'] as $q) {
            $this->assertSame(['electrician'], $tipi($q), $q);
        }
        // il cancello automatico lo fa anche il fabbro (dal 14/12/2026 contano anche i tipi dei mestieri, es. metal_construction)
        $this->assertContains('electrician', $tipi('cancello automatico'));
        $this->assertContains('metal_construction', $tipi('cancello automatico'));
        foreach (['auto', 'casa', 'cucina', 'telefono', 'giardino', 'condizionatore'] as $q) {
            $this->assertNotContains('electrician', $tipi($q), $q);
        }
        $this->assertContains('gardener', $tipi('giardino'));
    }

    /** Tag lunghi di altri 9 settori (Max 14/12/2026): ogni frase porta al tipo giusto. */
    public function test_tag_lunghi_dei_nove_settori(): void
    {
        $tipi = fn (string $q) => \App\Support\RicercaWeb::categorie(\App\Support\RicercaLocale::radici($q));
        foreach (['lavandino otturato' => 'plumber', 'idraulico' => 'plumber', 'gommista' => 'tyres', 'cambio olio' => 'car_repair', 'carro attrezzi' => 'car_repair',
            'balayage' => 'hairdresser', 'barbiere' => 'hairdresser', 'semipermanente' => 'beauty', 'extension ciglia' => 'beauty', 'farmacia di turno' => 'pharmacy',
            'tasselli' => 'hardware', 'salsiccia' => 'butcher', 'focaccia' => 'bakery', 'aperitivo' => 'bar', 'muffa' => 'painter', 'stucco veneziano' => 'painter'] as $q => $tipo) {
            $this->assertContains($tipo, $tipi($q), $q);
        }
        $this->assertNotContains('electrician', $tipi('pane'));
        $this->assertNotContains('hardware', $tipi('idraulico'));
    }

    /** Tag lunghi di tutti i settori (14/12/2026): un campione di frasi per tipo, in italiano, francese e inglese. */
    public function test_tag_lunghi_di_tutti_i_settori(): void
    {
        $tipi = fn (string $q) => \App\Support\RicercaWeb::categorie(\App\Support\RicercaLocale::radici($q));
        foreach ([
            'occhiali rotti' => 'optician', 'sento poco' => 'hearing_aids', 'carrozzina' => 'medical_supply', 'tisana per dormire' => 'herbalist',
            'devitalizzazione' => 'dentist', 'toothache' => 'dentist', 'sciatica' => 'physiotherapist', 'sterilizzazione gatta' => 'veterinary',
            'torta di compleanno' => 'pastry', 'pescheria' => 'seafood', 'poissonnerie' => 'seafood', 'burrata' => 'cheese', 'orecchiette' => 'pasta',
            'damigiana' => 'wine', 'gelato artigianale' => 'ice_cream', 'birra alla spina' => 'pub', 'discoteca' => 'nightclub', 'kebab' => 'fast_food',
            'pentole' => 'houseware', 'materasso' => 'bed', 'zanzariere' => 'curtain', 'friggitrice ad aria' => 'appliance', 'corona funebre' => 'florist',
            'piantine dell orto' => 'garden_centre', 'lettiera' => 'pet', 'marca da bollo' => 'tobacco', 'svapo' => 'e-cigarette', 'figurine' => 'newsagent',
            'libri scolastici' => 'books', 'quaderni' => 'stationery', 'giochi da tavolo' => 'toys', 'bomboniere' => 'gift', 'fototessera' => 'photo',
            'stampa tesi' => 'copyshop', 'lavanderia self service' => 'laundry', 'lavaggio a secco' => 'dry_cleaning', 'orlo pantaloni' => 'tailor',
            'tacco rotto' => 'shoemaker', 'pompe funebri' => 'funeral_directors', 'schermo rotto' => 'mobile_phone', 'écran cassé' => 'mobile_phone',
            'cambio operatore' => 'telecommunication', 'tv non si accende' => 'electronics_repair', 'cartucce stampante' => 'computer', 'abito da cerimonia' => 'clothes',
            'scarpe da cerimonia' => 'shoes', 'fedi nuziali' => 'jewelry', 'trolley' => 'bag', 'passeggino' => 'baby_goods', 'idropittura' => 'paint',
            'materiali edili' => 'trade', 'gasolio' => 'fuel', 'lavaggio interni auto' => 'car_wash', 'noleggio furgone' => 'car_rental', 'meccanico moto' => 'motorcycle_repair',
            'monopattino elettrico' => 'bicycle', 'canna da pesca' => 'fishing', 'chitarra' => 'musical_instrument', 'pilates' => 'fitness_centre', 'gym' => 'fitness_centre',
            'campo da padel' => 'sports_centre', 'acquagym' => 'swimming_pool', 'balli latini' => 'dance', 'lezioni di canto' => 'music_school', 'corso di inglese' => 'language_school',
            'ripetizioni' => 'school', 'asilo nido' => 'kindergarten', 'ombrellone' => 'beach_resort', 'tatuaggio' => 'tattoo', 'sala ricevimenti' => 'events_venue',
            'raccomandata' => 'post_office', 'bancomat' => 'atm', 'constatazione amichevole' => 'insurance', 'casa in affitto' => 'estate_agent', 'regime forfettario' => 'accountant',
            'sfratto' => 'lawyer', 'rogito' => 'notary', 'viaggio di nozze' => 'travel_agency', 'foglio rosa' => 'driving_school', 'auto école' => 'driving_school',
            'bolletta luce' => 'energy_supplier', 'dove dormire' => 'guest_house', 'ostello' => 'hostel', 'campeggio' => 'camp_site', 'restauro mobili' => 'carpenter',
            'ringhiera' => 'metal_construction', 'chiuso fuori casa' => 'locksmith', 'tetto che perde' => 'roofer', 'potatura ulivi' => 'gardener',
            'nido di vespe' => 'cleaning', 'trasloco' => 'moving_company', 'transfer aeroporto' => 'taxi', 'uova fresche' => 'farm', 'marmista' => 'stonemason',
        ] as $q => $tipo) {
            $this->assertContains($tipo, $tipi($q), $q);
        }
        // parole comuni non tirano dentro tipi sbagliati
        $this->assertNotContains('electrician', $tipi('pane'));
        $this->assertNotContains('newsagent', $tipi('cambiare presa'));
        $this->assertNotContains('bakery', $tipi('auto senza patente'));
        $this->assertSame(['dentist'], $tipi('dente rotto'));
    }

    /** Sistema misto (Max 14/12/2026): un file per comune, niente database; la ricerca apre il file del paese e salva solo chi trova. */
    public function test_regione_in_file_per_comune_e_la_ricerca_le_trova_senza_rete(): void
    {
        Http::fake(['*' => Http::response('giù', 504)]);   // la mappa in rete è giù: non serve
        $dir = sys_get_temp_dir().'/osm-test-'.uniqid();
        config(['hub.ricerca.mappa_cartella' => $dir]);
        $file = $dir.'-basilicata.jsonl.gz';
        $righe = [
            ['comune' => 'Senise', 'el' => ['type' => 'node', 'id' => 501, 'lat' => 40.145, 'lon' => 16.288, 'tags' => ['name' => 'Ferramenta Avvitasvita', 'shop' => 'hardware', 'phone' => '+39 0973 000000']]],
            ['comune' => 'Senise', 'el' => ['type' => 'node', 'id' => 502, 'lat' => 40.146, 'lon' => 16.289, 'tags' => ['name' => 'Farmacia Dott. Mele', 'amenity' => 'pharmacy']]],
            ['comune' => 'Francavilla in Sinni', 'el' => ['type' => 'node', 'id' => 503, 'lat' => 40.08, 'lon' => 16.2, 'tags' => ['name' => 'Panificio Sinni', 'shop' => 'bakery']]],
            ['comune' => 'Matera', 'el' => ['type' => 'way', 'id' => 504, 'lat' => 40.66, 'lon' => 16.6, 'tags' => ['name' => 'Panificio Sassi', 'shop' => 'bakery']]],
            ['comune' => 'Senise', 'el' => ['type' => 'node', 'id' => 505, 'tags' => ['shop' => 'bakery']]],   // senza nome: scartata
        ];
        file_put_contents($file, gzencode(implode("\n", array_map('json_encode', $righe))."\n"));

        $this->artisan('ricerca:importa', ['file' => $file])->expectsOutputToContain('4 attività in 3 comuni')->assertSuccessful();
        $this->assertSame(0, AttivitaTrovata::count());   // niente database
        $this->assertFileExists($dir.'/'.\Illuminate\Support\Str::slug(basename($file, '.jsonl.gz')).'/senise.json.gz');
        $this->assertCount(2, \App\Support\MappaLocale::punti('Senise'));
        $this->assertNull(\App\Support\MappaLocale::punti('Roma'));

        $this->chiama('cerca', ['q' => 'tasselli', 'comune' => 'Senise'])->assertOk()->assertJsonPath('trovate.0.nome', 'Ferramenta Avvitasvita');
        $this->assertSame(1, AttivitaTrovata::count());   // nel database entra solo chi è stato trovato
        $this->assertSame('+39 0973 000000', AttivitaTrovata::first()->telefono);
        // nei dintorni (entro 15 km): il panificio di Francavilla, non quello di Matera
        $this->chiama('cerca', ['q' => 'focaccia', 'comune' => 'Senise'])->assertOk()->assertJsonPath('trovate.0.nome', 'Panificio Sinni')
            ->assertJsonMissing(['nome' => 'Panificio Sassi']);
        $this->assertSame('Francavilla in Sinni', AttivitaTrovata::where('nome', 'Panificio Sinni')->first()->comune);

        \Illuminate\Support\Facades\File::deleteDirectory($dir);
        @unlink($file);
    }
}
