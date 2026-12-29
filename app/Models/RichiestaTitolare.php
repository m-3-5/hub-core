<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Una richiesta «Sei il titolare?» per una scheda: vedi App\Support\VerificaTitolare. */
class RichiestaTitolare extends Model
{
    protected $table = 'richieste_titolare';

    protected $fillable = ['attivita_trovata_id', 'tenant_id', 'user_id', 'nome', 'telefono', 'consenso_at', 'vuole', 'campagna', 'stato', 'come', 'codice_hash', 'codice_tentativi', 'codice_inviato_at', 'deciso_at'];

    protected $hidden = ['codice_hash'];

    protected function casts(): array
    {
        return ['codice_inviato_at' => 'datetime', 'deciso_at' => 'datetime', 'consenso_at' => 'datetime'];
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

    /** Chi ha premuto ha già finito la registrazione (c'è la sua attività). */
    public function registrata(): bool
    {
        return $this->tenant_id !== null;
    }

    /** @return list<string> i tasti premuti: sito, promo, prodotti… */
    public function tasti(): array
    {
        return array_values(array_filter(explode(',', (string) $this->vuole)));
    }

    public function aperta(): bool
    {
        return $this->stato === 'in_attesa';
    }
}
