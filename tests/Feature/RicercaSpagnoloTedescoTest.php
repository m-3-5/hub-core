<?php

namespace Tests\Feature;

use App\Support\RicercaLocale;
use App\Support\RicercaWeb;
use Tests\TestCase;

/** Fase 9: chi scrive in spagnolo o in tedesco trova lo stesso tipo di attività. */
class RicercaSpagnoloTedescoTest extends TestCase
{
    public function test_parole_spagnole_e_tedesche_trovano_il_tipo_giusto(): void
    {
        foreach ([
            'fontanero' => 'plumber', 'klempner' => 'plumber', 'farmacia' => 'pharmacy', 'apotheke' => 'pharmacy',
            'zahnarzt' => 'dentist', 'panaderia' => 'bakery', 'baeckerei' => 'bakery', 'ferreteria' => 'hardware',
            'friseur' => 'hairdresser', 'peluqueria' => 'hairdresser', 'cerrajero' => 'locksmith', 'fahrschule' => 'driving_school',
        ] as $parola => $tipo) {
            $this->assertContains($tipo, RicercaWeb::categorie(RicercaLocale::radici($parola)), $parola);
        }
    }

    public function test_le_parole_vuote_spagnole_e_tedesche_non_contano(): void
    {
        $this->assertSame(RicercaLocale::radici('fontanero'), RicercaLocale::radici('necesito un fontanero'));
        $this->assertSame(RicercaLocale::radici('klempner'), RicercaLocale::radici('ich brauche einen Klempner'));
    }
}
