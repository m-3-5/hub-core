<?php

namespace Tests\Feature;

use App\Models\AttivitaTrovata;
use App\Models\RichiestaRicerca;
use App\Support\ClassificaRicerche;
use App\Support\RicercaWeb;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * Le 15 ricerche vere fatte a Senise il 28/12/2026 (nota di Max Junior): in italiano, inglese e francese.
 * Ognuna deve trovare la scheda giusta, oppure dare una risposta onesta (turno delle farmacie, orari che non conosciamo).
 */
class RicercheVereSeniseTest extends TestCase
{
    use RefreshDatabase;

    private const SECRET = 'segreto-di-prova';

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'hub.schede_pubbliche.comuni' => ['Senise'],
            'hub.annunci_condivisi.secret' => self::SECRET,
            'hub.ricerca.web' => true,
            'hub.ricerca.gemini' => false,
            'hub.ricerca.osm_url' => 'https://osm.test/api',
            'hub.ricerca.osm_riserva' => [],
            'hub.ricerca.popola_da_solo' => false,
        ]);
        Notification::fake();
        Http::fake(['*' => Http::response(['elements' => []])]);

        foreach ([
            ['Farmacia Mele', 'Farmacia', 'pharmacy'],
            ['Sinnica Carburanti', 'Carburanti', 'fuel'],
            ['SpeSì', 'Supermercato', 'supermarket'],
            ['Pizza & Spizzico', 'Pizzeria', 'pizzeria'],
            ['Masseria Buongiorno', 'Azienda agricola', 'farm', ['peperoni cruschi', 'peperone di Senise IGP']],
            ['Oleificio Senisese', 'Azienda agricola', 'farm', ['olio extravergine', 'olio nuovo']],
            ['Oliver Ristorante', 'Ristorante', 'restaurant'],
            ['Autoricambi Ambrosino', 'Ricambi auto', 'car_parts'],
            ['D.R.A.M. S.n.c. Distribuzione Ricambi Auto Messuti', 'Ricambi auto', 'car_parts'],
        ] as $s) {
            AttivitaTrovata::registra(['nome' => $s[0], 'categoria' => $s[1], 'categoria_chiave' => $s[2], 'servizi' => $s[3] ?? []], 'Senise', 'segnalata');
        }
    }

    /** @return list<string> */
    private function nomi(string $q): array
    {
        return RicercaWeb::schedePubbliche($q, 'Senise')['schede']->pluck('nome')->all();
    }

    public function test_le_ricerche_del_28_dicembre_trovano_la_scheda_giusta_in_ogni_lingua(): void
    {
        foreach ([
            'Farmacia di turno' => 'Farmacia Mele', 'Pharmacy on duty' => 'Farmacia Mele', 'Pharmacie de garde' => 'Farmacia Mele',
            'Benzinaio aperto' => 'Sinnica Carburanti', 'Supermarket open now' => 'SpeSì',
            'Pizzeria asporto' => 'Pizza & Spizzico', 'Pizza takeaway' => 'Pizza & Spizzico', 'Pizza à emporter' => 'Pizza & Spizzico',
            'Crusco peppers' => 'Masseria Buongiorno', 'New olive oil' => 'Oleificio Senisese',
            'Ricambi auto' => 'Autoricambi Ambrosino', 'Dram' => 'D.R.A.M. S.n.c. Distribuzione Ricambi Auto Messuti',
        ] as $q => $atteso) {
            $this->assertSame($atteso, $this->nomi($q)[0] ?? null, '«'.$q.'» deve trovare '.$atteso);
        }
        // «olive» non è «Oliver»; «Dram» si scrive anche coi puntini
        $this->assertNotContains('Oliver Ristorante', $this->nomi('New olive oil'));
        $this->assertSame('D.R.A.M. S.n.c. Distribuzione Ricambi Auto Messuti', $this->nomi('D.R.A.M.')[0] ?? null);
    }

    public function test_turno_e_aperto_ora_hanno_una_risposta_onesta_e_le_schede_contano_come_risultato(): void
    {
        $turno = $this->chiama(['q' => 'Pharmacy on duty', 'comune' => 'Senise', 'lingua' => 'en'])->assertOk();
        $this->assertSame('Farmacia Mele', $turno->json('trovate.0.nome'));
        $this->assertStringContainsString('pharmacy on duty', $turno->json('avviso'));

        $aperto = $this->chiama(['q' => 'Benzinaio aperto', 'comune' => 'Senise'])->assertOk();
        $this->assertSame('Non conosciamo gli orari di queste attività: chiama prima di andare.', $aperto->json('avviso'));
        $this->assertNull($this->chiama(['q' => 'Ricambi auto', 'comune' => 'Senise'])->json('avviso'));

        // Prima contavano solo le attività dell'app: con le schede trovate la ricerca non è «senza risultato»
        $this->assertSame(0, RichiestaRicerca::senzaRisultato()->count());
        $this->assertTrue(RichiestaRicerca::firstOrFail()->haRisultato());

        // La pagina del paese lo dice anche lei
        $this->get(route('schede.comune', ['comune' => 'senise', 'q' => 'Farmacia di turno']))->assertOk()
            ->assertSee('Farmacia Mele')->assertSee('Il turno delle farmacie di oggi non lo conosciamo');
    }

    public function test_le_ricerche_senza_risultato_si_raggruppano_per_significato(): void
    {
        foreach (['Pizza takeaway', 'Pizza à emporter', 'pizzeria asporto', 'kebab'] as $q) {
            RichiestaRicerca::create(['testo' => $q, 'comune' => 'Rotondella', 'origine' => 'piramide35', 'lingua' => 'it', 'trovati' => 0, 'stato' => 'aperta']);
        }

        $gruppi = collect(ClassificaRicerche::calcola()['senza_gruppi']);
        $pizza = $gruppi->firstWhere('volte', 3);
        $this->assertNotNull($pizza, 'le tre pizze sono un gruppo solo');
        $this->assertSame('pizzeria asporto', $pizza['significato']);
        $this->assertSame(['Rotondella' => 3], $pizza['comuni']);
        $this->assertCount(2, $gruppi);
    }

    /** Le correzioni di Max (database/data/schede-correzioni.json) valgono anche sulle schede già caricate, una volta sola. */
    public function test_le_correzioni_di_max_sistemano_le_schede_gia_caricate(): void
    {
        AttivitaTrovata::registra(['nome' => 'Consorzio di Tutela del Peperone di Senise I.G.P.', 'categoria' => 'Supermercato e alimentari', 'categoria_chiave' => 'supermarket',
            'servizi' => ['alimentari', 'peperonediseniseigp']], 'Senise', 'segnalata');
        AttivitaTrovata::registra(['nome' => 'My car di lista francesco & c. sas', 'categoria' => 'Gommista', 'categoria_chiave' => 'tyres',
            'servizi' => ['pneumatici', 'olioextravergine']], 'Senise', 'segnalata');
        $this->assertContains('Consorzio di Tutela del Peperone di Senise I.G.P.', $this->nomi('supermercato'));

        $this->artisan('schede:correggi')->assertSuccessful();
        $this->artisan('schede:correggi')->expectsOutputToContain('Schede corrette: 0.')->assertSuccessful();

        $c = AttivitaTrovata::where('nome', 'like', 'Consorzio di Tutela%')->sole();
        $this->assertSame(['Consorzio di tutela del Peperone di Senise IGP', null], [$c->categoria, $c->categoria_chiave]);
        $this->assertNotContains('Consorzio di Tutela del Peperone di Senise I.G.P.', $this->nomi('supermercato'));
        $this->assertContains('Consorzio di Tutela del Peperone di Senise I.G.P.', $this->nomi('peperoni'));
        $this->assertNotContains('My car di lista francesco & c. sas', $this->nomi('olio extravergine'));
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
}
