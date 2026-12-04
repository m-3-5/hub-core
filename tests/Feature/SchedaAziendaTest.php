<?php

namespace Tests\Feature;

use App\Http\Controllers\RegistrationController;
use App\Http\Controllers\SchedaAziendaController;
use App\Models\Tenant;
use App\Models\User;
use App\Services\GeminiTextClient;
use App\Support\ListinoFile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;
use ZipArchive;

/**
 * Scheda a spunta dell'azienda (link personale firmato): mestiere, servizi, comuni dove lavora, prodotti da Excel/CSV,
 * mestieri nuovi proposti dall'IA da approvare; e la ricerca nel comune che usa tutto questo.
 */
class SchedaAziendaTest extends TestCase
{
    use RefreshDatabase;

    private const SECRET = 'segreto-di-prova';

    protected function setUp(): void
    {
        parent::setUp();
        config(['hub.annunci_condivisi.secret' => self::SECRET, 'mail.leads_monitor_email' => 'max@example.com']);
        Notification::fake();
    }

    private function azienda(array $dati = []): Tenant
    {
        [$t] = RegistrationController::createAccount('azienda', 'Elettrica Rossi', 'Mario', 'rossi@example.com', null, null, 'test');
        $t->update($dati);

        return $t->fresh();
    }

    private function cerca(array $body)
    {
        $json = json_encode($body + ['salva' => false]);
        $ts = (string) time();

        return $this->call('POST', '/api/annunci-condivisi/cerca', [], [], [], [
            'CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json',
            'HTTP_X_HUB_TIMESTAMP' => $ts, 'HTTP_X_HUB_SIGNATURE' => 'sha256='.hash_hmac('sha256', $ts.'.'.$json, self::SECRET),
        ], $json);
    }

    private function firmato(string $rotta, Tenant $t): string
    {
        return \Illuminate\Support\Facades\URL::temporarySignedRoute($rotta, now()->addDay(), ['tenant' => $t]);
    }

    public function test_link_personale_firmato_e_spunta_servizi_e_comuni(): void
    {
        $t = $this->azienda();
        $this->get('/scheda/'.$t->slug)->assertForbidden();

        $this->get(SchedaAziendaController::link($t))->assertOk()->assertSee('Spuntate quello che fate')->assertSee('Guasti e riparazioni');

        $this->post($this->firmato('scheda.salva', $t), [
            'mestiere' => 'elettricista', 'servizi' => ['guasti', 'fotovoltaico', 'inventato'], 'servizi_altro' => 'cancelli elettrici',
            'comune' => 'Senise (PZ)', 'comuni_serviti' => 'Chiaromonte, Francavilla in Sinni', 'phone' => '333 1112222', 'riceve_domande' => '1',
        ])->assertRedirect()->assertSessionHas('ok');

        $t->refresh();
        $this->assertSame(['guasti', 'fotovoltaico'], $t->servizi);
        $this->assertSame('Senise', $t->comune);
        $this->assertSame('|senise|chiaromonte|francavilla in sinni|', $t->comuni_serviti);
        $this->assertTrue($t->riceve_domande);

        // La ricerca trova il servizio spuntato con le parole della gente, anche nei comuni dove lavora
        $this->cerca(['q' => 'mi è saltata la luce', 'comune' => 'Senise'])->assertJsonPath('attivita.0.nome', 'Elettrica Rossi')
            ->assertJsonPath('attivita.0.cosa', 'Guasti e riparazioni')->assertJsonPath('attivita.0.anche_qui', false);
        $this->cerca(['q' => 'pannelli solari', 'comune' => 'Chiaromonte'])->assertJsonPath('attivita.0.nome', 'Elettrica Rossi')
            ->assertJsonPath('attivita.0.anche_qui', true);
        $this->cerca(['q' => 'pannelli solari', 'comune' => 'Matera'])->assertJsonCount(0, 'attivita');
        // Servizio non spuntato: non lo trova
        $this->cerca(['q' => 'citofono', 'comune' => 'Senise'])->assertJsonCount(0, 'attivita');
    }

    public function test_prodotti_da_csv_con_anteprima_colonne_e_ricerca_senza_catalogo(): void
    {
        $t = $this->azienda(['comune' => 'Senise']);
        $csv = "Cod.;Descrizione articolo;Prezzo al pubblico;Giacenza;Reparto\nT1;Trapano Bosch 18V;89,90;3;Utensili\nV2;Vernice bianca 5L;€ 24,50;10;Colori\n";
        $file = UploadedFile::fake()->createWithContent('listino.csv', $csv);

        $r = $this->post($this->firmato('scheda.prodotti', $t), ['file' => $file])->assertOk()->assertSee('Controlla il file')->assertSee('Trapano Bosch 18V');
        $mappa = ListinoFile::indovinaColonne(['Cod.', 'Descrizione articolo', 'Prezzo al pubblico', 'Giacenza', 'Reparto']);
        $this->assertSame(['nome' => 1, 'codice' => 0, 'prezzo' => 2, 'quantita' => 3, 'categoria' => 4, 'descrizione' => null, 'scorta' => null], $mappa);

        preg_match('/name="token" value="([A-Za-z0-9]{32})"/', $r->getContent(), $m);
        preg_match('/action="([^"]+prodotti\/conferma[^"]*)"/', $r->getContent(), $a);
        $this->post(html_entity_decode($a[1]), ['token' => $m[1], 'intestazione' => '1', 'mappa' => array_map(fn ($v) => $v ?? '', $mappa)])
            ->assertRedirect()->assertSessionHas('ok');

        $this->assertSame(2, DB::table('prodotti_ricerca')->where('tenant_id', $t->id)->count());
        $this->assertSame(8990, DB::table('prodotti_ricerca')->where('codice', 'T1')->value('prezzo_centesimi'));
        $this->assertSame(2450, DB::table('prodotti_ricerca')->where('codice', 'V2')->value('prezzo_centesimi'));

        $this->cerca(['q' => 'cerco un trapano', 'comune' => 'Senise'])->assertJsonPath('attivita.0.nome', 'Elettrica Rossi')
            ->assertJsonPath('attivita.0.cosa', 'Trapano Bosch 18V');

        $this->post($this->firmato('scheda.prodotti.togli', $t))->assertRedirect();
        $this->assertSame(0, DB::table('prodotti_ricerca')->where('tenant_id', $t->id)->count());
    }

