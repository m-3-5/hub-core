@extends('layouts.admin')

@section('title', __('Promozioni — :nome', ['nome' => $tenant->name]))

@section('content')
<div class="card">
    <div class="ph-row">
        <div>
            <h1>{{ __('Promozioni — :primo', ['primo' => $tenant->name]) }}</h1>
        </div>
        <div class="ph-act">
            <div class="chips">{!! __('<a class="btn btn-secondary" href=":primo" target="_blank">Vedi archivio pubblico ↗</a> <a class="btn btn-secondary" href=":secondo">← Home</a>', ['primo' => e(route('promo.archive', $tenant)), 'secondo' => e(route('app.home', $tenant))]) !!}</div>
            <div class="fab-bar">{!! __('<a class="btn" href=":primo">+ Nuova promo</a>', ['primo' => e(route('admin.wizard.show', [$tenant, 'promo']))]) !!}</div>
        </div>
    </div>

    @if ($toApprove->isNotEmpty())
        <style>
            .appr { display: grid; grid-template-columns: repeat(auto-fill, minmax(280px, 1fr)); gap: 14px; }
            .appr__card { border: 2px solid #f59e0b; background: #fffbeb; border-radius: 16px; padding: 12px; display: flex; flex-direction: column; gap: 10px; }
            .appr__top { display: flex; gap: 12px; align-items: flex-start; }
            .appr__top img { width: 84px; height: 84px; object-fit: cover; border-radius: 12px; flex: none; background: #fff; }
            .appr__top h3 { font-size: 1rem; margin: 0 0 4px; }
            .appr__tag { display: inline-block; background: #1877F2; color: #fff; font-size: .72rem; font-weight: 700; border-radius: 999px; padding: 2px 10px; }
            .appr__top p { font-size: .85rem; color: #6b6b7b; margin: 4px 0 0; }
            .appr__btns { display: flex; flex-wrap: wrap; gap: 8px; }
            .appr__btns form { margin: 0; }
            .appr__btns .btn { min-height: 48px; display: inline-flex; align-items: center; justify-content: center; }
        </style>
        <h2 style="font-size:1.1rem;margin:20px 0 12px;color:#b45309">{{ __('Da approvare (:primo)', ['primo' => $toApprove->count()]) }}</h2>
        <div class="appr">
            @foreach ($toApprove as $promo)
                <article class="appr__card">
                    <div class="appr__top">
                        @if ($promo->imageUrl())<img src="{{ $promo->imageUrl() }}" alt="" loading="lazy">@endif
                        <div>
                            <span class="appr__tag">{{ $promo->importedFromLabel() }}</span>
                            <h3><a href="{{ route('admin.promos.show', [$tenant, $promo]) }}">{{ $promo->title }}</a></h3>
                            @if ($promo->sourceUrl())<p>{!! __('<a href=":primo" target="_blank" rel="noopener">Vedi il post originale ↗</a>', ['primo' => e($promo->sourceUrl())]) !!}</p>@endif
                            <p>{{ $promo->ends_at ? __('Scade il :data', ['data' => $promo->ends_at->format('d/m/Y')]) : __('Se approvata, vale un mese') }}</p>
                        </div>
                    </div>
                    <div class="appr__btns">
                        <form method="POST" action="{{ route('admin.promos.publish', [$tenant, $promo]) }}" data-conferma="{{ \App\Support\PayPerUse::conferma($tenant, 'promo', $promo->id) }}">@csrf<button type="submit" class="btn">{{ __('Approva e pubblica') }}</button></form>
                        <a class="btn btn-secondary" href="{{ route('admin.promos.edit', [$tenant, $promo]) }}">{{ __('Modifica') }}</a>
                        <form method="POST" action="{{ route('admin.promos.destroy', [$tenant, $promo]) }}" onsubmit="return confirm('Scartare questa promo? Lo stesso post non tornerà.')">@csrf @method('DELETE')<button type="submit" class="btn btn-danger">{{ __('Elimina') }}</button></form>
                    </div>
                </article>
            @endforeach
        </div>
    @endif

    <h2 style="font-size:1.1rem;margin:20px 0 12px;color:#4f46e5">{{ __('Attive (:primo)', ['primo' => $active->count()]) }}</h2>
    <div class="mgrid">
        @foreach ($active as $promo)
            @include('layouts.partials.media-card', [
                'title' => $promo->title,
                'href' => route('admin.promos.show', [$tenant, $promo]),
                'image' => $promo->imageUrl(),
                'meta' => $promo->expiryLabel(),
                'badge' => 'Attiva',
                'tone' => 'ok',
                'editUrl' => route('admin.promos.edit', [$tenant, $promo]),
                'deleteUrl' => route('admin.promos.destroy', [$tenant, $promo]),
                'deleteConfirm' => 'Eliminare la promo «'.$promo->title.'»? Sparirà anche dal sito.',
                'openUrl' => route('promo.show', [$tenant, $promo]),
            ])
        @endforeach
        <div class="mcard mcard--new"><a href="{{ route('admin.wizard.show', [$tenant, 'promo']) }}"><span>{!! __('<b>＋</b>Nuova promo') !!}</span></a></div>
    </div>

    @if ($expired->isNotEmpty())
        <h2 style="font-size:1.1rem;margin:20px 0 12px;color:#64748b">{{ __('Archivio scadute (:primo)', ['primo' => $expired->count()]) }}</h2>
        <div class="mgrid">
            @foreach ($expired as $promo)
                @include('layouts.partials.media-card', [
                    'title' => $promo->title,
                    'href' => route('admin.promos.show', [$tenant, $promo]),
                    'image' => $promo->imageUrl(),
                    'meta' => $promo->expiryLabel(),
                    'badge' => 'Scaduta',
                    'tone' => 'off',
                    'muted' => true,
                    'editUrl' => route('admin.promos.edit', [$tenant, $promo]),
                    'deleteUrl' => route('admin.promos.destroy', [$tenant, $promo]),
                    'deleteConfirm' => 'Eliminare la promo scaduta «'.$promo->title.'»?',
                    'openUrl' => route('promo.show', [$tenant, $promo]),
                ])
            @endforeach
        </div>
    @endif

    @if ($drafts->isNotEmpty())
        <h2 style="font-size:1.1rem;margin:20px 0 12px">{{ __('Bozze (:primo)', ['primo' => $drafts->count()]) }}</h2>
        <div class="mgrid">
            @foreach ($drafts as $promo)
                @include('layouts.partials.media-card', [
                    'title' => $promo->title,
                    'href' => route('admin.promos.show', [$tenant, $promo]),
                    'image' => $promo->imageUrl(),
                    'meta' => __('Non ancora pubblicata'),
                    'badge' => 'Bozza',
                    'tone' => 'warn',
                    'editUrl' => route('admin.promos.edit', [$tenant, $promo]),
                    'deleteUrl' => route('admin.promos.destroy', [$tenant, $promo]),
                    'deleteConfirm' => 'Eliminare la bozza «'.$promo->title.'»?',
                ])
            @endforeach
        </div>
    @endif
</div>
@endsection
