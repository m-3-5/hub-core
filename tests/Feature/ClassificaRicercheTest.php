<?php

namespace Tests\Feature;

use App\Models\RichiestaRicerca;
use App\Models\User;
use App\Support\ClassificaRicerche;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ClassificaRicercheTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['mail.leads_monitor_email' => 'max@example.com']);
    }

    private function ricerca(string $testo, int $trovati, ?string $email = null, int $giorniFa = 0): void
    {
        $r = RichiestaRicerca::create(['testo' => $testo, 'comune' => 'Senise', 'email' => $email, 'origine' => 'piramide35',
            'lingua' => 'it', 'trovati' => $trovati, 'stato' => $trovati ? 'trovata' : 'aperta']);
        if ($giorniFa) {
            $r->forceFill(['created_at' => now()->subDays($giorniFa)])->save();
        }
    }

    public function test_conta_parole_e_frasi_senza_le_prove_di_max_e_segna_i_tag_mancanti(): void
    {
        $this->ricerca('elettricista', 2);
        $this->ricerca('Elettricista ', 0);
        $this->ricerca('elettricista urgente', 1);
        $this->ricerca('zzqxw pippo', 0);
        $this->ricerca('zzqxw pippo', 0);
        $this->ricerca('zzqxw pippo', 0, 'MAX@example.com');
        $this->ricerca('idraulico', 0, null, 60);

        $c = ClassificaRicerche::calcola(30);

        $this->assertSame(5, $c['totale']);
        $this->assertSame(3, $c['senza']);
        $prima = $c['parole'][0];
        $this->assertSame('elettricista', $prima['esempio']);
        $this->assertSame(3, $prima['volte']);
        $this->assertSame(1, $prima['senza']);
        $this->assertContains('electrician', $prima['tipi']);

        $this->assertSame(['testo' => 'elettricista', 'volte' => 2, 'senza' => 1], array_intersect_key(collect($c['frasi'])->firstWhere('testo', 'elettricista'), array_flip(['testo', 'volte', 'senza'])));
        $mancante = collect($c['mancanti'])->firstWhere('testo', 'zzqxw pippo');
        $this->assertSame(2, $mancante['volte']);
        $this->assertSame([], $mancante['tipi']);
        $this->assertNull(collect($c['frasi'])->firstWhere('testo', 'idraulico'));
    }

    public function test_comando_e_pagina_solo_per_max(): void
    {
        $this->ricerca('zzqxw pippo', 0);

        $this->artisan('ricerca:classifica', ['--giorni' => 7])->expectsOutputToContain('1 ricerche, 1 senza risultato')->assertSuccessful();

        $this->actingAs(User::factory()->create())->get(route('admin.classifica-ricerche.index'))->assertForbidden();
        $this->actingAs(User::factory()->create(['is_super_admin' => true]))->get(route('admin.classifica-ricerche.index', ['giorni' => 7]))
            ->assertOk()->assertSee('zzqxw pippo')->assertSee('manca il tag', false);
    }
}
