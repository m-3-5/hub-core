@extends('layouts.app')

@section('title', __('Home'))

@section('content')
@php
    $typeLabels = ['azienda' => __('Azienda'), 'privato' => __('Privato'), 'ente' => __('Ente')];
    $tenantType = $tenant->type ?: 'azienda';
    $ownModules = collect($hubModules)->filter(fn ($m) => $m['fits_type']); // usato da Max (max-assistant)
    $logo = app(\App\Services\TenantBrandManager::class)->logoUrl($tenant);
    $todo = [];
    if (($overview['messages_new'] ?? 0) > 0) $todo[] = ['messages', $overview['messages_new'] === 1 ? __('1 messaggio nuovo') : __(':n messaggi nuovi', ['n' => $overview['messages_new']]), __('Rispondi ai tuoi clienti'), route('admin.customer-tickets.index', $tenant), '#e65100'];
    if (($overview['promos_draft'] ?? 0) > 0) $todo[] = ['promo', $overview['promos_draft'] === 1 ? __('1 promo in bozza') : __(':n promo in bozza', ['n' => $overview['promos_draft']]), __('Rivedile e pubblicale'), route('admin.promos.index', $tenant), '#8b5cf6'];
    $daRispondere = \App\Models\Prenotazione::where('tenant_id', $tenant->id)->where('stato', 'in_attesa')->count();
    if ($daRispondere > 0) $todo[] = ['orders', $daRispondere === 1 ? __('1 prenotazione da rispondere') : __(':n prenotazioni da rispondere', ['n' => $daRispondere]), __('Un cliente vuole comprare da voi'), route('magazzino.prenotazioni', $tenant), '#0f766e'];
    $daRiordinare = \App\Models\ProdottoMagazzino::query()->where('tenant_id', $tenant->id)->daRiordinare()->count();
    if ($daRiordinare > 0) $todo[] = ['products', $daRiordinare === 1 ? __('1 prodotto da riordinare') : __(':n prodotti da riordinare', ['n' => $daRiordinare]), __('Sotto la scorta minima'), route('magazzino.index', [$tenant, 'filtro' => 'riordinare']), '#0f766e'];
    if (($overview['frozen_count'] ?? 0) > 0) $todo[] = ['shield', $overview['frozen_count'] === 1 ? __('1 pagamento bloccato') : __(':n pagamenti bloccati', ['n' => $overview['frozen_count']]), __('C\'è un problema da risolvere'), route('admin.orders.index', $tenant), '#dc2626'];
@endphp

