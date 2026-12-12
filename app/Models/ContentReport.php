<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Una segnalazione di un annuncio, di una promo o di un sito (tasto «🚩 Segnala» nelle pagine pubbliche).
 * Arriva a Max per email e in /admin/segnalazioni; Max decide se togliere il contenuto.
 */
class ContentReport extends Model
{
    public const KINDS = ['annuncio', 'promo', 'sito'];

    public const REASONS = ['truffa', 'falso', 'offensivo', 'vietato', 'altro'];

    protected $fillable = ['tenant_id', 'kind', 'item_id', 'title', 'url', 'reason', 'details', 'reporter_email', 'closed_at'];

    protected function casts(): array
    {
        return ['closed_at' => 'datetime'];
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    /** @return array<string, string> */
    public static function reasonLabels(): array
    {
        return [
            'truffa' => __('Sembra una truffa'),
            'falso' => __('Falso o ingannevole'),
            'offensivo' => __('Offensivo o violento'),
            'vietato' => __('Cosa vietata o illegale'),
            'altro' => __('Altro'),
        ];
    }

    /** @return array<string, string> */
    public static function kindLabels(): array
    {
        return ['annuncio' => __('Annuncio'), 'promo' => __('Promo'), 'sito' => __('Sito')];
    }
}
