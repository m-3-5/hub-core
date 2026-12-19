{{-- Tasto ❓ con l'aiuto di questa pagina (it/en/fr) e il link alla guida completa. Uso: @include('magazzino._aiuto', ['pagina' => 'elenco']) --}}
@php
    $aiutoLingua = \App\Support\AiutoMagazzino::lingua(request());
    $aiutoTesti = $pagina === 'admin' ? \App\Support\AiutoMagazzino::ADMIN : (\App\Support\AiutoMagazzino::TESTI[$pagina] ?? []);
@endphp
<button type="button" class="mg-aiuto-tasto" data-aiuto-apri aria-label="Aiuto · Help · Aide">?</button>
<dialog class="mg-aiuto" data-aiuto>
    <div class="mg-aiuto__lingue" role="tablist">
        @foreach (\App\Support\AiutoMagazzino::LINGUE as $k => $nome)
            <button type="button" role="tab" data-aiuto-lingua="{{ $k }}" aria-selected="{{ $k === $aiutoLingua ? 'true' : 'false' }}">{{ strtoupper($k) }}</button>
        @endforeach
        <button type="button" class="mg-aiuto__chiudi" data-aiuto-chiudi aria-label="{{ __('Chiudi') }}">✕</button>
    </div>
    @foreach ($aiutoTesti as $k => [$titolo, $punti])
        <section data-aiuto-testo="{{ $k }}" lang="{{ $k }}" @if ($k !== $aiutoLingua) hidden @endif>
            <h2>❓ {{ $titolo }}</h2>
            <ul>@foreach ($punti as $p)<li>{{ $p }}</li>@endforeach</ul>
            <a class="mg-b" href="{{ route('magazzino.guida', ['lingua' => $k]).($pagina === 'prenotazioni' || $pagina === 'prenotazione' || $pagina === 'admin' ? '#scambio' : '') }}" target="_blank" rel="noopener">📘 {{ ['it' => 'Guida completa', 'en' => 'Full guide', 'fr' => 'Guide complet'][$k] }}</a>
        </section>
    @endforeach
</dialog>
<style>
    .mg-aiuto-tasto{position:fixed;right:16px;bottom:88px;z-index:50;width:56px;height:56px;border-radius:50%;border:0;background:#4c2fe0;color:#fff;font-size:1.6rem;font-weight:800;box-shadow:0 6px 18px rgba(0,0,0,.22);cursor:pointer}
    .mg-aiuto{border:0;border-radius:20px;padding:16px;width:min(560px,calc(100vw - 24px));max-height:85vh;overflow:auto;box-sizing:border-box}
    .mg-aiuto::backdrop{background:rgba(0,0,0,.45)}
    .mg-aiuto h2{font-size:1.15rem;margin:10px 0 6px}
    .mg-aiuto ul{padding-left:20px;margin:0 0 12px;line-height:1.5}
    .mg-aiuto li{margin:6px 0}
    .mg-aiuto__lingue{display:flex;gap:6px;align-items:center}
    .mg-aiuto__lingue button{min-width:48px;min-height:44px;border-radius:12px;border:1px solid #e6e2fb;background:#fff;font-weight:700;cursor:pointer}
    .mg-aiuto__lingue button[aria-selected="true"]{background:#4c2fe0;color:#fff;border-color:#4c2fe0}
    .mg-aiuto__chiudi{margin-left:auto}
</style>
<script>
(function () {
    var d = document.querySelector('[data-aiuto]');
    if (!d) return;
    document.querySelector('[data-aiuto-apri]').addEventListener('click', function () { d.showModal ? d.showModal() : d.setAttribute('open', ''); });
    d.querySelector('[data-aiuto-chiudi]').addEventListener('click', function () { d.close ? d.close() : d.removeAttribute('open'); });
    d.addEventListener('click', function (e) { if (e.target === d && d.close) d.close(); });
    d.querySelectorAll('[data-aiuto-lingua]').forEach(function (b) {
        b.addEventListener('click', function () {
            d.querySelectorAll('[data-aiuto-lingua]').forEach(function (x) { x.setAttribute('aria-selected', x === b ? 'true' : 'false'); });
            d.querySelectorAll('[data-aiuto-testo]').forEach(function (s) { s.hidden = s.dataset.aiutoTesto !== b.dataset.aiutoLingua; });
        });
    });
})();
</script>
