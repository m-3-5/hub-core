@extends('layouts.admin')

@section('title', __('Link di pagamento — :nome', ['nome' => $tenant->name]))

@section('content')
<style>
    @media (max-width: 640px) { .rtable td.plink-img:empty, .rtable td.plink-img:not(:has(img)) { display: none !important; } }
</style>
<div class="card">
    <div class="ph-row">
        <div>
            <h1 style="margin:0 0 6px">{{ __('Link di pagamento') }}</h1>
            <p style="margin:0;color:#666">{{ __('Link di pagamento Stripe attivi della tua attività, creati dall\'hub o a mano su Stripe.') }}</p>
        </div>
        <a href="{{ route('admin.services.index', $tenant) }}" class="btn btn-secondary">{{ __('← Servizi') }}</a>
    </div>

    @if (session('status'))
        <p class="alert">{{ session('status') }}</p>
    @endif
    @error('stripe')
        <p class="error">{{ $message }}</p>
    @enderror

    @if (empty($paymentLinks))
        <p style="color:#666">{{ __('Nessun link di pagamento attivo su Stripe.') }}</p>
    @else
        <table class="rtable" style="width:100%;border-collapse:collapse">
            <thead>
                <tr style="text-align:left;border-bottom:2px solid #eee">
                    <th style="padding:10px 8px"></th>
                    <th style="padding:10px 8px">{{ __('Prodotto') }}</th>
                    <th style="padding:10px 8px">{{ __('Prezzo') }}</th>
                    <th style="padding:10px 8px">{{ __('Sito web') }}</th>
                    <th style="padding:10px 8px"></th>
                </tr>
            </thead>
            <tbody>
                @foreach ($paymentLinks as $link)
                    @php
                        $price = $link['line_items']['data'][0]['price'] ?? null;
                        $product = $price['product'] ?? null;
                        $service = $linkedServices->get($link['id']);
                    @endphp
                    <tr style="border-bottom:1px solid #f0f0f0">
                        <td style="padding:8px" class="plink-img">
                            @if ($service && $service->coverImageUrl())
                                <img src="{{ $service->coverImageUrl() }}" alt="" style="width:48px;height:48px;object-fit:cover;border-radius:8px">
                            @elseif (! empty($product['images'][0]))
                                <img src="{{ $product['images'][0] }}" alt="" style="width:48px;height:48px;object-fit:cover;border-radius:8px">
                            @endif
                        </td>
                        <td style="padding:8px" data-label="{{ __('Prodotto') }}">
                            <a href="{{ $link['url'] }}" target="_blank" rel="noopener" style="color:#1a1a2e;font-weight:600;text-decoration:none">
                                {{ $service->title ?? (is_array($product) ? ($product['name'] ?? $link['id']) : $link['id']) }}
                            </a>
                            @unless ($service)
                                <div style="color:#666;font-size:.8rem">{{ __('Esterno / manuale') }}</div>
                            @endunless
                        </td>
                        <td style="padding:8px" data-label="{{ __('Prezzo') }}">
                            @if (! empty($price['unit_amount']))
                                {{ number_format($price['unit_amount'] / 100, 2, ',', '.') }} {{ strtoupper($price['currency'] ?? '') }}
                            @else
                                —
                            @endif
                        </td>
                        <td style="padding:8px" data-label="{{ __('Sito web') }}">
                            @if ($service)
                                {{ $service->published_to_site ? 'Pubblicato' : __('Non pubblicato') }}
                            @else
                                <span style="color:#666">—</span>
                            @endif
                        </td>
                        <td class="ract" style="padding:8px;text-align:right;white-space:nowrap">
                            @if ($service)
                                <a href="{{ route('admin.services.edit', [$tenant, $service]) }}" class="btn btn-secondary">{{ __('Modifica') }}</a>
                                <form method="POST" action="{{ route('admin.services.publish', [$tenant, $service]) }}" style="display:inline">
                                    @csrf
                                    <button type="submit" class="btn btn-secondary">{{ $service->published_to_site ? __('Nascondi dal sito') : __('Pubblica sul sito') }}</button>
                                </form>
                            @else
                                <form method="POST" action="{{ route('admin.services.payment-links.import', [$tenant, $link['id']]) }}" style="display:inline">
                                    @csrf
                                    <button type="submit" class="btn">{{ __('Importa e pubblica') }}</button>
                                </form>
                            @endif
                            <form method="POST" action="{{ route('admin.services.payment-links.deactivate', [$tenant, $link['id']]) }}"
                                  onsubmit="return confirm({{ \Illuminate\Support\Js::from(__('Disattivare questo link di pagamento?')) }})" style="display:inline">
                                @csrf
                                <button type="submit" class="btn btn-danger">{{ __('Disattiva') }}</button>
                            </form>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif
</div>
@endsection
