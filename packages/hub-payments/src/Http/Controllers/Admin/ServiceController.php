<?php

namespace M35\HubPayments\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Tenant;
use App\Models\TenantModuleCharge;
use App\Services\WordPressWebhookDispatcher;
use App\Support\PayPerUse;
use App\Support\PendingPublication;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use App\Services\GeminiSvgFlyerGenerator;
use Illuminate\Support\Str;
use M35\HubPayments\Models\PayableService;
use M35\HubPayments\Services\StripePaymentLinkService;
use M35\HubPayments\Support\CatalogKind;
use M35\HubPayments\Support\ImageOptimizer;
use M35\HubPayments\Support\TenantBankTransfer;
use M35\HubPayments\Support\TenantServiceQuota;
use M35\HubPayments\Support\TenantStripeConfig;
use RuntimeException;

class ServiceController extends Controller
{
    public function index(Tenant $tenant): View
    {
        $services = PayableService::query()
            ->where('tenant_id', $tenant->id)
            ->where('type', $this->kind()['type'])
            ->where('status', '!=', 'archived')
            ->latest()
            ->get();

        return view('hub-payments::admin.services.index', [
            'kind' => $this->kind(),
            'tenant' => $tenant,
            'services' => $services,
            'stripeConfigured' => TenantStripeConfig::isConfigured($tenant),
            'canSell' => PayableService::sellableOnline($tenant) || TenantBankTransfer::isSet($tenant),
            'stripeMasked' => TenantStripeConfig::maskedSecret($tenant),
            'quota' => $this->quotaFor($tenant),
        ]);
    }

    public function storeStripeSettings(Request $request, Tenant $tenant): RedirectResponse
    {
        $request->validate([
            'stripe_secret_key' => ['required', 'string', 'min:20'],
            'stripe_publishable_key' => ['nullable', 'string', 'min:20'],
        ]);

        TenantStripeConfig::store(
            $tenant,
            $request->string('stripe_secret_key')->toString(),
            $request->string('stripe_publishable_key')->toString() ?: null,
        );

        return back()->with('status', __('Chiavi Stripe salvate per :nome.', ['nome' => $tenant->name]));
    }

    public function create(Tenant $tenant): View|RedirectResponse
    {
        // Senza Stripe si crea lo stesso: resta in vetrina («Chiedi info» o bonifico) finché non colleghi un pagamento.
        return view('hub-payments::admin.services.create', [
            'kind' => $this->kind(),
            'tenant' => $tenant,
            'quota' => $this->quotaFor($tenant),
        ]);
    }

    public function store(Request $request, Tenant $tenant): RedirectResponse
    {
        $kind = $this->kind();
        // Col «paghi quello che pubblichi» niente quote né extra a fine mese.
        $overQuota = PayPerUse::exempt($tenant) && $kind['quota'] && ! TenantServiceQuota::hasIncludedSlot($tenant);

        $validated = $request->validate([
            'title' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:2000'],
            'amount' => ['required', 'numeric', 'min:0.50', 'max:99999'],
            'cover_image' => ['nullable', 'image', 'max:5120'],
            'published_to_site' => ['boolean'],
            ...$this->extraRules(),
        ]);

        $amountCents = (int) round(((float) $validated['amount']) * 100);
        $coverImagePath = $this->storeCoverImage($request, $tenant);

        // Creazione guidata senza foto: la grafica la crea l'IA dal titolo e dalla descrizione.
        if (! $coverImagePath && $request->boolean('auto_cover')) {
            $coverImagePath = $this->generateCover($tenant, $validated['title'], $validated['description'] ?? null);
        }

        $result = ['product_id' => null, 'price_id' => null, 'payment_link_id' => null, 'url' => null];

        if (TenantStripeConfig::isConfigured($tenant)) {
            try {
                $result = $this->createStripeLink($tenant, $validated['title'], $validated['description'] ?? null, $amountCents, $coverImagePath);
            } catch (RuntimeException $e) {
                if ($coverImagePath) {
                    Storage::disk('public')->delete($coverImagePath);
                }

                return back()
                    ->withInput()
                    ->withErrors(['stripe' => $e->getMessage()]);
            }
        }

        $service = PayableService::create([
            'tenant_id' => $tenant->id,
            'created_by' => auth()->id(),
            'type' => $kind['type'],
            'title' => $validated['title'],
            'slug' => PayableService::uniqueSlugForTenant($tenant->id, $validated['title']),
            'description' => $validated['description'] ?? null,
            'cover_image_path' => $coverImagePath,
            'amount_cents' => $amountCents,
            'currency' => config('hub-payments.currency', 'eur'),
            'stripe_product_id' => $result['product_id'],
            'stripe_price_id' => $result['price_id'],
            'stripe_payment_link_id' => $result['payment_link_id'],
            'payment_url' => $result['url'],
            'status' => 'active',
            'published_to_site' => $request->boolean('published_to_site'),
            'metadata' => $this->extraMetadata($request, $validated, []),
        ]);

        // Pubblicare costa (paghi quello che pubblichi): senza carta resta nascosto e si chiede la carta.
        if ($service->published_to_site && ! PayPerUse::charge($tenant, $kind['type'], $service->id, $service->title)) {
            $service->update(['published_to_site' => false]);

            return PendingPublication::redirect($tenant, $kind['type'], $service->id);
        }

        if ($service->published_to_site) {
            app(WordPressWebhookDispatcher::class)->servicesSync($tenant);
        }

        $status = $service->payment_url
            ? __('Fatto! Link di pagamento pronto.')
            : __('Fatto! È in vetrina: i clienti possono chiederti informazioni.');

        if ($overQuota) {
            TenantModuleCharge::create([
                'tenant_id' => $tenant->id,
                'module' => 'servizi',
                'charge_type' => 'extra_item',
                'period' => now()->format('Y-m'),
                'description' => 'Servizio "'.$service->title.'" oltre la quota inclusa (creato dal cliente)',
                'amount_cents' => config('module_pricing.servizi.extra_self_cents', 1200),
                'paid' => false,
            ]);

            $status .= ' '.__('Hai superato i :n servizi inclusi: questo è stato registrato come extra a pagamento.', ['n' => TenantServiceQuota::includedLimit($tenant)]);
        }

        return redirect()
            ->route('admin.'.$kind['route'].'.show', [$tenant, $service])
            ->with('status', $status);
    }

