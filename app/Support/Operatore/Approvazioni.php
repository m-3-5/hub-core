<?php

namespace App\Support\Operatore;

use App\Models\ActivityLog;
use App\Models\CustomerTicket;
use App\Models\Operatore\OperatoreApprovazione;
use App\Models\Promo;
use App\Models\User;
use App\Services\WordPressWebhookDispatcher;
use App\Support\BuyerChat;
use App\Support\PayPerUse;
use Illuminate\Validation\ValidationException;
use M35\HubSitebuilder\Models\GeneratedSite;

/**
 * Il sì o il no di Max a quello che ha preparato un operatore.
 * Approvare fa quello che farebbe il tasto normale premuto da Max (staff: niente credito scalato, come oggi),
 * la risposta al cliente parte come messaggio dell'attività nella chat.
 */
class Approvazioni
{
    public function __construct(private readonly WordPressWebhookDispatcher $webhook) {}

    /** @return array{ok: bool, message: string} */
    public function approva(OperatoreApprovazione $a, User $max): array
    {
        if (! $a->inAttesa()) {
            return ['ok' => false, 'message' => __('Questa richiesta è già stata decisa.')];
        }
        $tenant = $a->tenant;

        $esito = match ($a->tipo) {
            'sito' => $this->pubblicaSito($a),
            'promo' => $this->pubblicaPromo($a),
            'risposta_ticket' => $this->mandaRisposta($a, $max),
            default => ['ok' => false, 'message' => __('Tipo sconosciuto.')],
        };
        if (! $esito['ok']) {
            return $esito;
        }

        $a->update(['stato' => 'approvata', 'deciso_da' => $max->id, 'deciso_il' => now(), 'url_pubblicato' => $esito['url'] ?? null]);
        ActivityLog::create([
            'tenant_id' => $tenant->id, 'user_id' => $max->id, 'event' => 'operatore.approvata',
            'subject_type' => OperatoreApprovazione::class, 'subject_id' => $a->id,
            'input' => ['tipo' => $a->tipo, 'oggetto_id' => $a->oggetto_id], 'output' => ['url' => $esito['url'] ?? null],
        ]);

        return ['ok' => true, 'message' => $esito['message']];
    }

    public function rifiuta(OperatoreApprovazione $a, User $max, ?string $motivo): bool
    {
        if (! $a->inAttesa()) {
            return false;
        }
        $a->update(['stato' => 'rifiutata', 'motivo' => $motivo ? trim(strip_tags($motivo)) : null, 'deciso_da' => $max->id, 'deciso_il' => now()]);

        return true;
    }

    private function pubblicaSito(OperatoreApprovazione $a): array
    {
        $site = GeneratedSite::where('tenant_id', $a->tenant_id)->find($a->oggetto_id);
        if (! $site) {
            return ['ok' => false, 'message' => __('La bozza del sito non c\'è più.')];
        }
        $url = route('site.public.show', $a->tenant);
        if ($site->published_at) {
            return ['ok' => true, 'message' => __('Il sito era già online.'), 'url' => $url];
        }
        if ($site->isWithMax()) {
            return ['ok' => false, 'message' => __('Su questo sito stai già facendo modifiche: finisci prima quelle.')];
        }

        if (! PayPerUse::charge($a->tenant, PayPerUse::SITE, $site->id, 'Sito web di '.$a->tenant->name)) {
            return ['ok' => false, 'message' => __('Credito insufficiente su questa attività: ricarica il credito e approva di nuovo.')];
        }
        $site->update(['status' => 'published', 'published_at' => now()]);

        return ['ok' => true, 'message' => __('Sito online: :url', ['url' => $url]), 'url' => $url];
    }

    private function pubblicaPromo(OperatoreApprovazione $a): array
    {
        $promo = Promo::where('tenant_id', $a->tenant_id)->find($a->oggetto_id);
        if (! $promo) {
            return ['ok' => false, 'message' => __('La promo non c\'è più.')];
        }
        if ($promo->isDraft()) {
            if (! PayPerUse::charge($a->tenant, 'promo', $promo->id, $promo->title)) {
                return ['ok' => false, 'message' => __('Credito insufficiente su questa attività: ricarica il credito e approva di nuovo.')];
            }
            $promo->markPublished();
            $this->webhook->promoPublished($a->tenant, $promo->fresh());
        }

        return ['ok' => true, 'message' => __('Promo pubblicata.'), 'url' => $promo->publicUrl()];
    }

    private function mandaRisposta(OperatoreApprovazione $a, User $max): array
    {
        $ticket = CustomerTicket::where('tenant_id', $a->tenant_id)->find($a->oggetto_id);
        $testo = (string) ($a->dati['testo'] ?? '');
        if (! $ticket || $testo === '') {
            return ['ok' => false, 'message' => __('Il messaggio del cliente non c\'è più.')];
        }

        try {
            BuyerChat::write($ticket, 'venditore', $testo, $max);
        } catch (ValidationException $e) {
            return ['ok' => false, 'message' => collect($e->errors())->flatten()->first() ?? __('La risposta non è partita.')];
        }

        return ['ok' => true, 'message' => __('Risposta mandata al cliente.')];
    }
}
