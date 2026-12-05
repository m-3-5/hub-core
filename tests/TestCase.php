<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Le richieste finte dei test dicono «browser inglese» (Symfony): qui partono in italiano, come la maggior parte dei visitatori.
        // I test delle lingue cambiano l'intestazione o usano ?lingua=.
        $this->withHeader('Accept-Language', 'it-IT,it;q=0.9');
    }
}
