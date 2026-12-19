<?php

namespace App\Support;

use App\Models\Appuntamento;
use App\Models\ClassifiedAd;
use App\Models\CustomerTicket;
use App\Models\Operatore\OperatoreApprovazione;
use App\Models\Operatore\OperatoreConsenso;
use App\Models\Operatore\OperatoreRegistro;
use App\Models\Operatore\OperatoreToken;
use App\Models\Prenotazione;
use App\Models\RichiestaRicerca;
use App\Models\SiteLead;
use App\Models\SiteOrder;
use App\Models\Tenant;
use App\Models\TenantUsageEntry;
use App\Models\Ticket;
use Illuminate\Support\Collection;
use M35\HubPayments\Models\PayableOrder;

/**
 * Dashboard operativa di Max (pezzo 4, segnalazione di Max Junior 19/12/2026): cosa c'è da fare oggi, soldi e consensi.
 * Solo numeri e link: nessun dato personale dei clienti a schermo. Ogni conteggio è protetto: se una tabella manca, la riga si salta.
 */
class AdminOggi
{
    /** [emoji, etichetta, numero, url|null, urgente(bool)] — solo quelle con numero > 0, le urgenti prima. */
    public static function daFare(): array
    {
        $righe = [
            ['🎫', __('Ticket aperti'), fn () => Ticket::where('status', 'open')->count(), fn () => route('admin.tickets.index'), true],
            ['📩', __('Richieste sito da contattare'), fn () => SiteLead::where('status', 'new')->count(), fn () => route('admin.leads.index'), true],
            ['📅', __('Appuntamenti da confermare'), fn () => Appuntamento::where('stato', 'richiesta')->where('inizio', '>=', now()->startOfDay())->count(),
                fn () => ($a = Appuntamento::where('stato', 'richiesta')->where('inizio', '>=', now()->startOfDay())->orderBy('inizio')->first()) ? route('appuntamento.gestisci', $a) : null, true],
            ['🤖', __('Bozze di Max Junior da approvare'), fn () => OperatoreApprovazione::where('stato', 'in_attesa')->count(), fn () => route('admin.operatori.approvazioni'), true],
            ['⚠️', __('Errori di Max Junior (7 giorni)'), fn () => OperatoreRegistro::where('created_at', '>=', now()->subDays(7))->where('status', '>=', 500)->count(), fn () => route('admin.operatori.index'), true],
            ['🔑', __('Chiavi Max Junior in scadenza (7 giorni)'), fn () => OperatoreToken::whereNull('revocato_il')->whereBetween('scade_il', [now(), now()->addDays(7)])->count(), fn () => route('admin.operatori.index'), false],
            ['💳', __('Pagamenti non riusciti'), fn () => TenantUsageEntry::where('status', 'failed')->count() + SiteOrder::where('status', 'past_due')->count(), fn () => route('admin.leads.index'), true],
            ['🛡️', __('Problemi segnalati sui pagamenti protetti'), fn () => PayableOrder::whereNotNull('problem_reported_at')->whereNull('resolved_at')->count(), fn () => route('admin.protected-orders.index'), true],
            ['📋', __('Annunci da controllare'), fn () => ClassifiedAd::where('status', 'review')->count(), fn () => route('admin.classified-review.index'), false],
            ['🚩', __('Chat segnalate'), fn () => CustomerTicket::whereNull('review_closed_at')->where(fn ($q) => $q->whereNotNull('reported_at')->orWhereNotNull('suspicious_at'))->count(), fn () => route('admin.segnalazioni.index'), true],
            ['🛒', __('Prenotazioni in attesa'), fn () => Prenotazione::where('stato', 'in_attesa')->count(), fn () => route('admin.prenotazioni.index'), false],
            ['🔍', __('Ricerche senza risultato (7 giorni)'), fn () => RichiestaRicerca::where('created_at', '>=', now()->subDays(7))->where('trovati', 0)->count(), fn () => route('admin.classifica-ricerche.index'), false],
        ];

        $out = [];
        foreach ($righe as [$ico, $label, $conta, $url, $urgente]) {
            try {
                $n = (int) $conta();
                if ($n > 0) {
                    $out[] = [$ico, $label, $n, $url(), $urgente];
                }
            } catch (\Throwable) {
                // tabella o colonna che non c'è (ambiente vecchio): la riga si salta
            }
        }
        usort($out, fn ($a, $b) => [$b[4], $b[2]] <=> [$a[4], $a[2]]);

        return $out;
    }

    /** Attività: nuove (7 giorni), da completare (ospiti non confermati o senza niente online), ferme (niente di nuovo da 30 giorni). */
    public static function attivita(Collection $tenants): array
    {
        $nuove = $tenants->filter(fn (Tenant $t) => $t->created_at && $t->created_at->gte(now()->subDays(7)));
        $daCompletare = $tenants->filter(fn (Tenant $t) => $t->isGuestPending()
            || (! $t->generatedSite?->published_at && (int) ($t->promos_count ?? 0) === 0));
        $ferme = $tenants->filter(function (Tenant $t) {
            if ($t->isGuestPending() || ! $t->created_at || $t->created_at->gte(now()->subDays(30))) {
                return false;
            }
            $ultima = collect([$t->updated_at, $t->promos->max('updated_at'), $t->generatedSite?->updated_at])->filter()->max();

            return $ultima && $ultima->lt(now()->subDays(30));
        });

        return ['nuove' => $nuove->values(), 'da_completare' => $daCompletare->values(), 'ferme' => $ferme->values()];
    }

    /** Soldi in un colpo d'occhio (credito, ricariche, token, rinnovi del sito fatto da noi). Importi in centesimi. */
    public static function soldi(Collection $tenants): array
    {
        $credito = $tenants->sum(fn (Tenant $t) => (int) ($t->settings['ppu_credit']['cents'] ?? 0));
        $ricariche = 0;
        try {
            $ricariche = (int) TenantUsageEntry::where('reason', 'topup')->where('created_at', '>=', now()->subDays(30))->sum('amount_cents');
        } catch (\Throwable) {
        }
        $token = 0;
        try {
            $token = $tenants->sum(fn (Tenant $t) => TokenMaxJunior::saldo($t)['totale']);
        } catch (\Throwable) {
        }
        $rinnovi = $tenants->filter(function (Tenant $t) {
            $scade = SitoFattoDaNoi::scade($t);

            return $scade && $scade->between(now(), now()->addDays(30));
        })->count();
        $rimborsi = 0;
        try {
            $rimborsi = (int) PayableOrder::where('refunded_at', '>=', now()->subDays(30))->sum('refunded_cents');
        } catch (\Throwable) {
        }

        return ['credito' => $credito, 'ricariche_30' => abs($ricariche), 'token' => $token, 'rinnovi_30' => $rinnovi, 'rimborsi_30' => $rimborsi];
    }

    /** Consensi a Max Junior: attivi, revocati, attività senza consenso. */
    public static function consensi(Collection $tenants): array
    {
        try {
            $attivi = OperatoreConsenso::whereNull('revocato_il')->where('versione', OperatoreConsenso::VERSIONE)->pluck('tenant_id')->unique();
            $revocati = OperatoreConsenso::whereNotNull('revocato_il')->pluck('tenant_id')->unique()->diff($attivi);
        } catch (\Throwable) {
            return ['attivi' => collect(), 'revocati' => collect(), 'senza' => 0];
        }
        $per = fn ($ids) => $tenants->whereIn('id', $ids->all())->values();

        return ['attivi' => $per($attivi), 'revocati' => $per($revocati), 'senza' => $tenants->count() - $attivi->count() - $revocati->count()];
    }
}
