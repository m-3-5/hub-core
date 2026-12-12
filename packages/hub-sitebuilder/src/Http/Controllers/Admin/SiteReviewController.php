<?php

namespace M35\HubSitebuilder\Http\Controllers\Admin;

use App\Models\Tenant;
use App\Models\Ticket;
use App\Models\User;
use App\Notifications\NewTicketNotification;
use App\Support\PayPerUse;
use App\Support\PendingPublication;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Notification;
use M35\HubSitebuilder\Models\GeneratedSite;
use M35\HubSitebuilder\Notifications\SiteEditLinkNotification;
use M35\HubSitebuilder\Notifications\SiteReadyNotification;
use M35\HubSitebuilder\Services\SiteOwners;

/**
 * Dall'anteprima al sito online: «Metti online», «Chiedi modifiche a Max», «Max ha finito».
 * Stati: draft (anteprima, già controllata) → with_max (ci lavora Max, non si pubblica) → draft → published.
 */
class SiteReviewController extends Controller
{
    public const TOPICS = ['Foto', 'Colori', 'Testi', 'Struttura', 'Altro'];

    public function publish(Tenant $tenant): RedirectResponse
    {
        $site = $this->site($tenant);
        $back = redirect()->route('admin.sitebuilder.show', $tenant);

        if ($site->isPublished()) {
            return $back;
        }
        if ($site->isWithMax()) {
            return $back->withErrors(['tagline' => __('Max sta facendo le modifiche che hai chiesto: lo metti online appena ha finito.')]);
        }
        // Solo quello che ha già superato il controllo (l'anteprima si salva soltanto dopo).
        abort_unless(in_array($site->status, ['draft', 'awaiting_card'], true) && filled($site->answers['tagline'] ?? null), 404);

        if (! PayPerUse::charge($tenant, PayPerUse::SITE, $site->id, 'Sito web di '.$tenant->name)) {
            $site->update(['status' => 'awaiting_card', 'published_at' => null]);

            return PendingPublication::redirect($tenant, PayPerUse::SITE, $site->id);
        }

        $site->update(['status' => 'published', 'published_at' => now()]);
        $message = 'Sito creato! Eccolo qui: '.route('site.public.show', $tenant);

        if ($tenant->isGuestPending()) {
            $message .= ' — sarà visibile al pubblico appena confermi la tua email.';
        } elseif (! $site->edit_link_sent_at && ($owners = SiteOwners::for($tenant))->isNotEmpty()) {
            Notification::send($owners, new SiteEditLinkNotification($tenant, $site->issueEditToken()));
            $message .= ' — ti abbiamo scritto un link segreto per modificarlo quando vuoi.';
        }

        return $back->with('success', $message);
    }

    /** «Chiedi modifiche a Max»: arriva un ticket; se il sito non è ancora online aspetta che Max abbia finito. */
    public function ask(Request $request, Tenant $tenant): RedirectResponse
    {
        $site = $this->site($tenant);

        $validated = $request->validate([
            'change_message' => ['required', 'string', 'min:5', 'max:1500'],
            'topics' => ['nullable', 'array'],
            'topics.*' => ['string', 'in:'.implode(',', self::TOPICS)],
        ], [
            'change_message.required' => 'Scrivi a Max cosa vuoi cambiare.',
            'change_message.min' => 'Scrivi a Max qualche parola in più.',
        ]);

        // Senza un'email vera Max non saprebbe a chi rispondere.
        if (SiteOwners::for($tenant)->isEmpty()) {
            return back()->withInput()->withErrors(['change_message' => __('Prima conferma la tua email: così Max può avvisarti quando ha finito.')]);
        }

        self::sendToMax($site, $validated['change_message'], $validated['topics'] ?? []);

        return redirect()->route('admin.sitebuilder.show', $tenant)->with('success', $site->isPublished()
            ? 'Richiesta inviata a Max: ti scrive per email appena ha fatto.'
            : 'Richiesta inviata a Max! Quando ha finito ti arriva un\'email, guardi il sito e lo metti online.');
    }

    /**
     * Arriva un ticket a Max (anche dal link segreto o da «Completa il tuo sito»). Un sito non ancora online
     * aspetta che Max abbia finito (with_max); uno già online resta online mentre Max ci lavora.
     *
     * @param  array<int, string>  $topics
     */
    public static function sendToMax(GeneratedSite $site, string $message, array $topics = []): Ticket
    {
        $topics = implode(', ', $topics);
        $ticket = Ticket::create([
            'tenant_id' => $site->tenant_id,
            'user_id' => auth()->id(),
            'context_type' => 'site-changes',
            'context_id' => $site->id,
            'context_label' => 'Modifiche al sito'.($topics ? ': '.$topics : ''),
            'message' => trim($message),
            'status' => 'open',
        ]);

        if (! $site->isPublished()) {
            $site->update(['status' => 'with_max', 'published_at' => null]);
            PendingPublication::forget();
        }

        try {
            Notification::send(User::where('is_super_admin', true)->get(), new NewTicketNotification($ticket));
        } catch (\Throwable $e) {
            report($e); // il ticket c'è comunque: Max lo vede nell'app
        }

        return $ticket;
    }

    /** Il titolare ci ripensa: torna all'anteprima e può pubblicare così com'è. */
    public function cancel(Tenant $tenant): RedirectResponse
    {
        $site = $this->site($tenant);
        if ($site->isWithMax()) {
            $site->update(['status' => 'draft']);
        }

        return redirect()->route('admin.sitebuilder.show', $tenant)->with('success', __('Va bene: puoi metterlo online così com\'è.'));
    }

    /** Solo Max: modifiche finite, il titolare riceve l'email e può pubblicare. */
    public function done(Tenant $tenant): RedirectResponse
    {
        abort_unless(auth()->user()?->isSuperAdmin(), 403);

        $site = $this->site($tenant);
        if ($site->isWithMax()) {
            $site->update(['status' => 'draft']);
        }
        Ticket::where('tenant_id', $tenant->id)->where('context_type', 'site-changes')->where('status', 'open')
            ->update(['status' => 'answered', 'answered_at' => now(), 'response' => 'Modifiche fatte: il sito è pronto da guardare.']);

        $owners = SiteOwners::for($tenant);
        Notification::send($owners, new SiteReadyNotification($tenant));

        return back()->with('success', $owners->isEmpty() ? 'Fatto, ma il titolare non ha un\'email: avvisalo tu.' : 'Fatto: il titolare ha ricevuto l\'email.');
    }

    private function site(Tenant $tenant): GeneratedSite
    {
        $site = $tenant->generatedSite;
        abort_unless($site, 404);

        return $site;
    }
}
