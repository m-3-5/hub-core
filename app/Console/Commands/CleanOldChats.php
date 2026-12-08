<?php

namespace App\Console\Commands;

use App\Models\ContentReport;
use App\Models\CustomerTicket;
use Illuminate\Console\Command;

/**
 * Privacy: le chat tra chi compra e chi vende si cancellano 12 mesi dopo l'ultimo messaggio, se non c'è una segnalazione aperta.
 * Le segnalazioni di annunci, promo e siti si cancellano 12 mesi dopo che Max le ha chiuse.
 */
class CleanOldChats extends Command
{
    protected $signature = 'hub:pulisci-chat {--mesi=12} {--prova : mostra quante sono senza cancellare}';

    protected $description = 'Cancella le chat compratore/venditore ferme da più di 12 mesi (tranne le segnalazioni aperte)';

    public function handle(): int
    {
        $limit = now()->subMonths(max(1, (int) $this->option('mesi')));

        $query = CustomerTicket::query()
            ->whereRaw('COALESCE(last_message_at, created_at) < ?', [$limit])
            ->where(fn ($q) => $q->whereNotNull('review_closed_at')->orWhere(fn ($q) => $q->whereNull('reported_at')->whereNull('suspicious_at')));

        $count = (clone $query)->count();
        if (! $this->option('prova')) {
            $query->chunkById(200, fn ($tickets) => $tickets->each->delete());
        }

        $reports = ContentReport::query()->whereNotNull('closed_at')->where('closed_at', '<', $limit);
        $reportCount = (clone $reports)->count();
        if (! $this->option('prova')) {
            $reports->delete();
        }

        $this->info(($this->option('prova') ? 'Da cancellare: ' : 'Cancellate: ').$count.' chat, '.$reportCount.' segnalazioni');

        return self::SUCCESS;
    }
}
