<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Una richiesta del titolare a Max Junior («Crea con Max Junior»): sito, promo, annuncio o altro. */
class RichiestaMaxJunior extends Model
{
    protected $table = 'richieste_max_junior';

    public const TIPI = ['sito', 'promo', 'prodotto', 'servizio', 'annuncio', 'altro'];

    public const STATI = ['nuova', 'in_lavoro', 'pronta', 'annullata'];

    protected $fillable = ['tenant_id', 'user_id', 'tipo', 'testo', 'stato', 'approvazione_id', 'nota'];

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function etichetta(): string
    {
        return match ($this->tipo) {
            'sito' => __('Sito'),
            'promo' => __('Promo'),
            'annuncio' => __('Annuncio'),
            default => __('Altro'),
        };
    }

    public function statoTesto(): string
    {
        return match ($this->stato) {
            'nuova' => __('Ricevuta'),
            'in_lavoro' => __('Max Junior ci lavora'),
            'pronta' => __('Bozza pronta'),
            default => __('Annullata'),
        };
    }
}
