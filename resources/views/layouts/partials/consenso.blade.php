{{-- Banner dei cookie e codici degli annunci (Max 29/12/2026): niente parte prima di «Accetta». Vedi App\Support\Misure. --}}
<div id="consenso-cookie" role="dialog" aria-live="polite" aria-label="{{ __('Cookie') }}" hidden
     style="position:fixed;left:12px;right:12px;bottom:calc(12px + env(safe-area-inset-bottom));z-index:2147483000;max-width:560px;margin:0 auto;background:#fff;color:#15131a;border:1px solid #ece9f5;border-radius:18px;box-shadow:0 12px 40px rgba(20,16,40,.22);padding:14px 16px;font:15px/1.45 -apple-system,'Segoe UI',system-ui,sans-serif">
    <p style="margin:0 0 10px">🍪 {{ __('Usiamo cookie di misura di Google e Facebook per capire quali annunci funzionano. Solo se accetti.') }}
        <a href="{{ route('privacy') }}#cookie" style="color:#6366f1">{{ __('Leggi di più') }}</a></p>
    <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px">
        <button type="button" data-consenso="no" style="min-height:48px;border-radius:14px;border:2px solid #6366f1;background:#fff;color:#6366f1;font:inherit;font-weight:800;cursor:pointer">{{ __('Rifiuta') }}</button>
        <button type="button" data-consenso="si" style="min-height:48px;border-radius:14px;border:2px solid #6366f1;background:#6366f1;color:#fff;font:inherit;font-weight:800;cursor:pointer">{{ __('Accetta') }}</button>
    </div>
</div>
<script>
(function () {
    var GADS = @json($googleAds), PIXEL = @json($pixel), CONV = @json($conversioni), NOME = @json(\App\Support\Misure::COOKIE);
    var META = {iscrizione: ['track', 'CompleteRegistration'], sito_online: ['trackCustom', 'SitoOnline'], scheda_chiesta: ['track', 'Lead']};
    function leggi() { var m = document.cookie.match(new RegExp('(?:^|; )' + NOME + '=(si|no)')); return m ? m[1] : null; }
    function scrivi(v) { document.cookie = NOME + '=' + v + '; max-age=' + (180 * 86400) + '; path=/; SameSite=Lax' + (location.protocol === 'https:' ? '; Secure' : ''); }
    function carica() {
        if (window.__misure) return; window.__misure = true;
        if (GADS) {
            var s = document.createElement('script'); s.async = true; s.src = 'https://www.googletagmanager.com/gtag/js?id=' + encodeURIComponent(GADS); document.head.appendChild(s);
            window.dataLayer = window.dataLayer || []; window.gtag = function () { dataLayer.push(arguments); };
            gtag('consent', 'default', {ad_storage: 'granted', ad_user_data: 'granted', ad_personalization: 'granted', analytics_storage: 'denied'});
            gtag('js', new Date()); gtag('config', GADS);
        }
        if (PIXEL) {
            !function (f, b, e, v, n, t, s) { if (f.fbq) return; n = f.fbq = function () { n.callMethod ? n.callMethod.apply(n, arguments) : n.queue.push(arguments); };
                if (!f._fbq) f._fbq = n; n.push = n; n.loaded = !0; n.version = '2.0'; n.queue = []; t = b.createElement(e); t.async = !0; t.src = v;
                s = b.getElementsByTagName(e)[0]; s.parentNode.insertBefore(t, s); }(window, document, 'script', 'https://connect.facebook.net/en_US/fbevents.js');
            fbq('init', PIXEL); fbq('track', 'PageView');
        }
        CONV.forEach(function (c) {
            if (GADS && c.google) gtag('event', 'conversion', {send_to: c.google});
            if (PIXEL && META[c.tipo]) fbq(META[c.tipo][0], META[c.tipo][1]);
        });
    }
    var box = document.getElementById('consenso-cookie'), scelta = leggi();
    if (scelta === 'si') { carica(); } else if (scelta === null) { box.hidden = false; }
    box.addEventListener('click', function (e) {
        var b = e.target.closest('[data-consenso]'); if (!b) return;
        scrivi(b.dataset.consenso); box.hidden = true; if (b.dataset.consenso === 'si') carica();
    });
    // «Cambia le scelte sui cookie» nella pagina della privacy
    document.addEventListener('click', function (e) {
        if (!e.target.closest('[data-cambia-consenso]')) return;
        e.preventDefault(); document.cookie = NOME + '=; max-age=0; path=/'; location.reload();
    });
})();
</script>
