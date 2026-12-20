<?php

namespace App\Support\Operatore;

use App\Models\Tenant;

/**
 * Il testo del consenso a Max Junior (versione OperatoreConsenso::VERSIONE), nella lingua di chi lo legge.
 * Se cambia qualcosa di sostanza qui, cambiare anche la VERSIONE: i titolari dovranno riaccettarlo.
 */
class ConsensoTesto
{
    /** @return array{titolo: string, intro: string, fa: list<string>, non_fa: list<string>, altro: list<string>, spunta: string} */
    public static function parti(Tenant $tenant): array
    {
        return [
            'titolo' => __('Consenso all\'assistente IA Max Junior'),
            'intro' => __('Io, titolare o legale rappresentante di «:nome», autorizzo M 3.5 S.R.L. ad attivare per la mia attività l\'assistente IA «Max Junior» su inm35.it.', ['nome' => $tenant->name]),
            'fa' => [
                __('legge i dati della mia attività su inm35.it (sito, promo) e i messaggi che i clienti mandano alla mia attività;'),
                __('dei clienti legge solo il nome di battesimo e il testo del messaggio, mai email né telefono;'),
                __('prepara bozze di testi del sito, promo, prodotti, servizi e risposte ai clienti;'),
                __('per i prodotti e i servizi nuovi propone un prezzo, che vedo e decido io prima di approvare;'),
                __('per le bozze prepara anche foto, immagini, video e il logo, che vedo prima di approvare.'),
            ],
            'non_fa' => [
                __('niente viene pubblicato né inviato ai clienti senza la mia approvazione nell\'app o quella di M 3.5 S.R.L.;'),
                __('non gestisce pagamenti né rimborsi, non cambia i prezzi che ci sono già e non cancella niente.'),
            ],
            'altro' => [
                __('I dati passano dal servizio Muse di Meta e dagli altri fornitori indicati nella privacy di inm35.it. Il registro di quello che Max Junior legge e fa si cancella dopo 12 mesi.'),
                __('Posso revocare il consenso quando voglio da questa pagina o scrivendo a info@inm35.net: Max Junior si ferma subito per la mia attività. I contenuti già approvati e pubblicati restano, finché non chiedo di toglierli.'),
                __('Nuove funzioni (per esempio gli annunci) solo con un nuovo consenso.'),
            ],
            'spunta' => __('Ho letto e accetto: autorizzo l\'assistente IA Max Junior per la mia attività.'),
        ];
    }

    /** Il testo intero in una stringa, da salvare con il consenso come prova di cosa è stato accettato. */
    public static function comeTesto(Tenant $tenant): string
    {
        $p = self::parti($tenant);

        return implode("\n", array_merge(
            [$p['titolo'], '', $p['intro'], ''],
            array_map(fn ($r) => '- '.$r, $p['fa']),
            [''],
            array_map(fn ($r) => '- '.$r, $p['non_fa']),
            [''],
            $p['altro'],
            ['', '[x] '.$p['spunta']],
        ));
    }
}
