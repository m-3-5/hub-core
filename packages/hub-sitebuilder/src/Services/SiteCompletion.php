<?php

namespace M35\HubSitebuilder\Services;

use App\Models\Promo;
use App\Models\Tenant;
use App\Support\PayPerUse;
use M35\HubPayments\Models\PayableService;
use M35\HubPayments\Support\TenantBankTransfer;
use M35\HubPayments\Support\TenantConnect;
use M35\HubPayments\Support\TenantStripeConfig;
use M35\HubSitebuilder\Models\GeneratedSite;

/**
 * «Completa il tuo sito»: le cose da aggiungere dopo la pubblicazione, una per tasto, con ✓ quando sono fatte.
 * Foto, orari e marchi si cambiano da soli (gratis, senza riscrivere i testi con l'IA);
 * prodotti, servizi e promo passano dalle creazioni guidate (si pagano a pubblicazione); il resto lo fa Max.
 */
class SiteCompletion
{
    /** Parti con una pagina propria. Dal link segreto (senza account) solo quelle gratis e «Chiedi a Max». */
    public const PARTS = ['foto', 'orari', 'marchi', 'vendi', 'max'];

    public const TOKEN_PARTS = ['foto', 'orari', 'marchi', 'max'];

    /** Al massimo tanti loghi dei marchi. */
    public const MAX_BRAND_LOGOS = 12;

    /**
     * I tasti della lista, in ordine.
     *
     * @return array<int, array{key: string, icon: string, title: string, sub: string, url: string, done: bool, price: ?string}>
     */
    public static function items(Tenant $tenant, GeneratedSite $site, ?string $token = null): array
    {
        $answers = $site->answers ?? [];
        $info = $answers['info'] ?? [];
        $url = fn (string $part) => $token
            ? route('site.edit.complete', [$token, $part])
            : route('admin.site-complete.show', [$tenant, $part]);

        $items = [
            ['key' => 'foto', 'icon' => '📷', 'title' => __('Foto e logo'), 'sub' => __('Il tuo locale, i tuoi lavori'),
                'url' => $url('foto'), 'done' => count($answers['media']['photos'] ?? []) > 0, 'price' => __('Gratis')],
            ['key' => 'orari', 'icon' => '🕒', 'title' => __('Orari e indirizzo'), 'sub' => __('Così il sito mostra «Aperto ora»'),
                'url' => $url('orari'), 'done' => ! empty($info['schedule']) && filled($tenant->address), 'price' => __('Gratis')],
            ['key' => 'marchi', 'icon' => '🏷️', 'title' => __('Marchi che tratti'), 'sub' => __('Nomi e loghi delle marche che vendi'),
                'url' => $url('marchi'), 'done' => count($answers['brands'] ?? []) > 0, 'price' => __('Gratis')],
        ];

        if (self::canSell($tenant)) {
            $items[] = ['key' => 'vendi', 'icon' => '🛒', 'title' => __('Prodotti e servizi in vendita'), 'sub' => __('Con prezzo: i clienti pagano dal sito'),
                // Dal link segreto si va dritti all'app (si paga col credito): serve entrare.
                'url' => $token ? route('admin.wizard.show', [$tenant, 'product']) : $url('vendi'), 'done' => self::hasShop($tenant), 'price' => self::price($tenant, 'product')];
        }
        if (self::canPromo($tenant)) {
            $items[] = ['key' => 'promo', 'icon' => '🎁', 'title' => __('Promo'), 'sub' => __('Un\'offerta che compare sul sito'),
                // La creazione guidata delle promo (dal link segreto chiede di entrare nell'app: si paga col credito).
                'url' => route('admin.wizard.show', [$tenant, 'promo']),
                'done' => Promo::query()->where('tenant_id', $tenant->id)->active()->exists(), 'price' => self::price($tenant, 'promo')];
        }

        $items[] = ['key' => 'max', 'icon' => '✋', 'title' => __('Chiedi a Max'), 'sub' => __('Testi, colori o altro: lo sistema lui'),
            'url' => $url('max'), 'done' => false, 'price' => null];

        return $items;
    }

    /** «Incluso col sito (ne restano 3)» oppure «1 € quando lo pubblichi». */
    public static function price(Tenant $tenant, string $kind): ?string
    {
        if (! PayPerUse::enabled()) {
            return null;
        }

        $cents = PayPerUse::priceCents($tenant, $kind);
        if ($cents === 0) {
            $left = PayPerUse::includedLeft($tenant, $kind);

            return $left > 0 ? __('Incluso col sito (ne restano :n)', ['n' => $left]) : __('Incluso nel tuo pacchetto');
        }

        return __(':euro quando lo pubblichi', ['euro' => PayPerUse::euro($cents)]);
    }

    public static function hasShop(Tenant $tenant): bool
    {
        return class_exists(PayableService::class)
            && PayableService::query()->where('tenant_id', $tenant->id)->where('status', 'active')->where('published_to_site', true)->exists();
    }

    /** Prodotti e servizi: solo per i tipi di attività che hanno il modulo (non i privati). */
    public static function canSell(Tenant $tenant): bool
    {
        return class_exists(PayableService::class) && self::moduleFor($tenant, 'services');
    }

    public static function canPromo(Tenant $tenant): bool
    {
        return self::moduleFor($tenant, 'promo');
    }

    /** Come ti pagano i clienti: ✓ se c'è almeno una strada attiva (pagamenti protetti, conto Stripe tuo o bonifico). */
    public static function hasPayout(Tenant $tenant): bool
    {
        if (! class_exists(TenantConnect::class)) {
            return false;
        }

        return TenantConnect::isReady($tenant)
            || TenantStripeConfig::isConfigured($tenant)
            || (bool) TenantBankTransfer::details($tenant);
    }

    private static function moduleFor(Tenant $tenant, string $key): bool
    {
        $module = collect(config('hub.modules'))->firstWhere('key', $key);

        return in_array($tenant->type ?: 'azienda', $module['for_types'] ?? ['azienda', 'privato', 'ente'], true);
    }
}
