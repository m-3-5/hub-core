<?php

namespace App\Models;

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

    public function domande(): HasMany
    {
        return $this->hasMany(RichiestaDomanda::class, 'richiesta_id');
    }
}
