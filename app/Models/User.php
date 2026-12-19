<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Contracts\Translation\HasLocalePreference;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Collection;
use App\Notifications\ResetPasswordNotification;

#[Fillable(['name', 'email', 'phone', 'password', 'is_super_admin', 'wp_username', 'lingua'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable implements HasLocalePreference
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_super_admin' => 'boolean',
        ];
    }

    /** Email e avvisi nella lingua scelta dall'utente (null = lingua della pagina in corso). */
    public function preferredLocale(): ?string
    {
        return \App\Support\Lingua::valida($this->lingua);
    }

    public function tenants(): BelongsToMany
    {
        return $this->belongsToMany(Tenant::class)
            ->withPivot('role')
            ->withTimestamps();
    }

    /** In «vista cliente» (App\Support\VistaCliente) i poteri da amministratore sono in pausa. */
    public function isSuperAdmin(): bool
    {
        return (bool) $this->is_super_admin && ! \App\Support\VistaCliente::tenantId($this);
    }

    public function belongsToTenant(Tenant $tenant): bool
    {
        if (\App\Support\VistaCliente::tenantId($this) === (int) $tenant->id) {
            return true;
        }

        return $this->tenants()->where('tenants.id', $tenant->id)->exists();
    }

    public function tenantRole(Tenant $tenant): ?string
    {
        if (\App\Support\VistaCliente::tenantId($this) === (int) $tenant->id) {
            return 'owner';
        }
        $pivot = $this->tenants()->where('tenants.id', $tenant->id)->first();

        return $pivot?->pivot?->role;
    }

    /** @return Collection<int, Tenant> */
    public function accessibleTenants(): Collection
    {
        if ($vista = \App\Support\VistaCliente::tenant($this)) {
            return collect([$vista]);
        }
        if ($this->isSuperAdmin()) {
            return Tenant::orderBy('name')->get();
        }

        return $this->tenants()->orderBy('name')->get();
    }

    public static function findByWpUsername(string $username): ?self
    {
        return static::query()
            ->where('wp_username', strtolower($username))
            ->first();
    }

    public function sendPasswordResetNotification($token): void
    {
        $this->notify(new ResetPasswordNotification($token));
    }
}
