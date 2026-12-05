<?php

namespace App\Notifications;

use App\Models\Tenant;
use App\Support\PayPerUse;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Il credito è finito: si continua col fido e si chiede una ricarica. Al cliente e a Max. */
class CreditOverdraftNotification extends Notification
{
    public function __construct(private readonly Tenant $tenant, private readonly int $creditCents) {}

    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $name = $notifiable->name ?? null;
        $left = PayPerUse::overdraftCents() + $this->creditCents;

        return (new MailMessage)
            ->subject(__('Credito finito: ricarica per continuare — :nome', ['nome' => $this->tenant->name]))
            ->greeting($name ? __('Ciao, :nome!', ['nome' => $name]) : __('Ciao!'))
            ->line(__('Il credito di **:nome** è finito. Per non fermarti abbiamo pubblicato lo stesso: stai usando il fido (credito ora **:credito**, puoi andare avanti ancora per :resto).', ['nome' => $this->tenant->name, 'credito' => PayPerUse::euro($this->creditCents), 'resto' => PayPerUse::euro(max(0, $left))]))
            ->line(__('Per continuare scegli tu come:'))
            ->line(__('• **Ricarica** da :n in su con la carta (paghi subito, una volta);', ['n' => PayPerUse::euro(PayPerUse::topUpMinCents())]))
            ->line(__('• **Bonifico o contanti**: scrivi a :email e lo segniamo noi.', ['email' => config('company.email')]))
            ->action(__('Ricarica il credito'), route('admin.credit.show', $this->tenant))
            ->salutation(__('Il team Hub Core'));
    }
}
