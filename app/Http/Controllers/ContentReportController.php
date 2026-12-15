<?php

namespace App\Http\Controllers;

use App\Models\ClassifiedAd;
use App\Models\ContentReport;
use App\Models\Promo;
use App\Models\Tenant;
use App\Notifications\ContentReportNotification;
use App\Support\BuyerChat;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Throwable;

/**
 * «🚩 Segnala» su annunci, promo e siti (richiesto da Google Play per i contenuti degli utenti).
 * Chiunque può segnalare, anche senza account; la segnalazione arriva a Max.
 */
class ContentReportController extends Controller
{
    public function create(Request $request): View
    {
        $item = $this->resolve((string) $request->query('tipo'), (string) $request->query('id'));
        abort_unless($item, 404);

        return view('content-report.create', ['item' => $item, 'reasons' => ContentReport::reasonLabels()]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'tipo' => ['required', Rule::in(ContentReport::KINDS)],
            'id' => ['required', 'string', 'max:120'],
            'reason' => ['required', Rule::in(ContentReport::REASONS)],
            'details' => ['nullable', 'string', 'max:1000'],
            'email' => ['nullable', 'email', 'max:190'],
        ]);

        $item = $this->resolve($data['tipo'], $data['id']);
        abort_unless($item, 404);

        // Trappola per i robot: il campo nascosto «website» lo riempiono solo loro.
        if (! $request->filled('website')) {
            $report = ContentReport::create([
                'tenant_id' => $item['tenant']->id,
                'kind' => $data['tipo'],
                'item_id' => $item['item_id'],
                'title' => mb_substr((string) $item['title'], 0, 200),
                'url' => $item['url'],
                'reason' => $data['reason'],
                'details' => filled($data['details'] ?? null) ? trim($data['details']) : null,
                'reporter_email' => $data['email'] ?? null,
            ]);

            // Fase 7: di serie va nel riassunto della sera (ricerca:riassunto), non in un'email a parte
            foreach (config('hub.ricerca.controlli_subito') ? BuyerChat::maxRecipients() : [] as $email) {
                try {
                    Notification::route('mail', $email)->notify(new ContentReportNotification($report));
                } catch (Throwable $e) {
                    Log::warning('Segnalazione contenuto: email a Max non inviata', ['report' => $report->id, 'message' => $e->getMessage()]);
                }
            }
        }

        return redirect()->route('content-report.create', ['tipo' => $data['tipo'], 'id' => $data['id']])->with('ok', __('Grazie. La segnalazione è arrivata a noi: la controlliamo.'));
    }

    /**
     * Trova il contenuto da segnalare. Solo cose pubblicate: niente bozze o pagine private.
     *
     * @return array{tenant: Tenant, item_id: ?int, title: string, url: string, kind: string, id: string}|null
     */
    private function resolve(string $kind, string $id): ?array
    {
        if ($kind === 'annuncio' && ctype_digit($id)) {
            $ad = ClassifiedAd::with('tenant')->find((int) $id);
            if ($ad && $ad->tenant && $ad->isPublished()) {
                return ['tenant' => $ad->tenant, 'item_id' => $ad->id, 'title' => $ad->title, 'url' => $ad->publicUrl(), 'kind' => $kind, 'id' => $id];
            }
        }
        if ($kind === 'promo' && ctype_digit($id)) {
            $promo = Promo::with('tenant')->where('status', 'published')->find((int) $id);
            if ($promo && $promo->tenant) {
                return ['tenant' => $promo->tenant, 'item_id' => $promo->id, 'title' => $promo->title, 'url' => $promo->publicUrl(), 'kind' => $kind, 'id' => $id];
            }
        }
        if ($kind === 'sito') {
            $tenant = Tenant::where('slug', $id)->first();
            if ($tenant) {
                return ['tenant' => $tenant, 'item_id' => null, 'title' => $tenant->name, 'url' => route('site.public.show', $tenant), 'kind' => $kind, 'id' => $id];
            }
        }

        return null;
    }
}