    public function show(Tenant $tenant, PayableService $service): View
    {
        abort_unless($service->tenant_id === $tenant->id && $service->type === $this->kind()['type'], 404);

        return view('hub-payments::admin.services.show', ['kind' => $this->kind()] + compact('tenant', 'service'));
    }

    public function edit(Tenant $tenant, PayableService $service): View
    {
        abort_unless($service->tenant_id === $tenant->id && $service->type === $this->kind()['type'], 404);

        return view('hub-payments::admin.services.edit', ['kind' => $this->kind()] + compact('tenant', 'service'));
    }

    public function update(Request $request, Tenant $tenant, PayableService $service): RedirectResponse
    {
        abort_unless($service->tenant_id === $tenant->id && $service->type === $this->kind()['type'], 404);

        $validated = $request->validate([
            'title' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:2000'],
            'amount' => ['required', 'numeric', 'min:0.50', 'max:99999'],
            'cover_image' => ['nullable', 'image', 'max:5120'],
            'remove_cover_image' => ['boolean'],
            'published_to_site' => ['boolean'],
            ...$this->extraRules(),
        ]);

        $amountCents = (int) round(((float) $validated['amount']) * 100);
        $coverImagePath = $service->cover_image_path;

        if ($request->boolean('remove_cover_image') && $coverImagePath) {
            Storage::disk('public')->delete($coverImagePath);
            $coverImagePath = null;
        }

        if ($request->hasFile('cover_image')) {
            if ($coverImagePath) {
                Storage::disk('public')->delete($coverImagePath);
            }

            $coverImagePath = $this->storeCoverImage($request, $tenant);
        }

        $stripeImageUrl = $this->stripeImage($coverImagePath);
        $stripeOn = TenantStripeConfig::isConfigured($tenant);
        $publish = $request->boolean('published_to_site');
        $needsCard = $publish && ! $service->published_to_site && ! PayPerUse::charge($tenant, $service->type, $service->id, $validated['title']);
        $publish = $publish && ! $needsCard;

        try {
            $stripe = $stripeOn ? new StripePaymentLinkService(TenantStripeConfig::secretKey($tenant)) : null;

            // Era in vetrina e ora c'è Stripe: si crea il link di pagamento.
            if ($stripe && ! $service->stripe_payment_link_id) {
                $link = $this->createStripeLink($tenant, $validated['title'], $validated['description'] ?? null, $amountCents, $coverImagePath);
                $service->forceFill([
                    'stripe_product_id' => $link['product_id'],
                    'stripe_price_id' => $link['price_id'],
                    'stripe_payment_link_id' => $link['payment_link_id'],
                    'payment_url' => $link['url'],
                ]);
                $service->amount_cents = $amountCents;
            }

            if ($stripe && $service->stripe_product_id) {
                $stripe->updateProduct(
                    $service->stripe_product_id,
                    $validated['title'],
                    $validated['description'] ?? null,
                    $stripeImageUrl,
                );
            }

            $priceChanged = $amountCents !== $service->amount_cents;
            $newPriceId = $service->stripe_price_id;

            if ($stripe && $priceChanged && $service->stripe_product_id) {
                $price = $stripe->createPrice(
                    $service->stripe_product_id,
                    $amountCents,
                    $service->currency,
                );
                $newPriceId = $price['id'];
            }

            if ($stripe && $priceChanged && $service->stripe_payment_link_id && $newPriceId) {
                $stripe->updatePaymentLinkPrice($service->stripe_payment_link_id, $newPriceId);
            }

            $titleChanged = $validated['title'] !== $service->title;

            $service->update([
                'title' => $validated['title'],
                'slug' => $titleChanged
                    ? PayableService::uniqueSlugForTenant($tenant->id, $validated['title'], $service->id)
                    : $service->slug,
                'description' => $validated['description'] ?? null,
                'cover_image_path' => $coverImagePath,
                'amount_cents' => $amountCents,
                'stripe_price_id' => $newPriceId,
                'published_to_site' => $publish,
                'metadata' => $this->extraMetadata($request, $validated, $service->metadata ?? []),
            ]);
        } catch (RuntimeException $e) {
            return back()
                ->withInput()
                ->withErrors(['stripe' => $e->getMessage()]);
        }

        if ($needsCard) {
            return PendingPublication::redirect($tenant, $service->type, $service->id);
        }

        if ($service->published_to_site) {
            app(WordPressWebhookDispatcher::class)->servicesSync($tenant);
        }

        return redirect()
            ->route('admin.'.$this->kind()['route'].'.show', [$tenant, $service])
            ->with('status', ($this->kind()['type'] === 'product' ? __('Prodotto aggiornato.') : __('Servizio aggiornato.')));
    }