    public function test_excel_xlsx_si_legge_senza_librerie(): void
    {
        $percorso = tempnam(sys_get_temp_dir(), 'xl').'.xlsx';
        $zip = new ZipArchive;
        $zip->open($percorso, ZipArchive::CREATE);
        $zip->addFromString('xl/sharedStrings.xml', '<?xml version="1.0"?><sst xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><si><t>Prodotto</t></si><si><t>Prezzo</t></si><si><t>Avvitatore</t></si></sst>');
        $zip->addFromString('xl/worksheets/sheet1.xml', '<?xml version="1.0"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>'
            .'<row r="1"><c r="A1" t="s"><v>0</v></c><c r="B1" t="s"><v>1</v></c></row>'
            .'<row r="2"><c r="A2" t="s"><v>2</v></c><c r="B2"><v>45.5</v></c></row></sheetData></worksheet>');
        $zip->close();

        $righe = ListinoFile::leggi($percorso, 'listino.xlsx');
        $this->assertSame([['Prodotto', 'Prezzo'], ['Avvitatore', '45.5']], $righe);
        $this->assertSame(4550, ListinoFile::centesimi('45.5'));
        $this->assertSame(123450, ListinoFile::centesimi('1.234,50'));
        @unlink($percorso);
    }

    public function test_mestiere_nuovo_proposto_dall_ia_da_approvare(): void
    {
        $t = $this->azienda(['comune' => 'Senise']);
        $finto = new class extends GeminiTextClient {
            public function __construct() {}

            public function isConfigured(): bool { return true; }

            public function generate(string $prompt, ?string $system = null, ?array $image = null, bool $json = false, float $temperature = 0.3, int $timeout = 60, ?int $maxModels = null): string
            {
                return json_encode(['servizi' => [
                    ['nome' => 'Servizi fotografici matrimoni', 'parole' => 'foto matrimonio, fotografo sposi'],
                    ['nome' => 'Foto tessera', 'parole' => 'foto tessera, foto documento'],
                    ['nome' => 'Book fotografici', 'parole' => 'book, servizio fotografico'],
                ]]);
            }
        };
        $this->app->instance(GeminiTextClient::class, $finto);

        $this->post($this->firmato('scheda.mestiere', $t), ['nome' => 'Fotografo'])->assertRedirect()->assertSessionHas('ok');
        $this->assertSame('fotografo', $t->fresh()->mestiere);
        $this->assertSame('da_approvare', DB::table('mestieri_proposti')->where('chiave', 'fotografo')->value('stato'));
        $this->get(SchedaAziendaController::link($t))->assertSee('Foto tessera');

        $max = User::factory()->create(['email' => 'staff@example.com', 'is_super_admin' => true]);
        $this->actingAs($max)->get(route('admin.schede-ricerca.index'))->assertSee('Mestiere nuovo proposto dall')->assertSee('Link per l');
        $this->post(route('admin.schede-ricerca.mestiere', ['fotografo', 'approva']))->assertRedirect();
        $this->assertSame('approvato', DB::table('mestieri_proposti')->where('chiave', 'fotografo')->value('stato'));
    }

    public function test_piramide35_riconosce_l_azienda_gia_iscritta(): void
    {
        $t = $this->azienda(['comune' => 'Senise']);
        $firma = function (array $body) {
            $json = json_encode($body);
            $ts = (string) time();

            return $this->call('POST', '/api/annunci-condivisi/azienda', [], [], [], [
                'CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json',
                'HTTP_X_HUB_TIMESTAMP' => $ts, 'HTTP_X_HUB_SIGNATURE' => 'sha256='.hash_hmac('sha256', $ts.'.'.$json, self::SECRET),
            ], $json);
        };

        $link = $firma(['email' => 'ROSSI@example.com'])->assertOk()->assertJsonPath('trovata', true)->assertJsonPath('nome', 'Elettrica Rossi')->json('link');
        $this->get($link)->assertOk()->assertSee('Elettrica Rossi');
        $firma(['email' => 'nessuno@example.com'])->assertJsonPath('trovata', false)->assertJsonPath('registrati', route('registration.create', ['ref' => 'piramide35']));
        $this->postJson('/api/annunci-condivisi/azienda', ['email' => 'rossi@example.com'])->assertStatus(401);
        $this->assertNotNull($t);
    }
}
