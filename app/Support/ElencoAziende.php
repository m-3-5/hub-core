<?php

namespace App\Support;

use App\Models\AttivitaTrovata;
use Illuminate\Support\Str;

/**
 * Pulisce un elenco di aziende (CSV con «;», come quelli raccolti da Max il 20/12/2026) e lo trasforma nelle voci
 * di database/data/schede/{paese}.json, pronte per «schede:importa».
 *
 * Regole delle schede pubbliche: solo attività attive, con almeno un contatto di lavoro (telefono, via o sito),
 * niente persone senza insegna né professionisti (avvocati, notai, medici), niente fatturato, email, PEC o partita IVA.
 * I doppioni (insegna + ragione sociale + nome del titolare) diventano una scheda sola.
 */
class ElencoAziende
{
    /** Parole che dicono che il nome è un'attività e non solo una persona. */
    // 29/12/2026: anche brico, bottega, cinema, «… beauty» attaccato, «Da Zio …» (insegne vere scartate come nomi di persona)
    private const INSEGNA = '/\b(bar\b|caff|pizz|ristor|tratt|osteria|farmac|parafarm|market|supermerc|discount|alimentar|macell|panific|forno|pasticc|gelat|pastific|caseific|ferrament|ottica|gioiell|fior(i|ai|eri|ist)|piante|garden|agricol|agritur|cantin|vini|oleific|frant|azienda|studio|centro|tabacch|emporio|officina|carrozz|gomm|pneumat|ricambi|auto|moto|hotel|albergo|b&b|b & b|bed|casa|villa\b|residence|cartoler|edicol|elettr|impiant|idraul|termo|trasport|logistic|edil|costruz|calcestr|infiss|serrament|falegn|arred|mobili|parrucch|barbier|estetic|beauty|lab\b|laborator|shop|store|moda|abbigliam|calzat|boutique|ingross|commerc|servic|service|serviz|distribu|carbur|petrol|assicur|agenzia|immobil|viaggi|palestra|scuola|lavanderia|tipograf|grafic|informatic|telefon|onoranze|funebr|consorzio|coop|societ|s\.?r\.?l\b|s\.?n\.?c\b|s\.?a\.?s\b|s\.?p\.?a\b|srls\b|brico|bottega|cinema|teatro|bistr|pub\b|nail|rooms|restaurant|grill|acquapark|fitness|wellness|aparthotel|\w*beauty|da zio|center|forniture|sapori|erborist|carni|pescher|smartphone|\w*caf(e|è)\b|coffee|tattoo|tenuta|masseria|\w*tipograf|\w*carrozz|pubblicit|ortoped|sanitari|toelett)/iu';

    /** Professionisti e persone: niente schede (regola delle schede pubbliche). */
    private const PERSONA = '/(^|\s)(avv|notai|notaio|notarile|dott|dr|d\.ssa|dssa|geom|ing|arch|rag|prof)\.?(\s|$)/iu';

