@php $isProduct = $service->type === 'product'; @endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $service->title }} — {{ $tenant->name }}</title>
    <meta name="description" content="{{ \Illuminate\Support\Str::limit(strip_tags($service->description ?? $service->title), 160) }}">
    <meta property="og:title" content="{{ $service->title }} — {{ $tenant->name }}">
    <meta property="og:description" content="{{ \Illuminate\Support\Str::limit(strip_tags($service->description ?? $service->title), 160) }}">
    @if ($service->coverImageUrl())
        <meta property="og:image" content="{{ $service->coverImageUrl() }}">
    @endif
    <meta property="og:type" content="product">
    <meta property="og:site_name" content="{{ $tenant->name }}">
    <meta property="og:url" content="{{ url()->current() }}">
    <meta property="og:locale" content="it_IT">
    <link rel="canonical" href="{{ url()->current() }}">
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:title" content="{{ $service->title }} — {{ $tenant->name }}">
    @if ($service->coverImageUrl())
        <meta name="twitter:image" content="{{ $service->coverImageUrl() }}">
    @endif
    <meta name="theme-color" content="{{ $tenant->primary_color }}">
    <link href="{{ \App\Support\BrandFonts::cssUrl('elegante') }}" rel="stylesheet">
    <style>
        :root {
            --primary: {{ $tenant->primary_color }};
            --primary-dark: color-mix(in srgb, var(--primary) 75%, #000);
            --text: #1f1a24;
            --muted: #5c5563;
        }
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body { font-family: 'Outfit', system-ui, sans-serif; color: var(--text); background: #fdf8fb; line-height: 1.6; }
        .wrap { max-width: 1000px; margin: 0 auto; padding: 40px 24px 64px; }
        .breadcrumb { font-size: .85rem; color: var(--muted); margin-bottom: 24px; }
        .breadcrumb a { color: var(--primary-dark); text-decoration: none; }
        .layout { display: grid; grid-template-columns: 1.1fr 1fr; gap: 40px; align-items: start; }
        @media (max-width: 800px) { .layout { grid-template-columns: 1fr; } }
        .media { border-radius: 20px; overflow: hidden; background: linear-gradient(135deg, color-mix(in srgb, var(--primary) 18%, #fff), #fff); box-shadow: 0 20px 50px rgba(0,0,0,.08); }
        .media img { width: 100%; height: 100%; aspect-ratio: 4/3; object-fit: cover; display: block; }
        .media--placeholder { aspect-ratio: 4/3; display: flex; align-items: center; justify-content: center; color: var(--muted); font-size: .9rem; }
        h1 { font-family: 'Cormorant Garamond', Georgia, serif; font-size: clamp(2rem, 5vw, 2.8rem); color: var(--primary-dark); margin-bottom: 12px; }
        .price { font-size: 2rem; font-weight: 700; color: var(--primary-dark); margin-bottom: 16px; }
        .description { color: var(--muted); font-size: 1.02rem; margin-bottom: 28px; white-space: pre-line; }
        .cta-group { display: flex; flex-wrap: wrap; gap: 12px; }
        .btn-primary {
            background: linear-gradient(135deg, var(--primary), var(--primary-dark));
            color: #fff; text-decoration: none; padding: 16px 32px; border-radius: 999px; font-weight: 700;
            display: inline-block;
        }
        .btn-whatsapp { background: #25D366; color: #fff; text-decoration: none; padding: 16px 24px; border-radius: 999px; font-weight: 600; display: inline-block; }
        .btn-info { background: #fff; color: var(--primary-dark); border: 2px solid var(--primary); text-decoration: none; padding: 14px 24px; border-radius: 999px; font-weight: 700; display: inline-block; }
        .bank { background: #f6f7fb; border-radius: 16px; padding: 16px; margin: 0 0 20px; scroll-margin-top: 80px; }
        .bank h2 { font-size: 1.05rem; margin: 0 0 10px; }
        .bank dl { display: grid; grid-template-columns: auto 1fr; gap: 6px 12px; margin: 0; font-size: .95rem; }
        .bank dt { color: var(--muted); }
        .bank dd { margin: 0; font-weight: 600; overflow-wrap: anywhere; }
        .bank button { margin-top: 12px; min-height: 48px; padding: 0 18px; border-radius: 999px; border: 1px solid #d9d9e3; background: #fff; font: inherit; font-weight: 700; cursor: pointer; }
        .trust-note { margin-top: 20px; font-size: .85rem; color: var(--muted); }
        .back-link { display: inline-block; margin-top: 40px; color: var(--primary-dark); text-decoration: none; font-size: .9rem; }
        /* Cellulare: aspetto da app. Immagine a tutta larghezza, acquisto in una barra fissa in basso con tasto grande. */
        @media (max-width: 800px) {
            body { padding-bottom: calc(150px + env(safe-area-inset-bottom)); }
            .wrap { padding: 0 0 24px; }
            .breadcrumb { padding: 14px 16px 0; margin-bottom: 10px; }
            .layout { gap: 0; }
            .layout > div:last-child { padding: 16px; }
            .media { border-radius: 0; box-shadow: none; }
            h1 { font-size: 1.7rem; }
            .price { font-size: 1.6rem; margin-bottom: 12px; }
            .cta-group { position: fixed; left: 0; right: 0; bottom: 0; z-index: 30; background: #fff; border-top: 1px solid #eee; padding: 12px 16px calc(12px + env(safe-area-inset-bottom)); box-shadow: 0 -8px 24px rgba(0,0,0,.06); gap: 8px; }
            .cta-group form { width: 100%; gap: 8px; }
            .cta-group .btn-primary { width: 100%; text-align: center; min-height: 54px; padding: 16px; font-size: 1.05rem; }
            .btn-whatsapp { display: none; }
            .cta-group .btn-info { flex: 1; min-height: 54px; display: flex; align-items: center; justify-content: center; }
            .trust-note { margin-top: 16px; }
            .back-link { margin: 24px 16px 0; }
        }
    </style>
    <script type="application/ld+json">
    {!! json_encode([
        '@context' => 'https://schema.org',
        '@type' => 'Product',
        'name' => $service->title,
        'description' => \Illuminate\Support\Str::limit(strip_tags($service->description ?? ''), 200),
        'image' => $service->coverImageUrl(),
        'offers' => [
            '@type' => 'Offer',
            'priceCurrency' => strtoupper($service->currency),
            'price' => number_format($service->amount_cents / 100, 2, '.', ''),
            'availability' => 'https://schema.org/InStock',
            'url' => $service->payment_url ?: url()->current(),
        ],
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) !!}
    </script>
@include('layouts.partials.ui')
</head>
<body>
@include('layouts.partials.public-nav')
<div class="wrap">
    @unless (!empty($embedMode))
        <p class="breadcrumb"><a href="{{ route('services.public.archive', $tenant) }}">{{ $tenant->name }}</a> · {{ $isProduct ? __('Prodotti') : __('Servizi') }}</p>
    @endunless

    <div class="layout">
        <div class="media">
            @if ($service->coverImageUrl())
                <img src="{{ $service->coverImageUrl() }}" alt="{{ $service->title }}">
            @else
                <div class="media--placeholder">{{ $tenant->name }}</div>
            @endif
        </div>
        <div>
            @if ($service->onPromo())
                <p style="display:inline-block;background:#fef3c7;color:#92400e;font-size:.8rem;font-weight:700;padding:4px 12px;border-radius:999px;margin-bottom:10px">{{ __('In promo fino al :primo', ['primo' => $service->promoUntil()->format('d/m/Y')]) }}</p>
            @endif
            <h1>{{ $service->title }}</h1>
            <div class="price">{{ $service->amountEuros() }} €@if ($service->durationLabel()) <span style="font-size:1rem;font-weight:500;color:var(--muted)">· {{ $service->durationLabel() }}</span>@endif</div>
            @if ($service->description)
                <p class="description">{{ $service->description }}</p>
            @endif
            @php
                $protectedBuy = ! empty($protectedAvailable) && empty($embedMode);
                $directUrl = ! empty($embedMode) ? $service->payment_url : $service->hubPaymentUrl();
                $showcase = ! $protectedBuy && ! $directUrl;
                $bank = $showcase ? \M35\HubPayments\Support\TenantBankTransfer::details($tenant) : null;
                $wa = $tenant->settings['whatsapp'] ?? null;
                $infoMsg = 'Ciao! Vorrei info su «'.$service->title.'» ('.$service->amountEuros().' €)';
                $phoneDigits = preg_replace('/[^\d+]/', '', (string) $tenant->phone);
                $infoUrl = $wa ? 'https://wa.me/'.$wa.'?text='.rawurlencode($infoMsg) : ($phoneDigits !== '' ? 'tel:'.$phoneDigits : null);
            @endphp
            @if ($bank)
                <section class="bank" id="bonifico">
                    <h2>{{ __('🏦 Paga con bonifico') }}</h2>
                    <dl>
                        <dt>{{ __('Intestato a') }}</dt><dd>{{ $bank['holder'] }}</dd>
                        <dt>IBAN</dt><dd>{{ \M35\HubPayments\Support\TenantBankTransfer::pretty($bank['iban']) }}</dd>
                        <dt>{{ __('Importo') }}</dt><dd>{{ $service->amountEuros() }} €</dd>
                        <dt>{{ __('Causale') }}</dt><dd>{{ $service->title }}</dd>
                    </dl>
                    <button type="button" data-no-busy data-iban="{{ $bank['iban'] }}" onclick="navigator.clipboard && navigator.clipboard.writeText(this.dataset.iban); this.textContent = '✓ IBAN copiato'">{{ __('Copia IBAN') }}</button>
                </section>
            @endif
            @error('buy')<p style="color:#b91c1c;font-weight:600;margin-bottom:12px">{{ $message }}</p>@enderror
            @if (! $showcase || $bank || $infoUrl)
            <div class="cta-group">
                @if ($protectedBuy)
                    <form method="POST" action="{{ route('services.public.buy', [$tenant, $service]) }}" style="display:flex;flex-wrap:wrap;gap:12px;align-items:center">
                        @csrf
                        @if ($isProduct)
                            <label style="font-size:.9rem;color:var(--muted)">{{ __('Quantità') }} <input type="number" name="quantity" value="1" min="1" max="20" style="width:64px;padding:10px;border:1px solid #ddd;border-radius:10px;font:inherit"></label>
                        @endif
                        <label style="flex:1 1 100%;display:flex;gap:8px;align-items:flex-start;font-size:.88rem;color:var(--muted);line-height:1.4;cursor:pointer">
                            <input type="checkbox" name="accept_buyer_terms" value="1" required style="margin-top:3px;width:18px;height:18px;flex:none">
                            <span>{!! __('Ho letto e accetto le <a href=":primo" target="_blank" rel="noopener">condizioni di acquisto protetto</a>: il pagamento resta custodito da Hub Core fino alla mia conferma di ricezione (o :secondo giorni) e posso segnalare un problema.', ['primo' => e(route('terms.buyer')), 'secondo' => e(\M35\HubPayments\Support\ProtectedCheckout::holdDays())]) !!}</span>
                        </label>
                        <button type="submit" class="btn-primary" style="border:0;cursor:pointer;font:inherit;font-weight:700">{{ $isProduct ? __('Acquista ora') : __('Prenota e paga ora') }}</button>
                    </form>
                @elseif ($directUrl)
                    <a class="btn-primary" href="{{ $directUrl }}" target="_top">{{ $isProduct ? __('Acquista ora') : __('Prenota e paga ora') }}</a>
                @elseif ($bank)
                    <a class="btn-primary btn-info" style="background:linear-gradient(135deg, var(--primary), var(--primary-dark));color:#fff;border:0" href="#bonifico">{{ __('🏦 Paga con bonifico') }}</a>
                @endif
                @if ($showcase && $infoUrl)
                    <a class="btn-info" href="{{ $infoUrl }}" @if ($wa) target="_blank" rel="noopener" @endif>{{ $wa ? __('💬 Chiedi info su WhatsApp') : __('📞 Chiama per info') }}</a>
                @elseif ($wa)
                    <a class="btn-whatsapp" target="_blank" rel="noopener" href="{{ $infoUrl }}">WhatsApp</a>
                @endif
            </div>
            @endif
            @if (empty($embedMode))
                <a class="btn-info" href="{{ route('chat.create', [$tenant, 'servizio' => $service->id]) }}" style="display:flex;align-items:center;justify-content:center;min-height:52px;margin-top:12px">{{ __('💬 Scrivi in chat (consigliato)') }}</a>
            @endif
            @if ($protectedBuy)
                <p class="trust-note">{!! __('<a href=":primo" target="_blank" rel="noopener">Leggi termini e condizioni</a>', ['primo' => e(route('terms.buyer'))]) !!}</p>
            @elseif ($directUrl)
                <p class="trust-note">{{ __('Pagamento sicuro tramite Stripe · :primo', ['primo' => $tenant->name]) }}</p>
            @elseif ($bank)
                <p class="trust-note">{{ __('Il bonifico va direttamente a :primo.', ['primo' => $tenant->name]) }}</p>
            @endif

        </div>
    </div>

    @unless (!empty($embedMode))
        <a class="back-link" href="{{ route('services.public.archive', $tenant) }}#{{ $isProduct ? 'prodotti' : 'servizi' }}">{{ __('← :primo di :secondo', ['primo' => $isProduct ? __('Tutti i prodotti') : __('Tutti i servizi'), 'secondo' => $tenant->name]) }}</a>
    @endunless
</div>
@unless (!empty($embedMode))
    @include('layouts.partials.share-bar', ['shareTitle' => $service->title.' — '.$tenant->name, 'shareUrl' => url()->current(), 'shareSection' => true, 'shareLabel' => $isProduct ? 'Condividi questo prodotto' : 'Condividi questo servizio'])
    @include('layouts.partials.app-footer')
@endunless
</body>
</html>
