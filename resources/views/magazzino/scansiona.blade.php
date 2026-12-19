<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <title>{{ __('Scansiona · Magazzino') }}</title>
    <meta name="robots" content="noindex">
    @include('magazzino._testa')
    <style>
        .sc-cam{position:relative;border-radius:18px;overflow:hidden;background:#0b1f1d;aspect-ratio:3/4;max-height:62vh;margin:10px 0}
        .sc-cam video{width:100%;height:100%;object-fit:cover;display:block}
        .sc-cam::after{content:"";position:absolute;left:12%;right:12%;top:42%;height:16%;border:3px solid rgba(255,255,255,.9);border-radius:14px;box-shadow:0 0 0 999px rgba(0,0,0,.25)}
        .sc-stato{position:absolute;left:0;right:0;bottom:10px;text-align:center;color:#fff;font-weight:700;z-index:1;text-shadow:0 1px 3px #000}
    </style>
</head>
<body class="hub-app @auth has-shell has-bottom-nav @endauth">
@guest @include('layouts.partials.public-nav') @endguest
@include('layouts.partials.bottom-nav', ['tenant' => $t])
<main class="m-wrap">
    <p style="margin:0 0 8px">{!! __('<a href=":primo" style="display:inline-flex;align-items:center;min-height:48px">← Magazzino</a>', ['primo' => e(route('magazzino.index', $t))]) !!}</p>
    <h1 style="font-size:1.3rem;margin:0">{{ __('📷 Scansiona il codice a barre') }}</h1>
    <p class="m-muted m-small" style="margin:4px 0 0">{{ __('Inquadrate il codice: se il prodotto c\'è si apre, se è nuovo lo aggiungete.') }}</p>

    <div class="sc-cam" data-cam hidden>
        <video playsinline muted></video>
        <span class="sc-stato" data-stato>{{ __('Inquadra il codice…') }}</span>
    </div>
    <p class="mg-err" data-niente hidden>{{ __('Su questo telefono la fotocamera non legge i codici (succede su iPhone). Scrivete il codice qui sotto, oppure usate un lettore di codici a barre collegato: scrive da solo nella casella.') }}</p>
    <button class="mg-b mg-b--pieno" type="button" data-avvia style="width:100%;margin:10px 0">{{ __('📷 Apri la fotocamera') }}</button>

    <form method="GET" action="{{ route('magazzino.codice', $t) }}" data-form>
        <label class="mg-l" for="sc-c">{{ __('Oppure scrivete il codice') }}</label>
        <input class="mg-campo" id="sc-c" name="c" inputmode="numeric" autocomplete="off" maxlength="80" required>
        <button class="mg-b" type="submit" style="width:100%;margin-top:8px">{{ __('Cerca il codice') }}</button>
    </form>
</main>
@include('magazzino._aiuto', ['pagina' => 'scansiona'])
<script>
(function () {
    var cam = document.querySelector('[data-cam]'), video = cam.querySelector('video'), stato = document.querySelector('[data-stato]');
    var avvia = document.querySelector('[data-avvia]'), niente = document.querySelector('[data-niente]');
    var form = document.querySelector('[data-form]'), campo = form.querySelector('input');
    var flusso = null, fatto = false;

    if (!('BarcodeDetector' in window) || !navigator.mediaDevices) { avvia.hidden = true; niente.hidden = false; campo.focus(); return; }

    function ferma() { if (flusso) flusso.getTracks().forEach(function (t) { t.stop(); }); }
    window.addEventListener('pagehide', ferma);

    avvia.addEventListener('click', function () {
        BarcodeDetector.getSupportedFormats().then(function (formati) {
            var lettore = new BarcodeDetector({ formats: formati.filter(function (f) { return f !== 'qr_code'; }).concat(['qr_code']) });
            return navigator.mediaDevices.getUserMedia({ video: { facingMode: 'environment' }, audio: false }).then(function (s) {
                flusso = s; video.srcObject = s; cam.hidden = false; avvia.hidden = true;
                return video.play().then(function () {
                    (function guarda() {
                        if (fatto) return;
                        lettore.detect(video).then(function (codici) {
                            if (codici.length && codici[0].rawValue) {
                                fatto = true;
                                if (navigator.vibrate) navigator.vibrate(80);
                                stato.textContent = codici[0].rawValue;
                                ferma();
                                campo.value = codici[0].rawValue;
                                form.submit();
                            } else { requestAnimationFrame(guarda); }
                        }).catch(function () { setTimeout(guarda, 300); });
                    })();
                });
            });
        }).catch(function () { cam.hidden = true; niente.textContent = {{ \Illuminate\Support\Js::from(__('Non riesco ad aprire la fotocamera: date il permesso al browser oppure scrivete il codice qui sotto.')) }}; niente.hidden = false; });
    });
})();
</script>
</body>
</html>