    /** Categoria leggibile e chiave della mappa libera (serve al tipo schema.org): la prima che corrisponde vince. */
    private const CATEGORIE = [
        ['/commercio all.ingrosso(?! (di )?(generi |prodotti )?alimentar)/iu', "Commercio all'ingrosso", 'wholesale'],
        ['/\bfarmacia\b/iu', 'Farmacia', 'pharmacy'],
        ['/parafarmac/iu', 'Parafarmacia', 'chemist'],
        ['/\b(b&b|b & b|bed and breakfast|affittacamer|casa vacanz)/iu', 'B&B e case vacanza', 'guest_house'],
        ['/\b(hotel|albergo|residence|relais)\b/iu', 'Hotel', 'hotel'],
        ['/agritur/iu', 'Agriturismo', 'guest_house'],
        ['/\b(pizzeri|ristorant|trattori[ae]|osteri|tavern|home restaurant|locanda)/iu', 'Ristorante e pizzeria', 'restaurant'],
        ['/\bbar\b|caff[eè]|caffetteri/iu', 'Bar', 'cafe'],
        ['/pasticc|gelateri/iu', 'Pasticceria', 'pastry'],
        ['/panific|\bforno\b|pastific|biscottific|mulin/iu', 'Panificio e pastificio', 'bakery'],
        ['/macelleri|salumific/iu', 'Macelleria', 'butcher'],
        ['/caseific/iu', 'Caseificio', 'cheese'],
        ['/cantin|vitivinic|\bvini\b|enoteca/iu', 'Cantina e vini', 'wine'],
        ['/ferrament|\bbrico/iu', 'Ferramenta', 'hardware'],
        ['/\bceramich|pavimenti e rivestimenti/iu', 'Ceramiche e pavimenti', 'tiles'],
        ['/supermerc|\bmarket\b|discount|\bgdo\b|cash ?(&|and) ?carry|(?<!industria )\balimentar|ingrosso alimentar/iu', 'Supermercato e alimentari', 'supermarket'],
        ['/carburant|distribut[a-z]* (di )?benzin|stazion[ei] di servizio|petrol/iu', 'Carburanti', 'fuel'],
        ['/gommist|pneumat/iu', 'Gommista', 'tyres'],
        ['/concessionar|autosalon|vendita auto|auto usate/iu', 'Vendita auto', 'car'],
        ['/carrozzeri|officin[ae](?! del gusto)|autoriparaz|(?<!industria)meccanic/iu', 'Officina e carrozzeria', 'car_repair'],
        ['/ricambi/iu', 'Ricambi auto', 'car_parts'],
        ['/parrucch|barbier|hair/iu', 'Parrucchiere', 'hairdresser'],
        ['/estetic|beauty|centro benessere/iu', 'Estetista', 'beauty'],
        ['/ottic/iu', 'Ottica', 'optician'],
        ['/gioiell|oreficer/iu', 'Gioielleria', 'jewelry'],
        ['/fior[iaie]|vivai/iu', 'Fiori e piante', 'florist'],
        ['/abbigliam|\bmoda\b|boutique|calzatur/iu', 'Abbigliamento', 'clothes'],
        ['/arredament|\bmobili\b|\barredo\b/iu', 'Arredamento', 'furniture'],
        ['/infiss|serrament|falegnam/iu', 'Falegnameria e infissi', 'carpenter'],
        ['/assicuraz/iu', 'Assicurazioni', 'insurance'],
        ['/immobiliar|real estate/iu', 'Immobiliare', 'estate_agent'],
        ['/agenzia (di )?viaggi|tour operator/iu', 'Agenzia viaggi', 'travel_agency'],
        ['/onoranze|funebr/iu', 'Onoranze funebri', 'funeral_directors'],
        ['/termoidraul|idraulic/iu', 'Idraulico e termoidraulica', 'plumber'],
        ['/impiant[io] elettric|elettricist/iu', 'Elettricista', 'electrician'],
        ['/calcestruzz|edil|costruz|ristrutturaz|cantier/iu', 'Impresa edile', 'builder'],
        ['/autotrasport|trasport|logistic|spedizion/iu', 'Trasporti', 'logistics'],
        ['/agricol|zootecn|allevament|oleific|frantoi|olio/iu', 'Azienda agricola', 'farm'],
        ['/fabbricazion|produzione industrial|manifattur/iu', 'Industria e produzione', null],
    ];

    /** Hashtag che non dicono niente su cosa fa l'attività. */
    private const HASHTAG_VUOTI = ['imprese', 'aziende', 'economialocale', 'basilicata', 'potenza', 'matera', 'territorio', 'madeinbasilicata'];

    /** @var array<string, int> quante righe sono state scartate e perché */
    public array $scartate = [];

    public int $doppioni = 0;

