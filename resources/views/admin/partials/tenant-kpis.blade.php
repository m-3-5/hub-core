{{-- Indicatori «a colpo d'occhio» di un'attività. Richiede $tenant e $s (App\Support\TenantOverview::summaries). --}}
@php
    $money = fn (int $c) => \App\Support\TenantOverview::money($c);
    $isPrivate = ($tenant->type ?: 'azienda') === 'privato';
@endphp
<div class="kpis">
    <a class="kpi {{ $s['promos_active'] > 0 ? 'good' : '' }}" href="{{ route('admin.promos.index', $tenant) }}">
        <span class="i">@include('layouts.partials.icon', ['name' => 'promo', 'size' => 18])</span><span class="n">{{ $s['promos_active'] }}</span>
        <span class="l">{{ __('Promo attive') }}{{ $s['promos_draft'] > 0 ? ' · '.__(':n in bozza', ['n' => $s['promos_draft']]) : '' }}</span>
    </a>

    @unless ($isPrivate)
        <a class="kpi {{ $s['services'] > 0 ? 'good' : '' }}" href="{{ route('admin.services.index', $tenant) }}">
            <span class="i">@include('layouts.partials.icon', ['name' => 'services', 'size' => 18])</span><span class="n">{{ $s['services'] }}</span><span class="l">{{ __('Servizi') }}</span>
        </a>
        <a class="kpi {{ $s['products'] > 0 ? 'good' : '' }}" href="{{ route('admin.products.index', $tenant) }}">
            <span class="i">@include('layouts.partials.icon', ['name' => 'products', 'size' => 18])</span><span class="n">{{ $s['products'] }}</span><span class="l">{{ __('Prodotti') }}</span>
        </a>
    @endunless

    @if ($isPrivate || $s['ads_published'] > 0 || $s['ads_sold'] > 0)
        <a class="kpi {{ $s['ads_published'] > 0 ? 'good' : '' }}" href="{{ route('admin.classifieds.index', $tenant) }}">
            <span class="i">@include('layouts.partials.icon', ['name' => 'classifieds', 'size' => 18])</span><span class="n">{{ $s['ads_published'] }}</span>
            <span class="l">{{ __('Annunci online') }}{{ $s['ads_sold'] > 0 ? ' · '.__(':n venduti', ['n' => $s['ads_sold']]) : '' }}</span>
        </a>
    @endif

    @if (! $isPrivate || $s['orders_count'] > 0)
        <a class="kpi" href="{{ route('admin.orders.index', $tenant) }}">
            <span class="i">@include('layouts.partials.icon', ['name' => 'orders', 'size' => 18])</span><span class="n">{{ $s['orders_count'] }}</span>
            <span class="l">{{ __('Ordini pagati') }}{{ $s['orders_total_cents'] > 0 ? ' · '.$money($s['orders_total_cents']) : '' }}</span>
        </a>
    @endif

    @if ($s['held_cents'] > 0)
        <a class="kpi" href="{{ route('admin.orders.index', $tenant) }}">
            <span class="i">@include('layouts.partials.icon', ['name' => 'shield', 'size' => 18])</span><span class="n">{{ $money($s['held_cents']) }}</span><span class="l">{{ __('Trattenuti fino alla consegna') }}</span>
        </a>
    @endif

    @if ($s['frozen_count'] > 0)
        <a class="kpi alert" href="{{ route('admin.orders.index', $tenant) }}">
            <span class="i">@include('layouts.partials.icon', ['name' => 'bell', 'size' => 18])</span><span class="n">{{ $s['frozen_count'] }}</span><span class="l">{{ $s['frozen_count'] === 1 ? __('Pagamento bloccato da un problema') : __('Pagamenti bloccati da un problema') }}</span>
        </a>
    @endif

    <a class="kpi {{ $s['messages_new'] > 0 ? 'alert' : '' }}" href="{{ route('admin.customer-tickets.index', $tenant) }}">
        <span class="i">@include('layouts.partials.icon', ['name' => 'messages', 'size' => 18])</span><span class="n">{{ $s['messages_new'] }}</span><span class="l">{{ $s['messages_new'] === 1 ? __('Messaggio nuovo') : __('Messaggi nuovi') }}</span>
    </a>
</div>