    public function destroy(Tenant $tenant, PayableService $service): RedirectResponse
    {
        abort_unless($service->tenant_id === $tenant->id && $service->type === $this->kind()['type'], 404);

        $wasPublished = $service->published_to_site;

        if (TenantStripeConfig::isConfigured($tenant) && $service->stripe_payment_link_id) {
            try {
                (new StripePaymentLinkService(TenantStripeConfig::secretKey($tenant)))
                    ->deactivatePaymentLink($service->stripe_payment_link_id);
            } catch (RuntimeException) {
                // Il link può essere già disattivato manualmente su Stripe.
            }
        }

        if ($service->cover_image_path) {
            Storage::disk('public')->delete($service->cover_image_path);
        }

        $service->update(['status' => 'archived', 'published_to_site' => false]);

        if ($wasPublished) {
            app(WordPressWebhookDispatcher::class)->servicesSync($tenant);
        }

        return redirect()
            ->route('admin.'.$this->kind()['route'].'.index', $tenant)
            ->with('status', ($this->kind()['type'] === 'product' ? __('Prodotto archiviato.') : __('Servizio archiviato.')));
    }

    public function refreshPaymentMethods(Tenant $tenant, PayableService $service): RedirectResponse
    {
        abort_unless($service->tenant_id === $tenant->id && $service->type === $this->kind()['type'], 404);

        if (! TenantStripeConfig::isConfigured($tenant) || ! $service->stripe_price_id || ! $service->stripe_payment_link_id) {
            return back()->withErrors(['stripe' => ($this->kind()['type'] === 'product' ? __('Prodotto non collegato correttamente a Stripe.') : __('Servizio non collegato correttamente a Stripe.'))]);
        }

        try {
            $stripe = new StripePaymentLinkService(TenantStripeConfig::secretKey($tenant));
            $link = $stripe->replacePaymentLink($service->stripe_payment_link_id, $service->stripe_price_id);

            $service->update([
                'stripe_payment_link_id' => $link['id'],
                'payment_url' => $link['url'],
            ]);
        } catch (RuntimeException $e) {
            return back()->withErrors(['stripe' => $e->getMessage()]);
        }

        return back()->with('status', __('Nuovo link generato con i metodi di pagamento attivi su Stripe. Aggiorna il link inviato ai clienti.'));
    }

