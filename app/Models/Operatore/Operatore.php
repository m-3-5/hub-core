<?php

namespace App\Models\Operatore;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Un bot che lavora dentro inm35.it (es. Max Junior). Non ha password né accesso al pannello: solo la sua chiave API. */
class Operatore extends Model
{
    protected $table = 'operatori';

    protected $fillable = ['nome', 'attivo', 'creato_da', 'tenant_id'];

    protected function casts(): array
    {
        return ['attivo' => 'boolean'];
    }

    public function token(): HasMany
    {
        return $this->hasMany(OperatoreToken::class)->latest('id');
    }

    /** L'assistente IA del titolare (pezzo 5): lavora solo per la sua attività, non serve il consenso a Max Junior. */
    public function delTitolare(): bool
    {
        return $this->tenant_id !== null;
    }

    /** L'operatore dell'assistente del titolare: uno per attività, creato alla prima chiave. */
    public static function delTitolareDi(\App\Models\Tenant $tenant, ?int $creatoDa = null): self
    {
        return self::firstOrCreate(['tenant_id' => $tenant->id], ['nome' => __('Assistente IA del titolare'), 'attivo' => true, 'creato_da' => $creatoDa]);
    }

    public function approvazioni(): HasMany
    {
        return $this->hasMany(OperatoreApprovazione::class);
    }
}
