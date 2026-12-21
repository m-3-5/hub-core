@extends('layouts.admin')

@section('title', $scheda['titolo'])

{{--
    Anteprima grande di una bozza di Junior (Max 21/12/2026): si apre toccando la scheda in chat.
    Video con play o immagine, il sito com'è con la bozza, prima/dopo, e in basso Approva / Rifiuta / Modifica.
    Se un file non carica lo dice chiaro e c'è «Riprova».
--}}
@section('content')
@php
    $media = $scheda['media'];
    $sito = in_array($a->tipo, ['sito', 'sito_modifica'], true);
    $sitoOk = $sito && $oggetto && filled(\App\Support\Operatore\BozzaAnteprima::sitoInAnteprima($a)?->answers['tagline'] ?? null);
    $promo = $oggetto instanceof \App\Models\Promo ? $oggetto : null;
    // bozza dell'assistente IA del titolare (Collegamenti): si decide con i tasti di Collegamenti, senza consenso a Max Junior
    $rotta = $a->operatore?->tenant_id ? 'admin.collegamenti.' : 'admin.aiuto.';
@endphp
<div class="bz">
    @if ($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif
    @if (session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif

    <a class="bz-back" href="{{ route('admin.aiuto.show', $tenant) }}">← {{ __('Aiuto e assistenza') }}</a>
    <p class="bz-tags"><span class="bz-tipo">{{ $scheda['tipo_testo'] }}</span> <span class="bz-stato bz-stato--{{ $a->stato }}">{{ $scheda['stato_testo'] }}</span></p>
    <h1>{{ $scheda['titolo'] }}</h1>

    @if ($scheda['errore'])
        <div class="bz-err" role="alert">
            <p>⚠️ {{ $scheda['errore'] }}</p>
            <button type="button" class="btn btn-secondary" onclick="location.reload()">🔄 {{ __('Riprova') }}</button>
        </div>
    @endif

    @if ($media)
        <div class="bz-media" data-bz-media>
            @if ($media['tipo'] === 'video')
                <video src="{{ $media['url'] }}" controls playsinline preload="metadata"></video>
            @else
                <img src="{{ $media['url'] }}" alt="{{ $scheda['titolo'] }}">
            @endif
            <div class="bz-err" data-bz-errore hidden role="alert">
                <p>⚠️ {{ $media['tipo'] === 'video' ? __('Il video non si carica.') : __('L\'immagine non si carica.') }}</p>
                <button type="button" class="btn btn-secondary" data-bz-riprova>🔄 {{ __('Riprova') }}</button>
            </div>
        </div>
    @endif

    @if ($sito && ! $scheda['errore'])
        @if ($sitoOk)
            <h2 class="bz-h2">{{ $a->tipo === 'sito_modifica' && $a->stato !== 'approvata' ? __('Il sito con le modifiche di Junior') : __('Il sito di Junior') }}</h2>
            @if ($a->tipo === 'sito_modifica' && $a->stato !== 'approvata')
                {{-- come sul telefono: prima (online adesso) e dopo (la proposta di Junior) --}}
                <div class="bz-pd" role="group" aria-label="{{ __('Prima e dopo') }}">
                    <button type="button" class="is-on" data-bz-vedi="{{ route('admin.aiuto.bozza.sito', [$tenant, $a->id]) }}">✨ {{ __('Dopo') }}</button>
                    <button type="button" data-bz-vedi="{{ route('site.public.show', $tenant) }}">🕰️ {{ __('Prima (online)') }}</button>
                </div>
            @endif
            <div class="bz-sito" data-bz-sito>
                <iframe src="{{ route('admin.aiuto.bozza.sito', [$tenant, $a->id]) }}" title="{{ __('Anteprima del sito') }}" loading="lazy"></iframe>
                <div class="bz-err" data-bz-errore hidden role="alert">
                    <p>⚠️ {{ __('L\'anteprima del sito non si carica.') }}</p>
                    <button type="button" class="btn btn-secondary" data-bz-riprova>🔄 {{ __('Riprova') }}</button>
                </div>
            </div>
            <a class="bz-full" href="{{ route('admin.aiuto.bozza.sito', [$tenant, $a->id]) }}" target="_blank" rel="noopener">⤢ {{ __('Apri il sito a schermo intero') }}</a>
        @else
            <div class="bz-err" role="alert">
                <p>⚠️ {{ __('Il sito di questa bozza non ha ancora i testi: Junior deve finirlo.') }}</p>
                <button type="button" class="btn btn-secondary" onclick="location.reload()">🔄 {{ __('Riprova') }}</button>
            </div>
        @endif
    @endif

    @if ($proposta)
        <h2 class="bz-h2">{{ __('Prima e dopo') }}</h2>
        @include('partials.operatore-prima-dopo', ['a' => $a])
    @elseif ($promo)
        <div class="bz-box">
            @if (filled($promo->description))<p class="bz-desc">{{ $promo->description }}</p>@endif
            @if ($promo->ends_at)<p class="bz-small">{{ __('Scade il') }} {{ $promo->ends_at->timezone('Europe/Rome')->format('d/m/Y') }}</p>@endif
        </div>
    @elseif (in_array($a->tipo, ['prodotto', 'servizio'], true))
        <div class="bz-box">
            <p class="bz-prezzo">{{ number_format(((int) ($a->dati['prezzo_cents'] ?? 0)) / 100, 2, ',', '.') }} €</p>
            @if (filled($a->dati['descrizione'] ?? null))<p class="bz-desc">{{ $a->dati['descrizione'] }}</p>@endif
        </div>
    @endif

    @if (filled($a->nota))<p class="bz-nota">💬 {{ __('Junior') }}: {{ $a->nota }}</p>@endif

    @if ($a->stato === 'approvata' && $a->url_pubblicato)
        <p><a class="btn btn-secondary" href="{{ $a->url_pubblicato }}" target="_blank" rel="noopener">🌍 {{ __('Guarda online') }}</a></p>
    @endif

    @if ($titolare && $a->inAttesa() && ! $scheda['errore'])
        <dialog id="bz-modifica" class="bz-dlg">
            <form method="POST" action="{{ route('admin.aiuto.modifica', [$tenant, $a->id]) }}">
                @csrf
                <h2>✏️ {{ __('Cosa vuoi cambiare?') }}</h2>
                <textarea name="testo" rows="4" minlength="3" maxlength="1000" required placeholder="{{ __('Per esempio: metti una foto più luminosa e scrivi il prezzo nel titolo') }}"></textarea>
                <div class="bz-dlg__az">
                    <button type="button" class="btn btn-secondary" onclick="this.closest('dialog').close()">{{ __('Annulla') }}</button>
                    <button class="btn btn-primary">{{ __('Manda a Junior') }}</button>
                </div>
            </form>
        </dialog>
        <div class="bz-bar">
            <form method="POST" action="{{ route($rotta.'rifiuta', [$tenant, $a->id]) }}" onsubmit="return confirm(@js($proposta ? __('Tenere la versione di prima?') : __('Rifiutare questa bozza? Non va online.')))">@csrf
                <button class="bz-b bz-b--no">✖ {{ $proposta ? __('No') : __('Rifiuta') }}</button>
            </form>
            <button type="button" class="bz-b bz-b--mod" onclick="document.getElementById('bz-modifica').showModal()">✏️ {{ __('Modifica') }}</button>
            <form method="POST" action="{{ route($rotta.'approva', [$tenant, $a->id]) }}" @if ($info['conferma'] ?? null) data-conferma="{{ $info['conferma'] }}" @endif>@csrf
                <button class="bz-b bz-b--si">✅ {{ $proposta ? __('Sì, metti la nuova') : __('Approva') }}</button>
            </form>
        </div>
    @endif
</div>

<style>
    .bz { max-width: 720px; margin: 0 auto; padding-bottom: 110px; }
    .bz-back { display: inline-block; margin: 4px 0 10px; font-weight: 700; text-decoration: none; }
    .bz h1 { font-size: 1.35rem; margin: 4px 0 12px; overflow-wrap: anywhere; }
    .bz-h2 { font-size: 1.05rem; margin: 18px 0 8px; }
    .bz-tags { display: flex; flex-wrap: wrap; gap: 6px; margin: 0; }
    .bz-tipo, .bz-stato { padding: 4px 10px; border-radius: 999px; font-size: .8rem; font-weight: 800; background: #f0eefc; color: #4c2fe0; }
    .bz-stato--in_attesa { background: #fff4e5; color: #b45309; }
    .bz-stato--approvata { background: #dcfce7; color: #15803d; }
    .bz-stato--rifiutata, .bz-stato--scaduta { background: #f1f5f9; color: #64748b; }
    .bz-media { position: relative; border-radius: 16px; overflow: hidden; background: #0f0d1f; }
    .bz-media img, .bz-media video { display: block; width: 100%; max-height: 70vh; object-fit: contain; background: #0f0d1f; }
    .bz-media.is-err img, .bz-media.is-err video, .bz-sito.is-err iframe { display: none; }
    .bz-sito { max-width: 420px; margin: 0 auto; border: 8px solid #15132b; border-radius: 28px; overflow: hidden; background: #fff; }
    .bz-sito iframe { display: block; width: 100%; height: min(75vh, 760px); border: 0; }
    .bz-pd { display: flex; gap: 6px; max-width: 420px; margin: 0 auto 8px; }
    .bz-pd button { flex: 1; min-height: 48px; border-radius: 12px; border: 2px solid #4c2fe0; background: #fff; color: #4c2fe0; font: inherit; font-weight: 800; cursor: pointer; }
    .bz-pd button.is-on { background: #4c2fe0; color: #fff; }
    .bz-full { display: inline-block; margin-top: 8px; font-weight: 700; }
    .bz-err { padding: 14px; border-radius: 14px; background: #fff1f2; color: #9f1239; margin: 8px 0; }
    .bz-err p { margin: 0 0 8px; font-weight: 700; }
    .bz-err[hidden] { display: none; }
    .bz-box { padding: 12px 14px; border-radius: 14px; background: #fff; border: 1px solid #e5e7eb; margin-top: 12px; }
    .bz-desc { white-space: pre-line; margin: 0; }
    .bz-prezzo { font-size: 1.4rem; font-weight: 900; margin: 0 0 6px; }
    .bz-small { color: #6b7280; font-size: .85rem; margin: 6px 0 0; }
    .bz-nota { margin: 12px 0; padding: 10px 12px; border-radius: 12px; background: #ecfdf5; }
    .bz-bar { position: fixed; left: 0; right: 0; bottom: 0; z-index: 70; display: flex; gap: 8px; padding: 10px 12px calc(10px + env(safe-area-inset-bottom)); background: #fff; box-shadow: 0 -6px 20px rgba(0, 0, 0, .08); }
    .bz-bar form { display: contents; }
    .bz-b { flex: 1; min-height: 52px; border-radius: 14px; border: 2px solid #4c2fe0; background: #fff; color: #4c2fe0; font: inherit; font-weight: 800; font-size: .95rem; cursor: pointer; }
    .bz-b--si { background: #16a34a; border-color: #16a34a; color: #fff; flex: 1.4; }
    .bz-b--no { border-color: #e11d48; color: #e11d48; }
    .bz-dlg { width: min(92vw, 480px); border: 0; border-radius: 18px; padding: 18px; }
    .bz-dlg h2 { font-size: 1.1rem; margin: 0 0 10px; }
    .bz-dlg textarea { width: 100%; padding: 10px 12px; border: 2px solid #e4e2f3; border-radius: 12px; font: inherit; }
    .bz-dlg__az { display: flex; gap: 8px; justify-content: flex-end; margin-top: 10px; }
    /* la bolla della chat e la barra in basso dell'app non coprono i tasti */
    body:has(.bz-bar) .jc-fab { bottom: calc(150px + env(safe-area-inset-bottom)); }
    @media (max-width: 900px) { body:has(.bz-bar) .bz-bar { bottom: calc(64px + env(safe-area-inset-bottom)); } .bz { padding-bottom: 170px; } }
</style>
<script>
(function () {
    // Prima / dopo del sito, come sul telefono
    document.querySelectorAll('[data-bz-vedi]').forEach(function (b) {
        b.addEventListener('click', function () {
            document.querySelectorAll('[data-bz-vedi]').forEach(function (x) { x.classList.toggle('is-on', x === b); });
            var f = document.querySelector('[data-bz-sito] iframe');
            if (f) f.setAttribute('src', b.dataset.bzVedi);
        });
    });
    // Se il video, l'immagine o il sito non si caricano: messaggio chiaro e «Riprova»
    document.querySelectorAll('[data-bz-media], [data-bz-sito]').forEach(function (box) {
        var el = box.querySelector('img, video, iframe'), err = box.querySelector('[data-bz-errore]');
        if (!el || !err) return;
        var base = el.getAttribute('src'), timer = null;
        function sbaglio() { clearTimeout(timer); box.classList.add('is-err'); err.hidden = false; }
        function ok() { clearTimeout(timer); box.classList.remove('is-err'); err.hidden = true; }
        function attendi() { if (el.tagName === 'IFRAME') timer = setTimeout(sbaglio, 20000); }
        if (el.tagName === 'IFRAME') {
            el.addEventListener('load', function () {
                try { var d = el.contentDocument; if (d && !d.querySelector('header, main, section')) return sbaglio(); } catch (e) {}
                ok();
            });
        } else {
            el.addEventListener(el.tagName === 'VIDEO' ? 'loadeddata' : 'load', ok);
            el.addEventListener('error', sbaglio);
            if (el.tagName === 'IMG' && el.complete && el.naturalWidth === 0) sbaglio();
        }
        attendi();
        err.querySelector('[data-bz-riprova]').addEventListener('click', function () {
            ok(); attendi();
            el.setAttribute('src', base + (base.indexOf('?') < 0 ? '?' : '&') + 'r=' + Date.now());
            if (el.tagName === 'VIDEO') el.load();
        });
    });
})();
</script>
@endsection
