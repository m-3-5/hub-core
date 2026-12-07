<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <title>{{ __('Il tuo sito web in pochi minuti') }} | inm35.it</title>
    <meta name="description" content="{{ __('Scrivi cosa fai: l\'intelligenza artificiale crea il tuo sito e lo vedi subito. Ti regaliamo 15 € di credito.') }}">
    <meta property="og:title" content="{{ __('Il tuo sito web in pochi minuti') }}">
    <meta property="og:description" content="{{ __('Scrivi cosa fai: l\'intelligenza artificiale crea il tuo sito e lo vedi subito. Ti regaliamo 15 € di credito.') }}">
    <meta property="og:locale" content="{{ \App\Support\Lingua::og() }}">
    <meta property="og:image" content="{{ asset('images/og-hub-core.png') }}">
    @include('quick-site._head')
    <style>
        .qs-wait { position: fixed; inset: 0; z-index: 50; display: none; flex-direction: column; align-items: center; justify-content: center; gap: 18px; padding: 24px; text-align: center; background: var(--paper); }
        .qs-wait.on { display: flex; }
        .qs-wait b { font-size: 1.5rem; }
        .qs-wait p { color: var(--muted); margin: 0; }
        .qs-spin { width: 64px; height: 64px; border-radius: 50%; border: 7px solid var(--c-soft); border-top-color: var(--c); animation: qs-spin 1s linear infinite; }
        @keyframes qs-spin { to { transform: rotate(360deg); } }
        .qs-steps { display: flex; gap: 8px; margin: 0 0 20px; }
        .qs-steps span { flex: 1; background: var(--card); border-radius: 14px; padding: 10px 6px; text-align: center; font-size: .82rem; font-weight: 700; color: var(--muted); }
        .qs-steps span i { display: block; font-style: normal; font-size: 1.5rem; }
        .qs-steps span.on { background: var(--c-soft); color: var(--c-dark); }
    </style>
</head>
<body>
<main class="qs">
    <div class="qs-brand"><a href="{{ route('welcome') }}">inm35.it</a>@include('quick-site._lingue')</div>

    <span class="qs-gift">🎁 {{ __('Ti regaliamo 15 €') }}</span>
    <h1>{{ __('Il tuo sito web in pochi minuti') }}</h1>

    <div class="qs-steps" aria-hidden="true">
        <span class="on"><i>✍️</i>{{ __('Scrivi cosa fai') }}</span>
        <span><i>👀</i>{{ __('Lo guardi') }}</span>
        <span><i>🚀</i>{{ __('È online') }}</span>
    </div>

    @if ($errors->any())
        <div class="qs-err" role="alert">{{ $errors->first() }}</div>
    @endif

    <form method="POST" action="{{ route('quick-site.create') }}" id="qs-form">
        @csrf
        <input type="hidden" name="ref" value="{{ $ref }}">

        <label class="qs-field">
            <b>{{ __('Come si chiama la tua attività?') }}</b>
            <input name="name" required maxlength="120" autocomplete="organization" placeholder="{{ __('Es. Pizzeria da Mario') }}" value="{{ old('name', $tenant?->name) }}">
        </label>

        <label class="qs-field">
            <b>{{ __('Cosa fai?') }} <small>{{ __('(due righe bastano)') }}</small></b>
            <textarea name="description" required minlength="10" maxlength="600" placeholder="{{ __('Es. Pizza nel forno a legna, anche da asporto. Facciamo pranzi per comunioni e feste.') }}">{{ old('description', $info['description'] ?? '') }}</textarea>
        </label>

        <label class="qs-field">
            <b>{{ __('In quale paese?') }} <small>{{ __('(facoltativo)') }}</small></b>
            <input name="comune" maxlength="80" autocomplete="address-level2" placeholder="{{ __('Es. Senise') }}" value="{{ old('comune', $info['comune'] ?? '') }}">
        </label>

        <label class="qs-field">
            <b>{{ __('Il numero per i clienti') }} <small>{{ __('(facoltativo)') }}</small></b>
            <input name="phone" type="tel" inputmode="tel" maxlength="30" autocomplete="tel" placeholder="{{ __('Es. 333 123 4567') }}" value="{{ old('phone', $tenant?->phone) }}">
        </label>
    </form>

    <p class="qs-note">{{ __('Lo vedi subito, senza registrarti.') }}</p>
    <a class="qs-help" href="https://wa.me/{{ \App\Http\Controllers\QuickSiteController::WHATSAPP }}?text={{ rawurlencode(__('Ciao, vorrei aiuto per creare il mio sito')) }}" target="_blank" rel="noopener">💬 {{ __('Ti aiutiamo noi: :numero', ['numero' => \App\Http\Controllers\QuickSiteController::WHATSAPP_LABEL]) }}</a>
</main>

<div class="qs-bar"><button class="qs-btn" type="submit" form="qs-form">✨ {{ __('Crea il mio sito') }}</button></div>

<div class="qs-wait" id="qs-wait" role="status" aria-live="polite">
    <div class="qs-spin"></div>
    <b>{{ __('L\'IA sta scrivendo il tuo sito…') }}</b>
    <p>{{ __('Ci vuole circa mezzo minuto. Non chiudere la pagina.') }}</p>
</div>

<script>
    document.getElementById('qs-form').addEventListener('submit', function (e) {
        if (!this.checkValidity()) return;
        document.getElementById('qs-wait').classList.add('on');
        document.querySelector('.qs-bar button').disabled = true;
    });
    // Tornando indietro dal browser la schermata d'attesa non deve restare.
    window.addEventListener('pageshow', function () {
        document.getElementById('qs-wait').classList.remove('on');
        document.querySelector('.qs-bar button').disabled = false;
    });
</script>
</body>
</html>
