<?php

namespace App\Models\Operatore;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Un bot che lavora dentro inm35.it (es. Max Junior). Non ha password né accesso al pannello: solo la sua chiave API. */
class Operatore extends Model
{
    protected $table = 'operatori';

    protected $fillable = ['nome', 'attivo', 'creato_da'];

    protected function casts(): array
    {
        return ['attivo' => 'boolean'];
    }

    public function token(): HasMany
    {
        return $this->hasMany(OperatoreToken::class)->latest('id');
    }

    public function approvazioni(): HasMany
    {
        return $this->hasMany(OperatoreApprovazione::class);
    }
}
