<?php

namespace App\Models;

use App\Support\CatalogoGenerico;
use App\Support\Orari;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Profilo nascosto: un'attività trovata fuori dall'app (mappa libera o web) quando un cittadino ha cercato nel suo paese. Mai pubblico. */
class AttivitaTrovata extends Model
{
    protected $table = 'attivita_trovate';

    protected $fillable = ['chiave', 'nome', 'comune', 'categoria', 'tipo', 'categoria_chiave', 'indirizzo', 'telefono', 'orari', 'email', 'sito', 'social', 'fonti', 'cose_cercate', 'prodotti', 'lat', 'lon',
        'volte_trovata', 'feedback_si', 'feedback_no', 'stato', 'tenant_id'];

    protected function casts(): array
    {
        return ['social' => 'array', 'fonti' => 'array', 'cose_cercate' => 'array', 'prodotti' => 'array'];
    }

    /** L'attività iscritta che ha preso la scheda («Sei il titolare?», App\Support\VerificaTitolare). */
    public function tenant(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    /** Stati che non escono mai: non esiste più, oppure il titolare (o chiunque) ha chiesto di toglierla. */
    public const FUORI = ['non_esiste', 'rimossa'];

    /** Le schede che si possono mostrare in pubblico: paese acceso in config, non tolte, non già di un'attività iscritta. */
    public function scopePubbliche($q, ?string $comune = null)
    {
        $comuni = array_map('mb_strtolower', (array) config('hub.schede_pubbliche.comuni', []));

        return $q->whereNotIn('stato', self::FUORI)->whereNull('tenant_id')
            ->whereIn(DB::raw('LOWER(comune)'), $comune !== null ? array_intersect($comuni, [mb_strtolower($comune)]) : $comuni);
    }

    public function pubblica(): bool
    {
        return ! in_array($this->stato, self::FUORI, true) && $this->tenant_id === null
            && in_array(mb_strtolower($this->comune), array_map('mb_strtolower', (array) config('hub.schede_pubbliche.comuni', [])), true);
    }

    public function urlPubblico(): string
    {
        return route('schede.show', ['comune' => Str::slug($this->comune), 'scheda' => $this->id.'-'.Str::slug($this->nome)]);
    }

    /** Le fonti da mostrare: «OpenStreetMap» o il sito web da cui viene il dato. */
    public function fontiLeggibili(): array
    {
        return collect((array) $this->fonti)->map(fn ($f) => match (true) {
            str_starts_with((string) $f, 'osm:') => ['nome' => 'OpenStreetMap', 'url' => 'https://www.openstreetmap.org/'.substr((string) $f, 4)],
            str_starts_with((string) $f, 'web:http') => ['nome' => parse_url(substr((string) $f, 4), PHP_URL_HOST) ?: 'web', 'url' => substr((string) $f, 4)],
            $f === 'segnalata' => ['nome' => __('Segnalata a inm35.it'), 'url' => null],
            default => ['nome' => 'web', 'url' => null],
        })->unique('nome')->values()->all();
    }

    /** Vero se il nome contiene tutti i pezzi di una voce di config('hub.schede_pubbliche.mai'). */
    public static function maiPubblica(string $nome): bool
    {
        $slug = Str::slug($nome);

        return collect((array) config('hub.schede_pubbliche.mai', []))
            ->contains(fn ($pezzi) => collect((array) $pezzi)->every(fn ($p) => str_contains($slug, (string) $p)));
    }

    public static function chiave(string $nome, string $comune): string
    {
        return Str::limit(Str::slug($nome).'|'.Str::slug($comune), 200, '');
    }

    /**
     * Crea o arricchisce il profilo: i dati nuovi riempiono solo i campi vuoti, le fonti e le ricerche si sommano.
     *
     * @param  array{nome: string, categoria?: ?string, indirizzo?: ?string, telefono?: ?string, sito?: ?string, social?: array}  $d
     */
    public static function registra(array $d, string $comune, string $fonte, string $cercato = ''): self
    {
        $a = self::firstOrNew(['chiave' => self::chiave($d['nome'], $comune)], ['nome' => Str::limit($d['nome'], 160, ''), 'comune' => Str::limit($comune, 80, '')]);
        foreach (['categoria' => 120, 'tipo' => 20, 'categoria_chiave' => 60, 'indirizzo' => 200, 'telefono' => 40, 'sito' => 300] as $campo => $max) {
            if (blank($a->{$campo}) && filled($d[$campo] ?? null)) {
                $a->{$campo} = Str::limit((string) $d[$campo], $max, '');
            }
        }
        if (blank($a->email) && filter_var($d['email'] ?? null, FILTER_VALIDATE_EMAIL)) {
            $a->email = Str::lower(Str::limit((string) $d['email'], 190, ''));
        }
        // gli orari solo se si capiscono tutti (Orari::leggi), altrimenti meglio «orari non indicati»
        if (blank($a->orari) && filled($d['orari'] ?? null) && Orari::leggi((string) $d['orari']) !== null) {
            $a->orari = Str::limit(trim((string) $d['orari']), 255, '');
        }
        if ($a->lat === null && is_numeric($d['lat'] ?? null) && is_numeric($d['lon'] ?? null)) {
            [$a->lat, $a->lon] = [round((float) $d['lat'], 7), round((float) $d['lon'], 7)];
        }
        // Parole dei servizi (dagli elenchi di Max): entrano nella ricerca come prodotti «da confermare», senza doppioni.
        $note = array_map(fn ($p) => Str::lower(Str::ascii((string) ($p['cosa'] ?? ''))), (array) $a->prodotti);
        foreach (array_slice((array) ($d['servizi'] ?? []), 0, 12) as $parola) {
            $parola = Str::limit(trim(strip_tags((string) $parola)), 60, '');
            if ($parola !== '' && ! in_array(Str::lower(Str::ascii($parola)), $note, true)) {
                $a->prodotti = array_slice([...(array) $a->prodotti, ['cosa' => $parola, 'stato' => 'da_confermare', 'conferme' => 1, 'ultima' => now()->toDateString()]], -100);
                $note[] = Str::lower(Str::ascii($parola));
            }
        }
        // Chi ha chiesto di non comparire mai (config hub.schede_pubbliche.mai) resta tolta, da qualunque ricerca arrivi.
        if (self::maiPubblica($a->nome)) {
            $a->stato = 'rimossa';
        }
        $a->social = array_values(array_unique(array_merge((array) $a->social, array_slice((array) ($d['social'] ?? []), 0, 4))));
        $a->fonti = array_values(array_unique(array_merge((array) $a->fonti, [$fonte])));
        // Una ricerca vera la ricorda e la conta; il riempimento dalla mappa (ricerca:popola) no
        if ($cercato !== '') {
            $a->cose_cercate = array_slice(array_values(array_unique(array_merge([Str::limit($cercato, 120, '')], (array) $a->cose_cercate))), 0, 20);
            $a->volte_trovata++;
        }
        $a->save();

        return $a;
    }

    /**
     * Fase B: un cliente dice di aver trovato qui quello che cercava. La cosa entra nel magazzino leggero «da confermare»
     * (se c'è già, si conta un'altra conferma). Max la conferma dalla scheda «Attività trovate».
     */
    public function aggiungiProdotto(string $cosa): void
    {
        $cosa = Str::limit(trim(preg_replace('/\s+/', ' ', strip_tags($cosa))), 120, '');
        if ($cosa === '') {
            return;
        }
        $prodotti = (array) $this->prodotti;
        $chiave = Str::lower(Str::ascii($cosa));
        foreach ($prodotti as $i => $p) {
            if (Str::lower(Str::ascii((string) ($p['cosa'] ?? ''))) === $chiave) {
                $prodotti[$i]['conferme'] = (int) ($p['conferme'] ?? 1) + 1;
                $prodotti[$i]['ultima'] = now()->toDateString();
                $this->prodotti = $prodotti;
                $this->save();

                return;
            }
        }
        $prodotti[] = ['cosa' => $cosa, 'stato' => 'da_confermare', 'conferme' => 1, 'ultima' => now()->toDateString()];
        $this->prodotti = array_slice($prodotti, -100);
        $this->save();
    }

    /** Le parole dei prodotti detti dai clienti (servono alla ricerca: chi ha avuto la tachipirina qui la ritrova). */
    public function paroleProdotti(): string
    {
        return implode(' ', array_column((array) $this->prodotti, 'cosa'));
    }

    /** Da dove viene: «mappa» se l'ha vista OpenStreetMap, altrimenti «web». */
    public function fonte(): string
    {
        return collect((array) $this->fonti)->contains(fn ($f) => str_starts_with((string) $f, 'osm:')) ? 'mappa' : 'web';
    }

    /** Il link da mostrare: il sito, altrimenti la prima pagina social. */
    public function link(): ?string
    {
        return $this->sito ?: (((array) $this->social)[0] ?? null);
    }

    /** «Portami lì»: indicazioni stradali sulla mappa (posizione esatta se c'è, altrimenti nome, via e paese). */
    public function mappa(): string
    {
        $dove = $this->lat !== null ? $this->lat.','.$this->lon : implode(', ', array_filter([$this->nome, $this->indirizzo, $this->comune]));

        return 'https://www.google.com/maps/dir/?api=1&destination='.rawurlencode($dove);
    }

    /**
     * Come esce verso piramide35: solo i dati pubblici (mai l'email). Il cliente non sa che è un profilo nascosto:
     * «reparto» dice cosa ha probabilmente (dal magazzino generico), «mappa» porta lì.
     */
    public function perRisposta(string $fonte, string $zona = 'paese', array $radici = []): array
    {
        return ['id' => $this->id, 'zona' => $zona, 'nome' => $this->nome, 'categoria' => $this->categoria, 'comune' => $this->comune, 'indirizzo' => $this->indirizzo,
            'telefono' => $this->telefono, 'link' => $this->link(), 'mappa' => $this->mappa(),
            // Max 21/12/2026: la scheda su inm35.it («📋 Scheda»); «link» resta il sito o il social esterno
            'scheda' => $this->pubblica() ? $this->urlPubblico() : null, 'fonte' => $fonte, 'da_verificare' => $this->stato !== 'esiste',
            'reparto' => CatalogoGenerico::reparto($this->categoria_chiave, $radici)];
    }
}
