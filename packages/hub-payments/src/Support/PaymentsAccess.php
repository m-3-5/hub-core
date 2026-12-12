<?php

namespace M35\HubPayments\Support;

use App\Models\Tenant;
use App\Models\User;

/**
 * Cosa vede ogni attività dei suoi pagamenti Stripe (nell'hub e nell'area titolari del suo sito).
 * Lo sceglie il super admin attività per attività; di base è tutto acceso. I dati restano sempre separati per attività.
 */
class PaymentsAccess
{
    public const SECTIONS = [
        'riepilogo' => 'Riepilogo incassi e saldo Stripe',
        'pagamenti' => 'Tutti i pagamenti, anche rifiutati e non completati',
        'clienti' => 'Clienti con il loro storico',
        'bonifici' => 'Bonifici di Stripe in banca',
        'commissioni' => 'Commissioni di Stripe e rimborsi',
        'azioni' => 'Comandi: controlla su Stripe, nuovo link di pagamento, note, aggiorna',
    ];

    /** @return array<int, string> */
    public static function sections(Tenant $tenant): array
    {
        $chosen = $tenant->settings['payments_sections'] ?? null;

        return is_array($chosen) ? array_values(array_intersect(array_keys(self::SECTIONS), $chosen)) : array_keys(self::SECTIONS);
    }

    public static function allows(Tenant $tenant, string $section, ?User $user = null): bool
    {
        return ($user && $user->isSuperAdmin()) || in_array($section, self::sections($tenant), true);
    }

    /** @param  array<int, string>  $sections */
    public static function store(Tenant $tenant, array $sections): void
    {
        $settings = $tenant->settings ?? [];
        $settings['payments_sections'] = array_values(array_intersect(array_keys(self::SECTIONS), $sections));
        $tenant->forceFill(['settings' => $settings])->save();
    }
}
