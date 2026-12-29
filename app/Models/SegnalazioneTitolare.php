<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** «Non è la sua attività»: qualcuno dice che chi ha preso la scheda non è il titolare. */
class SegnalazioneTitolare extends Model
{
    protected $table = 'segnalazioni_titolare';

    protected $fillable = ['attivita_trovata_id', 'tenant_id', 'nome', 'telefono', 'messaggio', 'consenso_at', 'stato', 'deciso_at'];

    protected function casts(): array
    {
        return ['consenso_at' => 'datetime', 'deciso_at' => 'datetime'];
    }

    public function scheda(): BelongsTo
    {
        return $this->belongsTo(AttivitaTrovata::class, 'attivita_trovata_id');
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }
}
