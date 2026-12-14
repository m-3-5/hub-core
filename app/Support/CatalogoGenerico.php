<?php

namespace App\Support;

use Illuminate\Support\Str;

/** Il magazzino generico per tipo di attività (config/catalogo_generico.php): parole per la ricerca, reparto trovato, tipo. */
class CatalogoGenerico
{
    /**
     * Tipo della mappa → mestiere di config/mestieri.php (e, se serve, solo alcuni suoi servizi): i servizi diventano
     * i «reparti» del magazzino di base. Così un elettricista trovato sulla mappa ha già «Guasti e riparazioni», «Quadro elettrico»…
     */
    public const MESTIERI = [
        'electrician' => ['elettricista', null],
        'plumber' => ['idraulico', null], 'hvac' => ['idraulico', ['caldaia', 'riscaldamento', 'condizionatori']], 'heating_engineer' => ['idraulico', ['caldaia', 'riscaldamento', 'scaldabagno']],
        'builder' => ['edilizia', null], 'stonemason' => ['edilizia', ['muri', 'muretti', 'facciate']], 'tiler' => ['edilizia', ['pavimenti']], 'roofer' => ['edilizia', ['tetti', 'impermeabilizzazioni']],
        'plasterer' => ['imbianchino', ['cartongesso', 'muffa']], 'painter' => ['imbianchino', null],
        'carpenter' => ['falegname', null], 'joiner' => ['falegname', null], 'cabinet_maker' => ['falegname', ['mobili', 'riparazioni']], 'window_construction' => ['falegname', ['finestre', 'porte']],
        'metal_construction' => ['fabbro', null], 'blacksmith' => ['fabbro', ['saldature', 'ringhiere', 'cancelli']], 'locksmith' => ['fabbro', ['apertura', 'porte_blindate']],
        'gardener' => ['giardiniere', null], 'landscaper' => ['giardiniere', null],
        'car_repair' => ['auto', ['tagliando', 'revisione', 'riparazioni', 'elettrauto', 'climatizzatore', 'soccorso', 'gpl_metano']], 'tyres' => ['auto', ['gomme']], 'car_body' => ['auto', ['carrozzeria']],
        'hairdresser' => ['parrucchiere', null], 'beauty' => ['estetista', null], 'massage' => ['estetista', ['massaggi']],
        'dentist' => ['salute', ['dentista', 'igiene', 'ortodonzia', 'impianti']], 'doctors' => ['salute', ['medico', 'analisi']], 'clinic' => ['salute', ['medico', 'analisi', 'fisioterapia']],
        'physiotherapist' => ['salute', ['fisioterapia']], 'psychotherapist' => ['salute', ['psicologo']], 'medical_supply' => ['salute', ['ortopedia']], 'veterinary' => ['salute', ['veterinario']],
        'hardware' => ['ferramenta', null], 'doityourself' => ['ferramenta', null],
        'supermarket' => ['alimentari', ['alimentari', 'prodotti_tipici', 'consegna']], 'convenience' => ['alimentari', ['alimentari', 'consegna']],
        'bakery' => ['alimentari', ['panificio']], 'butcher' => ['alimentari', ['macelleria']], 'greengrocer' => ['alimentari', ['frutta']], 'farm' => ['agricoltura', ['vendita_diretta', 'frantoio']],
        'restaurant' => ['ristorazione', ['ristorante', 'pizzeria', 'asporto', 'eventi', 'catering', 'tipico']], 'fast_food' => ['ristorazione', ['asporto', 'pizzeria']],
        'cafe' => ['ristorazione', ['bar']], 'bar' => ['ristorazione', ['bar']], 'pub' => ['ristorazione', ['bar']],
        'hotel' => ['alloggi', ['hotel', 'gruppi']], 'guest_house' => ['alloggi', ['bb', 'casa_vacanza']], 'apartment' => ['alloggi', ['casa_vacanza']], 'chalet' => ['alloggi', ['casa_vacanza', 'agriturismo']],
        'computer' => ['informatica', null], 'it' => ['informatica', null], 'mobile_phone' => ['informatica', ['telefoni', 'assistenza_pc']],
        'cleaning' => ['pulizie', null], 'moving_company' => ['trasporti', ['traslochi', 'sgomberi']], 'taxi' => ['trasporti', ['taxi']], 'courier' => ['trasporti', ['corriere', 'trasporto_merci']],
        'agrarian' => ['agricoltura', ['macchine', 'lavori_campi']],
    ];

    /** @var array<string, ?array> */
    private static array $memo = [];

    public static function voce(?string $chiave): ?array
    {
        if (! $chiave) {
            return null;
        }
        if (array_key_exists($chiave, self::$memo)) {
            return self::$memo[$chiave];
        }
        $voce = config('catalogo_generico.'.$chiave);
        [$mestiere, $soli] = self::MESTIERI[$chiave] ?? [null, null];
        $m = $mestiere ? config('mestieri.'.$mestiere) : null;
        if ($m) {
            $voce ??= ['tipo' => 'servizio', 'macro' => $m[1], 'reparti' => []];
            foreach ($m[2] as $k => [$nome, $parole]) {
                if ($soli === null || in_array($k, $soli, true)) {
                    // stesso nome nel magazzino e nel mestiere (Dentista, Medico, Veterinario): le parole si sommano
                    $voce['reparti'][$nome] = isset($voce['reparti'][$nome]) ? $voce['reparti'][$nome].' '.$parole : $parole;
                }
            }
        }
        if ($voce) {
            // parole sempre minuscole e senza accenti, come la ricerca
            $voce['reparti'] = array_map(fn ($p) => trim((string) preg_replace('/[\s,;]+/', ' ', Str::lower(Str::ascii((string) $p)))), (array) $voce['reparti']);
        }

        return self::$memo[$chiave] = $voce;
    }

    /** Tutte le parole dei prodotti e servizi di quel tipo di attività (il «magazzino di base»). */
    public static function parole(?string $chiave): string
    {
        $v = self::voce($chiave);

        return $v ? implode(' ', array_map(fn ($n, $p) => Str::lower(Str::ascii($n)).' '.$p, array_keys($v['reparti']), $v['reparti'])) : '';
    }

    /** Il reparto che contiene la cosa cercata («tachipirina» → «Farmaci da banco»), se c'è. */
    public static function reparto(?string $chiave, array $radici): ?string
    {
        // Con le liste lunghe (14/12/2026) una parola può stare in più reparti: vince quello con più parole della ricerca, a pari il primo
        $meglio = null;
        $punti = 0;
        foreach ((array) (self::voce($chiave)['reparti'] ?? []) as $nome => $parole) {
            $n = count(array_filter($radici, fn ($r) => strlen($r) >= 3 && str_contains($parole, $r)));
            if ($n > $punti) {
                [$meglio, $punti] = [$nome, $n];
            }
        }

        return $meglio;
    }

    /** negozio | servizio | cibo | salute | altro: dal catalogo, altrimenti dal tipo della mappa (shop = negozio, craft/office = servizio…). */
    public static function tipo(?string $chiave, ?string $gruppoMappa = null): string
    {
        return self::voce($chiave)['tipo'] ?? match ($gruppoMappa) {
            'shop' => 'negozio',
            'craft', 'office' => 'servizio',
            'healthcare' => 'salute',
            default => 'altro',
        };
    }

    public const TIPI = ['negozio' => '🛍️ Negozi', 'cibo' => '🍝 Cibo e locali', 'salute' => '🩺 Salute', 'servizio' => '🔧 Servizi', 'altro' => '📌 Altro'];
}
