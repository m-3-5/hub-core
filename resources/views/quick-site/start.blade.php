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
        .qs-prog { display: flex; gap: 6px; margin: 16px 0 4px; }
        .qs-prog i { flex: 1; height: 6px; border-radius: 99px; background: var(--line); }
        .qs-prog i.on { background: var(--c); }
        .qs-count { color: var(--muted); font-size: .9rem; font-weight: 700; }
        .qs-step { display: none; }
        .qs-step.on { display: block; animation: qs-in .25s ease-out; }
        @keyframes qs-in { from { opacity: 0; transform: translateX(12px); } }
        .qs-step h1 { margin-top: 8px; }
        .qs-tag { display: inline-block; font-size: .85rem; font-weight: 800; color: var(--c-dark); background: var(--c-soft); padding: 5px 12px; border-radius: 99px; }
        .qs-pick { display: flex; align-items: center; gap: 16px; padding: 16px; border: 2px dashed var(--line); border-radius: 20px; background: var(--card); cursor: pointer; margin: 0 0 14px; }
        .qs-pick input { position: absolute; opacity: 0; width: 1px; height: 1px; }
        .qs-pick .ico { flex: none; width: 84px; height: 84px; border-radius: 18px; background: var(--paper); display: grid; place-items: center; font-size: 2.2rem; overflow: hidden; border: 1px solid var(--line); }
        .qs-pick .ico img { width: 100%; height: 100%; object-fit: contain; }
        .qs-pick b { display: block; font-size: 1.1rem; }
        .qs-pick small { color: var(--muted); }
        .qs-thumbs { display: grid; grid-template-columns: repeat(3, 1fr); gap: 8px; margin: -4px 0 14px; }
        .qs-thumbs img { width: 100%; aspect-ratio: 1; object-fit: cover; border-radius: 12px; }
        .qs-days { display: flex; flex-wrap: wrap; gap: 8px; margin: 0 0 16px; }
        .qs-days label { flex: 1 0 calc(25% - 8px); }
        .qs-days input { position: absolute; opacity: 0; }
        .qs-days span { display: flex; align-items: center; justify-content: center; min-height: 52px; border: 2px solid var(--line); border-radius: 14px; font-weight: 800; cursor: pointer; }
        .qs-days input:checked + span { background: var(--c); border-color: var(--c); color: #fff; }
        .qs-days input:focus-visible + span { box-shadow: 0 0 0 4px var(--c-soft); }
        .qs-times { display: grid; grid-template-columns: auto 1fr 1fr; gap: 8px 10px; align-items: center; margin: 0 0 8px; }
        .qs-times span { font-weight: 700; }
        .qs-times input { width: 100%; font: inherit; font-size: 1.05rem; padding: 12px; border: 2px solid var(--line); border-radius: 14px; background: var(--paper); color: var(--ink); }
        .qs-legal { display: flex; gap: 10px; align-items: flex-start; background: var(--card); border-radius: 16px; padding: 14px; color: var(--muted); font-size: .92rem; margin: 0 0 16px; }
        .qs-nav { display: flex; gap: 10px; }
        .qs-nav .qs-back { flex: none; width: 60px; padding: 0; font-size: 1.4rem; }
        .qs-nav .qs-btn { flex: 1; white-space: nowrap; padding: 0 14px; }
    </style>
</head>
<body>
@php
    $sch = $more['schedule'] ?? null;
    $selDays = array_map('intval', (array) old('days', $sch['days'] ?? []));
    $ranges = $sch['ranges'] ?? [];
    $disk = \Illuminate\Support\Facades\Storage::disk('public');
    // Errore dal server: si riapre il passo della domanda sbagliata.
    $errStep = 1;
    if ($errors->any()) {
        $key = \Illuminate\Support\Str::before(array_key_first($errors->getMessages()), '.');
        $errStep = match (true) {
            $key === 'name' => 1,
            $key === 'description' && mb_strlen((string) old('description')) < 10, $key === 'comune' => 2,
            in_array($key, ['phone', 'address'], true) => 3,
            in_array($key, ['days', 'open1', 'close1', 'open2', 'close2', 'hours'], true) => 4,
            in_array($key, ['logo', 'photos'], true) => 5,
            in_array($key, ['vat', 'facebook', 'instagram'], true) => 6,
            // IA che non risponde o testo rifiutato: il logo scelto non torna indietro, si riparte da lì.
            default => empty($media['logo']) ? 5 : 6,
        };
    }
@endphp
<main class="qs">
    <div class="qs-brand"><a href="{{ route('welcome') }}">inm35.it</a>@include('quick-site._lingue')</div>

    <div class="qs-prog" aria-hidden="true">@for ($i = 1; $i <= 6; $i++)<i data-dot="{{ $i }}"></i>@endfor</div>
    <span class="qs-count" id="qs-count"></span>

    @if ($errors->any())
        <div class="qs-err" role="alert" style="margin-top:12px">{{ $errors->first() }}</div>
    @endif

    <form method="POST" action="{{ route('quick-site.create') }}" id="qs-form" enctype="multipart/form-data" novalidate>
        @csrf
        <input type="hidden" name="ref" value="{{ $ref }}">

        {{-- 1. Nome --}}
        <section class="qs-step" data-step="1">
            <span class="qs-gift">🎁 {{ __('Ti regaliamo 15 €') }}</span>
            <h1>{{ __('Il tuo sito web in pochi minuti') }}</h1>
            <label class="qs-field">
                <b>{{ __('Come si chiama la tua attività?') }}</b>
                <input name="name" id="in-name" required maxlength="120" autocomplete="organization" placeholder="{{ __('Es. Pizzeria da Mario') }}" value="{{ old('name', $tenant?->name) }}">
            </label>
            <p class="qs-note">{{ __('Lo vedi subito, senza registrarti.') }}</p>
        </section>

        {{-- 2. Cosa fai --}}
        <section class="qs-step" data-step="2">
            <h1>{{ __('Cosa fai?') }}</h1>
            <p class="qs-sub">{{ __('Due righe bastano: il resto lo scrive l\'IA.') }}</p>
            <label class="qs-field">
                <textarea name="description" id="in-description" required minlength="10" maxlength="600" aria-label="{{ __('Cosa fai?') }}" placeholder="{{ __('Es. Pizza nel forno a legna, anche da asporto. Facciamo pranzi per comunioni e feste.') }}">{{ old('description', $info['description'] ?? '') }}</textarea>
            </label>
            <label class="qs-field">
                <b>{{ __('In quale paese?') }}</b>
                <input name="comune" maxlength="80" autocomplete="address-level2" placeholder="{{ __('Es. Senise') }}" value="{{ old('comune', $info['comune'] ?? '') }}">
            </label>
        </section>

        {{-- 3. Contatti --}}
        <section class="qs-step" data-step="3" data-optional>
            <span class="qs-tag">{{ __('Facoltativo') }}</span>
            <h1>{{ __('Come ti trovano i clienti?') }}</h1>
            <label class="qs-field">
                <b>{{ __('Telefono o WhatsApp') }}</b>
                <input name="phone" type="tel" inputmode="tel" maxlength="30" autocomplete="tel" placeholder="{{ __('Es. 333 123 4567') }}" value="{{ old('phone', $tenant?->phone) }}">
            </label>
            <label class="qs-field">
                <b>{{ __('Indirizzo') }} <small>{{ __('(per la mappa)') }}</small></b>
                <input name="address" maxlength="200" autocomplete="street-address" placeholder="{{ __('Via, numero, città') }}" value="{{ old('address', $tenant?->address) }}">
            </label>
        </section>

        {{-- 4. Orari --}}
        <section class="qs-step" data-step="4" data-optional>
            <span class="qs-tag">{{ __('Facoltativo') }}</span>
            <h1>{{ __('Quando sei aperto?') }}</h1>
            <p class="qs-sub">{{ __('Così il sito mostra «Aperto ora».') }}</p>
            <div class="qs-days">
                @foreach ([1 => __('Lun'), 2 => __('Mar'), 3 => __('Mer'), 4 => __('Gio'), 5 => __('Ven'), 6 => __('Sab'), 7 => __('Dom')] as $n => $label)
                    <label><input type="checkbox" name="days[]" value="{{ $n }}" @checked(in_array($n, $selDays, true))><span>{{ $label }}</span></label>
                @endforeach
            </div>
            <div class="qs-times">
                <span>{{ __('Mattina') }}</span><input type="time" name="open1" aria-label="{{ __('Mattina') }}" value="{{ old('open1', $ranges[0][0] ?? '') }}"><input type="time" name="close1" aria-label="{{ __('Mattina') }}" value="{{ old('close1', $ranges[0][1] ?? '') }}">
                <span>{{ __('Pomeriggio') }}</span><input type="time" name="open2" aria-label="{{ __('Pomeriggio') }}" value="{{ old('open2', $ranges[1][0] ?? '') }}"><input type="time" name="close2" aria-label="{{ __('Pomeriggio') }}" value="{{ old('close2', $ranges[1][1] ?? '') }}">
            </div>
            <p class="qs-note" style="text-align:left;margin-bottom:14px">{{ __('Orario continuato? Compila solo «Mattina» (es. 9:00 – 19:00).') }}</p>
            <label class="qs-field">
                <input name="hours" maxlength="300" placeholder="{{ __('Note sugli orari (facoltativo): es. domenica su prenotazione') }}" value="{{ old('hours', $more['hours'] ?? '') }}">
            </label>
        </section>

        {{-- 5. Logo e foto --}}
        <section class="qs-step" data-step="5">
            <h1>{{ __('Il tuo logo') }}</h1>
            <p class="qs-sub">{{ __('Il sito prende i colori del tuo logo. Non ce l\'hai? Fai una foto all\'insegna o al biglietto da visita.') }}</p>
            <label class="qs-pick">
                <input type="file" name="logo" id="in-logo" accept="image/*" @if (empty($media['logo'])) required @endif>
                <span class="ico" id="logo-prev">@if (! empty($media['logo']))<img src="{{ $disk->url($media['logo']) }}" alt="">@else 🏷️ @endif</span>
                <span><b>{{ ! empty($media['logo']) ? __('Cambia il logo') : __('Scegli il logo') }}</b><small>{{ __('Una foto del logo o dell\'insegna') }}</small></span>
            </label>
            <label class="qs-pick">
                <input type="file" name="photos[]" id="in-photos" accept="image/*" multiple>
                <span class="ico">🖼️</span>
                <span><b>{{ __('Foto vere') }} <small>{{ __('(facoltative)') }}</small></b><small id="photos-note">{{ count($media['photos'] ?? []) ? __(':n foto già nel sito: sceglierne di nuove le sostituisce', ['n' => count($media['photos'])]) : __('Fino a 6: locale, lavori, prodotti') }}</small></span>
            </label>
            <div class="qs-err" id="err-logo" role="alert" hidden>{{ __('Scegli il logo: anche una foto dell\'insegna o del biglietto da visita va bene.') }}</div>
            <div class="qs-thumbs" id="thumbs">@foreach ($media['photos'] ?? [] as $p)<img src="{{ $disk->url($p) }}" alt="">@endforeach</div>
            @if ($errors->any())<p class="qs-note" style="text-align:left">{{ __('Se avevi scelto logo o foto, sceglili di nuovo.') }}</p>@endif
            <p class="qs-note" style="text-align:left">{{ __('Niente foto? Va bene lo stesso: mettiamo un disegno a tema.') }}</p>
        </section>

        {{-- 6. Sito in regola --}}
        <section class="qs-step" data-step="6" data-optional>
            <span class="qs-tag">{{ __('Facoltativo') }}</span>
            <h1>{{ __('Un sito in regola') }}</h1>
            <div class="qs-legal"><span aria-hidden="true">✅</span><span>{{ __('Privacy e cookie sono già pronti, con i dati della tua attività.') }}</span></div>
            <label class="qs-field">
                <b>{{ __('Partita IVA') }}</b>
                <input name="vat" inputmode="numeric" maxlength="16" placeholder="{{ __('11 cifre') }}" value="{{ old('vat', $more['vat'] ?? '') }}">
            </label>
            <label class="qs-field">
                <b>{{ __('Pagina Facebook') }}</b>
                <input name="facebook" maxlength="200" placeholder="facebook.com/…" value="{{ old('facebook', $more['facebook'] ?? '') }}">
            </label>
            <label class="qs-field">
                <b>Instagram</b>
                <input name="instagram" maxlength="200" placeholder="@…" value="{{ old('instagram', $more['instagram'] ?? '') }}">
            </label>
        </section>
    </form>

    <a class="qs-help" href="https://wa.me/{{ \App\Http\Controllers\QuickSiteController::WHATSAPP }}?text={{ rawurlencode(__('Ciao, vorrei aiuto per creare il mio sito')) }}" target="_blank" rel="noopener">💬 {{ __('Ti aiutiamo noi: :numero', ['numero' => \App\Http\Controllers\QuickSiteController::WHATSAPP_LABEL]) }}</a>
</main>

<div class="qs-bar">
    <div class="qs-nav">
        <button class="qs-btn qs-btn--light qs-back" type="button" id="qs-back" aria-label="{{ __('Indietro') }}">←</button>
        <button class="qs-btn" type="button" id="qs-next"></button>
    </div>
</div>

<div class="qs-wait" id="qs-wait" role="status" aria-live="polite">
    <div class="qs-spin"></div>
    <b>{{ __('L\'IA sta scrivendo il tuo sito…') }}</b>
    <p>{{ __('Ci vuole circa mezzo minuto. Non chiudere la pagina.') }}</p>
</div>

<script>
(function () {
    const TXT = {!! json_encode([
        'next' => __('Avanti').' →',
        'skip' => __('Salta').' →',
        'create' => '✨ '.__('Crea il mio sito'),
        'of' => __('Passo :n di 6'),
        'chosen' => __(':n foto scelte'),
    ], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) !!};
    const form = document.getElementById('qs-form');
    const steps = [...form.querySelectorAll('.qs-step')];
    const next = document.getElementById('qs-next');
    const back = document.getElementById('qs-back');
    let cur = {{ $errStep }};

    // Un passo facoltativo senza niente scritto: il tasto dice «Salta».
    function filled(step) {
        return [...step.querySelectorAll('input:not([type=hidden]), textarea')].some(i => (i.type === 'checkbox' ? i.checked : (i.type === 'file' ? i.files.length : i.value.trim() !== '')));
    }
    function render() {
        steps.forEach(s => s.classList.toggle('on', +s.dataset.step === cur));
        document.querySelectorAll('[data-dot]').forEach(d => d.classList.toggle('on', +d.dataset.dot <= cur));
        document.getElementById('qs-count').textContent = TXT.of.replace(':n', cur);
        back.style.display = cur > 1 ? '' : 'none';
        const step = steps[cur - 1];
        const skip = step.hasAttribute('data-optional') && !filled(step);
        next.textContent = cur === steps.length ? TXT.create : (skip ? TXT.skip : TXT.next);
        next.classList.toggle('qs-btn--light', skip && cur < steps.length);
    }
    function valid() {
        const bad = [...steps[cur - 1].querySelectorAll('input, textarea')].find(i => !i.checkValidity());
        if (bad && bad.type === 'file') { document.getElementById('err-logo').hidden = false; return false; }
        if (bad) { bad.reportValidity(); bad.focus(); return false; }
        return true;
    }
    function go(n) {
        cur = Math.max(1, Math.min(steps.length, n));
        render();
        window.scrollTo({ top: 0, behavior: 'smooth' });
        const first = steps[cur - 1].querySelector('input:not([type=checkbox]):not([type=file]):not([type=time]), textarea');
        if (first && !first.value && cur > 1) first.focus({ preventScroll: true });
    }
    next.addEventListener('click', () => {
        if (!valid()) return;
        if (cur < steps.length) return go(cur + 1);
        document.getElementById('qs-wait').classList.add('on');
        next.disabled = true;
        form.submit();
    });
    back.addEventListener('click', () => go(cur - 1));
    form.addEventListener('input', render);
    form.addEventListener('change', render);
    // Invio sulla tastiera = Avanti (non manda il modulo a metà).
    form.addEventListener('keydown', e => { if (e.key === 'Enter' && e.target.tagName === 'INPUT') { e.preventDefault(); next.click(); } });
    window.addEventListener('pageshow', () => { document.getElementById('qs-wait').classList.remove('on'); next.disabled = false; });

    // Foto rimpicciolite sul telefono prima dell'invio (max 1600 px): si carica in fretta anche con poca rete.
    async function shrink(input, max) {
        const files = [...input.files].slice(0, max);
        if (!files.length || !window.DataTransfer || !window.createImageBitmap) return files;
        const dt = new DataTransfer();
        for (const f of files) {
            try {
                const bmp = await createImageBitmap(f);
                const k = Math.min(1, 1600 / Math.max(bmp.width, bmp.height));
                const c = document.createElement('canvas');
                c.width = Math.round(bmp.width * k); c.height = Math.round(bmp.height * k);
                c.getContext('2d').drawImage(bmp, 0, 0, c.width, c.height);
                const png = f.type === 'image/png';
                const blob = await new Promise(r => c.toBlob(r, png ? 'image/png' : 'image/jpeg', 0.85));
                dt.items.add(blob ? new File([blob], f.name.replace(/\.\w+$/, '') + (png ? '.png' : '.jpg'), { type: blob.type }) : f);
            } catch (e) { dt.items.add(f); }
        }
        input.files = dt.files;
        return [...input.files];
    }
    document.getElementById('in-logo').addEventListener('change', async e => {
        const [f] = await shrink(e.target, 1);
        if (f) document.getElementById('logo-prev').innerHTML = '<img src="' + URL.createObjectURL(f) + '" alt="">';
        document.getElementById('err-logo').hidden = true;
        render();
    });
    document.getElementById('in-photos').addEventListener('change', async e => {
        const files = await shrink(e.target, 6);
        const box = document.getElementById('thumbs');
        box.innerHTML = '';
        files.forEach(f => { const i = new Image(); i.src = URL.createObjectURL(f); box.appendChild(i); });
        document.getElementById('photos-note').textContent = TXT.chosen.replace(':n', files.length);
        render();
    });

    render();
})();
</script>
</body>
</html>
