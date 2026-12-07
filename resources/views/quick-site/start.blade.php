<!DOCTYPE html>
<html lang="it">
<head>
    <title>Il tuo sito web in pochi minuti | inm35.it</title>
    <meta name="description" content="Scrivi cosa fai: l'intelligenza artificiale crea il tuo sito e lo vedi subito. Ti regaliamo 15 € di credito.">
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
    <div class="qs-brand"><a href="{{ route('welcome') }}">inm35.it</a></div>

    <span class="qs-gift">🎁 Ti regaliamo 15 €</span>
    <h1>Il tuo sito web in pochi minuti</h1>

    <div class="qs-steps" aria-hidden="true">
        <span class="on"><i>✍️</i>Scrivi cosa fai</span>
        <span><i>👀</i>Lo guardi</span>
        <span><i>🚀</i>È online</span>
    </div>

    @if ($errors->any())
        <div class="qs-err" role="alert">{{ $errors->first() }}</div>
    @endif

    <form method="POST" action="{{ route('quick-site.create') }}" id="qs-form">
        @csrf
        <input type="hidden" name="ref" value="{{ $ref }}">

        <label class="qs-field">
            <b>Come si chiama la tua attività?</b>
            <input name="name" required maxlength="120" autocomplete="organization" placeholder="Es. Pizzeria da Mario" value="{{ old('name', $tenant?->name) }}">
        </label>

        <label class="qs-field">
            <b>Cosa fai? <small>(due righe bastano)</small></b>
            <textarea name="description" required minlength="10" maxlength="600" placeholder="Es. Pizza nel forno a legna, anche da asporto. Facciamo pranzi per comunioni e feste.">{{ old('description', $info['description'] ?? '') }}</textarea>
        </label>

        <label class="qs-field">
            <b>In quale paese? <small>(facoltativo)</small></b>
            <input name="comune" maxlength="80" autocomplete="address-level2" placeholder="Es. Senise" value="{{ old('comune', $info['comune'] ?? '') }}">
        </label>

        <label class="qs-field">
            <b>Il numero per i clienti <small>(facoltativo)</small></b>
            <input name="phone" type="tel" inputmode="tel" maxlength="30" autocomplete="tel" placeholder="Es. 333 123 4567" value="{{ old('phone', $tenant?->phone) }}">
        </label>
    </form>

    <p class="qs-note">Lo vedi subito, senza registrarti.</p>
    <a class="qs-help" href="https://wa.me/{{ \App\Http\Controllers\QuickSiteController::WHATSAPP }}?text={{ rawurlencode('Ciao, vorrei aiuto per creare il mio sito') }}" target="_blank" rel="noopener">💬 Ti aiutiamo noi: {{ \App\Http\Controllers\QuickSiteController::WHATSAPP_LABEL }}</a>
</main>

<div class="qs-bar"><button class="qs-btn" type="submit" form="qs-form">✨ Crea il mio sito</button></div>

<div class="qs-wait" id="qs-wait" role="status" aria-live="polite">
    <div class="qs-spin"></div>
    <b>L'IA sta scrivendo il tuo sito…</b>
    <p>Ci vuole circa mezzo minuto. Non chiudere la pagina.</p>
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
