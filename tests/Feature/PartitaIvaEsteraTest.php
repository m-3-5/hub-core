<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Validator;
use M35\HubSitebuilder\Services\SiteContent;
use Tests\TestCase;

/** Il sito con l'IA si fa anche da altri paesi: la partita IVA può essere francese, tedesca, spagnola... */
class PartitaIvaEsteraTest extends TestCase
{
    private function valida(string $vat): bool
    {
        return Validator::make(['vat' => $vat], ['vat' => SiteContent::rules()['vat']])->passes();
    }

    public function test_si_accettano_la_partita_iva_italiana_e_quelle_estere(): void
    {
        foreach (['01234567890', 'IT 01234567890', 'FR12345678901', 'fr 12 345 678 901', 'DE123456789', 'ESX1234567X'] as $buona) {
            $this->assertTrue($this->valida($buona), $buona);
        }
        foreach (['123', 'ciao', 'FR12'] as $sbagliata) {
            $this->assertFalse($this->valida($sbagliata), $sbagliata);
        }
    }

    public function test_l_italiana_resta_di_sole_cifre_e_l_estera_tiene_la_sigla_del_paese(): void
    {
        $this->assertSame('01234567890', SiteContent::vat('IT 01234567890'));
        $this->assertSame('01234567890', SiteContent::vat('012 345 678 90'));
        $this->assertSame('FR12345678901', SiteContent::vat('fr 12 345 678 901'));
        $this->assertSame('DE123456789', SiteContent::vat('DE-123.456.789'));
        $this->assertNull(SiteContent::vat(''));
    }
}