    /**
     * @param  list<array<string, string>>  $righe  righe del CSV (intestazione → valore)
     * @param  list<array<string, mixed>>  $esistenti  voci già in un file schede (per non rifare le stesse)
     * @return array<string, list<array<string, mixed>>> voci pulite per paese
     */
    public function pulisci(array $righe, array $esistenti = [], bool $ancheSenzaContatti = false): array
    {
        $gia = [];
        foreach ($esistenti as $e) {
            $gia[] = ['nome' => self::nomeBase((string) ($e['nome'] ?? '')), 'tel' => self::numero((string) ($e['telefono'] ?? ''))];
        }

        $perPaese = [];
        foreach ($righe as $r) {
            $voce = $this->voce($r, $ancheSenzaContatti);
            if ($voce === null) {
                continue;
            }
            $comune = $voce['_comune'];
            if (collect($gia)->contains(fn ($g) => $g['nome'] === $voce['_base'] || ($g['tel'] !== '' && $g['tel'] === self::numero((string) ($voce['telefono'] ?? '')) && self::parolaInComune($g['nome'], $voce['_base'])))) {
                $this->scarta('già nelle schede');

                continue;
            }
            $perPaese[$comune] = $this->aggiungi($perPaese[$comune] ?? [], $voce);
        }

        return array_map(fn ($voci) => array_values(array_map(fn ($v) => array_filter(
            array_diff_key($v, array_flip(['_comune', '_base', '_piva', '_dominio', '_ricchezza'])),
            fn ($x) => $x !== null && $x !== '' && $x !== []
        ), $voci)), $perPaese);
    }

    /** Una riga del CSV → voce della scheda, oppure null se non va pubblicata. */
    private function voce(array $r, bool $ancheSenzaContatti): ?array
    {
        $nome = trim((string) ($r['Ragione_Sociale'] ?? ''));
        $comune = trim((string) ($r['Comune'] ?? ''));
        if ($nome === '' || $comune === '') {
            return $this->scarta('senza nome o paese');
        }
        $stato = Str::lower(trim((string) ($r['Stato'] ?? '')));
        if (($stato !== '' && ! str_starts_with($stato, 'attiva')) || preg_match('/liquidaz|cessat|fallim|inattiv/iu', $nome.' '.$stato)) {
            return $this->scarta('chiusa o in liquidazione');
        }
        if (preg_match(self::PERSONA, $nome)) {
            return $this->scarta('professionista o persona');
        }
        // «Happy Walk di Retta Pietro», «Golden Glamour di Roseti Antonella»: prima del «di» c'è l'insegna (almeno due parole,
        // così «Marino di Appella Gina», cognome di cognome, resta fuori) (29/12/2026)
        $insegnaDi = preg_match('/^(\S+\s+\S.*?)\s+di\s+\S+/iu', $nome, $m) && ! preg_match(self::PERSONA, $m[1]);
        // Dalla mappa (colonna «Insegna» = si, elenchi di Gravity 29/12/2026) il nome è già quello dell'insegna («Lo Spuntino»,
        // «Decathlon»): basta che non sembri una persona («Di Colucci Donato Vito», «Enrico Massocchi - Skipper»).
        $dallaMappa = Str::lower(trim((string) ($r['Insegna'] ?? ''))) === 'si';
        if ($dallaMappa && self::sembraPersona($nome)) {
            return $this->scarta('professionista o persona');
        }
        if (! $dallaMappa && ! preg_match(self::INSEGNA, $nome) && ! $insegnaDi) {
            return $this->scarta('solo nome e cognome, senza insegna');
        }
        // Solo la parola del mestiere («Alimentari», «Cartoleria»): non si capisce quale negozio sia (Max 21/12/2026).
        if (! preg_match('/\s/u', trim($nome))) {
            if (preg_match('/^(alimentari|cartoleria|edicola|tabacchi|bar|ferramenta|panificio|macelleria|farmacia|parrucchiere|barbiere|estetista|pizzeria|ristorante|officina|carrozzeria|gommista|fioraio|abbigliamento|calzature|ottica|gioielleria|lavanderia|tipografia|market|supermercato)$/iu', trim($nome))) {
                return $this->scarta('nome generico, senza insegna');
            }
        }
        if (AttivitaTrovata::maiPubblica($nome)) {
            return $this->scarta('ha chiesto di non comparire');
        }

        $telefono = self::primoTelefono((string) ($r['Telefono'] ?? ''));
        $indirizzo = self::indirizzo((string) ($r['Indirizzo'] ?? ''), $comune);
        [$sito, $social] = self::link((string) ($r['Sito_Web'] ?? ''));
        if (! $ancheSenzaContatti && $telefono === null && $indirizzo === null && $sito === null && $social === []) {
            return $this->scarta('nessun telefono, via o sito');
        }

        // «Cosa fa» scritto come elenco di possibilità («officina, gommista o ricambi»): è il testo del settore, non dice
        // cosa fa l'attività; allora anche gli hashtag sono di settore e si guarda solo il nome, poi il settore.
        $cosaFa = (string) ($r['Cosa_Fa_o_Offre'] ?? '');
        $generico = substr_count($cosaFa, ',') >= 3 && preg_match('/\so\s/u', $cosaFa);
        $testi = $generico ? [$nome] : [$nome, $cosaFa, preg_replace('/#/', ' ', (string) ($r['Hashtag'] ?? ''))];
        [$categoria, $chiave] = self::categoria($testi, (string) ($r['Settore'] ?? ''));

        return [
            'nome' => self::nomeBello($nome),
            'categoria' => $categoria,
            'categoria_chiave' => $chiave,
            'indirizzo' => $indirizzo,
            'telefono' => $telefono,
            'sito' => $sito,
            'social' => $social,
            'servizi' => self::servizi((string) ($r['Hashtag'] ?? ''), $comune),
            // orari e posto, se l'elenco li ha (29/12/2026): gli orari solo se si capiscono tutti
            'orari' => Orari::leggi((string) ($r['Orari'] ?? '')) !== null ? trim((string) $r['Orari']) : null,
            'lat' => is_numeric($r['Latitudine'] ?? null) && is_numeric($r['Longitudine'] ?? null) ? round((float) $r['Latitudine'], 7) : null,
            'lon' => is_numeric($r['Latitudine'] ?? null) && is_numeric($r['Longitudine'] ?? null) ? round((float) $r['Longitudine'], 7) : null,
            // Con un sito si cita il sito; altrimenti l'attività viene dagli elenchi di Max («Segnalata a inm35.it»).
            // o la pagina da cui viene la riga (colonna «Fonte», es. la mappa libera: va citata)
            'fonte' => filter_var(trim((string) ($r['Fonte'] ?? '')), FILTER_VALIDATE_URL) ?: ($sito ?? 'segnalata'),
            '_comune' => $comune,
            '_base' => self::nomeBase($nome),
            '_piva' => preg_replace('/\D/', '', (string) ($r['Partita_IVA'] ?? '')),
            '_dominio' => $sito ? preg_replace('/^www\./', '', (string) parse_url($sito, PHP_URL_HOST)) : '',
        ];
    }

