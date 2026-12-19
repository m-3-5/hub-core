<?php

namespace App\Support;

use App\Models\MovimentoMagazzino;
use App\Models\ProdottoMagazzino;
use App\Models\Tenant;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;
use ZipArchive;

/**
 * Elenco prodotti di un negozio «così come ce l'ha»: Excel (.xlsx) o CSV (anche dal gestionale).
 * Legge il primo foglio, riconosce le colonne (nome, codice, prezzo, quantità, categoria, descrizione) e salva i prodotti
 * nel Magazzino 35 (prodotti_ricerca): servono alla ricerca nel comune, nessuno sfoglia il catalogo (la vetrina è a parte).
 */
class ListinoFile
{
    public const MAX_RIGHE = 5000;

    public const CAMPI = ['nome' => 'Nome prodotto', 'codice' => 'Codice', 'prezzo' => 'Prezzo', 'quantita' => 'Quantità', 'categoria' => 'Categoria', 'descrizione' => 'Descrizione', 'scorta' => 'Scorta minima'];

    /** Intestazioni che riconosciamo da sole (minuscole, senza accenti). */
    private const SINONIMI = [
        'nome' => ['nome', 'prodotto', 'articolo', 'denominazione', 'titolo', 'name', 'product', 'item', 'descrizione breve', 'nome prodotto'],
        'codice' => ['codice', 'cod', 'cod.', 'sku', 'ean', 'barcode', 'codice articolo', 'rif', 'riferimento', 'code'],
        'prezzo' => ['prezzo', 'prezzo vendita', 'prezzo al pubblico', 'listino', 'pvp', 'price', 'importo', 'euro', 'prezzo ivato'],
        'quantita' => ['quantita', 'qta', 'q.ta', 'qty', 'giacenza', 'disponibilita', 'pezzi', 'stock', 'esistenza'],
        'categoria' => ['categoria', 'reparto', 'famiglia', 'gruppo', 'tipo', 'category', 'marca', 'linea'],
        'descrizione' => ['descrizione', 'descrizione estesa', 'note', 'dettagli', 'description'],
        'scorta' => ['scorta minima', 'scorta', 'minimo', 'sottoscorta', 'riordino', 'min'],
    ];

    /** @return array<int, array<int, string>> righe (la prima di solito è l'intestazione) */
    public static function leggi(string $percorso, string $nomeOriginale): array
    {
        $ext = Str::lower(pathinfo($nomeOriginale, PATHINFO_EXTENSION));

        return match ($ext) {
            'xlsx' => self::xlsx($percorso),
            'csv', 'txt' => self::csv($percorso),
            default => throw new RuntimeException('Formato non supportato: usa Excel (.xlsx) o CSV. Dai vecchi .xls: «Salva con nome» → Excel o CSV.'),
        };
    }

    /** @return array<string, int|null> campo → indice di colonna */
    public static function indovinaColonne(array $intestazione): array
    {
        $norm = array_map(fn ($h) => trim(Str::lower(Str::ascii((string) $h))), $intestazione);
        $mappa = [];
        foreach (self::SINONIMI as $campo => $parole) {
            $mappa[$campo] = null;
            foreach ($norm as $i => $h) {
                if ($h !== '' && in_array($h, $parole, true) && ! in_array($i, $mappa, true)) {
                    $mappa[$campo] = $i;
                    break;
                }
            }
        }
        // Intestazioni «quasi» uguali (es. «Descrizione articolo» → nome se manca)
        // Collaudo 19/12/2026: «Cod. Articolo» non è il nome; tra le altre vince «descrizione…»/«nome…» su «articolo»
        $nonNome = fn (string $h) => (bool) preg_match('/^(cod|sku|ean|rif|id\b|n\.|num)/', $h);
        if ($mappa['nome'] === null) {
            foreach (['/descriz|nome|prodott/', '/articol/'] as $parola) {
                foreach ($norm as $i => $h) {
                    if ($h !== '' && ! $nonNome($h) && ! in_array($i, $mappa, true) && preg_match($parola, $h)) {
                        $mappa['nome'] = $i;
                        break 2;
                    }
                }
            }
        }
        foreach ($norm as $i => $h) {
            if ($mappa['prezzo'] === null && ! in_array($i, $mappa, true) && str_contains($h, 'prezzo')) {
                $mappa['prezzo'] = $i;
            }
        }

        return $mappa;
    }

