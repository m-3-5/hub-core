<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Un messaggio della chat di una prenotazione (da: cliente, azienda, max). */
class PrenotazioneMessaggio extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'prenotazione_messaggi';

    protected $fillable = ['prenotazione_id', 'da', 'testo'];

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }

    public function prenotazione(): BelongsTo
    {
        return $this->belongsTo(Prenotazione::class);
    }
}
