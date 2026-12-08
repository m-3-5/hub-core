@extends('hub-sitebuilder::complete._page')
@section('title', __('Foto e logo'))
@php($disk = \Illuminate\Support\Facades\Storage::disk('public'))
@push('head')
<style>
    .cs-thumbs { display: grid; grid-template-columns: repeat(3, 1fr); gap: 8px; margin: 0 0 14px; }
    .cs-thumb { position: relative; display: block; cursor: pointer; }
    .cs-thumb img { width: 100%; aspect-ratio: 1; object-fit: cover; border-radius: 14px; display: block; }
    .cs-thumb input { position: absolute; opacity: 0; }
    .cs-thumb i { position: absolute; top: 6px; right: 6px; width: 32px; height: 32px; border-radius: 50%; background: rgba(0,0,0,.6); color: #fff; display: grid; place-items: center; font-style: normal; font-weight: 900; }
    .cs-thumb:has(input:not(:checked)) img { opacity: .25; filter: grayscale(1); }
    .cs-thumb:has(input:not(:checked)) i { background: var(--c); }
    .cs-thumb.new i { background: #16a34a; }
</style>
@endpush
@section('content')
    <span class="cs-free">{{ __('Gratis') }}</span>
    <h1>{{ __('Foto e logo') }}</h1>
    <p class="qs-sub">{{ __('I testi del sito restano uguali.') }}</p>

    <form method="POST" action="{{ $action }}" enctype="multipart/form-data" id="cs-form" data-busy="{{ __('Controllo le foto…') }}">
        @csrf
        <label class="cs-pick">
            <input type="file" name="logo" id="in-logo" accept="image/*">
            <span class="ico" id="logo-prev">@if (! empty($media['logo']))<img src="{{ $disk->url($media['logo']) }}" alt="">@else 🏷️ @endif</span>
            <span><b>{{ ! empty($media['logo']) ? __('Cambia il logo') : __('Scegli il logo') }}</b><small>{{ __('Il sito prende i suoi colori') }}</small></span>
        </label>

        <label class="cs-pick">
            <input type="file" name="photos[]" id="in-photos" accept="image/*" multiple>
            <span class="ico">➕</span>
            <span><b>{{ __('Aggiungi foto') }}</b><small id="photos-note">{{ __('Fino a 6 in tutto: locale, lavori, prodotti') }}</small></span>
        </label>

        <div class="cs-thumbs" id="thumbs">
            @foreach ($media['photos'] ?? [] as $p)
                <label class="cs-thumb" title="{{ __('Tocca per togliere') }}"><input type="checkbox" name="keep[]" value="{{ $p }}" checked><img src="{{ $disk->url($p) }}" alt=""><i>✕</i></label>
            @endforeach
        </div>
        @if (count($media['photos'] ?? []))<p class="qs-note" style="text-align:left">{{ __('Tocca una foto per toglierla.') }}</p>@endif
        <p class="qs-err" id="err-six" role="alert" hidden>{{ __('Al massimo 6 foto: togline qualcuna.') }}</p>
    </form>
@endsection
@section('bar')
    <div class="qs-bar"><button class="qs-btn" type="submit" form="cs-form" id="cs-save">{{ __('Salva') }}</button></div>
@endsection
@push('scripts')
<script>
    const TXT = {{ \Illuminate\Support\Js::from(['chosen' => __(':n foto nuove'), 'six' => __('Al massimo 6 foto: togline qualcuna.')]) }};
    const thumbs = document.getElementById('thumbs');
    const kept = () => thumbs.querySelectorAll('[name="keep[]"]:checked').length;
    const tooMany = () => {
        const n = kept() + document.getElementById('in-photos').files.length;
        document.getElementById('err-six').hidden = n <= 6;
        document.getElementById('cs-save').disabled = n > 6;
    };
    document.getElementById('in-logo').addEventListener('change', async e => {
        const [f] = await csShrink(e.target, 1);
        if (f) document.getElementById('logo-prev').innerHTML = '<img src="' + URL.createObjectURL(f) + '" alt="">';
    });
    document.getElementById('in-photos').addEventListener('change', async e => {
        const files = await csShrink(e.target, 6);
        thumbs.querySelectorAll('.new').forEach(n => n.remove());
        files.forEach(f => {
            const l = document.createElement('span'); l.className = 'cs-thumb new';
            l.innerHTML = '<img alt=""><i>＋</i>'; l.querySelector('img').src = URL.createObjectURL(f);
            thumbs.appendChild(l);
        });
        document.getElementById('photos-note').textContent = TXT.chosen.replace(':n', files.length);
        tooMany();
    });
    thumbs.addEventListener('change', tooMany);
</script>
@endpush
