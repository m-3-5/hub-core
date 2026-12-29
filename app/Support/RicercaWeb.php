<?php

namespace App\Support;

use App\Models\AttivitaTrovata;
use App\Models\Tenant;
use App\Services\GeminiModelResolver;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Throwable;

/**
 * Ricerca fuori dall'app, quando nell'app non c'è niente (piano di Max del 13/12/2026, «tre gradini»):
 *  1) i nostri dati: le attività dell'app (RicercaLocale, prima di arrivare qui) e poi i profili nascosti già trovati nel paese;
 *  2) la mappa libera OpenStreetMap: prima il paese, poi i dintorni (15 km); gratis, una chiamata ogni 15 giorni, poi la copia salvata;
 *  3) Gemini con la ricerca web (Google), solo se non c'è ancora niente: risposta salvata 15 giorni e tetto al giorno.
 * Niente negozi online, catene o marketplace (Max: in app portiamo chi NON vende già online).
 * Ogni risultato ha la sua «zona» (paese, dintorni, web): su piramide35 escono in riquadri da aprire.
 * Ogni attività trovata diventa un profilo nascosto (AttivitaTrovata): mai pubblico, si arricchisce a ogni ricerca.
 * Al cittadino esce «trovata sul web, da verificare» con nome, indirizzo, telefono e link: poi il feedback dice se è vera.
 */
class RicercaWeb
{
    /** Parole italiane per i tipi di attività della mappa (valori di shop/amenity/craft/healthcare/office/tourism/leisure). */
    private const PAROLE = [
        'optician' => 'ottico ottica occhiali lenti vista', 'pharmacy' => 'farmacia farmaci medicine', 'chemist' => 'profumeria detersivi',
        'hairdresser' => 'parrucchiere parrucchiera capelli barbiere taglio', 'beauty' => 'estetista estetica unghie ceretta',
        'bakery' => 'panificio forno pane panetteria', 'pastry' => 'pasticceria dolci torte', 'butcher' => 'macelleria carne macellaio',
        'supermarket' => 'supermercato spesa alimentari', 'convenience' => 'alimentari minimarket spesa', 'greengrocer' => 'frutta verdura fruttivendolo',
        'deli' => 'gastronomia salumi formaggi', 'wine' => 'enoteca vino vini', 'alcohol' => 'enoteca vino liquori', 'seafood' => 'pescheria pesce',
        'hardware' => 'ferramenta attrezzi trapano viti utensili', 'doityourself' => 'ferramenta bricolage fai da te attrezzi', 'paint' => 'colori vernici',
        'car_repair' => 'meccanico officina auto riparazione', 'car' => 'concessionaria auto', 'tyres' => 'gommista gomme pneumatici',
        'car_parts' => 'ricambi auto', 'motorcycle' => 'moto motociclette', 'bicycle' => 'bici biciclette',
        'clothes' => 'abbigliamento vestiti', 'shoes' => 'scarpe calzature', 'jewelry' => 'gioielleria gioielli orologi',
        'electronics' => 'elettronica computer elettrodomestici', 'mobile_phone' => 'telefonia cellulare telefono smartphone riparazione',
        'computer' => 'computer informatica pc', 'appliance' => 'elettrodomestici', 'furniture' => 'mobili arredamento', 'florist' => 'fiori fioraio fiorista',
        'garden_centre' => 'vivaio piante giardino', 'pet' => 'animali cani gatti mangime', 'tobacco' => 'tabacchi sigarette', 'newsagent' => 'edicola giornali',
        'books' => 'libreria libri', 'stationery' => 'cartoleria cancelleria', 'toys' => 'giocattoli', 'gift' => 'regali', 'cosmetics' => 'cosmetici profumeria',
        'laundry' => 'lavanderia', 'dry_cleaning' => 'lavanderia tintoria', 'copyshop' => 'copisteria fotocopie stampa', 'photo' => 'fotografo foto',
        'bar' => 'bar', 'cafe' => 'bar caffe colazione', 'pub' => 'pub birra', 'restaurant' => 'ristorante pranzo cena mangiare trattoria',
        'fast_food' => 'panini pizza rosticceria asporto', 'ice_cream' => 'gelateria gelato', 'dentist' => 'dentista denti', 'doctors' => 'medico dottore ambulatorio',
        'clinic' => 'clinica ambulatorio medico', 'veterinary' => 'veterinario animali', 'physiotherapist' => 'fisioterapista fisioterapia',
        'bank' => 'banca bancomat', 'atm' => 'bancomat', 'post_office' => 'posta poste ufficio postale spedire', 'fuel' => 'distributore benzina carburante gasolio metano',
        'hotel' => 'hotel albergo dormire alloggio', 'guest_house' => 'b&b bed breakfast affittacamere dormire alloggio', 'driving_school' => 'scuola guida patente',
        'fitness_centre' => 'palestra fitness', 'sports_centre' => 'centro sportivo sport', 'plumber' => 'idraulico', 'electrician' => 'elettricista',
        'carpenter' => 'falegname legno', 'builder' => 'impresa edile muratore', 'painter' => 'imbianchino pittore', 'accountant' => 'commercialista',
        'lawyer' => 'avvocato', 'insurance' => 'assicurazione', 'estate_agent' => 'agenzia immobiliare case', 'travel_agency' => 'agenzia viaggi',
        // Tutti i settori (14/12/2026): il nome che esce sulla scheda (la prima parola) per i tipi più frequenti nelle regioni
        'herbalist' => 'erboristeria erbe tisane', 'medical_supply' => 'sanitaria ortopedia', 'hearing_aids' => 'apparecchi acustici udito', 'psychotherapist' => 'psicologo psicoterapeuta',
        'cheese' => 'caseificio formaggi mozzarella', 'dairy' => 'latteria latte', 'pasta' => 'pastificio pasta fresca', 'winery' => 'cantina vino', 'coffee' => 'torrefazione caffe',
        'confectionery' => 'dolciumi caramelle cioccolato', 'nightclub' => 'discoteca', 'houseware' => 'casalinghi pentole', 'variety_store' => 'emporio bazar',
        'perfumery' => 'profumeria profumi', 'kitchen' => 'cucine', 'bed' => 'materassi letti', 'interior_decoration' => 'arredo casa', 'curtain' => 'tende',
        'e-cigarette' => 'svapo sigaretta elettronica', 'kiosk' => 'chiosco edicola', 'telecommunication' => 'telefonia internet fibra', 'electronics_repair' => 'riparazioni elettroniche tv',
        'watches' => 'orologi orologiaio', 'bag' => 'borse valigie', 'leather' => 'pelletteria', 'baby_goods' => 'prima infanzia passeggini', 'boutique' => 'boutique abbigliamento',
        'trade' => 'materiali edili edilizia', 'car_rental' => 'noleggio auto furgoni', 'motorcycle_repair' => 'officina moto', 'car_wash' => 'autolavaggio lavaggio auto',
        'sports' => 'articoli sportivi sport', 'fishing' => 'pesca articoli da pesca', 'musical_instrument' => 'strumenti musicali', 'swimming_pool' => 'piscina nuoto',
        'dance' => 'scuola di danza ballo', 'music_school' => 'scuola di musica', 'language_school' => 'scuola di lingue', 'kindergarten' => 'asilo nido', 'school' => 'scuola ripetizioni',
        'beach_resort' => 'lido stabilimento balneare spiaggia', 'tattoo' => 'tatuaggi tatuatore', 'bookmaker' => 'scommesse', 'events_venue' => 'sala ricevimenti', 'cinema' => 'cinema film',
        'museum' => 'museo mostra', 'hostel' => 'ostello', 'camp_site' => 'campeggio', 'caravan_site' => 'area camper', 'tax_advisor' => 'consulente fiscale', 'notary' => 'notaio',
        'funeral_directors' => 'onoranze funebri', 'energy_supplier' => 'luce gas', 'tailor' => 'sartoria sarta', 'shoemaker' => 'calzolaio', 'locksmith' => 'fabbro chiavi serrature',
        'metal_construction' => 'fabbro carpenteria metallica', 'gardener' => 'giardiniere giardinaggio', 'cleaning' => 'pulizie impresa di pulizie', 'moving_company' => 'traslochi',
        'taxi' => 'taxi ncc', 'roofer' => 'tetti coperture', 'it' => 'informatica computer', 'farm' => 'azienda agricola',
        // Senise, dati Google (15/12/2026): riscaldamento, patronati, ospedale
        'firewood' => 'legna pellet legna da ardere', 'fireplace' => 'stufe camini pellet', 'agrarian' => 'agraria consorzio agrario mangimi pellet',
        'gas' => 'bombole gas gpl', 'sawmill' => 'segheria legname legna', 'chimney_sweeper' => 'spazzacamino canna fumaria',
        'union' => 'patronato sindacato caf', 'hospital' => 'ospedale pronto soccorso',
    ];

