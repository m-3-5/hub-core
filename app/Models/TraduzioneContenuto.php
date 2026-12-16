<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Un contenuto del cliente tradotto (o chiesto) in una lingua: vedi App\Support\TraduzioniContenuti. */
class TraduzioneContenuto extends Model
{
    protected $table = 'traduzioni_contenuti';

    protected $fillable = ['tenant_id', 'tipo', 'oggetto', 'lingua', 'stato', 'modo', 'campi', 'hash', 'fatta_at'];

    protected function casts(): array
    {
        return ['campi' => 'array', 'fatta_at' => 'datetime'];
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }
}