    /** Aggiunge la voce, oppure la unisce a un suo doppione (stessa P.IVA, sito, nome o telefono con una parola in comune). */
    private function aggiungi(array $voci, array $v): array
    {
        foreach ($voci as $i => $x) {
            if ($this->stessa($x, $v)) {
                $this->doppioni++;
                // Resta il nome più corto (di solito l'insegna: «Panificio Germano» e non «… di Germano Alessandro Antonio»)
                $tieni = mb_strlen($v['nome']) < mb_strlen($x['nome']) ? $v : $x;
                $altra = $tieni === $v ? $x : $v;
                foreach ($altra as $k => $val) {
                    if (blank($tieni[$k] ?? null) && filled($val)) {
                        $tieni[$k] = $val;
                    }
                }
                $tieni['servizi'] = array_slice(array_values(array_unique([...(array) $tieni['servizi'], ...(array) $altra['servizi']])), 0, 8);
                $tieni['social'] = array_values(array_unique([...(array) $tieni['social'], ...(array) $altra['social']]));
                if ($tieni['fonte'] === 'segnalata' && filled($tieni['sito'])) {
                    $tieni['fonte'] = $tieni['sito'];
                }
                $voci[$i] = $tieni;

                return $voci;
            }
        }
        $voci[] = $v;

        return $voci;
    }

    private function stessa(array $a, array $b): bool
    {
        if (strlen($a['_piva']) === 11 && $a['_piva'] === $b['_piva']) {
            return true;
        }
        if ($a['_dominio'] !== '' && $a['_dominio'] === $b['_dominio']) {
            return true;
        }
        if ($a['_base'] !== '' && $a['_base'] === $b['_base']) {
            return true;
        }
        $pa = array_filter(explode(' ', $a['_base']), fn ($p) => strlen($p) >= 4);
        $pb = array_filter(explode(' ', $b['_base']), fn ($p) => strlen($p) >= 4);
        $comuni = array_intersect($pa, $pb);
        // «Bar Eurobar di Bellusci Rocco» e «Bellusci Rocco»: tutte le parole dell'una nell'altra
        if (count($pa) >= 2 && count($pb) >= 2 && (count($comuni) === count($pa) || count($comuni) === count($pb))) {
            return true;
        }
        $ta = self::numero((string) ($a['telefono'] ?? ''));

        return $ta !== '' && $ta === self::numero((string) ($b['telefono'] ?? '')) && $comuni !== [];
    }

