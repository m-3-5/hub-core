<?php

namespace App\Console\Commands;

use App\Http\Controllers\SchedaAziendaController;
use App\Models\RichiestaDomanda;
use App\Models\RichiestaRicerca;
use App\Models\Tenant;
use App\Notifications\SettimanaAziendaNotification;
use App\Support\CreditNotices;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Throwable;

/**
 * Fase 7: il lunedì, a ogni azienda o ente che in 7 giorni è stato trovato o ha ricevuto domande, una sola email
 * «Questa settimana ti hanno trovato X volte». Chi non è uscito in nessuna ricerca non riceve niente.
 * Spenta finché Max non dice sì (HUB_SETTIMANA_AZIENDE=true). --prova: mostra a chi andrebbe, senza inviare.
 */
class SettimanaAziende extends Command
{
    protected $signature = 'ricerca:settimana {--prova : mostra a chi andrebbe senza inviare}';

    protected $description = 'Email settimanale alle aziende: quante volte ti hanno trovato';

    public function handle(): int
    {
        $da = now()->subDays(7);
        $trovate = [];
        RichiestaRicerca::query()->where('created_at', '>=', $da)->whereNotNull('aziende')->get(['aziende'])
            ->each(function ($r) use (&$trovate) {
                foreach ((array) $r->aziende as $id) {
                    $trovate[(int) $id] = ($trovate[(int) $id] ?? 0) + 1;
                }
            });
        $domande = RichiestaDomanda::query()->where('created_at', '>=', $da)->get(['tenant_id', 'risposta'])->groupBy('tenant_id');

        $ids = array_unique(array_merge(array_keys($trovate), $domande->keys()->map(fn ($k) => (int) $k)->all()));
        $inviate = 0;
        foreach (Tenant::with('users')->whereIn('id', $ids)->where('type', '!=', 'privato')->get() as $t) {
            $numeri = [
                'trovata' => $trovate[$t->id] ?? 0,
                'domande' => $domande->get($t->id)?->count() ?? 0,
                'aperte' => $domande->get($t->id)?->whereNull('risposta')->count() ?? 0,
            ];
            $destinatari = CreditNotices::owners($t);
            $this->line("{$t->name}: trovata {$numeri['trovata']}, domande {$numeri['domande']} → ".($destinatari->isEmpty() ? 'nessuna email' : $destinatari->pluck('email')->join(', ')));
            if ($this->option('prova') || ! config('hub.ricerca.settimana_aziende') || $destinatari->isEmpty()) {
                continue;
            }
            try {
                Notification::send($destinatari, new SettimanaAziendaNotification($t, $numeri, SchedaAziendaController::link($t)));
                $inviate++;
            } catch (Throwable $e) {
                Log::warning('Email settimanale non inviata', ['tenant' => $t->id, 'message' => $e->getMessage()]);
            }
        }
        $this->info(config('hub.ricerca.settimana_aziende') && ! $this->option('prova') ? "Email inviate: {$inviate}." : 'Prova o spenta: nessuna email inviata.');

        return self::SUCCESS;
    }
}
