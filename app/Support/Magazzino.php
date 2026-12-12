<?php

namespace App\Support;

use App\Models\ProdottoMagazzino;
use App\Models\Tenant;

/**
 * Regole del Magazzino 35 (prezzi di Max del 12/12/2026, «paghi quello che usi», niente canoni):
 * - accensione 1 € una volta sola (lo copre il regalo di 15 €): fino a 300 prodotti, si trovano nella ricerca del paese;
 * - ogni 500 prodotti in più: 1 € una volta sola;
 * - vetrina pubblica (`/vetrina/{tenant}`, anche su Google): 1 € una volta sola, oppure la accende Max;
 * - pacchetti Premium e Business (e il vecchio livello Premium): 5.000 prodotti e vetrina inclusi;
 * - modifiche, carico e scarico, file Excel/CSV e prenotazioni sempre gratis;
 * - chi aveva già prodotti prima del 13/12/2026 resta acceso con i suoi 500, senza pagare.
 * Col credito spento (o per lo staff) tutto come prima: acceso, 500 prodotti.
 */
class Magazzino
{
    public const LIMITE_SILVER = 500;

    public const LIMITE_PREMIUM = 5000;

    public const LIMITE_PROVA = 300;

    public const BLOCCO = 500;

    /** Chi aveva prodotti caricati prima di questo giorno tiene il magazzino gratis con 500 prodotti. */
    public const VECCHI_FINO_AL = '2026-12-13';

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

    /** Il magazzino si paga col credito? (no col credito spento, per abbonati e staff) */
    public static function aPagamento(Tenant $tenant): bool
    {
        return PayPerUse::enabled() && ! PayPerUse::exempt($tenant);
    }

    private static function stato(Tenant $tenant): array
    {
        return (array) ($tenant->settings['magazzino'] ?? []);
    }

    private static function conPacchetto(Tenant $tenant): bool
    {
        return $tenant->tier() === 'premium' || (int) (Packages::current($tenant)['magazzino'] ?? 0) >= self::LIMITE_PREMIUM;
    }

    /** Aveva già prodotti prima dei prezzi nuovi: resta acceso gratis con 500 prodotti. */
    public static function vecchioCliente(Tenant $tenant): bool
    {
        return ProdottoMagazzino::query()->where('tenant_id', $tenant->id)->where('created_at', '<', self::VECCHI_FINO_AL)->exists();
    }

    /** Si possono caricare prodotti? */
    public static function attivo(Tenant $tenant): bool
    {
        return ! self::aPagamento($tenant)
            || ! empty(self::stato($tenant)['attivo_at'])
            || self::conPacchetto($tenant)
            || self::vecchioCliente($tenant);
    }

    /** Quanti prodotti si possono caricare in tutto. */
    public static function limite(Tenant $tenant): int
    {
        $piu = (int) (self::stato($tenant)['piu'] ?? 0) * self::BLOCCO;

        if (self::conPacchetto($tenant)) {
            return self::LIMITE_PREMIUM + $piu;
        }
        if (! self::aPagamento($tenant) || self::vecchioCliente($tenant)) {
            return self::LIMITE_SILVER + $piu;
        }

        return self::LIMITE_PROVA + $piu;
    }

    /** La vetrina pubblica: comprata (1 €) o accesa da Max, pacchetto Premium o Business, vecchio Premium. */
    public static function vetrinaAttiva(Tenant $tenant): bool
    {
        return (bool) ($tenant->settings['vetrina'] ?? false)
            || $tenant->tier() === 'premium'
            || (bool) (Packages::current($tenant)['vetrina'] ?? false);
    }

    public static function prezzo(Tenant $tenant, string $cosa): int
    {
        return self::aPagamento($tenant) ? PayPerUse::priceCents($tenant, 'mag_'.$cosa) : 0;
    }

    /** Accende il magazzino (1 €). false = credito finito. */
    public static function accendi(Tenant $tenant): bool
    {
        if (self::attivo($tenant)) {
            return true;
        }
        if (! PayPerUse::charge($tenant, 'mag_attiva', $tenant->id, 'accensione, fino a '.self::LIMITE_PROVA.' prodotti')) {
            return false;
        }
        self::salva($tenant, fn (array $m) => $m + ['attivo_at' => now()->toIso8601String()]);

        return true;
    }

    /** 500 prodotti in più (1 €). false = credito finito. */
    public static function aggiungiPosti(Tenant $tenant): bool
    {
        $n = (int) (self::stato($tenant)['piu'] ?? 0) + 1;
        if (self::aPagamento($tenant) && ! PayPerUse::charge($tenant, 'mag_piu', $n, self::BLOCCO.' prodotti in più')) {
            return false;
        }
        self::salva($tenant, fn (array $m) => ['piu' => $n] + $m);

        return true;
    }

    /** Accende la vetrina pubblica (1 €). false = credito finito. */
    public static function compraVetrina(Tenant $tenant): bool
    {
        if (self::vetrinaAttiva($tenant)) {
            return true;
        }
        if (self::aPagamento($tenant) && ! PayPerUse::charge($tenant, 'mag_vetrina', $tenant->id, 'vetrina pubblica')) {
            return false;
        }
        $tenant->refresh();
        $settings = $tenant->settings ?? [];
        $settings['vetrina'] = true;
        $tenant->forceFill(['settings' => $settings])->save();

        return true;
    }

    private static function salva(Tenant $tenant, callable $cambia): void
    {
        $tenant->refresh();
        $settings = $tenant->settings ?? [];
        $settings['magazzino'] = $cambia((array) ($settings['magazzino'] ?? []));
        $tenant->forceFill(['settings' => $settings])->save();
    }

    /** Messaggio dopo un caricamento da file. */
    public static function esito(array $e): string
    {
        $t = $e['salvati'].' prodotti salvati ('.$e['nuovi'].' nuovi, '.$e['aggiornati'].' aggiornati). Chi cerca uno di questi nel vostro comune trova voi.';
        if ($e['oltre'] > 0) {
            $t .= ' '.$e['oltre'].' non entrano: altri '.self::BLOCCO.' prodotti costano 1 €, una volta sola (tasto «＋ '.self::BLOCCO.' prodotti» nel magazzino).';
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