    /**
     * @param  ?float  $lat  posizione di chi cerca (solo per le grandi città, arrotondata: non si salva)
     * @param  ?float  $km  raggio scelto per le grandi città
     * @return array{trovate: array<int, array>, google: ?string, zona_ampia?: array, raggio?: array}
     */
    public static function trova(string $testo, string $comune, ?float $lat = null, ?float $lon = null, ?float $km = null): array
    {
        $vuoto = ['trovate' => [], 'google' => null];
        // Le schede e la mappa sono in italiano: «pharmacy on duty» si cerca come «farmacia on duty» (28/12/2026)
        $italiano = RicercaLingue::inItaliano($testo);
        $radici = ($italiano ? RicercaLocale::radici($italiano) : []) ?: RicercaLocale::radici($testo);
        if (! config('hub.ricerca.web') || ! $radici || mb_strlen($comune) < 2) {
            return $vuoto;
        }

        $aperto = Orari::vuoleAperto($testo);   // «aperto ora», «di turno», «orari»: prima chi è aperto adesso
        $nellApp = self::nomiInApp($comune);
        $fuori = fn (array $x) => ! in_array(Str::slug($x['nome']), $nellApp, true);
        $tipi = self::categorie($radici);

        // Grandi città (Max 13/12/2026): niente città intera. Prima si chiede «cerco entro X km da te?», poi si cerca solo lì intorno.
        if (self::grande($comune)) {
            if ($km === null) {
                return $vuoto + ['zona_ampia' => ['comune' => $comune, 'km' => (float) config('hub.ricerca.raggio_km', 2), 'max' => (float) config('hub.ricerca.raggio_max_km', 10)]];
            }

            return self::nelRaggio($testo, $radici, $comune, $lat, $lon, $km, $fuori, $tipi, $aperto);
        }

        // Paese normale: la prima ricerca lo riempie tutto dalla mappa, dopo la risposta (gratis, una volta ogni 15 giorni)
        self::popolaDopo($comune);

        // 1° gradino (seconda parte): i profili nascosti già trovati nel paese con ricerche simili. Gratis.
        $da = $lat !== null && $lon !== null ? [$lat, $lon] : null;   // «vicino a me»: se il telefono dà la posizione, il più vicino prima
        $noti = self::daiProfili($radici, $comune, $testo, $tipi, $aperto, $da);
        if ($noti) {
            return ['trovate' => $noti, 'google' => null];
        }

        // 2° gradino: la mappa libera, prima il paese poi i dintorni
        $paese = self::dallaMappa($radici, array_filter(self::puntiDelPaese($comune), $fuori), $tipi, $aperto, $da);
        $nomiPaese = array_map(fn ($x) => Str::slug($x['nome']), self::puntiDelPaese($comune));
        $dintorni = self::dallaMappa($radici, array_filter(self::puntiDeiDintorni($comune, false),
            fn ($x) => $fuori($x) && ! in_array(Str::slug($x['nome']), $nomiPaese, true)), $tipi, $aperto, $da);
        if ($paese || $dintorni) {
            return ['trovate' => array_merge(self::salva($paese, $comune, $testo, 'paese'), self::salva($dintorni, $comune, $testo, 'dintorni')), 'google' => null];
        }

        // 3° gradino: Gemini con la ricerca web
        $web = self::dalWeb($testo, $radici, $comune);
        $web['trovate'] = self::salva(array_values(array_filter($web['trovate'], $fuori)), $comune, $testo, 'web');

        return $web;
    }