    /**
     * Aggiorna il magazzino col file: stesso codice (o, senza codice, stesso nome) = stesso prodotto, che si aggiorna
     * tenendo foto, interruttori e storico; i nuovi si aggiungono fino al limite del piano. Chi non è nel file resta.
     *
     * @param  array<int, array<int, string>>  $righe  senza intestazione
     * @param  array<string, int|null>  $mappa
     * @return array{salvati: int, nuovi: int, aggiornati: int, oltre: int}
     */
    public static function salva(Tenant $tenant, array $righe, array $mappa, ?string $chi = null): array
    {
        $prendi = fn (array $r, string $c) => ($mappa[$c] ?? null) !== null ? trim((string) ($r[$mappa[$c]] ?? '')) : '';
        $numero = fn (string $v) => is_numeric(str_replace(',', '.', $v)) ? max(0, (int) round((float) str_replace(',', '.', $v))) : null;
        $chiave = fn (?string $codice, string $nome) => $codice !== null && $codice !== '' ? 'c:'.Str::lower($codice) : 'n:'.Str::lower(Str::ascii($nome));

        $esistenti = ProdottoMagazzino::query()->where('tenant_id', $tenant->id)->get()
            ->keyBy(fn (ProdottoMagazzino $p) => $chiave($p->codice, $p->nome));
        $posti = max(0, Magazzino::limite($tenant) - $esistenti->count());
        $esito = ['salvati' => 0, 'nuovi' => 0, 'aggiornati' => 0, 'oltre' => 0];
        $visti = [];

        DB::transaction(function () use ($righe, $prendi, $numero, $chiave, $esistenti, $tenant, $chi, &$posti, &$esito, &$visti) {
            foreach (array_slice($righe, 0, self::MAX_RIGHE) as $r) {
                $nome = Str::limit($prendi($r, 'nome'), 250, '');
                if (mb_strlen($nome) < 2) {
                    continue;
                }
                $codice = Str::limit($prendi($r, 'codice'), 80, '') ?: null;
                $k = $chiave($codice, $nome);
                if (isset($visti[$k])) {
                    continue; // righe doppie nel file: vale la prima
                }
                $visti[$k] = true;

                $dati = array_filter([
                    'nome' => $nome,
                    'codice' => $codice,
                    'prezzo_centesimi' => self::centesimi($prendi($r, 'prezzo')),
                    'categoria' => Str::limit($prendi($r, 'categoria'), 120, '') ?: null,
                    'descrizione' => Str::limit($prendi($r, 'descrizione'), 2000, '') ?: null,
                    'scorta_minima' => $numero($prendi($r, 'scorta')),
                ], fn ($v) => $v !== null);
                $quantita = $numero($prendi($r, 'quantita'));

                $p = $esistenti->get($k);
                if (! $p) {
                    if ($posti <= 0) {
                        $esito['oltre']++;

                        continue;
                    }
                    $posti--;
                    $p = ProdottoMagazzino::create($dati + ['tenant_id' => $tenant->id, 'quantita' => $quantita]);
                    if ($quantita) {
                        MovimentoMagazzino::create(['prodotto_id' => $p->id, 'tenant_id' => $tenant->id, 'variazione' => $quantita, 'quantita_dopo' => $quantita, 'nota' => 'Dal file', 'chi' => $chi]);
                    }
                    $esito['nuovi']++;
                } else {
                    $p->fill($dati)->save();
                    if ($quantita !== null && $quantita !== $p->quantita) {
                        $p->muovi($quantita - (int) $p->quantita, 'Dal file', $chi);
                    }
                    $esito['aggiornati']++;
                }
                $esito['salvati']++;
            }
        });

        return $esito;
    }

