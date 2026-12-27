<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Una richiesta «Sei il titolare?» per una scheda: vedi App\Support\VerificaTitolare. */
class RichiestaTitolare extends Model
{
    protected $table = 'richieste_titolare';

    protected $fillable = ['attivita_trovata_id', 'tenant_id', 'user_id', 'stato', 'come', 'codice_hash', 'codice_tentativi', 'codice_inviato_at', 'deciso_at'];

    protected $hidden = ['codice_hash'];

    protected function casts(): array
    {
        return ['codice_inviato_at' => 'datetime', 'deciso_at' => 'datetime'];
    }

    public function scheda(): BelongsTo
    {
        return $this->belongsTo(AttivitaTrovata::class, 'attivita_trovata_id');
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function aperta(): bool
    {
        return $this->stato === 'in_attesa';
    }
}