    /** @var array<int, string> gli ultimi errori di mappa e Gemini (li mostra ricerca:prova) */
    public static array $errori = [];

    /** @var array<string, array<int, string>>|null le parole di ogni tipo di attività (mappa + magazzino generico + sinonimi), pronte */
    private static ?array $voci = null;

    /** @return array<string, array<int, string>> le parole di ogni tipo di attività, preparate una volta sola */
    private static function voci(): array
    {
        return self::$voci ??= collect(array_unique(array_merge(array_keys(self::PAROLE), array_keys((array) config('ricerca_sinonimi', [])), array_keys((array) config('catalogo_generico', [])), array_keys(CatalogoGenerico::MESTIERI))))
            ->mapWithKeys(fn ($k) => [$k => array_values(array_unique(preg_split('/[^a-z0-9&]+/', Str::lower(Str::ascii(
                (self::PAROLE[$k] ?? '').' '.config('ricerca_sinonimi.'.$k, '').' '.self::senzaGeneriche(CatalogoGenerico::parole($k)).' '.str_replace('_', ' ', $k))), -1, PREG_SPLIT_NO_EMPTY)))])
            ->all();
    }

    /**
     * Tutte le parole che la ricerca conosce (nomi dei tipi, sinonimi, magazzino generico, altre lingue): il vocabolario
     * con cui il Correttore sistema gli errori di battitura (20/12/2026).
     *
     * @return array<int, string>
     */
    public static function vocabolario(): array
    {
        return array_values(array_unique(array_merge(...array_values(self::voci()))));
    }

    /**
     * I tipi di attività che una ricerca chiama in causa, «come fa Google» (Max 13/12/2026): anche le parole vicine e le altre lingue.
     * «elettricista», «corrente saltata», «électricien» → electrician (e il negozio di materiale elettrico). Tengo i tipi col punteggio più alto.
     *
     * @return array<int, string> chiavi della mappa (es. ['electrician', 'electrical'])
     */
    public static function categorie(array $radici): array
    {
        $punti = [];
        foreach (self::voci() as $chiave => $parole) {
            $n = 0;
            foreach ($radici as $r) {
                // la parola deve somigliare davvero: stesso inizio e al massimo 3 lettere in più («pres» → presa, prese; non pressione, prestito)
                if (strlen($r) >= 3 && collect($parole)->contains(fn ($p) => str_starts_with($p, $r) && strlen($p) - strlen($r) <= 3)) {
                    $n++;
                    // mezzo punto in più a chi ha proprio quella parola (Senise 15/12/2026): «caf» è il CAF, non il caffè;
                    // «cambio automatico» è del meccanico, non dell'elettricista che ha «cambiare» e «cancello automatico»
                    if (collect($parole)->contains(fn ($p) => $p === $r || (strlen($r) >= 4 && strlen($p) === strlen($r) + 1 && str_starts_with($p, $r) && in_array(substr($p, -1), ['a', 'e', 'i', 'o', 'u'], true)))) {
                        $n += 0.5;
                    }
                }
            }
            if ($n) {
                $punti[$chiave] = $n;
            }
        }
        if (! $punti) {
            return [];
        }
        $max = max($punti);

        return array_slice(array_keys(array_filter($punti, fn ($n) => $n === $max)), 0, 6);
    }

    /**
     * Le radici «forti» dei tipi trovati (la prima parola dei sinonimi: «elettricista» → elettricist, «elettrico» → elettric):
     * servono a trovare le attività iscritte che nella scheda scrivono «impianti elettrici» quando qualcuno cerca «salvavita».
     *
     * @return array<int, string>
     */
    public static function radiciDeiTipi(array $tipi): array
    {
        return collect($tipi)->map(function ($t) {
            $prima = Str::lower(Str::ascii(Str::before(trim((string) config('ricerca_sinonimi.'.$t, '')), ' ')));

            // l'inizio della parola («elettricista» → elettric): prende anche elettrico, elettrici, elettricità
            return strlen($prima) >= 6 ? substr($prima, 0, max(6, strlen($prima) - 4)) : null;
        })->filter()->unique()->values()->all();
    }

    /**
     * Parole troppo comuni nelle lunghe liste di servizi (14/12/2026): «ricarica auto» non deve far uscire l'elettricista
     * a chi cerca «auto», né «comando da telefono» a chi cerca «telefono». Valgono solo se scritte apposta nei sinonimi del tipo.
     */
    private const GENERICHE = ['casa', 'case', 'cucina', 'auto', 'negozio', 'negozi', 'telefono', 'finestre', 'finestra', 'porte', 'porta', 'ufficio',
        'condominio', 'garage', 'balcone', 'rete', 'giardino', 'condizionatore', 'idraulico', 'idraulica', 'materiale', 'nuovo', 'nuova', 'vecchio', 'costo', 'prezzo', 'lavori', 'piccoli',
        'maison', 'voiture', 'cuisine', 'house', 'home', 'car', 'phone', 'garden', 'shop',
        // tutti i settori (14/12/2026): parole che stanno in troppi tipi e da sole non dicono quale («corso», «riparazione», «senza»…)
        'servizi', 'servizio', 'corso', 'corsi', 'lezioni', 'riparazione', 'riparazioni', 'assistenza', 'accessori', 'articoli', 'prodotti', 'vendita', 'senza', 'dopo', 'sotto',
        'sopra', 'tutto', 'tutti', 'molto', 'come', 'fatto', 'fatta', 'offerta', 'offerte', 'online', 'usato', 'usati', 'usate', 'aperto', 'aperta', 'domicilio', 'consegna',
        'service', 'services', 'repair', 'reparation', 'magasin', 'store', 'cours', 'lessons', 'nuove', 'nuovi', 'misura', 'urgente', 'pronto', 'intervento', 'interno', 'esterno',
        'prezzi', 'costi', 'preventivo', 'gratis', 'gratuita', 'giorno', 'notte', 'mano', 'tipo', 'stagione',
        'recupero', 'anziani'];

