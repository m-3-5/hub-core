<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Una ricerca di un cittadino nel suo comune («cerco un idraulico a Senise»), trovata o no. */
class RichiestaRicerca extends Model
{
    protected $table = 'richieste_ricerca';

    protected $fillable = ['testo', 'comune', 'email', 'origine', 'lingua', 'trovati', 'trovate', 'aziende', 'stato'];

    protected function casts(): array
    {
        return ['trovate' => 'array', 'aziende' => 'array'];
    }

    /**
     * Ha trovato qualcosa: attività dell'app, annunci o schede del paese (Junior 28/12/2026: prima contavano solo le attività
     * dell'app, così a Senise sembrava «0 con risultato» anche quando le schede uscivano).
     */
    public function haRisultato(): bool
    {
        return (int) $this->trovati > 0 || ! empty($this->trovate);
    }

    /** Le ricerche che non hanno trovato proprio niente. */
    public function scopeSenzaRisultato(Builder $q): Builder
    {
        return $q->where('trovati', 0)->where(fn ($w) => $w->whereNull('trovate')->orWhere('trovate', '[]'));
    }

    public function domande(): HasMany
    {
        return $this->hasMany(RichiestaDomanda::class, 'richiesta_id');
    }
}