    public function togglePublish(Tenant $tenant, PayableService $service): RedirectResponse
    {
        abort_unless($service->tenant_id === $tenant->id && $service->type === $this->kind()['type'], 404);

        if (! $service->published_to_site && ! PayPerUse::charge($tenant, $service->type, $service->id, $service->title)) {
            return PendingPublication::redirect($tenant, $service->type, $service->id);
        }

        $service->update(['published_to_site' => ! $service->published_to_site]);

        app(WordPressWebhookDispatcher::class)->servicesSync($tenant);

        $tenantSite = $tenant->website ? preg_replace('#^https?://#', '', $tenant->website) : $tenant->name;

        return back()->with('status', $service->published_to_site
            ? ($this->kind()['type'] === 'product' ? __('Prodotto visibile su inm35.it e :sito.', ['sito' => $tenantSite]) : __('Servizio visibile su inm35.it e :sito.', ['sito' => $tenantSite]))
            : ($this->kind()['type'] === 'product' ? __('Prodotto nascosto dal sito.') : __('Servizio nascosto dal sito.')));
    }

    /** @return array{type: string, route: string, singular: string, plural: string, new: string, quota: bool} */
    private function kind(): array
    {
        return CatalogKind::for((string) request()->route('kind', 'service'));
    }

    /** @return array{included: int, used: int, remaining: int, paid_price: int} */
    private function quotaFor(Tenant $tenant): array
    {
        return [
            'included' => TenantServiceQuota::includedLimit($tenant),
            'used' => TenantServiceQuota::usedCount($tenant),
            'remaining' => TenantServiceQuota::remaining($tenant),
            'paid_price' => TenantServiceQuota::paidUnlockPrice($tenant),
        ];
    }

    /** @return array<string, array<int, mixed>> durata, etichetta «in promo» e relativa data di fine */
    private function extraRules(): array
    {
        return [
            'duration_minutes' => ['nullable', 'integer', 'min:5', 'max:1440'],
            'promo_label' => ['boolean'],
            'promo_until' => ['nullable', 'date', 'after_or_equal:today', 'required_if:promo_label,1'],
            'auto_cover' => ['boolean'],
        ];
    }

    /**
     * @param  array<string, mixed>  $validated
     * @param  array<string, mixed>  $current
     * @return array<string, mixed>
     */
    private function extraMetadata(Request $request, array $validated, array $current): array
    {
        unset($current['duration_minutes'], $current['promo_until']);

        if (! empty($validated['duration_minutes'])) {
            $current['duration_minutes'] = (int) $validated['duration_minutes'];
        }

        if ($request->boolean('promo_label') && ! empty($validated['promo_until'])) {
            $current['promo_until'] = \Illuminate\Support\Carbon::parse($validated['promo_until'])->toDateString();
        }

        return $current;
    }

    /** @return array{product_id: string, price_id: string, payment_link_id: string, url: string} */
    private function createStripeLink(Tenant $tenant, string $title, ?string $description, int $amountCents, ?string $coverImagePath): array
    {
        return (new StripePaymentLinkService(TenantStripeConfig::secretKey($tenant)))->createPaymentLink(
            $title,
            $description,
            $amountCents,
            config('hub-payments.currency', 'eur'),
            $this->stripeImage($coverImagePath),
        );
    }

    /** Indirizzo pubblico della copertina per Stripe: solo immagini raster (una grafica SVG resta sul sito). */
    private function stripeImage(?string $path): ?string
    {
        if (! $path || str_ends_with(strtolower($path), '.svg')) {
            return null;
        }

        return url(Storage::disk('public')->url($path));
    }

    private function generateCover(Tenant $tenant, string $title, ?string $description): ?string
    {
        try {
            $flyer = app(GeminiSvgFlyerGenerator::class)->generate(
                $tenant,
                $title,
                $description ? Str::limit($description, 90, '') : null,
                null,
                $this->kind()['route'].'/'.$tenant->slug.'/'.Str::uuid(),
                'landscape',
            );
        } catch (\Throwable) {
            return null;
        }

        return $flyer['path'] ?? null;
    }

    private function storeCoverImage(Request $request, Tenant $tenant): ?string
    {
        if (! $request->hasFile('cover_image')) {
            return null;
        }

        $file = $request->file('cover_image');
        $directory = $this->kind()['route'].'/'.$tenant->slug;

        try {
            return ImageOptimizer::toWebp($file->getRealPath(), $file->getMimeType(), $directory);
        } catch (\Throwable $e) {
            return $file->store($directory, 'public');
        }
    }
}
