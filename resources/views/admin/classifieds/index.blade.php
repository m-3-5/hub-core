@extends('layouts.admin')

@section('title', __('Annunci — :nome', ['nome' => $tenant->name]))

@section('content')
<div class="card">
    <div class="ph-row" style="align-items:center;margin-bottom:8px">
        <h1 style="margin:0">{{ __('Annunci — :primo', ['primo' => $tenant->name]) }}</h1>
        <div class="ph-act">
            <div class="chips">{!! __('<a href=":primo" target="_blank" class="btn btn-secondary">Vedi bacheca pubblica ↗</a> <a href=":secondo" class="btn btn-secondary">← Home</a>', ['primo' => e(route('classifieds.tenant-board', $tenant)), 'secondo' => e(route('app.home', $tenant))]) !!}</div>
            <div class="fab-bar">{!! __('<a href=":primo" class="btn">+ Nuovo annuncio</a>', ['primo' => e(route('admin.classifieds.create', $tenant))]) !!}</div>
        </div>
    </div>

    @if (\M35\HubPayments\Services\StripeConnectService::isAvailable())
        @include('hub-payments::admin.services._connect-card', ['tenant' => $tenant])
        <p style="margin:-8px 0 20px">{!! __('<a href=":primo">🧾 Ordini e pagamenti ricevuti →</a>', ['primo' => e(route('admin.orders.index', $tenant))]) !!}</p>
    @endif

    @if (session('success'))
        <div style="background:#e8f5e9;color:#1b5e20;border-radius:10px;padding:10px 14px;margin-bottom:16px;word-break:break-all">{{ session('success') }}</div>
    @endif

    <div class="mgrid">
        @foreach ($ads as $ad)
            @include('layouts.partials.media-card', [
                'title' => $ad->title,
                'href' => route('admin.classifieds.edit', [$tenant, $ad]),
                'image' => $ad->coverUrl(),
                'meta' => collect([$ad->categoryLabel(), $ad->zone, $ad->priceLabel()])->filter()->implode(' · '),
                'badge' => $ad->isSold() ? __('Venduto') : ($ad->isPublished() ? __('Pubblicato') : __('Bozza')),
                'tone' => $ad->isSold() ? 'ok' : ($ad->isPublished() ? 'ok' : 'warn'),
                'editUrl' => route('admin.classifieds.edit', [$tenant, $ad]),
                'deleteUrl' => route('admin.classifieds.destroy', [$tenant, $ad]),
                'deleteConfirm' => __('Eliminare l\'annuncio «:titolo»?', ['titolo' => $ad->title]),
                'openUrl' => $ad->isPublished() ? $ad->publicUrl() : null,
                'actionUrl' => $ad->isPublished() ? route('admin.classifieds.unpublish', [$tenant, $ad]) : route('admin.classifieds.publish', [$tenant, $ad]),
                'actionLabel' => $ad->isPublished() ? __('Ritira dal sito') : __('Pubblica'),
            ])
        @endforeach
        <div class="mcard mcard--new"><a href="{{ route('admin.classifieds.create', $tenant) }}"><span>{!! __('<b>＋</b>Nuovo annuncio') !!}</span></a></div>
    </div>
</div>
@endsection
