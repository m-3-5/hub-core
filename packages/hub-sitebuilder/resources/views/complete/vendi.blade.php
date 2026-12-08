@extends('hub-sitebuilder::complete._page')
@section('title', __('Prodotti e servizi in vendita'))
@php
    $C = \M35\HubSitebuilder\Services\SiteCompletion::class;
    $rate = class_exists(\M35\HubPayments\Support\TenantCommission::class) ? \M35\HubPayments\Support\TenantCommission::protectedRateLabel() : null;
@endphp
@push('head')
<style>
    .vd-big { display: grid; gap: 12px; margin: 0 0 18px; }
    .vd-big a { display: flex; align-items: center; gap: 16px; min-height: 92px; padding: 14px 16px; border-radius: 22px; background: var(--c); color: #fff; text-decoration: none; box-shadow: 0 10px 24px rgba(99,102,241,.28); }
    .vd-big a span { font-size: 2.2rem; }
    .vd-big a b { display: block; font-size: 1.2rem; }
    .vd-big a small { opacity: .9; }
    .vd-price { background: #fff4d6; color: #7a4d00; border-radius: 16px; padding: 12px 14px; font-weight: 700; margin: 0 0 18px; }
    .vd-pay { border: 2px solid var(--line); border-radius: 20px; padding: 14px 16px; }
    .vd-pay h2 { font-size: 1.1rem; margin: 0 0 8px; }
    .vd-pay ul { list-style: none; margin: 0 0 12px; padding: 0; display: grid; gap: 8px; }
    .vd-pay li { display: flex; gap: 10px; }
    .vd-pay li span { font-size: 1.4rem; }
    .vd-ok { color: #166534; font-weight: 800; }
    @media (prefers-color-scheme: dark) { .vd-price { background: #3a2f12; color: #fcd57a; } }
</style>
@endpush
@section('content')
    <h1>{{ __('Cosa vuoi vendere?') }}</h1>
    <p class="qs-sub">{{ __('Compare sul sito con il prezzo.') }}</p>

    <div class="vd-big">
        <a href="{{ route('admin.wizard.show', [$tenant, 'product']) }}"><span aria-hidden="true">📦</span><div><b>{{ __('Un prodotto') }}</b><small>{{ __('Una cosa che vendi') }}</small></div></a>
        <a href="{{ route('admin.wizard.show', [$tenant, 'service']) }}"><span aria-hidden="true">💇</span><div><b>{{ __('Un servizio') }}</b><small>{{ __('Un lavoro, una visita, un trattamento') }}</small></div></a>
    </div>

    @if ($price = $C::price($tenant, 'product'))
        <div class="vd-price">💶 {{ __('Costo: :prezzo. Paghi solo quello che pubblichi, dal tuo credito.', ['prezzo' => $price]) }}</div>
    @endif

    <section class="vd-pay">
        <h2>{{ __('Come ti pagano i clienti?') }} @if ($C::hasPayout($tenant))<span class="vd-ok">✓</span>@endif</h2>
        <ul>
            <li><span aria-hidden="true">🛡️</span><div><b>{{ __('Paghiamo noi per te') }}</b><br><small>{{ $rate ? __('Carta o Klarna. Ricevi i soldi dopo la consegna, meno Stripe e :trattenuta.', ['trattenuta' => $rate]) : __('Carta o Klarna. Ricevi i soldi dopo la consegna.') }}</small></div></li>
            <li><span aria-hidden="true">💳</span><div><b>{{ __('Sul tuo conto Stripe') }}</b><br><small>{{ __('I soldi arrivano subito a te. Nessuna trattenuta nostra.') }}</small></div></li>
        </ul>
        <a class="qs-btn qs-btn--light" href="{{ route('admin.payout.setup', $tenant) }}">{{ $C::hasPayout($tenant) ? __('Cambia come ti pagano') : __('Scegli come ti pagano') }}</a>
        <details class="cs-more">
            <summary>{{ __('Scopri di più') }}</summary>
            <p>{{ __('Puoi creare prodotti e servizi anche prima: finché non scegli, sul sito c\'è «Chiedi info».') }}</p>
            <p>{!! __('Tutti i costi sono nelle <a href=":link" target="_blank">condizioni economiche</a>.', ['link' => e(route('terms.economic'))]) !!}</p>
        </details>
    </section>
@endsection