    private static function senzaGeneriche(string $parole): string
    {
        return implode(' ', array_diff(preg_split('/\s+/', $parole, -1, PREG_SPLIT_NO_EMPTY) ?: [], self::GENERICHE));
    }

    /** È una grande città? (elenco in config hub.ricerca.grandi_citta) */
    public static function grande(string $comune): bool
    {
        return in_array(mb_strtolower(trim($comune)), (array) config('hub.ricerca.grandi_citta', []), true);
    }

    /**
     * Riempie il paese con tutte le attività della mappa, DOPO aver risposto: chi cerca non aspetta.
     * Una volta ogni 15 giorni per paese; se la mappa non risponde si riprova alla ricerca dopo.
     */
    public static function popolaDopo(string $comune): void
    {
        $segno = 'ricerca-popolato:'.Str::slug($comune);
        // Sistema misto: se il paese sta nei file per comune non si copia nel database (entra solo chi viene trovato)
        if (! config('hub.ricerca.popola_da_solo') || Cache::has($segno) || MappaLocale::ha($comune)) {
            return;
        }
        Cache::put($segno, 'in corso', now()->addMinutes(10));   // due ricerche insieme non lo fanno partire due volte
        dispatch(function () use ($comune, $segno) {
            $punti = self::puntiDelPaese($comune, 40);
            if (! $punti) {
                Cache::forget($segno);

                return;
            }
            foreach ($punti as $p) {
                AttivitaTrovata::registra($p, $comune, $p['osm']);
            }
            Cache::put($segno, count($punti), now()->addDays(max(1, (int) config('hub.ricerca.cache_giorni', 15))));
        })->afterResponse();
    }

    /**
     * Grande città: le attività entro $km dalla persona (o dal centro, se non ha dato la posizione), dalla più vicina.
     * Si salvano solo quelle che corrispondono alla ricerca: niente città intera nel database.
     */
    private static function nelRaggio(string $testo, array $radici, string $comune, ?float $lat, ?float $lon, float $km, \Closure $fuori, array $tipiCercati = [], bool $aperto = false): array
    {
        $km = max(0.5, min((float) config('hub.ricerca.raggio_max_km', 10), $km));
        $metri = (int) round($km * 1000);
        $daTe = $lat !== null && $lon !== null;
        $raggio = ['km' => $km, 'da' => $daTe ? 'te' : 'centro'];
        // Se si capisce che tipo di attività serve, alla mappa si chiede solo quello: risposta piccola e veloce anche a Roma
        $soloQuelli = $tipiCercati ? '^('.implode('|', array_map(fn ($t) => preg_quote($t, '/'), $tipiCercati)).')$' : '.';
        $tipi = '[~"^(shop|amenity|craft|office|healthcare|tourism|leisure)$"~"'.$soloQuelli.'"][name]';

        if ($daTe) {
            // centro arrotondato a circa 500 m: chi cerca nella stessa zona usa la stessa copia salvata (e la posizione esatta non serve)
            $lat = round($lat * 200) / 200;
            $lon = round($lon * 200) / 200;
            $chiave = 'ricerca-osm2-raggio:'.$lat.':'.$lon.':'.$metri.':'.md5($soloQuelli);
            $query = "[out:json][timeout:25];nwr(around:{$metri},{$lat},{$lon}){$tipi};out center tags 600;";
        } else {
            $nome = str_replace(['"', '\\'], '', trim($comune));
            $chiave = 'ricerca-osm2-raggio:'.Str::slug($comune).':centro:'.$metri.':'.md5($soloQuelli);
            $query = '[out:json][timeout:25];node["place"~"^(city|town)$"]["name"="'.$nome.'"]->.c;nwr(around.c:'.$metri.')'.$tipi.';out center tags 600;';
        }
        // Sistema misto: se la città sta nei file per comune, si legge da lì (con i metri dalla persona o dal centro)
        $locali = MappaLocale::intorno($comune, $km, $daTe ? $lat : null, $daTe ? $lon : null);
        $punti = $locali ?? self::dallaCartina($chiave, $comune, 20, $query);

        if ($daTe && $locali === null) {
            foreach ($punti as $i => $p) {
                $punti[$i]['metri'] = isset($p['lat'], $p['lon']) ? self::metri($lat, $lon, (float) $p['lat'], (float) $p['lon']) : PHP_INT_MAX;
            }
            usort($punti, fn ($a, $b) => $a['metri'] <=> $b['metri']);
        }

        // già in ordine di distanza: si cerca tra tutte, così chi è aperto passa davanti senza perdere i più vicini
        $vicine = self::dallaMappa($radici, array_filter($punti, $fuori), $tipiCercati, $aperto);
        if ($vicine) {
            return ['trovate' => self::salva($vicine, $comune, $testo, 'vicino'), 'google' => null, 'raggio' => $raggio];
        }

        $web = self::dalWeb($testo, $radici, $comune);
        $web['trovate'] = self::salva(array_values(array_filter($web['trovate'], $fuori)), $comune, $testo, 'web');

        return $web + ['raggio' => $raggio];
    }

    /** Distanza in metri tra due punti (formula dell'emisenoverso). */
    private static function metri(float $lat1, float $lon1, float $lat2, float $lon2): int
    {
        $r = 6371000;
        $dLat = deg2rad($lat2 - $lat1);
        $dLon = deg2rad($lon2 - $lon1);
        $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLon / 2) ** 2;