    /** «€ 1.234,50», «12.5», «12,50 €» → centesimi; null se non è un prezzo. */
    public static function centesimi(string $v): ?int
    {
        $v = preg_replace('/[^0-9,.\-]/', '', $v);
        if ($v === '' || $v === null) {
            return null;
        }
        if (str_contains($v, ',') && str_contains($v, '.')) {
            $v = strrpos($v, ',') > strrpos($v, '.') ? str_replace(['.', ','], ['', '.'], $v) : str_replace(',', '', $v);
        } else {
            $v = str_replace(',', '.', $v);
        }

        return is_numeric($v) && (float) $v >= 0 && (float) $v < 10000000 ? (int) round((float) $v * 100) : null;
    }

    /** @return array<int, array<int, string>> */
    private static function csv(string $percorso): array
    {
        $testo = (string) file_get_contents($percorso, false, null, 0, 12 * 1024 * 1024);
        if (! mb_check_encoding($testo, 'UTF-8')) {
            $testo = mb_convert_encoding($testo, 'UTF-8', 'Windows-1252');
        }
        $testo = preg_replace('/^\xEF\xBB\xBF/', '', $testo);
        $prima = strtok($testo, "\n") ?: '';
        $sep = collect([';' => substr_count($prima, ';'), ',' => substr_count($prima, ','), "\t" => substr_count($prima, "\t")])->sortDesc()->keys()->first();

        $righe = [];
        $f = fopen('php://memory', 'r+');
        fwrite($f, $testo);
        rewind($f);
        while (($r = fgetcsv($f, 0, $sep, '"', '\\')) !== false && count($righe) <= self::MAX_RIGHE) {
            if ($r !== [null]) {
                $righe[] = array_map(fn ($c) => (string) $c, $r);
            }
        }
        fclose($f);

        return $righe;
    }

    /** Primo foglio di un .xlsx, senza librerie: è uno zip con file XML. */
    private static function xlsx(string $percorso): array
    {
        if (! class_exists(ZipArchive::class)) {
            throw new RuntimeException('Su questo server i file Excel non si leggono: salva il file come CSV e riprova.');
        }
        $zip = new ZipArchive;
        if ($zip->open($percorso) !== true) {
            throw new RuntimeException('Il file Excel non si apre: prova a salvarlo di nuovo o come CSV.');
        }

        $condivise = [];
        if (($xml = $zip->getFromName('xl/sharedStrings.xml')) !== false) {
            $doc = simplexml_load_string($xml, 'SimpleXMLElement', LIBXML_NONET);
            foreach ($doc->si ?? [] as $si) {
                $condivise[] = isset($si->t) ? (string) $si->t : implode('', array_map(fn ($r) => (string) $r->t, iterator_to_array($si->r ?? [], false)));
            }
        }

        $foglio = null;
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $n = $zip->getNameIndex($i);
            if (preg_match('#^xl/worksheets/sheet\d+\.xml$#', $n) && ($foglio === null || strnatcmp($n, $foglio) < 0)) {
                $foglio = $n;
            }
        }
        if ($foglio === null) {
            throw new RuntimeException('Nel file Excel non trovo fogli.');
        }
        $doc = simplexml_load_string((string) $zip->getFromName($foglio), 'SimpleXMLElement', LIBXML_NONET | LIBXML_COMPACT);
        $zip->close();

        $righe = [];
        foreach ($doc->sheetData->row ?? [] as $row) {
            $riga = [];
            foreach ($row->c as $c) {
                $col = self::colonna((string) $c['r']);
                $tipo = (string) $c['t'];
                $v = match ($tipo) {
                    's' => $condivise[(int) $c->v] ?? '',
                    'inlineStr' => (string) ($c->is->t ?? ''),
                    default => (string) $c->v,
                };
                $riga[$col] = $v;
            }
            if ($riga) {
                $max = max(array_keys($riga));
                $righe[] = array_map(fn ($i) => $riga[$i] ?? '', range(0, $max));
            }
            if (count($righe) > self::MAX_RIGHE) {
                break;
            }
        }

        return $righe;
    }

    /** «C12» → 2 */
    private static function colonna(string $ref): int
    {
        $lettere = preg_replace('/\d+/', '', $ref);
        $n = 0;
        foreach (str_split($lettere) as $l) {
            $n = $n * 26 + (ord($l) - 64);
        }

        return max(0, $n - 1);
    }
}
