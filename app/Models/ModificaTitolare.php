<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Una modifica al sito di chi ha preso una scheda (strada C): vedi App\Support\ModificheTitolare. */
class ModificaTitolare extends Model
{
    protected $table = 'modifiche_titolare';

    protected $fillable = ['tenant_id', 'richiesta_titolare_id', 'user_id', 'chi', 'campi', 'prima', 'dopo', 'stato', 'motivo', 'deciso_at'];

    protected function casts(): array
    {
        return ['chi' => 'array', 'campi' => 'array', 'prima' => 'array', 'dopo' => 'array', 'deciso_at' => 'datetime'];
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function richiesta(): BelongsTo
    {
        return $this->belongsTo(RichiestaTitolare::class, 'richiesta_titolare_id');
    }

    public function inAttesa(): bool
    {
        return $this->stato === 'in_attesa';
    }

    /** È online (accettata da Max o passata da sola). */
    public function applicata(): bool
    {
        return in_array($this->stato, ['approvata', 'automatica'], true);
    }
}
