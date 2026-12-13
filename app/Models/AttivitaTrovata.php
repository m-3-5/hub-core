<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/** Profilo nascosto: un'attività trovata fuori dall'app (mappa libera o web) quando un cittadino ha cercato nel suo paese. Mai pubblico. */
class AttivitaTrovata extends Model
{
    protected $table = 'attivita_trovate';

    protected $fillable = ['chiave', 'nome', 'comune', 'categoria', 'indirizzo', 'telefono', 'sito', 'social', 'fonti', 'cose_cercate',
        'volte_trovata', 'feedback_si', 'feedback_no', 'stato', 'tenant_id'];

    protected function casts(): array
    {
        return ['social' => 'array', 'fonti' => 'array', 'cose_cercate' => 'array'];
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
        foreach (['categoria' => 120, 'indirizzo' => 200, 'telefono' => 40, 'sito' => 300] as $campo => $max) {
            if (blank($a->{$campo}) && filled($d[$campo] ?? null)) {
                $a->{$campo} = Str::limit((string) $d[$campo], $max, '');
            }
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

    /** Come esce verso piramide35: solo i dati pubblici trovati, con «da verificare». */
    public function perRisposta(string $fonte, string $zona = 'paese'): array
    {
        return ['id' => $this->id, 'zona' => $zona, 'nome' => $this->nome, 'categoria' => $this->categoria, 'comune' => $this->comune, 'indirizzo' => $this->indirizzo,
            'telefono' => $this->telefono, 'link' => $this->link(), 'fonte' => $fonte, 'da_verificare' => $this->stato !== 'esiste'];
    }
}
