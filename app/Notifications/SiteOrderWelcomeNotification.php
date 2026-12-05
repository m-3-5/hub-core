<?php

namespace App\Notifications;

use App\Models\SiteOrder;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Al cliente: conferma del pagamento e cosa succede nei giorni di prova. */
class SiteOrderWelcomeNotification extends Notification
{
    public function __construct(private readonly SiteOrder $order) {}

    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $o = $this->order;

        return (new MailMessage)
            ->from(config('mail.from.address'), 'M 3.5')
            ->subject(__('Abbiamo ricevuto il tuo pagamento — iniziamo il tuo sito :piano', ['piano' => __($o->planLabel())]))
            ->greeting(__('Ciao :nome, grazie!', ['nome' => $o->name]))
            ->line(__('Abbiamo ricevuto :n € per far partire il tuo sito web **:piano**.', ['n' => SiteOrder::euro($o->start_cents), 'piano' => __($o->planLabel())]))
            ->line(__('Ti contattiamo a breve per iniziare insieme: ti aiutiamo a creare il sito con la nostra intelligenza artificiale, partendo dalle foto e dai testi della tua attività.'))
            ->line(__('**Come funziona il pagamento:** hai :giorni giorni di prova. Dopo parte un abbonamento a riscatto di :rate rate mensili da :n € + IVA; finite le rate il sito è tuo e l\'addebito si ferma da solo.', ['giorni' => $o->trial_days, 'rate' => $o->installments, 'n' => SiteOrder::euro($o->installment_cents)]))
            ->line(__(config('landing.start.terms')))
            ->line(__('Se vuoi scriverci subito: WhatsApp :link', ['link' => 'https://wa.me/'.preg_replace('/\D+/', '', (string) config('landing.whatsapp'))]))
            ->salutation('M 3.5 S.R.L. — '.config('landing.place').', '.config('landing.city'));
    }
}
