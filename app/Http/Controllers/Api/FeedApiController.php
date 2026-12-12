<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Tenant;
use App\Models\TenantFeedItem;
use App\Support\PromoPublicPresenter;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

/**
 * Novità (anche eventi e blog) e lavori di un cliente, per qualsiasi sito: quelli arrivati da Facebook.
 * Con il sito IA si leggono da answers.news / answers.media del sito, altrimenti da tenant_feed_items.
 * Pubblica come /api/v1/{tenant}/promos; il sito viene avvisato con l'evento news.sync (hub:site-sync).
 */
class FeedApiController extends Controller
{
    public function news(string $tenantSlug): JsonResponse
    {
        $tenant = Tenant::where('slug', $tenantSlug)->firstOrFail();
        $site = $tenant->generatedSite;

        $items = $site
            ? collect($site->answers['news'] ?? [])->map(fn (array $n) => [
                'id' => (string) ($n['id'] ?? ''),
                'type' => $n['type'] ?? 'news',
                'title' => $n['title'] ?? '',
                'text' => $n['text'] ?? '',
                'image_url' => ! empty($n['image']) ? Storage::disk('public')->url($n['image']) : null,
                'url' => $n['url'] ?? null,
                'posted_at' => $n['posted_at'] ?? null,
                'event_at' => $n['event_at'] ?? null,
            ])
            : $tenant->feedItems()->whereIn('kind', TenantFeedItem::NEWS_KINDS)
                ->orderByDesc('posted_at')->orderByDesc('id')->get()
                ->map(fn (TenantFeedItem $n) => [
                    'id' => $n->source_id,
                    'type' => $n->kind,
                    'title' => (string) $n->title,
                    'text' => (string) $n->text,
                    'image_url' => $n->imageUrl(),
                    'url' => $n->url,
                    'posted_at' => $n->posted_at?->toIso8601String(),
                    'event_at' => $n->event_at?->toIso8601String(),
                ]);

        return $this->respond($tenant, 'news', $items->values()->all());
    }

    public function works(string $tenantSlug): JsonResponse
    {
        $tenant = Tenant::where('slug', $tenantSlug)->firstOrFail();
        $site = $tenant->generatedSite;

        $items = $site
            ? collect($site->answers['media']['photos'] ?? [])->filter()->map(fn (string $path) => [
                'id' => md5($path),
                'title' => null,
                'text' => null,
                'image_url' => Storage::disk('public')->url($path),
                'url' => null,
                'posted_at' => null,
            ])
            : $tenant->feedItems()->where('kind', 'work')
                ->orderByDesc('posted_at')->orderByDesc('id')->get()
                ->map(fn (TenantFeedItem $w) => [
                    'id' => $w->source_id,
                    'title' => $w->title,
                    'text' => $w->text,
                    'image_url' => $w->imageUrl(),
                    'url' => $w->url,
                    'posted_at' => $w->posted_at?->toIso8601String(),
                ]);

        return $this->respond($tenant, 'works', $items->values()->all());
    }

    /** @param  list<array<string, mixed>>  $items */
    private function respond(Tenant $tenant, string $key, array $items): JsonResponse
    {
        return response()->json([
            'tenant' => PromoPublicPresenter::tenant($tenant),
            $key => $items,
            'meta' => ['count' => count($items), 'synced_at' => Carbon::now()->toIso8601String()],
        ]);
    }
}
