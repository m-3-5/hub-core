<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\URL;

/** La domanda mandata a un'azienda: «un cliente del tuo paese cerca questo: ce l'hai o lo fai?» */
class RichiestaDomanda extends Model
{
    protected $table = 'richieste_domande';

    protected $fillable = ['richiesta_id', 'tenant_id', 'risposta', 'risposto_il'];

    protected function casts(): array
    {
        return ['risposto_il' => 'datetime'];
    }

    public function richiesta(): BelongsTo
    {
        return $this->belongsTo(RichiestaRicerca::class, 'richiesta_id');
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    /** Tasti «Sì» / «No» dell'email: link firmati, validi 14 giorni, non serve entrare. */
    public function link(string $risposta): string
    {
        return URL::temporarySignedRoute('ricerca.risposta', now()->addDays(14), ['domanda' => $this->id, 'risposta' => $risposta]);
    }
}
