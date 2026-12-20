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

    /** L'immagine da mostrare accanto alla bozza, dove si approva (promo, prodotto/servizio, sito). */
    public static function immagineUrl(OperatoreApprovazione $a): ?string
    {
        $disk = \Illuminate\Support\Facades\Storage::disk('public');
        $path = match ($a->tipo) {
            'promo' => Promo::where('tenant_id', $a->tenant_id)->find($a->oggetto_id)?->image_path,
            'prodotto', 'servizio' => $a->dati['immagine_path'] ?? null,
            'promo_modifica' => $a->dati['dopo']['immagine'] ?? null,
            'sito_modifica' => $a->dati['dopo']['foto'][0] ?? $a->dati['dopo']['logo'] ?? null,
            'sito' => (function () use ($a) {
                $m = GeneratedSite::where('tenant_id', $a->tenant_id)->find($a->oggetto_id)?->answers['media'] ?? [];

                return $m['photos'][0] ?? $m['logo'] ?? null;
            })(),
            default => null,
        };

        return filled($path) ? $disk->url($path) : null;
    }

    /** «📦 Pane casereccio · 3,50 €» per le pagine dove si approva una bozza di prodotto o servizio. */
    public static function riassunto(OperatoreApprovazione $a): string
    {
        $b = (array) ($a->dati ?? []);
        $icona = $a->tipo === 'prodotto' ? '📦' : '🛠️';

        return trim($icona.' '.($b['titolo'] ?? '').' · '.number_format(((int) ($b['prezzo_cents'] ?? 0)) / 100, 2, ',', '.').' €'.(filled($b['descrizione'] ?? null) ? ' — '.\Illuminate\Support\Str::limit($b['descrizione'], 160) : ''));
    }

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
            'prodotto', 'servizio' => $this->creaProdotto($a),
            'promo_modifica', 'sito_modifica' => $this->applicaProposta($a),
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

    /** Versione migliorata di una promo o di un sito online: si salva quella di prima, poi si mette la nuova. Niente credito: è già online. */
    private function applicaProposta(OperatoreApprovazione $a): array
    {
        $o = Proposte::oggetto($a);
        if (! $o) {
            return ['ok' => false, 'message' => $a->tipo === 'promo_modifica' ? __('La promo non c\'è più.') : __('Il sito non c\'è più.')];
        }
        if ($o instanceof GeneratedSite && $o->isWithMax()) {
            return ['ok' => false, 'message' => __('Su questo sito stai già facendo modifiche: finisci prima quelle.')];
        }
        $dopo = (array) ($a->dati['dopo'] ?? []);
        $prima = array_intersect_key(Proposte::leggi($o), $dopo);
        Proposte::scrivi($o, $dopo);
        $a->update(['dati' => array_merge((array) $a->dati, ['prima' => $prima])]);

        if ($o instanceof Promo) {
            if ($o->isPublished()) {
                $this->webhook->promoPublished($a->tenant, $o->fresh());
            }

            return ['ok' => true, 'message' => __('Promo aggiornata. La versione di prima è salvata: puoi tornare indietro.'), 'url' => $o->isPublished() ? $o->publicUrl() : null];
        }

        return ['ok' => true, 'message' => __('Sito aggiornato. La versione di prima è salvata: puoi tornare indietro.'), 'url' => $o->published_at ? route('site.public.show', $a->tenant) : null];
    }

    /** «Torna a prima»: rimette la versione salvata al momento del sì. */
    public function ripristina(OperatoreApprovazione $a, User $chi): array
    {
        if (! Proposte::puoTornare($a)) {
            return ['ok' => false, 'message' => __('Qui non c\'è una versione di prima da rimettere.')];
        }
        $o = Proposte::oggetto($a);
        if (! $o) {
            return ['ok' => false, 'message' => __('Non c\'è più.')];
        }
        Proposte::scrivi($o, (array) $a->dati['prima']);
        $a->update(['dati' => array_merge((array) $a->dati, ['ripristinata_il' => now()->toIso8601String(), 'ripristinata_da' => $chi->id])]);
        if ($o instanceof Promo && $o->isPublished()) {
            $this->webhook->promoPublished($a->tenant, $o->fresh());
        }
        ActivityLog::create([
            'tenant_id' => $a->tenant_id, 'user_id' => $chi->id, 'event' => 'operatore.ripristinata',
            'subject_type' => OperatoreApprovazione::class, 'subject_id' => $a->id,
            'input' => ['tipo' => $a->tipo, 'oggetto_id' => $a->oggetto_id], 'output' => ['prima' => $a->dati['prima']],
        ]);

        return ['ok' => true, 'message' => __('Fatto: è tornata la versione di prima.')];
    }

    /** Bozza di prodotto/servizio di Max Junior: col sì nasce nel catalogo e va in vetrina (si paga come pubblicarlo a mano). */
    private function creaProdotto(OperatoreApprovazione $a): array
    {
        $tenant = $a->tenant;
        $b = (array) ($a->dati ?? []);
        if (! filled($b['titolo'] ?? null)) {
            return ['ok' => false, 'message' => __('La bozza è vuota.')];
        }
        $tipo = $a->tipo === 'prodotto' ? 'product' : 'service';
        $service = \M35\HubPayments\Models\PayableService::create([
            'tenant_id' => $tenant->id,
            'created_by' => null,
            'type' => $tipo,
            'title' => $b['titolo'],
            'slug' => \M35\HubPayments\Models\PayableService::uniqueSlugForTenant($tenant->id, $b['titolo']),
            'description' => $b['descrizione'] ?? null,
            'cover_image_path' => $b['immagine_path'] ?? null,
            'amount_cents' => max(50, (int) ($b['prezzo_cents'] ?? 0)),
            'currency' => config('hub-payments.currency', 'eur'),
            'status' => 'active',
            'published_to_site' => false,
            'metadata' => ['operatore' => $a->operatore?->nome, 'approvazione_id' => $a->id],
        ]);
        if (! PayPerUse::charge($tenant, $tipo, $service->id, $service->title)) {
            $service->delete(); // appena creato in questa stessa richiesta: non era mai esistito per il cliente

            return ['ok' => false, 'message' => __('Credito insufficiente su questa attività: ricarica il credito e approva di nuovo.')];
        }
        $service->update(['published_to_site' => true]);
        $this->webhook->servicesSync($tenant);
        $a->update(['oggetto_id' => $service->id]);

        return ['ok' => true, 'message' => $tipo === 'product' ? __('Prodotto in vetrina.') : __('Servizio in vetrina.'), 'url' => route('services.public.show', [$tenant, $service])];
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
