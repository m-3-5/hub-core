<?php

namespace App\Support;

use App\Models\Tenant;

/**
 * Regole del Magazzino 35, allineate ai prezzi col credito (12/12/2026):
 * «Si trova nella ricerca» gratis per tutti fino a 500 prodotti;
 * pacchetti Premium e Business (e il vecchio livello Premium): fino a 5.000 prodotti e vetrina pubblica inclusa;
 * per gli altri la vetrina la accende Max.
 */
class Magazzino
{
    public const LIMITE_SILVER = 500;

    public const LIMITE_PREMIUM = 5000;

    /** Modelli Excel da scaricare: settore => [nome, categorie d'esempio] */
    public const MODELLI = [
        'generico' => ['Negozio (generico)', ['Varie']],
        'ferramenta' => ['Ferramenta e casa', ['Utensili', 'Colori e vernici', 'Elettricità', 'Idraulica', 'Giardino']],
        'alimentari' => ['Alimentari e market', ['Pasta e riso', 'Conserve', 'Bevande', 'Prodotti tipici', 'Casa e pulizia']],
        'abbigliamento' => ['Abbigliamento e scarpe', ['Donna', 'Uomo', 'Bambino', 'Scarpe', 'Accessori']],
        'sanitaria' => ['Sanitaria e parafarmacia', ['Ausili', 'Ortopedia', 'Igiene', 'Cura della persona']],
        'elettronica' => ['Elettronica e telefonia', ['Telefoni', 'Accessori', 'Computer', 'Elettrodomestici']],
        'bellezza' => ['Profumeria e bellezza', ['Viso', 'Corpo', 'Capelli', 'Profumi', 'Trucco']],
        'ricambi' => ['Ricambi auto e moto', ['Auto', 'Moto', 'Pneumatici', 'Oli e liquidi', 'Accessori']],
    ];

    public const INTESTAZIONI = ['Codice', 'Nome prodotto', 'Categoria', 'Prezzo', 'Quantità', 'Scorta minima', 'Descrizione'];

    public static function limite(Tenant $tenant): int
    {
        if ($tenant->tier() === 'premium') {
            return self::LIMITE_PREMIUM; // vecchio abbonamento Premium
        }

        return max(self::LIMITE_SILVER, (int) (Packages::current($tenant)['magazzino'] ?? 0));
    }

    /** La vetrina pubblica: pacchetto Premium o Business (o vecchio Premium), oppure accesa da Max. */
    public static function vetrinaAttiva(Tenant $tenant): bool
    {
        return $tenant->tier() === 'premium'
            || (bool) (Packages::current($tenant)['vetrina'] ?? false)
            || (bool) ($tenant->settings['vetrina'] ?? false);
    }

    /** Messaggio dopo un caricamento da file. */
    public static function esito(array $e): string
    {
        $t = $e['salvati'].' prodotti salvati ('.$e['nuovi'].' nuovi, '.$e['aggiornati'].' aggiornati). Chi cerca uno di questi nel vostro comune trova voi.';
        if ($e['oltre'] > 0) {
            $t .= ' '.$e['oltre'].' non entrano: con il pacchetto Premium o Business arrivate a '.number_format(self::LIMITE_PREMIUM, 0, ',', '.').' prodotti.';
        }

        return $t;
    }

    /** Testo dell'invito alla scheda (bozza: la manda Max). Per O.M.A. e tutti: niente parole come «acconto» o «contratto». */
    public static function invito(Tenant $t, string $link): string
    {
        $ente = $t->type === 'ente';
        $dove = $t->comune ? ' a '.$t->comune : ' nel vostro paese';

        return 'Buongiorno '.$t->name.",
"
            .'sono Massimo Castronuovo di M 3.5 (piramide35.com e inm35.it). Abbiamo preparato '.($ente ? 'la scheda del vostro ente' : 'la vostra scheda').' gratuita nella ricerca del paese: '
            .'chi cerca'.$dove.' un servizio o un prodotto che avete trova voi, con i vostri contatti.'."

"
            .'Da questo link, senza password, potete spuntare cosa fate e i comuni dove lavorate'.($ente ? '' : ' e, se avete un negozio, tenere i prodotti dal telefono (anche da Excel)').":
"
            .$link."

"
            .'Per qualsiasi cosa rispondete pure qui. Grazie!';
    }
}
