<?php

namespace App\Notifications;

use App\Models\Tenant;
use Illuminate\Notifications\Notification;

/**
 * Il credito è finito: si continua col fido e si chiede una ricarica.
 * Max 21/12/2026: avviso nell'app (campanella); nella mail della sera c'è anche questo.
 */
class CreditOverdraftNotification extends Notification
{
    public function __construct(private readonly Tenant $tenant, private readonly int $creditCents) {}

    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        return [
            'tipo' => 'fido',
            'tenant_id' => $this->tenant->id,
            'tenant_nome' => $this->tenant->name,
            'credito_cents' => $this->creditCents,
        ];
    }
}
