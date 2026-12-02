<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Controllers\PrivateAdController;
use App\Models\ClassifiedAd;
use App\Models\User;
use App\Notifications\ClassifiedContactRequestNotification;
use App\Support\AdImages;
use App\Support\EmailLogin;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * Annunci condivisi: piramide35.com pubblica, elenca, rinnova, toglie e contatta con la SUA grafica, ma i dati vivono qui.
 * Tutte le chiamate sono firmate (VerifySharedAdsSignature). piramide35 manda solo l'email di chi è entrato da lei
 * (Google o codice via email): per questo l'annuncio va subito al controllo di Max, senza il link di conferma.
 */
class SharedAdsController extends Controller
{
    public const MAX_IMAGES = 5;

    /** Byte massimi di una foto (già rimpicciolita dal telefono). */
    public const MAX_IMAGE_BYTES = 8 * 1024 * 1024;

    /** Categorie che si possono scegliere da piramide35 (i libri hanno il link d'acquisto: restano su inm35). */
    public static function categories(): array
    {
        return array_values(array_diff(array_keys(ClassifiedAd::CATEGORIES), ['libri']));
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email', 'max:190'],
            'nome' => ['required', 'string', 'max:80'],
            'telefono' => ['nullable', 'string', 'max:30'],
            'categoria' => ['required', 'in:'.implode(',', self::categories())],
            'titolo' => ['required', 'string', 'max:100'],
            'testo' => ['required', 'string', 'max:3000'],
            'zona' => ['required', 'string', 'max:80'],
            'prezzo' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'foto' => ['nullable', 'array', 'max:'.self::MAX_IMAGES],
            'foto.*' => ['string'],
            'origine' => ['nullable', 'regex:/^[a-z0-9_-]{1,40}$/i'],
        ]);

        $email = Str::lower(trim($data['email']));
        $existing = User::whereRaw('LOWER(email) = ?', [$email])->first();
        if ($existing?->isSuperAdmin()) {
            return response()->json(['message' => 'Con questa email si pubblica da inm35.it.', 'errore' => 'email_admin'], 422);
        }

        $owner = $existing ?? EmailLogin::userFor($email, $data['nome']);
        $tenant = EmailLogin::tenantFor($owner);
        if (! $tenant) {
            return response()->json(['message' => 'Account senza attività.', 'errore' => 'senza_attivita'], 422);
        }

        if (ClassifiedAd::where('tenant_id', $tenant->id)->where('created_at', '>=', now()->subDay())->count() >= PrivateAdController::DAILY_LIMIT) {
            return response()->json(['message' => 'Troppi annunci oggi.', 'errore' => 'limite_giornaliero'], 429);
        }

        $dir = 'ads/'.$tenant->slug;
        $images = [];
        foreach (array_slice($data['foto'] ?? [], 0, self::MAX_IMAGES) as $encoded) {
            $bytes = base64_decode(preg_replace('~^data:image/[a-z+]+;base64,~i', '', $encoded), true);
            if ($bytes === false || $bytes === '' || strlen($bytes) > self::MAX_IMAGE_BYTES) {
                continue;
            }
            if ($path = AdImages::storeBytes($bytes, $dir)) {
                $images[] = $path;
            }
        }

        $ad = ClassifiedAd::create([
            'tenant_id' => $tenant->id,
            'slug' => (Str::slug($data['titolo']) ?: 'annuncio').'-'.Str::lower(Str::random(6)),
            'category' => $data['categoria'],
            'title' => trim($data['titolo']),
            'zone' => trim($data['zona']),
            'price' => $data['prezzo'] ?? null,
            'description' => trim($data['testo']),
            'features' => [],
            'images' => $images,
            'thumb' => $images ? AdImages::thumb($images[0], $dir) : null,
            'contact_name' => trim($data['nome']),
            'contact_phone' => trim((string) ($data['telefono'] ?? '')) ?: null,
            'contact_email' => $email,
            'status' => 'review',
            'source' => $data['origine'] ?? 'piramide35',
        ]);

        PrivateAdController::notifyMax($ad);

        return response()->json(['annuncio' => self::mine($ad)], 201);
    }

    /** Gli annunci di chi ha questa email (tutte le sue attività), anche in controllo o scaduti. */
    public function mineIndex(Request $request): JsonResponse
    {
        $email = Str::lower(trim((string) $request->validate(['email' => ['required', 'email', 'max:190']])['email']));

        return response()->json(['annunci' => $this->ownedBy($email)->map(fn (ClassifiedAd $ad) => self::mine($ad))->values()->all()]);
    }

    public function renew(Request $request): JsonResponse
    {
        $ad = $this->owned($request);
        if (! $ad) {
            return response()->json(['message' => 'Annuncio non trovato.'], 404);
        }
        if (! $ad->canRenew()) {
            return response()->json(['message' => 'Questo annuncio non si può rinnovare.', 'errore' => 'non_rinnovabile'], 422);
        }

        $ad->renew();
        Cache::forget('api-annuncio:'.$ad->id);

        return response()->json(['annuncio' => self::mine($ad->fresh('tenant'))]);
    }

    public function remove(Request $request): JsonResponse
    {
        $ad = $this->owned($request);
        if (! $ad) {
            return response()->json(['message' => 'Annuncio non trovato.'], 404);
        }

        foreach (array_filter(array_merge($ad->images ?? [], [$ad->thumb])) as $path) {
            Storage::disk('public')->delete($path);
        }
        Cache::forget('api-annuncio:'.$ad->id);
        $ad->delete();

        return response()->json(['ok' => true]);
    }

    /** Messaggio a chi ha pubblicato: come il modulo della pagina annuncio (finisce in «Messaggi» e per email). */
    public function contact(Request $request): JsonResponse
    {
        $data = $request->validate([
            'id' => ['required', 'integer'],
            'nome' => ['required', 'string', 'max:120'],
            'email' => ['nullable', 'email', 'max:190', 'required_without:telefono'],
            'telefono' => ['nullable', 'string', 'max:30', 'required_without:email'],
            'messaggio' => ['required', 'string', 'max:2000'],
        ]);

        $ad = ClassifiedAd::published()->with('tenant.users')->find($data['id']);
        if (! $ad || ! $ad->tenant) {
            return response()->json(['message' => 'Annuncio non trovato.'], 404);
        }

        $ad->tenant->customerTickets()->create([
            'classified_ad_id' => $ad->id,
            'name' => $data['nome'],
            'email' => $data['email'] ?? null,
            'phone' => $data['telefono'] ?? null,
            'message' => $data['messaggio'],
            'status' => 'new',
        ]);

        $recipients = $ad->tenant->users->reject(fn ($u) => ! $u->email || str_ends_with(strtolower($u->email), '@guest.hub-core.local'));
        $notification = new ClassifiedContactRequestNotification($ad, $data['nome'], $data['email'] ?? null, $data['telefono'] ?? null, $data['messaggio']);

        try {
            if ($recipients->isNotEmpty()) {
                Notification::send($recipients, $notification);
            }
            $contact = strtolower(trim((string) $ad->contact_email));
            if ($contact !== '' && filter_var($contact, FILTER_VALIDATE_EMAIL) && ! $recipients->contains(fn ($u) => strtolower($u->email) === $contact)) {
                Notification::route('mail', $contact)->notify($notification);
            }
        } catch (Throwable $e) {
            // Il messaggio è già salvato tra i «Messaggi clienti».
        }

        return response()->json(['ok' => true]);
    }

    /** @return Collection<int, ClassifiedAd> */
    private function ownedBy(string $email): Collection
    {
        $user = User::whereRaw('LOWER(email) = ?', [$email])->first();
        if (! $user) {
            return collect();
        }

        return ClassifiedAd::with('tenant')->whereIn('tenant_id', $user->tenants()->pluck('tenants.id'))->latest()->limit(50)->get();
    }

    private function owned(Request $request): ?ClassifiedAd
    {
        $data = $request->validate(['email' => ['required', 'email', 'max:190'], 'id' => ['required', 'integer']]);

        return $this->ownedBy(Str::lower(trim($data['email'])))->firstWhere('id', (int) $data['id']);
    }

    /** Un annuncio visto da chi l'ha pubblicato. */
    public static function mine(ClassifiedAd $ad): array
    {
        $state = match (true) {
            $ad->status === 'published' && $ad->isExpired() => 'scaduto',
            $ad->status === 'published' => 'online',
            $ad->status === 'review', $ad->status === 'email' => 'in_controllo',
            $ad->status === 'rejected' => 'rifiutato',
            $ad->status === 'sold' => 'venduto',
            default => 'bozza',
        };

        return ClassifiedFeedController::card($ad) + [
            'stato' => $state,
            'scade' => $ad->expires_at?->toIso8601String(),
            'rinnovabile' => $ad->canRenew(),
        ];
    }
}
