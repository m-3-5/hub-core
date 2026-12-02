<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ClassifiedAd;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/**
 * Elenco pubblico degli annunci online, per piramide35.com (bacheca dell'app con la sua grafica, chat «Il tuo paese»).
 * GET /api/annunci?zona=Senise&tipo=vendo|cerco|lavoro&categoria=oggetti[,motori…]&q=bici&pagina=1&limit=12
 * GET /api/annunci/{id}  → scheda completa (solo se online)
 * Cache 5 minuti; dati pubblici (CORS aperto come tutte le /api).
 */
class ClassifiedFeedController extends Controller
{
    public const CACHE_SECONDS = 300;

    public function index(Request $request): JsonResponse
    {
        $zone = mb_substr(trim((string) $request->query('zona')), 0, 80);
        $type = array_key_exists((string) $request->query('tipo'), ClassifiedAd::PRIVATE_TYPES) ? (string) $request->query('tipo') : null;
        // Una o più categorie separate da virgola (le sezioni della bacheca di piramide35: Motori, Market, Immobili, Lavoro)
        $categories = array_values(array_intersect(array_map('trim', explode(',', (string) $request->query('categoria'))), array_keys(ClassifiedAd::CATEGORIES)));
        sort($categories);
        $category = $categories ? implode(',', $categories) : null;
        $search = mb_substr(trim(preg_replace('/\s+/', ' ', (string) $request->query('q'))), 0, 60);
        $limit = max(1, min(50, (int) ($request->query('limit') ?: 12)));
        $page = max(1, min(100, (int) ($request->query('pagina') ?: 1)));

        $key = 'api-annunci:'.md5(implode('|', [mb_strtolower($zone), $type, $category, mb_strtolower($search), $limit, $page]));

        $payload = Cache::remember($key, self::CACHE_SECONDS, function () use ($zone, $type, $category, $search, $limit, $page) {
            $query = ClassifiedAd::published()->with('tenant')->latest('published_at');

            if ($zone !== '') {
                // «Senise» trova anche «Senise (PZ)»; % e _ tolti (nessun paese li ha nel nome)
                $like = str_replace(['%', '_'], '', mb_strtolower($zone)).'%';
                $query->whereRaw('LOWER(zone) LIKE ?', [$like]);
            }
            if ($type) {
                $query->whereIn('category', ClassifiedAd::PRIVATE_TYPES[$type]['categories']);
            }
            if ($category) {
                $query->whereIn('category', explode(',', $category));
            }
            foreach (array_slice(array_filter(explode(' ', str_replace(['%', '_'], '', mb_strtolower($search)))), 0, 5) as $word) {
                $query->where(fn ($q) => $q->whereRaw('LOWER(title) LIKE ?', ['%'.$word.'%'])->orWhereRaw('LOWER(description) LIKE ?', ['%'.$word.'%']));
            }

            $rows = $query->skip(($page - 1) * $limit)->take($limit + 1)->get();

            return [
                'zona' => $zone ?: null,
                'tipo' => $type,
                'categoria' => $category,
                'pagina' => $page,
                'altri' => $rows->count() > $limit,
                'annunci' => $rows->take($limit)->map(fn (ClassifiedAd $ad) => self::card($ad))->values()->all(),
                'categorie' => self::categories(),
                'nuovo_url' => route('classifieds.private.create', array_filter(['zona' => $zone, 'tipo' => $type ?? 'vendo', 'ref' => 'piramide35'])),
            ];
        });

        // CORS: le rotte /api/* sono già aperte a tutti i siti (Laravel HandleCors), quindi anche a piramide35.com.
        return response()->json($payload)->header('Cache-Control', 'public, max-age='.self::CACHE_SECONDS);
    }

    public function show(int $id): JsonResponse
    {
        $payload = Cache::remember('api-annuncio:'.$id, self::CACHE_SECONDS, function () use ($id) {
            $ad = ClassifiedAd::published()->with('tenant')->find($id);
            if (! $ad) {
                return null;
            }

            return ['annuncio' => self::card($ad) + [
                'testo' => $ad->description,
                'foto_grandi' => array_map(fn (string $u) => url($u), $ad->imageUrls()),
                'dettagli' => $ad->featureChips(),
                'nome' => $ad->contact_name ?: $ad->tenant?->name,
                'telefono' => $ad->contact_phone,
                'scade' => $ad->expires_at?->toIso8601String(),
                'compra_url' => $ad->offersProtectedSale() ? $ad->publicUrl() : null,
            ]];
        });

        if ($payload === null) {
            return response()->json(['message' => 'Annuncio non trovato o scaduto.'], 404);
        }

        return response()->json($payload)->header('Cache-Control', 'public, max-age='.self::CACHE_SECONDS);
    }

    /** Un annuncio in elenco: le stesse voci per la bacheca di piramide35 e per «I miei annunci». */
    public static function card(ClassifiedAd $ad): array
    {
        return [
            'id' => $ad->id,
            'titolo' => $ad->title,
            'tipo' => $ad->privateType(),
            'categoria' => $ad->categoryLabel(),
            'categoria_chiave' => $ad->category,
            'icona' => $ad->categoryIcon(),
            'prezzo' => $ad->priceLabel(),
            'prezzo_centesimi' => $ad->price !== null ? $ad->priceCents() : null,
            'zona' => $ad->zone,
            'foto' => ($url = $ad->thumbUrl()) ? url($url) : null,
            'foto_n' => count($ad->images ?? []),
            'url' => $ad->tenant ? $ad->publicUrl() : null,
            'origine' => $ad->origin(),
            'data' => $ad->published_at?->toIso8601String(),
        ];
    }

    /** @return array<string, array{nome: string, icona: string}> */
    public static function categories(): array
    {
        $out = [];
        foreach (ClassifiedAd::CATEGORIES as $key => $label) {
            $out[$key] = ['nome' => $label, 'icona' => ClassifiedAd::iconFor($key)];
        }

        return $out;
    }
}