    private function scarta(string $perche): null
    {
        $this->scartate[$perche] = ($this->scartate[$perche] ?? 0) + 1;

        return null;
    }

    /** Il nome senza forme giuridiche, titoli e parole di collegamento: serve solo a riconoscere i doppioni. */
    /** Nomi di battesimo comuni: un nome della mappa che ne ha uno, e non comincia come un'insegna («Da Peppe», «Zio Mario»), è una persona. */
    private const NOMI = ['antonio', 'giuseppe', 'giovanni', 'francesco', 'vincenzo', 'rocco', 'nicola', 'domenico', 'pasquale', 'michele', 'luigi', 'mario',
        'salvatore', 'angelo', 'carmine', 'donato', 'vito', 'biagio', 'pietro', 'paolo', 'andrea', 'marco', 'luca', 'alessandro', 'roberto', 'stefano',
        'raffaele', 'gennaro', 'carlo', 'franco', 'enrico', 'tommaso', 'armando', 'egidio', 'leonardo', 'gaetano', 'emanuele', 'fabio', 'massimo',
        'maria', 'anna', 'angela', 'rosa', 'giovanna', 'teresa', 'carmela', 'lucia', 'francesca', 'antonella', 'margherita', 'rosaria', 'filomena',
        'graziella', 'giulia', 'laura', 'elena', 'paola', 'barbara', 'daniela', 'patrizia', 'stefania', 'rita', 'carla', 'sara', 'chiara', 'federica'];

    public static function sembraPersona(string $nome): bool
    {
        $n = Str::lower(Str::ascii($nome));
        if (preg_match('/^(da|dal|dalla|zio|zia|nonno|nonna|al|alla|il|lo|la|l|le|i|gli|bar|caffe|pizzeria|ristorante|trattoria|hotel|b&b)\b/u', $n)
            || preg_match(self::INSEGNA, $nome)) {
            return false;
        }
        $parole = preg_split('/[^a-z]+/', $n, -1, PREG_SPLIT_NO_EMPTY) ?: [];

        return count(array_intersect($parole, self::NOMI)) > 0 && count($parole) <= 6;
    }

    public static function nomeBase(string $nome): string
    {
        $s = Str::lower(Str::ascii($nome));
        $s = preg_replace('/\b(s\.?\s?r\.?\s?l\.?\s?s?|s\.?\s?p\.?\s?a|s\.?\s?a\.?\s?s|s\.?\s?n\.?\s?c|s\.?\s?c\.?\s?a\.?\s?r\.?\s?l|scarl|soc(ieta)?\.?\s*coop(erativa)?|societa|semplice|agricola|ditta|eredi|dott|dr|in liquidazione|di|dei|del|della|e|ed|c)\b\.?/', ' ', $s);

        return trim(preg_replace('/[^a-z0-9]+/', ' ', $s));
    }

    /** Vero se i due nomi (già passati da nomeBase) hanno una parola di almeno 4 lettere in comune. */
    public static function parolaInComune(string $a, string $b): bool
    {
        $pa = array_filter(explode(' ', $a), fn ($p) => strlen($p) >= 4);
        $pb = array_filter(explode(' ', $b), fn ($p) => strlen($p) >= 4);

        return array_intersect($pa, $pb) !== [];
    }

    /** Ultime 9 cifre del primo numero (stesso numero scritto in modi diversi). */
    public static function numero(string $t): string
    {
        $d = preg_replace('/\D/', '', (string) preg_split('#[/;,]#', $t)[0]);

        return strlen($d) >= 8 ? substr($d, -9) : '';
    }

    private static function primoTelefono(string $t): ?string
    {
        foreach (preg_split('#\s*[/;,]\s*#', $t) as $p) {
            $p = trim(preg_replace('/^\+39\s*/', '', trim($p)));
            if (strlen(preg_replace('/\D/', '', $p)) >= 9) {
                return Str::limit($p, 40, '');
            }
        }

        return null;
    }

