@extends('hub-sitebuilder::complete._page')
@section('title', __('Marchi che tratti'))
@php
    $disk = \Illuminate\Support\Facades\Storage::disk('public');
    $logos = (array) ($answers['brand_logos'] ?? []);
    $rows = collect(old('brand') ? collect(old('brand'))->pluck('name')->filter()->all() : ($answers['brands'] ?? []))->values();
    if ($rows->isEmpty()) { $rows = collect(['']); }
@endphp
@push('head')
<style>
    .br-row { display: flex; align-items: center; gap: 10px; margin: 0 0 10px; }
    .br-logo { flex: none; width: 60px; height: 60px; border-radius: 14px; border: 2px dashed var(--line); background: var(--card); display: grid; place-items: center; font-size: 1.5rem; overflow: hidden; cursor: pointer; position: relative; }
    .br-logo img { width: 100%; height: 100%; object-fit: contain; background: #fff; }
    .br-logo input { position: absolute; opacity: 0; width: 1px; height: 1px; }
    .br-row input[type=text] { flex: 1; min-width: 0; font: inherit; font-size: 1.1rem; padding: 14px; border: 2px solid var(--line); border-radius: 16px; background: var(--paper); color: var(--ink); }
    .br-x { flex: none; width: 44px; height: 44px; border: 0; border-radius: 12px; background: var(--card); color: var(--muted); font-size: 1.2rem; cursor: pointer; }
</style>
@endpush
@section('content')
    <span class="cs-free">{{ __('Gratis') }}</span>
    <h1>{{ __('Marchi che tratti') }}</h1>
    <p class="qs-sub">{{ __('Scrivi il nome. Il logo è facoltativo: tocca il riquadro per fare una foto.') }}</p>

    <form method="POST" action="{{ $action }}" enctype="multipart/form-data" id="cs-form" data-busy="{{ __('Controllo…') }}">
        @csrf
        <div id="rows">
            @foreach ($rows as $i => $name)
                @php($logo = $logos[\Illuminate\Support\Str::lower($name)] ?? null)
                <div class="br-row">
                    <label class="br-logo" title="{{ __('Logo del marchio') }}">
                        <input type="file" name="brand[{{ $i }}][logo]" accept="image/*" data-logo>
                        <span>@if ($logo)<img src="{{ $disk->url($logo) }}" alt="">@else 🏷️ @endif</span>
                    </label>
                    @if ($logo)<input type="hidden" name="brand[{{ $i }}][keep]" value="{{ $logo }}">@endif
                    <input type="text" name="brand[{{ $i }}][name]" maxlength="40" value="{{ $name }}" placeholder="{{ __('Es. Bticino') }}" aria-label="{{ __('Nome del marchio') }}">
                    <button type="button" class="br-x" aria-label="{{ __('Togli') }}" data-del>✕</button>
                </div>
            @endforeach
        </div>
        <button type="button" class="qs-btn qs-btn--light" id="br-add">＋ {{ __('Aggiungi un marchio') }}</button>
        <details class="cs-more">
            <summary>{{ __('Scopri di più') }}</summary>
            <p>{{ __('Metti solo i marchi che vendi o usi davvero. Controlliamo nomi e loghi: niente immagini non adatte a un sito serio.') }}</p>
            <p>{{ __('Al massimo :n loghi.', ['n' => \M35\HubSitebuilder\Services\SiteCompletion::MAX_BRAND_LOGOS]) }}</p>
        </details>
    </form>
    <template id="br-tpl">
        <div class="br-row">
            <label class="br-logo" title="{{ __('Logo del marchio') }}"><input type="file" accept="image/*" data-logo><span>🏷️</span></label>
            <input type="text" maxlength="40" placeholder="{{ __('Es. Bticino') }}" aria-label="{{ __('Nome del marchio') }}">
            <button type="button" class="br-x" aria-label="{{ __('Togli') }}" data-del>✕</button>
        </div>
    </template>
@endsection
@section('bar')
    <div class="qs-bar"><button class="qs-btn" type="submit" form="cs-form">{{ __('Salva') }}</button></div>
@endsection
@push('scripts')
<script>
    const rows = document.getElementById('rows');
    let next = {{ $rows->count() }};
    document.getElementById('br-add').addEventListener('click', () => {
        const row = document.getElementById('br-tpl').content.firstElementChild.cloneNode(true);
        row.querySelector('[data-logo]').name = 'brand[' + next + '][logo]';
        row.querySelector('input[type=text]').name = 'brand[' + next + '][name]';
        next++;
        rows.appendChild(row);
        row.querySelector('input[type=text]').focus();
    });
    rows.addEventListener('click', e => {
        if (e.target.matches('[data-del]')) e.target.closest('.br-row').remove();
    });
    rows.addEventListener('change', async e => {
        if (!e.target.matches('[data-logo]')) return;
        const [f] = await csShrink(e.target, 1);
        if (f) e.target.nextElementSibling.innerHTML = '<img src="' + URL.createObjectURL(f) + '" alt="">';
    });
</script>
@endpush
