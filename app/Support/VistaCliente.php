<?php

namespace App\Support;

use App\Models\Tenant;
use App\Models\User;

/**
 * «Vista cliente» (Max 19/12/2026): l'amministratore entra nell'app di un'attività come la vede il titolare,
 * senza strumenti da amministratore. Vale solo nella sua sessione; «Torna al tuo admin» la spegne.
 * Nessun cambio di account: è sempre lui, con i poteri da amministratore messi in pausa.
 */
class VistaCliente
{
    public const CHIAVE = 'vista_cliente';

    /** L'attività vista come cliente da questo utente, oppure null. */
    public static function tenantId(?User $user): ?int
    {
        if (! $user || ! $user->getAttribute('is_super_admin') || ! app()->bound('request')) {
            return null;
        }
        $request = request();
        if (! $request->hasSession()) {
            return null;
        }
        $v = $request->session()->get(self::CHIAVE);

        return is_array($v) && (int) ($v['user'] ?? 0) === (int) $user->getKey() ? (int) ($v['tenant'] ?? 0) ?: null : null;
    }

    public static function tenant(?User $user): ?Tenant
    {
        $id = self::tenantId($user);

        return $id ? Tenant::find($id) : null;
    }

    public static function attiva(User $user, Tenant $tenant): void
    {
        request()->session()->put(self::CHIAVE, ['user' => $user->getKey(), 'tenant' => $tenant->getKey()]);
    }

    public static function spegni(): void
    {
        request()->session()->forget(self::CHIAVE);
    }

    /** L'attività di Max (M 3.5) per «Passa alla tua attività». */
    public static function attivitaDiMax(): ?Tenant
    {
        return Tenant::where('slug', config('hub.attivita_di_max'))->first();
    }

    /** Tutte le attività di cui Max è titolare (config hub.attivita_titolare_max), per il cambio di vista nella dashboard. */
    public static function attivitaDiMaxTutte(): \Illuminate\Support\Collection
    {
        $slug = (array) config('hub.attivita_titolare_max', []);

        return Tenant::whereIn('slug', $slug)->get()->sortBy(fn (Tenant $t) => array_search($t->slug, $slug, true))->values();
    }
}
