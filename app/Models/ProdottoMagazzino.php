<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Un prodotto del Magazzino 35 (tabella prodotti_ricerca): serve alla ricerca nel comune («ce l'hanno?»)
 * e, solo se il negozio lo vuole, alla vetrina pubblica.
 */
class ProdottoMagazzino extends Model
{
    protected $table = 'prodotti_ricerca';

    protected $fillable = ['tenant_id', 'nome', 'codice', 'prezzo_centesimi', 'quantita', 'scorta_minima', 'trovabile', 'in_vetrina', 'categoria', 'descrizione', 'foto', 'foto_fonte', 'confermato_il', 'testo'];

    protected function casts(): array
    {
        return [
            'prezzo_centesimi' => 'integer',
            'quantita' => 'integer',
            'scorta_minima' => 'integer',
            'trovabile' => 'boolean',
            'in_vetrina' => 'boolean',
            'confermato_il' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        // Il testo per la ricerca (minuscolo, senza accenti) si rifà da solo a ogni modifica
        static::saving(function (self $p) {
            $p->testo = self::testoRicerca($p->nome, $p->categoria, $p->codice, $p->descrizione);
            // Ogni volta che il negozio tocca il prodotto (a mano, Excel, file automatico) vale come «sì, ce l'ho ancora»
            if (! $p->isDirty('confermato_il')) {
                $p->confermato_il = now();
            }
        });
        static::deleting(function (self $p) {
            if ($p->foto) {
                Storage::disk('public')->delete($p->foto);
            }
        });
    }

    public static function testoRicerca(?string $nome, ?string $categoria, ?string $codice, ?string $descrizione): string
    {
        return Str::limit(Str::lower(Str::ascii(trim($nome.' '.$categoria.' '.$codice.' '.$descrizione))), 600, '');
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function movimenti(): HasMany
    {
        return $this->hasMany(MovimentoMagazzino::class, 'prodotto_id')->latest('created_at')->latest('id');
    }

    /** Dopo tanti giorni senza conferma il prodotto scende nella ricerca, con «da confermare». */
    public const GIORNI_CONFERMA = 60;

    /** Ogni settimana il negozio vede «Hai ancora questi?» per i prodotti non confermati da 7 giorni. */
    public const GIORNI_DOMANDA = 7;

    public function scopeDaConfermare(Builder $q, int $giorni = self::GIORNI_CONFERMA): Builder
    {
        return $q->where(fn ($w) => $w->whereNull('confermato_il')->orWhere('confermato_il', '<', now()->subDays($giorni)));
    }

    public function daConfermare(): bool
    {
        return $this->confermato_il === null || $this->confermato_il->lt(now()->subDays(self::GIORNI_CONFERMA));
    }

    /** Sotto la scorta minima (o finito, se la scorta minima c'è). */
    public function scopeDaRiordinare(Builder $q): Builder
    {
        return $q->whereNotNull('scorta_minima')->whereNotNull('quantita')->whereColumn('quantita', '<=', 'scorta_minima');
    }

    public function daRiordinare(): bool
    {
        return $this->scorta_minima !== null && $this->quantita !== null && $this->quantita <= $this->scorta_minima;
    }

    public function fotoUrl(): ?string
    {
        return $this->foto ? Storage::disk('public')->url($this->foto) : null;
    }

    public function prezzo(): ?string
    {
        return $this->prezzo_centesimi === null ? null : '€ '.number_format($this->prezzo_centesimi / 100, 2, ',', '.');
    }

    /** Carico (+) o scarico (−): la quantità non scende sotto zero. Ritorna il movimento salvato (o null se non cambia niente). */
    public function muovi(int $variazione, ?string $nota = null, ?string $chi = null): ?MovimentoMagazzino
    {
        return DB::transaction(function () use ($variazione, $nota, $chi) {
            $p = self::query()->lockForUpdate()->find($this->id);
            $prima = (int) $p->quantita;
            $dopo = max(0, $prima + $variazione);
            if ($dopo === $prima && $p->quantita !== null) {
                return null;
            }
            $p->quantita = $dopo;
            $p->save();
            $this->quantita = $dopo;

            return MovimentoMagazzino::create([
                'prodotto_id' => $p->id, 'tenant_id' => $p->tenant_id, 'variazione' => $dopo - $prima,
                'quantita_dopo' => $dopo, 'nota' => $nota ? Str::limit($nota, 120, '') : null, 'chi' => $chi ? Str::limit($chi, 80, '') : null,
            ]);
        });
    }
}