        return (int) round($r * 2 * atan2(sqrt($a), sqrt(1 - $a)));
    }

    /** @return array<int, array> i profili nascosti del paese (non smentiti) che corrispondono alla ricerca; si ricordano anche questa ricerca */
    private static function daiProfili(array $radici, string $comune, string $testo, array $tipi = [], bool $aperto = false, ?array $da = null): array
    {
        $principale = collect($radici)->sortByDesc(fn ($r) => strlen($r))->first();
        // gli orari della scheda (elenchi di Max, 29/12/2026); se non ci sono, quelli della mappa del paese (file del comune), cercando lo stesso nome
        $orari = collect(MappaLocale::punti($comune) ?? [])->filter(fn ($p) => filled($p['orari'] ?? null))
            ->mapWithKeys(fn ($p) => [Str::slug($p['nome']) => $p['orari']])->all();

        return AttivitaTrovata::query()->whereRaw('LOWER(comune) = ?', [mb_strtolower($comune)])->whereNotIn('stato', AttivitaTrovata::FUORI)->whereNull('tenant_id')
            // tutte: con il limite di 300 a Senise (444 schede) alcune non uscivano mai (28/12/2026)
            ->orderByDesc('feedback_si')->orderByDesc('volte_trovata')->get()
            // Punteggio (Max 19/12/2026: per «idraulico» uscivano prima le ferramenta): la parola nel nome, nella categoria
            // o nei servizi della scheda vale di più delle parole simili della categoria; a parità resta l'ordine di prima.
            ->map(fn (AttivitaTrovata $a) => ['a' => $a, 'punti' => self::punteggio($a, $radici, $tipi, $principale)])->pipe(fn ($c) => self::soloBuone($c))->pluck('a')->take($aperto || $da !== null ? 40 : 5)
            ->map(fn (AttivitaTrovata $a) => ['a' => $a] + Orari::stato(Orari::leggi($a->orari) ?? Orari::daOsm($orari[Str::slug($a->nome)] ?? null))
                + ($da !== null && $a->lat !== null && $a->lon !== null ? ['metri' => MappaLocale::metri($da[0], $da[1], (float) $a->lat, (float) $a->lon)] : []))
            ->pipe(fn ($c) => collect($aperto || $da !== null ? Orari::ordina($c->all(), $aperto) : $c->all()))->take(5)
            ->map(fn (array $x) => AttivitaTrovata::registra(['nome' => $x['a']->nome], $x['a']->comune, 'ricerca', $testo)->perRisposta($x['a']->fonte(), 'paese', $radici)
                + ['aperto' => $x['aperto'], 'orario' => $x['orario']] + self::distanza($x['metri'] ?? null))
            ->values()->all();
    }

    /**
     * Quanto una scheda corrisponde alla ricerca (Max 19/12/2026: per «idraulico» uscivano prima le ferramenta): la parola nel nome,
     * nella categoria o nei servizi vale di più delle parole simili della categoria; il tipo cercato («pane» → panificio) vale 6. 0 = no.
     */
    public static function punteggio(AttivitaTrovata $a, array $radici, array $tipi, ?string $principale = null): int
    {
        $principale ??= collect($radici)->sortByDesc(fn ($r) => strlen($r))->first();
        if ($principale === null) {
            return 0;
        }
        $nome = RicercaLocale::senzaPuntiniSigle(Str::lower(Str::ascii($a->nome)));
        $diretto = $nome.' '.Str::lower(Str::ascii($a->categoria.' '.$a->paroleProdotti()));
        $simili = Str::lower(Str::ascii(implode(' ', (array) $a->cose_cercate).' '.self::paroleDi($a->categoria).' '.CatalogoGenerico::parole($a->categoria_chiave).' '.config('ricerca_sinonimi.'.$a->categoria_chiave, '')));
        $quante = fn (string $t) => count(array_filter($radici, fn ($r) => str_contains($t, $r)));

        return match (true) {
            str_contains($nome.' '.Str::lower(Str::ascii((string) $a->categoria)), $principale) => 12 + $quante($diretto),
            str_contains($diretto, $principale) => 10 + $quante($diretto),
            $quante($diretto) >= 2 => 8 + $quante($diretto),
            $a->categoria_chiave && in_array($a->categoria_chiave, $tipi, true) => 6,
            str_contains($simili, $principale) || $quante($diretto.' '.$simili) >= 2 => 3 + $quante($simili),
            default => 0,
        };
    }

    /**
     * Le schede pubbliche del paese che corrispondono alla ricerca, le migliori prima (pagina del paese e /cerca di inm35.it).
     * Niente effetti: non conta le ricerche e non chiama mappa o IA. Se con le parole scritte non trova niente, prova la frase
     * corretta dal Correttore («farmaca» → farmacia) e lo dice in «corretta».
     *
     * @return array{schede: Collection<int, AttivitaTrovata>, corretta: ?string}
     */
    public static function schedePubbliche(string $testo, string $comune, int $quante = 20): array
    {
        $schede = AttivitaTrovata::pubbliche($comune)->get();
        $trova = function (string $t) use ($schede, $quante) {
            $radici = RicercaLocale::radici($t);
            if (! $radici) {
                return collect();
            }
            $tipi = self::categorie($radici);

            return self::soloBuone($schede->map(fn (AttivitaTrovata $a) => ['a' => $a, 'punti' => self::punteggio($a, $radici, $tipi)]))
                ->take($quante)->pluck('a')->values();
        };

        // Le schede sono in italiano: «pizza takeaway» si cerca come «pizzeria asporto», «new olive oil» come «olio nuovo».
        // Prima la frase tradotta (così «olive» non trova «Oliver»), poi quella scritta.
        $italiano = RicercaLingue::inItaliano($testo);
        $trovate = $italiano ? $trova($italiano) : collect();
        $trovate = $trovate->isNotEmpty() ? $trovate : $trova($testo);
        if ($trovate->isEmpty() && $schede->isNotEmpty() && ($corretta = Correttore::correggi($testo, $comune))) {
            return ['schede' => $trova($corretta), 'corretta' => $corretta];
        }

        return ['schede' => $trovate, 'corretta' => null];
    }

    /**
     * In ordine di punti, senza quelle che somigliano appena quando ce ne sono di buone (28/12/2026: «supermarket» dava anche
     * il Consorzio del Peperone): se la migliore ha la parola nel nome o nella categoria (10+), via quelle sotto 6.
     *
     * @param  Collection<int, array{a: AttivitaTrovata, punti: int}>  $c
     * @return Collection<int, array{a: AttivitaTrovata, punti: int}>
     */
    public static function soloBuone(Collection $c): Collection
    {
        $c = $c->filter(fn ($x) => $x['punti'] > 0)->sortByDesc('punti')->values();
        $migliore = (int) ($c->first()['punti'] ?? 0);

        return $migliore >= 10 ? $c->filter(fn ($x) => $x['punti'] >= 6)->values() : $c;
    }

    /** @return array{distanza?: string} «350 m», «2,4 km» */
    private static function distanza(mixed $m): array
    {
        return is_int($m) && $m !== PHP_INT_MAX ? ['distanza' => $m < 1000 ? (max(50, (int) round($m / 50) * 50)).' m' : number_format($m / 1000, 1, ',', '').' km'] : [];
    }

    /** Le parole della mappa per una categoria scritta in italiano («Ottico» → «ottico ottica occhiali…»). */
    private static function paroleDi(?string $categoria): string
    {
        $c = Str::lower(Str::ascii((string) $categoria));

        return $c === '' ? '' : (string) collect(self::PAROLE)->first(fn ($p) => str_starts_with($p, $c));
    }

    /** @return array<int, string> nomi (slug) delle attività che sono già nell'app in quel paese: non si ripetono come «trovate fuori» */
    private static function nomiInApp(string $comune): array
    {
        return Tenant::query()->where('type', '!=', 'privato')->whereRaw('LOWER(comune) LIKE ?', [mb_strtolower($comune).'%'])
            ->limit(500)->pluck('name')->map(fn ($n) => Str::slug((string) $n))->all();
    }

    /**
     * Fino a 5 attività della mappa che corrispondono alla ricerca.
     * Con $aperto («aperto ora», «di turno») o la posizione di chi cerca ($da) si guardano tutte e si mettono in ordine:
     * prima chi è aperto adesso, poi chi non ha orari, poi chi è chiuso; a parità, la più vicina.
     *
     * @return array<int, array>
     */
    private static function dallaMappa(array $radici, array $punti, array $tipi = [], bool $aperto = false, ?array $da = null): array
    {
        $principale = collect($radici)->sortByDesc(fn ($r) => strlen($r))->first();
        $ordina = $aperto || $da !== null || collect($punti)->contains(fn ($p) => isset($p['metri']));
        $trovate = [];
        foreach ($punti as $p) {
            $testo = Str::lower(Str::ascii($p['nome'].' '.$p['parole']));
            if (in_array($p['categoria_chiave'] ?? null, $tipi, true) || str_contains($testo, $principale) || count(array_filter($radici, fn ($r) => str_contains($testo, $r))) >= 2) {
                $p += ['fonte' => $p['osm']] + Orari::stato(Orari::daOsm($p['orari'] ?? null));
                if ($da !== null && isset($p['lat'], $p['lon'])) {   // i metri da chi cerca, non dal centro del paese
                    $p['metri'] = MappaLocale::metri($da[0], $da[1], (float) $p['lat'], (float) $p['lon']);
                }
                $trovate[] = $p;
            }
            if (! $ordina && count($trovate) >= 5) {
                break;
            }
        }

        return array_slice($ordina ? Orari::ordina($trovate, $aperto) : $trovate, 0, 5);
    }

    /**
     * Tutte le attività con nome del paese sulla mappa, salvate per 15 giorni: una sola chiamata gentile per paese.
     *
     * @return array<int, array{nome: string, parole: string, categoria: ?string, indirizzo: ?string, telefono: ?string, sito: ?string, social: array, osm: string}>
     */
    public static function puntiDelPaese(string $comune, int $attesa = 8): array
    {
        if (($locali = MappaLocale::punti($comune)) !== null) {
            return $locali;   // dal file del comune: niente rete
        }
        $nome = str_replace(['"', '\\'], '', trim($comune));

        return self::dallaCartina('ricerca-osm2:'.Str::slug($comune), $comune, $attesa, '[out:json][timeout:25];area["name"="'.$nome.'"]["boundary"="administrative"]["admin_level"="8"]->.a;'
            .'nwr(area.a)[~"^(shop|amenity|craft|office|healthcare|tourism|leisure)$"~"."][name];out center tags 400;');
    }

    /**
     * Le attività nel raggio di 15 km dal centro del paese (i paesi vicini), salvate per 15 giorni.
     * È una chiamata lenta: durante una ricerca si usa solo se è già salvata, altrimenti si carica DOPO aver risposto (pronta per la volta dopo).
     */
    public static function puntiDeiDintorni(string $comune, bool $aspetta = true): array
    {
        if (($locali = MappaLocale::intorno($comune, 15, ancheIlPaese: false)) !== null) {
            return $locali;
        }
        $nome = str_replace(['"', '\\'], '', trim($comune));
        $chiave = 'ricerca-osm2-dintorni:'.Str::slug($comune);
        if (! $aspetta && ! Cache::has($chiave)) {
            dispatch(fn () => self::puntiDeiDintorni($comune))->afterResponse();

            return [];
        }

        return self::dallaCartina($chiave, $comune, 60, '[out:json][timeout:40];area["name"="'.$nome.'"]["boundary"="administrative"]["admin_level"="8"]->.a;'
            .'node(area.a)["place"~"^(city|town|village)$"]["name"="'.$nome.'"]->.c;'
            .'nwr(around.c:15000)[~"^(shop|amenity|craft|office|healthcare|tourism|leisure)$"~"."][name];out center tags 1000;');
    }

    /** Una chiamata alla mappa libera, salvata per 15 giorni (se fallisce non si salva: si riprova alla prossima ricerca). */
    private static function dallaCartina(string $chiave, string $comune, int $attesa, string $query): array
    {
        $punti = Cache::get($chiave);
        if (is_array($punti)) {
            return $punti;
        }

        // il server principale e, se è pieno o non risponde, quelli di riserva (stessa mappa, stessi dati)
        $r = null;
        foreach (array_values(array_unique(array_filter(array_merge([(string) config('hub.ricerca.osm_url')], (array) config('hub.ricerca.osm_riserva', []))))) as $url) {
            try {
                $r = Http::asForm()->timeout($attesa)->withHeaders(['User-Agent' => 'inm35-ricerca-paese/1.0 (+https://inm35.it)'])
                    ->post($url, ['data' => $query]);
                // «200» non basta: alcuni server rispondono con una pagina vuota o di errore
                if ($r->successful() && is_array($r->json('elements'))) {
                    break;
                }
                Log::warning('Ricerca mappa: risposta '.$r->status(), ['comune' => $comune, 'server' => $url]);
                self::$errori[] = 'mappa '.parse_url($url, PHP_URL_HOST).' '.$r->status().': '.Str::limit(trim(strip_tags($r->body())), 120);
            } catch (Throwable $e) {
                Log::warning('Ricerca mappa non raggiungibile', ['comune' => $comune, 'server' => $url, 'message' => $e->getMessage()]);
                self::$errori[] = 'mappa '.parse_url($url, PHP_URL_HOST).': '.Str::limit($e->getMessage(), 120);
            }
            $r = null;
        }
        if (! $r) {
            return [];   // niente cache: si riprova alla prossima ricerca
        }

        $punti = array_values(array_filter(array_map(fn ($el) => self::puntoDa((array) $el), (array) $r->json('elements'))));
        Cache::put($chiave, $punti, now()->addDays(max(1, (int) config('hub.ricerca.cache_giorni', 15))));

        return $punti;
    }

    /**
     * Un elemento della mappa libera (come lo dà Overpass, o il file della regione: ricerca:importa) → attività per la ricerca.
     *
     * @param  array{type?: string, id?: int, lat?: float, lon?: float, center?: array, tags?: array}  $el
     */
    public static function puntoDa(array $el): ?array
    {
        $t = (array) ($el['tags'] ?? []);
        if (blank($t['name'] ?? null)) {
            return null;
        }
        $tipi = array_filter([$t['shop'] ?? null, $t['amenity'] ?? null, $t['craft'] ?? null, $t['healthcare'] ?? null, $t['office'] ?? null, $t['tourism'] ?? null, $t['leisure'] ?? null, $t['cuisine'] ?? null]);
        $parole = implode(' ', array_map(fn ($x) => (self::PAROLE[$x] ?? '').' '.CatalogoGenerico::parole($x).' '.str_replace('_', ' ', (string) $x), $tipi));
        $prima = collect($tipi)->first(fn ($x) => isset(self::PAROLE[$x]));
        $gruppo = collect(['shop', 'amenity', 'craft', 'healthcare', 'office', 'tourism', 'leisure'])->first(fn ($k) => filled($t[$k] ?? null));
        $chiaveCat = $prima ?? (filled($gruppo) ? (string) $t[$gruppo] : null);

        return [
            'nome' => (string) $t['name'],
            'parole' => $parole,
            'categoria' => $prima ? Str::ucfirst(Str::before(self::PAROLE[$prima], ' ')) : null,
            'indirizzo' => trim(($t['addr:street'] ?? '').' '.($t['addr:housenumber'] ?? '')) ?: null,
            'telefono' => $t['phone'] ?? $t['contact:phone'] ?? null,
            'sito' => $t['website'] ?? $t['contact:website'] ?? null,
            'social' => array_values(array_filter([$t['contact:facebook'] ?? null, $t['contact:instagram'] ?? null])),
            'osm' => 'osm:'.($el['type'] ?? 'node').'/'.($el['id'] ?? 0),
            'citta' => $t['addr:city'] ?? null,
            'email' => $t['email'] ?? $t['contact:email'] ?? null,
            'tipo' => CatalogoGenerico::tipo($chiaveCat, $gruppo),
            'categoria_chiave' => $chiaveCat,
            'lat' => $el['lat'] ?? $el['center']['lat'] ?? null,
            'lon' => $el['lon'] ?? $el['center']['lon'] ?? null,
            'orari' => isset($t['opening_hours']) ? Str::limit((string) $t['opening_hours'], 255, '') : null,   // per «Aperto ora»
        ];
    }

    /**
     * Gemini con la ricerca Google: attività vere del paese per quella richiesta. Risposta salvata per 15 giorni (stessa ricerca = 0 €)
     * e tetto al giorno (oltre, niente Gemini fino a domani). Il riquadro «Ricerche Google» (obbligatorio per le regole di Google) torna in 'google'.
     *
     * @return array{trovate: array<int, array>, google: ?string}
     */
    private static function dalWeb(string $testo, array $radici, string $comune): array
    {
        $vuoto = ['trovate' => [], 'google' => null];
        if (! config('hub.ricerca.gemini') || ! config('services.gemini.api_key')) {
            return $vuoto;
        }
        $parole = $radici;
        sort($parole);
        $chiave = 'ricerca-web:'.Str::slug($comune).':'.md5(implode(' ', $parole));
        $salvata = Cache::get($chiave);
        if (is_array($salvata)) {
            return $salvata;
        }

        $oggi = 'ricerca-web-conta:'.now()->format('Y-m-d');
        Cache::add($oggi, 0, now()->endOfDay());
        if (Cache::increment($oggi) > max(0, (int) config('hub.ricerca.gemini_al_giorno', 30))) {
            self::$errori[] = 'Gemini: tetto del giorno raggiunto';

            return $vuoto;
        }

        $prompt = "Una persona di {$comune} cerca: «".Str::limit($testo, 200, '')."».\n"
            ."Cerca sul web (Google, siti, pagine Facebook e Instagram, elenchi) le attività VERE che si trovano a {$comune} o lavorano lì e che possono avere quello che cerca.\n"
            .'Rispondi SOLO con un array JSON (massimo 5 elementi), senza altro testo: '
            .'[{"nome": "...", "categoria": "es. Ottico", "indirizzo": "via e numero o null", "telefono": "o null", "email": "o null", "sito": "url o null", "social": ["url Facebook/Instagram"]}]'
            ."\nRegole: solo attività con un negozio, uno studio o una sede vera a {$comune} o vicino, trovate nei risultati della ricerca, mai inventate. "
            .'Escludi negozi solo online, e-commerce, marketplace (Amazon, eBay, Subito…), grandi catene e franchising nazionali. Se non trovi niente rispondi [].';

        try {
            $modelli = app(GeminiModelResolver::class);
            $modelli->ensureDiscovered();
            foreach (array_slice($modelli->textModels(), 0, 2) as $modello) {
                $r = Http::timeout(40)->post(
                    rtrim((string) config('services.gemini.base_url'), '/')."/v1beta/models/{$modello}:generateContent?key=".config('services.gemini.api_key'),
                    ['contents' => [['parts' => [['text' => $prompt]]]], 'tools' => [['google_search' => (object) []]], 'generationConfig' => ['temperature' => 0.1]],
                );
                if (! $r->successful()) {
                    Log::warning('Ricerca web Gemini: '.$r->status(), ['modello' => $modello, 'errore' => Str::limit($r->body(), 300)]);
                    self::$errori[] = "Gemini {$modello} ".$r->status().': '.Str::limit($r->body(), 250);

                    continue;
                }
                $testoRisposta = (string) collect((array) $r->json('candidates.0.content.parts'))->pluck('text')->implode('');
                if (! self::leggiJson($testoRisposta)) {
                    self::$errori[] = 'Gemini ha risposto senza attività: '.Str::limit($testoRisposta, 250);
                }
                $risultato = ['trovate' => self::leggiJson($testoRisposta), 'google' => $r->json('candidates.0.groundingMetadata.searchEntryPoint.renderedContent')];
                // una risposta vuota si ricorda solo un giorno: magari domani Google trova qualcosa
                Cache::put($chiave, $risultato, $risultato['trovate'] ? now()->addDays(max(1, (int) config('hub.ricerca.cache_giorni', 15))) : now()->addDay());

                return $risultato;
            }
        } catch (Throwable $e) {
            Log::warning('Ricerca web Gemini non riuscita', ['message' => $e->getMessage()]);
            self::$errori[] = 'Gemini: '.Str::limit($e->getMessage(), 250);
        }

        return $vuoto;
    }

    /** @return array<int, array> le attività scritte da Gemini, pulite (nome obbligatorio, link solo http/https) */
    private static function leggiJson(string $testo): array
    {
        $inizio = strpos($testo, '[');
        $fine = strrpos($testo, ']');
        $dati = $inizio !== false && $fine !== false ? json_decode(substr($testo, $inizio, $fine - $inizio + 1), true) : null;
        $url = fn ($u) => is_string($u) && preg_match('#^https?://#i', $u) ? Str::limit($u, 300, '') : null;

        return collect(is_array($dati) ? $dati : [])->filter(fn ($x) => is_array($x) && filled($x['nome'] ?? null))->take(5)
            ->map(fn ($x) => [
                'nome' => Str::limit(strip_tags((string) $x['nome']), 160, ''),
                'categoria' => filled($x['categoria'] ?? null) ? Str::limit(strip_tags((string) $x['categoria']), 120, '') : null,
                'indirizzo' => filled($x['indirizzo'] ?? null) && $x['indirizzo'] !== 'null' ? Str::limit(strip_tags((string) $x['indirizzo']), 200, '') : null,
                'telefono' => filled($x['telefono'] ?? null) && $x['telefono'] !== 'null' ? Str::limit(preg_replace('/[^0-9+ ]/', '', (string) $x['telefono']), 40, '') : null,
                'sito' => $url($x['sito'] ?? null),
                'email' => filter_var($x['email'] ?? null, FILTER_VALIDATE_EMAIL) ?: null,
                'social' => array_values(array_filter(array_map($url, (array) ($x['social'] ?? [])))),
                'fonte' => 'web',
            ])->values()->all();
    }

    /** @return array<int, array> i profili nascosti creati o arricchiti, come escono verso piramide35 */
    private static function salva(array $trovate, string $comune, string $testo, string $zona): array
    {
        return collect($trovate)->map(function (array $x) use ($comune, $testo, $zona) {
            // Nei dintorni vale il paese scritto sulla mappa, se c'è
            $a = AttivitaTrovata::registra($x, in_array($zona, ['dintorni', 'vicino'], true) && filled($x['citta'] ?? null) ? (string) $x['citta'] : $comune, $x['fonte'], $testo);

            if (in_array($a->stato, AttivitaTrovata::FUORI, true)) {
                return null;
            }
            // «Aperto ora · chiude alle 20:00», «Chiuso ora · apre alle 16:00» o «Orari non indicati» (Gemini non dà gli orari)
            $stato = array_key_exists('aperto', $x) ? ['aperto' => $x['aperto'], 'orario' => $x['orario']] : Orari::stato(Orari::daOsm($x['orari'] ?? null));

            // quanto è lontana da chi cerca (grandi città, dintorni, o il telefono ha dato la posizione)
            return $a->perRisposta(str_starts_with($x['fonte'], 'osm:') ? 'mappa' : 'web', $zona, RicercaLocale::radici($testo)) + $stato + self::distanza($x['metri'] ?? null);
        })->filter()->values()->all();
    }
}
