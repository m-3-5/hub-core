{{-- Tasto «← Torna a Piramide 3.5»: compare solo a chi arriva dall'app di piramide35.com (porta «Il mio hub").
     Si accende con ?da=piramide nel link oppure se la pagina precedente era su piramide35.com;
     resta acceso nella stessa scheda (sessionStorage) mentre si gira per inm35.it. Link normale, stessa scheda. --}}
@php
    $piramideBase = config('hub.annunci_condivisi.piramide_url', 'https://piramide35.com');
    $piramideLingua = app()->getLocale();
    // Fase 8: passa dal ponte, così chi è dentro su inm35.it arriva già dentro anche su piramide35
    $piramideApp = route('ponte.verso-piramide', ['vai' => (in_array($piramideLingua, ['en', 'fr'], true) ? '/'.$piramideLingua : '').'/app']);
    $piramideHost = parse_url($piramideBase, PHP_URL_HOST) ?: 'piramide35.com';
@endphp
<style>
    .torna-piramide { display: none; }
    html.da-piramide .torna-piramide { display: flex; align-items: center; gap: 8px; box-sizing: border-box; min-height: 48px; padding: 6px 16px; background: #12122b; color: #fff; font: 700 1rem/1.2 system-ui, -apple-system, "Segoe UI", sans-serif; text-decoration: none; position: relative; z-index: 60; }
    html.da-piramide .torna-piramide:focus-visible { outline: 3px solid #a5b4fc; outline-offset: -3px; }
</style>
<script>
(function () {
    var chiave = 'inm35_da_piramide', host = {{ \Illuminate\Support\Js::from($piramideHost) }};
    try {
        var da = new URLSearchParams(location.search).get('da') === 'piramide';
        var ref = '';
        try { ref = document.referrer ? new URL(document.referrer).hostname : ''; } catch (e) {}
        if (da || ref === host || ref === 'www.' + host) { sessionStorage.setItem(chiave, '1'); }
        if (sessionStorage.getItem(chiave) !== '1') { return; }
    } catch (e) { return; }
    document.documentElement.classList.add('da-piramide');
    document.addEventListener('DOMContentLoaded', function () {
        if (document.querySelector('.torna-piramide')) { return; }
        var a = document.createElement('a');
        a.className = 'torna-piramide';
        a.href = {{ \Illuminate\Support\Js::from($piramideApp) }};
        a.textContent = {{ \Illuminate\Support\Js::from(__('← Torna a Piramide 3.5')) }};
        document.body.insertBefore(a, document.body.firstChild);
    });
})();
</script>