<header class="ah-top">
    @php($avatarHtml = '<span class="ah-av" style="--av: '.e($tenant->primary_color ?: '#6366f1').'">'.($logo ? '<img src="'.e($logo).'" alt="">' : e(mb_strtoupper(mb_substr($tenant->name, 0, 1)))).'</span>')
    {{-- Cerchio dei token di Junior intorno all'avatar (Max 21/12/2026) --}}
    @include('layouts.partials.cerchio-token', ['avatar' => $avatarHtml, 'misura' => 'grande'])
    <div class="ah-top__t">
        <h1>{{ $tenant->name }}</h1>
        <p>{{ $typeLabels[$tenantType] ?? __('Azienda') }} · {{ __('Cosa vuoi fare oggi?') }}</p>
    </div>
    <div class="app-actions only-mobile">
        @include('layouts.partials.lingue', ['tipo' => 'menu'])
        @include('layouts.partials.campanella')
        <a class="btn btn-ghost" href="{{ route('admin.customer-tickets.index', $tenant) }}">{{ __('Messaggi clienti') }}
            @if ($newCustomerTicketsCount)<span class="ah-pill">{{ $newCustomerTicketsCount }}</span>@endif
        </a>
        {{-- Con Max Junior attivo (consenso + token) c'è solo lui; altrimenti l'aiuto automatico (Max 19/12/2026) --}}
        @if ($tenant instanceof \App\Models\Tenant && \App\Support\MaxJuniorStato::per($tenant)['stato'] === 'attivo')
            <button type="button" class="btn btn-ghost ah-aiuto" data-mj-crea aria-label="{{ __('Crea con Max Junior') }}">✨ {{ __('Max Junior') }}</button>
        @else
            <button type="button" class="btn btn-ghost ah-aiuto" data-max-open aria-label="{{ __('Apri aiuto e assistenza') }}">❓ {{ __('Aiuto') }}</button>
        @endif
        {{-- Collaudo 19/12/2026: a 320-360 px Profilo ed Esci finivano fuori schermo; ora stanno in «Altro» --}}
        <button type="button" class="btn btn-ghost" aria-expanded="false" aria-controls="ah-altro"
            onclick="var m=document.getElementById('ah-altro');m.hidden=!m.hidden;this.setAttribute('aria-expanded',String(!m.hidden))">⋯ {{ __('Altro') }}</button>
    </div>
    <div id="ah-altro" class="ah-altro only-mobile" hidden>
        <a class="btn btn-ghost" href="{{ route('admin.profile.edit', $tenant) }}">👤 {{ __('Profilo') }}</a>
        @if (auth()->user()->isSuperAdmin())
            <a class="btn btn-ghost" href="{{ route('app.index') }}">🏪 {{ __('Attività') }}</a>
            <a class="btn btn-ghost" href="{{ route('admin.dashboard') }}">🛠️ Admin</a>
        @endif
        <form method="POST" action="{{ route('admin.logout') }}">
            @csrf
            <button type="submit" class="btn btn-ghost">🚪 {{ __('Esci') }}</button>
        </form>
    </div>
    <style>
        .ah-top .app-actions { flex-wrap: wrap; overflow: visible; margin: 0; width: 100%; padding: 0; }
        .ah-altro { flex-basis: 100%; display: grid; grid-template-columns: 1fr 1fr; gap: 8px; margin-top: 4px; }
        .ah-altro[hidden] { display: none; }
        .ah-altro .btn, .ah-altro form, .ah-altro form .btn { width: 100%; min-height: 48px; justify-content: center; }
    </style>
</header>

@include('app.partials.home-max-junior', ['daFare' => count($todo)])

@include('layouts.partials.install-app')

@if ($showSite)
    @include('app.partials.site-hero', ['siteUrl' => $siteUrl, 'hasSite' => $hasSite, 'launchEur' => $launchEur])
@endif

@if ($credit)
<section class="ah-sec" id="credito">
    <div class="ah-todo">
        <a class="ah-todo__i" href="{{ route('admin.credit.show', $tenant) }}" style="--c: {{ $credit['low'] ? '#dc2626' : '#16a34a' }}">
            <span class="ah-ic">@include('layouts.partials.icon', ['name' => 'card', 'size' => 21])</span>
            <span><b>{{ __('Il tuo credito: :credito', ['credito' => \App\Support\PayPerUse::euro($credit['cents'])]) }}</b><small>{{ $credit['sub'] }}</small></span>
            <span class="ah-go">@include('layouts.partials.icon', ['name' => 'arrow', 'size' => 18])</span>
        </a>
    </div>
</section>
@endif

@if (! empty($todo))
<section class="ah-sec">
    <h2 class="ah-h">{{ __('Da fare adesso') }}</h2>
    <div class="ah-todo ah-todo--mj">
        @foreach ($todo as $t)
            <a class="ah-todo__i" href="{{ $t[3] }}" style="--c: {{ $t[4] }}">
                <span class="ah-ic">@include('layouts.partials.icon', ['name' => $t[0], 'size' => 21])</span>
                <span><b>{{ $t[1] }}</b><small>{{ $t[2] }}</small></span>
                <span class="ah-go">@include('layouts.partials.icon', ['name' => 'arrow', 'size' => 18])</span>
            </a>
        @endforeach
    </div>
</section>
@endif

<section class="ah-sec">
    <h2 class="ah-h">{{ __('Cosa vuoi fare?') }}</h2>
    @include('app.partials.service-grid', ['tiles' => $tiles])
</section>

<section class="ah-sec">
    <h2 class="ah-h">{{ __('Il tuo lavoro in breve') }}</h2>
    @include('admin.partials.tenant-kpis', ['tenant' => $tenant, 's' => $overview])
</section>

@if ($recentPromos->isNotEmpty() || $archivedPromos->isNotEmpty())
<section class="ah-sec">
    <div class="ah-row">
        <h2 class="ah-h">{{ __('Promozioni') }}</h2>
        <span class="ah-links"><a href="{{ route('admin.promos.index', $tenant) }}">{{ __('Gestisci') }}</a><a href="{{ route('promo.archive', $tenant) }}" target="_blank" rel="noopener">{{ __('Archivio pubblico') }} ↗</a></span>
    </div>
    <div class="ah-scroll">
        @foreach ($recentPromos as $promo)
            <a href="{{ route('admin.promos.show', [$tenant, $promo]) }}" class="ah-card">
                <span class="ui-media">@if ($promo->imageUrl())<img src="{{ $promo->imageUrl() }}" alt="{{ $promo->title }}" loading="lazy">@else<span class="ui-media__ph">@include('layouts.partials.icon', ['name' => 'promo', 'size' => 28])</span>@endif</span>
                <b>{{ $promo->title }}</b><small>{{ $promo->expiryLabel() ?? __('Attiva') }}</small>
            </a>
        @endforeach
        @foreach ($archivedPromos as $promo)
            <a href="{{ route('admin.promos.show', [$tenant, $promo]) }}" class="ah-card ah-card--off">
                <span class="ui-media">@if ($promo->imageUrl())<img src="{{ $promo->imageUrl() }}" alt="{{ $promo->title }}" loading="lazy">@else<span class="ui-media__ph">@include('layouts.partials.icon', ['name' => 'promo', 'size' => 28])</span>@endif<span class="ah-badge">{{ __('Scaduta') }}</span></span>
                <b>{{ $promo->title }}</b><small>{{ $promo->expiryLabel() }}</small>
            </a>
        @endforeach
    </div>
</section>
@endif

@if ($recentServices->isNotEmpty())
<section class="ah-sec">
    <div class="ah-row">
        <h2 class="ah-h">{{ __('I tuoi servizi') }}</h2>
        <span class="ah-links"><a href="{{ route('admin.services.index', $tenant) }}">{{ __('Gestisci') }}</a></span>
    </div>
    <div class="ah-scroll">
        @foreach ($recentServices as $service)
            <a href="{{ route('admin.services.show', [$tenant, $service]) }}" class="ah-card">
                <span class="ui-media">@if ($service->coverImageUrl())<img src="{{ $service->coverImageUrl() }}" alt="{{ $service->title }}" loading="lazy">@else<span class="ui-media__ph">@include('layouts.partials.icon', ['name' => 'services', 'size' => 28])</span>@endif</span>
                <b>{{ $service->title }}</b><small>{{ $service->amountEuros() }} €</small>
            </a>
        @endforeach
    </div>
</section>
@endif

@if (! ($tenant instanceof \App\Models\Tenant && \App\Support\MaxJuniorStato::per($tenant)['stato'] === 'attivo'))
@include('app.partials.max-assistant')
@endif
@include('app.partials.module-request-modal')
@endsection
