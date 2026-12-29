<?php

namespace App\Console\Commands;

use App\Models\RichiestaDomanda;
use App\Models\RichiestaRicerca;
use App\Notifications\RiassuntoRicercheMaxNotification;
use App\Support\CreditNotices;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

/**
 * A Max, una volta al giorno (Max 14/12/2026: «ho già ricevuto circa 30 mail di ricerca nei test»):
 * le ricerche delle ultime 24 ore in una sola email, al posto di un'email per ricerca.
 * Le ricerche fatte con l'email di Max non contano (sono prove). Niente ricerche = niente email.
 * --prova: mostra il riassunto senza inviarlo.
 */
class RiassuntoRicerche extends Command
{
    protected $signature = 'ricerca:riassunto {--prova : mostra il riassunto senza inviarlo}';

    protected $description = 'Manda a Max un solo riassunto delle ricerche del giorno';

    public function handle(): int
    {
        $max = CreditNotices::maxEmail();
        $da = now()->subDay();
        $diMax = fn ($q) => $max ? $q->where(fn ($w) => $w->whereNull('email')->orWhereRaw('LOWER(email) != ?', [Str::lower($max)])) : $q;

        $ricerche = RichiestaRicerca::query()->where('created_at', '>=', $da)->tap($diMax)->orderBy('id')->get();
        $dopo = RichiestaRicerca::query()->where('stato', 'trovata_dopo')->where('updated_at', '>=', $da)
            ->where('created_at', '<', $da)->tap($diMax)->get();
        $si = RichiestaDomanda::query()->with('richiesta', 'tenant')->where('risposta', 'si')->where('risposto_il', '>=', $da)->get();

        $riassunto = [
            'totale' => $ricerche->count(),
            // «trovata» anche quando sono uscite solo le schede del paese (prima contavano solo le attività dell'app)
            'trovate' => $ricerche->filter->haRisultato()->count(),
            'non_trovate' => self::raggruppa($ricerche->reject->haRisultato()),
            'trovate_elenco' => self::raggruppa($ricerche->filter->haRisultato()),
            'dopo' => $dopo->map(fn ($r) => '«'.$r->testo.'» · '.($r->comune ?: '?'))->all(),
            'si' => $si->map(fn ($d) => ($d->tenant?->name ?? '?').': «'.($d->richiesta?->testo ?? '?').'» · '.($d->richiesta?->comune ?: '?'))->all(),
            // Fase 7: le cose da controllare che prima arrivavano una per una
            'da_controllare' => \App\Models\ClassifiedAd::query()->where('status', 'review')->latest('id')->limit(50)->get(['title', 'zone'])
                ->map(fn ($a) => '«'.$a->title.'»'.($a->zone ? ' · '.$a->zone : ''))->all(),
            'segnalati' => \App\Models\ContentReport::query()->whereNull('closed_at')->latest('id')->limit(50)->get(['kind', 'title', 'reason'])
                ->map(fn ($c) => $c->kind.': «'.$c->title.'» · '.$c->reason)->all(),
        ];

        if (! $riassunto['totale'] && ! $riassunto['dopo'] && ! $riassunto['si'] && ! $riassunto['da_controllare'] && ! $riassunto['segnalati']) {
            $this->info('Nessuna ricerca e niente da controllare: nessuna email.');

            return self::SUCCESS;
        }

        $this->info("Ricerche: {$riassunto['totale']} (trovate {$riassunto['trovate']}), trovate dopo: ".count($riassunto['dopo']).', risposte sì: '.count($riassunto['si']).'.');
        foreach ($riassunto['non_trovate'] as $riga) {
            $this->line('  non trovata: '.$riga);
        }

        if ($this->option('prova') || ! config('hub.ricerca.avvisa_max', true) || ! $max) {
            return self::SUCCESS;
        }

        Notification::route('mail', $max)->notify(new RiassuntoRicercheMaxNotification($riassunto));

        return self::SUCCESS;
    }

    /**
     * La stessa ricerca nello stesso paese una volta sola, con quante volte: «elettricista» · Senise (×3).
     *
     * @return array<int, string>
     */
    private static function raggruppa($ricerche): array
    {
        return $ricerche->groupBy(fn ($r) => Str::lower(trim($r->testo)).'|'.Str::lower((string) $r->comune))
            ->map(fn ($g) => '«'.$g->first()->testo.'» · '.($g->first()->comune ?: '?').($g->count() > 1 ? ' (×'.$g->count().')' : ''))
            ->values()->all();
    }
}
