<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <title>{{ __('Il tuo sito è online!') }} | inm35.it</title>
    @include('quick-site._head')
    <style>
        .dn { text-align: center; }
        .dn-party { font-size: 4rem; line-height: 1; margin-top: 18px; }
        .dn-link { display: block; background: var(--card); border: 2px dashed var(--c); border-radius: 18px; padding: 16px; margin: 18px 0; font-weight: 800; font-size: 1.05rem; color: var(--c-dark); word-break: break-all; text-decoration: none; }
        .dn-btns { display: grid; gap: 12px; }
        .dn-info { background: var(--card); border-radius: 18px; padding: 14px 16px; margin-top: 20px; text-align: left; display: grid; gap: 8px; font-size: 1rem; }
        .dn-more { margin-top: 30px; }
        .dn-more h2 { font-size: 1.45rem; margin: 0 0 4px; }
        .dn-app { display: inline-flex; align-items: center; min-height: 52px; color: var(--c-dark); font-weight: 800; text-decoration: none; margin-top: 8px; }
    </style>
</head>
<body>
<main class="qs dn">
    <div class="qs-brand"><a href="{{ route('welcome') }}">inm35.it</a></div>

    @if ($attesa)
        <div class="dn-party" aria-hidden="true">🔑</div>
        <h1>{{ __('Il tuo sito è pronto!') }}</h1>
        <p class="qs-sub">{{ __('Puoi già cambiarlo: va online appena confermiamo che sei il titolare.') }}</p>
    @else
        <div class="dn-party" aria-hidden="true">🎉</div>
        <h1>{{ __('Il tuo sito è online!') }}</h1>
        <p class="qs-sub">{{ __('Mandalo ai tuoi clienti.') }}</p>
    @endif

    <a class="dn-link" href="{{ $url }}" target="_blank" rel="noopener" id="dn-url">{{ $url }}</a>

    @if ($titolare)
        @include('quick-site._titolare', ['r' => $titolare])
    @endif

    <div class="dn-btns">
        <a class="qs-btn" href="{{ $url }}" target="_blank" rel="noopener">👀 {{ __('Apri il mio sito') }}</a>
        <a class="qs-btn qs-btn--wa" href="https://wa.me/?text={{ rawurlencode(__('Guarda il sito di :nome: :url', ['nome' => $tenant->name, 'url' => $url])) }}" target="_blank" rel="noopener">📲 {{ __('Condividi su WhatsApp') }}</a>
        <button class="qs-btn qs-btn--light" type="button" id="dn-copy" data-done="✅ {{ __('Link copiato') }}" data-ask="{{ __('Copia il link:') }}">📋 {{ __('Copia il link') }}</button>
    </div>

    <section class="dn-more" id="completa">
        <h2>{{ __('Completa il tuo sito') }}</h2>
        <p class="qs-sub">{{ __('Aggiungi quello che vuoi, anche più tardi.') }}</p>
        @include('hub-sitebuilder::complete._list', ['items' => $items])
    </section>

    <div class="dn-info">
        @if ($credit !== null)
            <div>🎁 {!! __('Ti restano :euro di credito in regalo.', ['euro' => '<b>'.number_format($credit / 100, 2, ',', '.').' €</b>']) !!}</div>
        @endif
        <div>✉️ {{ __('Ti abbiamo mandato per email il link per cambiare il sito quando vuoi.') }}</div>
    </div>

    <a class="qs-help" href="https://wa.me/{{ \App\Http\Controllers\QuickSiteController::WHATSAPP }}?text={{ rawurlencode(__('Ciao, ho appena creato il sito di :nome e vorrei una mano', ['nome' => $tenant->name])) }}" target="_blank" rel="noopener">💬 {{ __('Ti aiutiamo noi: :numero', ['numero' => \App\Http\Controllers\QuickSiteController::WHATSAPP_LABEL]) }}</a>

    <a class="dn-app" href="{{ route('app.home', $tenant) }}">{{ __('Vai alla tua app') }} →</a>
</main>

<script>
    document.getElementById('dn-copy').addEventListener('click', async function () {
        const url = document.getElementById('dn-url').textContent.trim();
        try { await navigator.clipboard.writeText(url); this.textContent = this.dataset.done; }
        catch (e) { window.prompt(this.dataset.ask, url); }
    });
</script>
</body>
</html>
