<?php

namespace App\Support;

use App\Models\CustomerTicket;
use App\Models\CustomerTicketAccess;
use App\Models\CustomerTicketMessage;
use App\Models\Tenant;
use App\Models\User;
use App\Notifications\ChatAlertNotification;
use App\Notifications\ChatMessageNotification;
use App\Notifications\ChatStartedNotification;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Chat in app tra chi compra e chi vende, per tutte le vendite (annunci, promo, prodotti, servizi; privati e attività).
 * I contatti restano liberi; la chat è consigliata perché, se qualcuno segnala un problema o scatta un avviso,
 * Max può leggerla e capire chi truffa. Max non legge le altre chat.
 */
class BuyerChat
{
    public const SENDERS = ['cliente', 'venditore', 'max'];

    /**
     * Apre il contatto (e la chat, se c'è l'email) con il primo messaggio del cliente.
     * L'avviso al venditore lo manda chi chiama (le email di contatto di promo e annunci restano quelle di prima).
     *
     * @param  array{name: string, email?: ?string, phone?: ?string, message: string}  $data
     * @param  array{promo_id?: int, classified_ad_id?: int, payable_service_id?: int}  $context
     */
    public static function start(Tenant $tenant, array $data, array $context = []): CustomerTicket
    {
        $ticket = $tenant->customerTickets()->create(array_merge($context, [
            'name' => $data['name'],
            'email' => $data['email'] ?? null,
            'phone' => $data['phone'] ?? null,
            'message' => $data['message'],
            'status' => 'new',
        ]));

        self::write($ticket, 'cliente', $data['message'], null, notifyOtherSide: false);

        if ($ticket->hasChat()) {
            self::safely(fn () => Notification::route('mail', $ticket->email)->notify(new ChatStartedNotification($ticket)));
        }

        return $ticket;
    }

    /** Scrive un messaggio nella chat, controlla le parole delle truffe e avvisa l'altra parte. */
    public static function write(CustomerTicket $ticket, string $sender, string $body, ?User $user = null, bool $notifyOtherSide = true): CustomerTicketMessage
    {
        if ($sender !== 'max' && $ticket->isBlocked()) {
            throw ValidationException::withMessages(['body' => __('Questa chat è bloccata: non si possono più mandare messaggi.')]);
        }

        $warnings = $sender === 'max' ? [] : ScamCheck::scan($body);

        $message = $ticket->messages()->create([
            'sender' => $sender,
            'user_id' => $user?->id,
            'body' => $body,
            'warnings' => $warnings ?: null,
        ]);

        $ticket->forceFill([
            'last_message_at' => now(),
            'status' => $sender === 'cliente' ? 'new' : 'handled',
        ]);

        $newlySuspicious = false;
        if ($warnings) {
            $reasons = array_values(array_unique(array_merge($ticket->suspicious_reasons ?? [], $warnings)));
            $newlySuspicious = ! $ticket->suspicious_at || $ticket->review_closed_at;
            $ticket->forceFill(['suspicious_reasons' => $reasons, 'suspicious_at' => $ticket->suspicious_at ?? now()]);
            if ($newlySuspicious) {
                $ticket->review_closed_at = null;
            }
        }
        $ticket->save();

        if ($newlySuspicious) {
            self::alertMax($ticket, 'sospetta');
        }

        if ($notifyOtherSide) {
            self::notifyOthers($ticket, $message);
        }

        return $message;
    }

    /** «Segnala un problema» (dal cliente o dal venditore): la chat arriva a Max. */
    public static function report(CustomerTicket $ticket, string $by, ?string $reason): void
    {
        $ticket->forceFill([
            'reported_at' => now(),
            'reported_by' => $by,
            'report_reason' => $reason ? trim($reason) : null,
            'review_closed_at' => null,
        ])->save();

        self::alertMax($ticket, 'segnalata');
    }

    /**
     * «🚫 Blocca» (dal cliente o dal venditore): la chat si ferma per tutti e due. Solo chi ha bloccato può sbloccare.
     * Restituisce false se l'altra parte aveva già bloccato.
     */
    public static function toggleBlock(CustomerTicket $ticket, string $by): bool
    {
        if ($ticket->isBlocked()) {
            if ($ticket->blocked_by !== $by) {
                return false;
            }
            $ticket->forceFill(['blocked_at' => null, 'blocked_by' => null])->save();

            return true;
        }

        $ticket->forceFill(['blocked_at' => now(), 'blocked_by' => $by])->save();

        return true;
    }

    public static function logAccess(CustomerTicket $ticket, ?User $user, string $reason): void
    {
        CustomerTicketAccess::create(['customer_ticket_id' => $ticket->id, 'user_id' => $user?->id, 'reason' => $reason]);
    }

    /** Chi riceve i messaggi per il venditore: utenti dell'attività con un'email vera, più l'email di contatto dell'annuncio. */
    public static function sellerRecipients(CustomerTicket $ticket): Collection
    {
        $emails = $ticket->tenant->users
            ->pluck('email')
            ->filter(fn ($e) => $e && ! str_ends_with(strtolower($e), '@guest.hub-core.local'))
            ->map(fn ($e) => strtolower($e));

        $contact = strtolower(trim((string) $ticket->classifiedAd?->contact_email));
        if ($contact !== '' && filter_var($contact, FILTER_VALIDATE_EMAIL)) {
            $emails->push($contact);
        }

        return $emails->unique()->values();
    }

    /** Dove arrivano gli avvisi per Max: i super admin, oppure l'email di controllo dei contatti. */
    public static function maxRecipients(): Collection
    {
        $emails = User::where('is_super_admin', true)->pluck('email')->filter();
        if ($emails->isEmpty() && ($monitor = config('mail.leads_monitor_email'))) {
            $emails->push($monitor);
        }

        return $emails->unique()->values();
    }

    private static function notifyOthers(CustomerTicket $ticket, CustomerTicketMessage $message): void
    {
        $ticket->loadMissing('tenant.users', 'classifiedAd');

        if ($message->sender !== 'cliente' && $ticket->hasChat()) {
            self::safely(fn () => Notification::route('mail', $ticket->email)->notify(new ChatMessageNotification($ticket, $message, forBuyer: true)));
        }
        if ($message->sender !== 'venditore') {
            foreach (self::sellerRecipients($ticket) as $email) {
                self::safely(fn () => Notification::route('mail', $email)->notify(new ChatMessageNotification($ticket, $message, forBuyer: false)));
            }
        }
    }

    private static function alertMax(CustomerTicket $ticket, string $kind): void
    {
        foreach (self::maxRecipients() as $email) {
            self::safely(fn () => Notification::route('mail', $email)->notify(new ChatAlertNotification($ticket, $kind)));
        }
    }

    private static function safely(callable $send): void
    {
        try {
            $send();
        } catch (Throwable $e) {
            // Il messaggio è già salvato: un'email che non parte non deve fermare la chat.
            Log::warning('Chat compratore/venditore: email non inviata', ['message' => $e->getMessage()]);
        }
    }
}