    /** Solo un indirizzo vero (via, contrada, zona…), senza CAP e provincia: «Zona Industriale snc, Senise». */
    private static function indirizzo(string $ind, string $comune): ?string
    {
        if (! preg_match('/\b(via|viale|vico|vicolo|contrada|c\.?da|corso|piazza|p\.?zza|largo|zona|loc\.?|localit|strada|s\.?s\.?|rione|borgo|frazione|fraz\.)\b/iu', $ind)) {
            return null;
        }
        $ind = preg_replace('/\b\d{5}\b\s*/', '', $ind);
        $ind = preg_replace('/\s*\([A-Z]{2}\)/u', '', $ind);
        $ind = trim(preg_replace('/\s*,\s*,/', ',', $ind), " ,");
        if (stripos($ind, $comune) === false) {
            $ind .= ', '.$comune;
        }

        return Str::limit(preg_replace('/\s+/', ' ', $ind), 200, '');
    }

    /** @return array{0: ?string, 1: list<string>} sito vero e pagine social */
    private static function link(string $s): array
    {
        $sito = null;
        $social = [];
        foreach (preg_split('#\s*[;|]\s*|\s+/\s+#', trim($s)) as $u) {
            $u = trim($u);
            if ($u === '') {
                continue;
            }
            if (! preg_match('#^https?://#i', $u)) {
                $u = 'https://'.$u;
            }
            if (! filter_var($u, FILTER_VALIDATE_URL)) {
                continue;
            }
            if (preg_match('#facebook\.com|instagram\.com|tiktok\.com|linkedin\.com#i', $u)) {
                $social[] = $u;
            } elseif ($sito === null && ! preg_match('#google\.|paginegialle|paginebianche|fatturato|ufficiocamerale|atoka|kompass|reportaziende|tripadvisor|booking\.com#i', $u)) {
                $sito = Str::limit($u, 300, '');
            }
        }

        return [$sito, array_slice($social, 0, 4)];
    }

    /**
     * Prima il nome, poi gli hashtag, poi la descrizione: il nome dice più di una descrizione generica.
     *
     * @param  list<string>  $testi
     * @return array{0: string, 1: ?string}
     */
    public static function categoria(array $testi, string $settore): array
    {
        foreach ($testi as $testo) {
            foreach (self::CATEGORIE as [$re, $nome, $chiave]) {
                if (preg_match($re, $testo)) {
                    return [$nome, $chiave];
                }
            }
        }
        $settore = trim($settore);

        return [$settore === '' || str_contains($settore, 'Altro') ? 'Altre attività' : Str::limit($settore, 120, ''), null];
    }

    /** Gli hashtag dell'elenco come parole per la ricerca, senza paese, regione e parole vuote. */
    private static function servizi(string $hashtag, string $comune): array
    {
        $paese = Str::lower(preg_replace('/[^a-z]/i', '', Str::ascii($comune)));
        preg_match_all('/#([\p{L}\p{N}]+)/u', $hashtag, $m);

        return collect($m[1])->map(fn ($h) => Str::lower(Str::ascii($h)))
            ->reject(fn ($h) => $h === $paese || in_array($h, self::HASHTAG_VUOTI, true) || strlen($h) < 3)
            ->unique()->take(6)->values()->all();
    }

    /** «SERGIO PETROLI SRL» → «Sergio Petroli Srl»; i nomi già scritti bene restano come sono. */
    public static function nomeBello(string $nome): string
    {
        $nome = trim(preg_replace('/\s+/', ' ', $nome));
        if ($nome !== mb_strtoupper($nome)) {
            return Str::limit($nome, 160, '');
        }
        $bello = mb_convert_case(mb_strtolower($nome), MB_CASE_TITLE);
        $bello = preg_replace_callback("/\b(Di|Dei|Del|Della|E|Ed|In|A|Da)\b/u", fn ($m) => mb_strtolower($m[1]), $bello);
        $bello = preg_replace_callback("/'(\p{Ll})/u", fn ($m) => "'".mb_strtoupper($m[1]), $bello);

        return Str::limit(ucfirst($bello), 160, '');
    }
}
