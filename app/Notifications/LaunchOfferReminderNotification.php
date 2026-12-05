<?php

namespace App\Notifications;

use App\Models\Tenant;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Finita la prima settimana gratuita: si chiede l'euro dell'offerta di lancio per continuare. */
class LaunchOfferReminderNotification extends Notification
{
    public function __construct(private readonly Tenant $tenant) {}

    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $launch = config('services.hub_billing.launch_offer_price_eur', 1);

        return (new MailMessage)
            ->subject(__('La tua prova gratuita su Hub Core è finita — continua con :n €', ['n' => $launch]))
            ->greeting(__('Ciao :nome!', ['nome' => $notifiable->name]))
            ->line(__('Sono passati i primi giorni gratuiti di **:nome** su Hub Core: speriamo ti siano serviti.', ['nome' => $this->tenant->name]))
            ->line(__('Per continuare ti chiediamo solo l\'**offerta di lancio da :n €** (tutti i moduli inclusi). Poi hai altri :giorni giorni di prova e solo dopo parte il canone di **€:mese/mese**. Disdici quando vuoi.', ['n' => $launch, 'giorni' => config('services.hub_billing.trial_days', 90), 'mese' => config('services.hub_billing.monthly_price_eur', 9)]))
            ->action(__('Attiva con :n €', ['n' => $launch]), route('admin.billing.show', $this->tenant))
            ->line(__('Se non vuoi continuare non devi fare nulla: non ti addebitiamo niente.'))
            ->salutation(__('A presto, il team Hub Core'));
    }
}
