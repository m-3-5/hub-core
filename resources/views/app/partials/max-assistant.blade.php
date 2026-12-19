<style>
    /* Tasto sempre visibile «Chiedi a Max Junior» (proposta C, scelta di Max 19/12/2026) */
    .max-fab {
        position: fixed;
        right: 16px;
        bottom: 24px;
        display: inline-flex; align-items: center; gap: 10px;
        min-height: 56px;
        padding: 6px 18px 6px 6px;
        border: 0;
        border-radius: 999px;
        background: #4c2fe0;
        color: #fff;
        font: inherit; font-weight: 800; font-size: 1rem;
        cursor: pointer;
        z-index: 60;
        box-shadow: 0 12px 28px rgba(76, 47, 224, .38);
    }
    .max-fab .mj-ava { border: 2px solid #fff; }
    @media (max-width: 860px) {
        .max-fab { bottom: calc(64px + env(safe-area-inset-bottom) + 16px); }
        /* sul telefono il tasto «Aiuto» sta in alto tra i tasti (non copre i riquadri; segnalazione di Max Junior 19/12/2026) */
        .max-fab { display: none; }
    }
    .max-mascot-body { animation: max-bounce 2.6s ease-in-out infinite; transform-origin: center; }
    @keyframes max-bounce {
        0%, 100% { transform: translateY(0) rotate(0deg); }
        50% { transform: translateY(-6px) rotate(-2.5deg); }
    }
    .max-mascot-lid { animation: max-mascot-blink 4.6s ease-in-out .1s infinite; transform-origin: center; }
    @keyframes max-mascot-blink {
        0%, 90%, 100% { transform: scaleY(1); }
        93% { transform: scaleY(.08); }
    }
    .max-mascot-intro { animation: max-mascot-look-intro 2.4s cubic-bezier(.4,0,.2,1) forwards; }
    @keyframes max-mascot-look-intro {
        0%   { transform: translate(0, 0); }
        18%  { transform: translate(4.5px, 0); }
        38%  { transform: translate(-4.5px, .5px); }
        58%  { transform: translate(-1px, -3px); }
        78%  { transform: translate(2px, 1.5px); }
        100% { transform: translate(0, 0); }
    }
    .max-mascot-idle { animation: max-mascot-look-idle 7s ease-in-out infinite; }
    @keyframes max-mascot-look-idle {
        0%, 55%, 100% { transform: translate(0, 0); }
        62% { transform: translate(3px, .5px); }
        75% { transform: translate(-3px, 0); }
        85% { transform: translate(0, -2px); }
    }
    @media (prefers-reduced-motion: reduce) {
        .max-mascot-body, .max-mascot-lid, .max-mascot-pupil { animation: none !important; }
    }
    .max-panel {
        position: fixed;
        right: 16px;
        bottom: 92px;
        width: min(340px, calc(100vw - 32px));
        max-height: min(600px, calc(100dvh - 140px));
        background: var(--card, #fff);
        border-radius: 22px;
        box-shadow: 0 20px 60px rgba(15, 23, 42, .25);
        z-index: 61;
        display: flex;
        flex-direction: column;
        overflow: hidden;
    }
    .max-panel[hidden] { display: none; }
    @media (max-width: 860px) {
        .max-panel { bottom: calc(64px + env(safe-area-inset-bottom) + 88px); }
    }
    .max-header {
        display: flex; align-items: center; gap: 10px;
        padding: 14px 16px;
        background: linear-gradient(135deg, var(--accent), color-mix(in srgb, var(--accent) 70%, #1e1b4b));
        color: #fff;
    }
    .max-header .max-avatar { display: flex; }
    .max-header strong { flex: 1; }
    .max-header button {
        background: rgba(255,255,255,.2); border: 0; color: #fff;
        width: 26px; height: 26px; border-radius: 50%; cursor: pointer; font-size: .85rem;
    }
    .max-body { padding: 16px; overflow-y: auto; display: flex; flex-direction: column; gap: 14px; }
    .max-step[hidden] { display: none; }
    .max-bubble {
        background: var(--bg, #f4f6fb);
        border-radius: 16px 16px 16px 4px;
        padding: 10px 14px;
        font-size: .92rem;
        line-height: 1.4;
    }
    .max-choices { display: flex; flex-direction: column; gap: 8px; margin-top: 10px; }
    .max-chip {
        background: color-mix(in srgb, var(--accent) 12%, #fff);
        border: 1px solid color-mix(in srgb, var(--accent) 30%, #fff);
        color: var(--text, #0f172a);
        border-radius: 12px;
        padding: 10px 14px;
        font-weight: 600;
        font-size: .88rem;
        cursor: pointer;
        text-align: left;
    }
    .max-field { display: block; margin-top: 10px; font-size: .82rem; font-weight: 600; }
    .max-field small { font-weight: 400; color: var(--muted, #64748b); }
    .max-field input[type=text], .max-field textarea {
        width: 100%; margin-top: 4px; padding: 8px 10px;
        border: 1px solid #e2e8f0; border-radius: 10px; font-family: inherit; font-size: .88rem;
    }
    .max-file { margin-top: 10px; width: 100%; font-size: .85rem; }
    .max-color-row { display: flex; align-items: center; gap: 10px; margin-top: 10px; }
    .max-color-row input[type=color] { width: 48px; height: 40px; border: 0; border-radius: 10px; padding: 0; cursor: pointer; }
    .max-next, .max-submit {
        margin-top: 12px; width: 100%; padding: 10px; border: 0; border-radius: 12px;
        background: var(--accent); color: #fff; font-weight: 700; cursor: pointer;
    }
    .max-next:disabled { opacity: .4; cursor: default; }
    .max-skip {
        margin-top: 8px; width: 100%; padding: 8px; border: 0; background: none;
        color: var(--muted, #64748b); font-size: .82rem; cursor: pointer; text-decoration: underline;
    }
    .max-radio-row { display: flex; flex-direction: column; gap: 6px; font-size: .88rem; margin-top: 8px; }
    .max-already {
        font-size: .82rem; color: var(--muted, #64748b); margin-top: 8px; font-style: italic;
    }
</style>

<button type="button" class="max-fab" id="max-fab" aria-label="{{ __('Apri aiuto e assistenza') }}">
    @include('partials.max-junior-avatar', ['size' => 44])
    <span>{{ __('Aiuto') }}</span>
</button>

<div class="max-panel" id="max-panel" hidden>
    <div class="max-header">
        <span class="max-avatar">@include('partials.max-junior-avatar', ['size' => 34])</span>
        <strong>{{ __('Aiuto e assistenza') }}</strong>
        <button type="button" id="max-close" aria-label="{{ __('Chiudi') }}">✕</button>
    </div>
    <div class="max-body" id="max-body">
        <div class="max-step" data-step="greeting">
            <div class="max-bubble">{{ __('Ciao! Cosa vuoi fare oggi?') }}</div>
            <div class="max-choices">
                <button type="button" class="max-chip" data-next-target="what">✨ {{ __('Pubblica una promo') }}</button>
                @php $servicesModule = $ownModules->firstWhere('key', 'services'); @endphp
                @if ($servicesModule && $servicesModule['active'] && $servicesModule['url'])
                    <a href="{{ $servicesModule['url'] }}" class="max-chip" style="display:block;text-decoration:none">💆 {{ __('Servizi') }}</a>
                @endif
            </div>
            <div class="max-bubble" style="margin-top:14px">{{ __('Altro? Scrivimi cosa ti serve, un problema o un\'idea — ci penso io.') }}</div>
            <form method="POST" action="{{ route('admin.max.query', $tenant) }}">
                @csrf
                <textarea name="message" rows="2" maxlength="1000" required placeholder="{{ __('Es. vorrei vendere prodotti online, oppure: il volantino non mi convince...') }}" style="width:100%;padding:8px 10px;margin-top:8px;border:1px solid #e2e8f0;border-radius:10px;font-family:inherit;font-size:.88rem"></textarea>
                <button type="submit" class="max-submit">{{ __('Invia a Max') }}</button>
            </form>
        </div>

        <form method="POST" action="{{ route('admin.promos.store', $tenant) }}" enctype="multipart/form-data" id="max-promo-form">
            @csrf
            <input type="hidden" name="promo_source" value="upload" id="max-promo-source">
            <input type="hidden" name="visual_tier" value="base">

            <div class="max-step" data-step="what" hidden>
                <div class="max-bubble">{{ __('Cosa vuoi promuovere?') }}</div>
                <label class="max-field">
                    <input type="text" name="promo_hint" maxlength="500" placeholder="{{ __('Es. sconto 20% su taglio e piega') }}">
                </label>
                <button type="button" class="max-next" data-next>{{ __('Avanti') }}</button>
            </div>

            <div class="max-step" data-step="description" hidden>
                <div class="max-bubble">{{ __('Vuoi aggiungere una descrizione più ampia? Se la lasci vuota ci pensa l\'IA leggendo il volantino.') }}</div>
                <label class="max-field">
                    <textarea name="manual_description" maxlength="2000" rows="2" placeholder="{{ __('Facoltativo') }}"></textarea>
                </label>
                <button type="button" class="max-next" data-next>{{ __('Avanti') }}</button>
            </div>

            <div class="max-step" data-step="image" hidden>
                <div class="max-bubble">{{ __('Carica la foto o il volantino della promo — oppure, se non ne hai una, te lo creo io.') }}</div>
                <input type="file" name="image" accept="image/*" required class="max-file" id="max-image-input">
                <button type="button" class="max-next" data-next id="max-next-image" disabled>{{ __('Avanti') }}</button>
                <button type="button" class="max-skip" id="max-generate-flyer">✨ {{ __('Non ho una foto, generamela tu') }}</button>
            </div>

            @unless ($brandHasColor)
                <div class="max-step" data-step="color" hidden>
                    <div class="max-bubble">{{ __('Vuoi salvare i colori del tuo brand? Li riuseremo sempre da qui in poi.') }}</div>
                    <div class="max-color-row">
                        <input type="color" name="brand_color" id="max-color-input" value="{{ $tenant->primary_color ?? '#6366f1' }}">
                        <span style="font-size:.82rem;color:var(--muted,#64748b)">{{ __('Scegli il colore principale') }}</span>
                    </div>
                    <button type="button" class="max-next" data-next>{{ __('Salva e continua') }}</button>
                    <button type="button" class="max-skip" data-next data-disable-field="max-color-input">{{ __('Salta per ora') }}</button>
                </div>
            @endunless

            @unless ($brandHasLogo)
                <div class="max-step" data-step="logo" hidden>
                    <div class="max-bubble">{{ __('Vuoi aggiungere il logo della tua attività? Lo riuseremo per le prossime promo.') }}</div>
                    <input type="file" name="logo" accept="image/*" class="max-file">
                    <button type="button" class="max-next" data-next>{{ __('Salva e continua') }}</button>
                    <button type="button" class="max-skip" data-next>{{ __('Salta per ora') }}</button>
                </div>
            @endunless

            <div class="max-step" data-step="active" hidden>
                <div class="max-bubble">{{ __('La promo resta sempre attiva, senza scadenza?') }}</div>
                <div class="max-radio-row">
                    <label><input type="radio" name="always_active" value="1" checked> {{ __('Sì, sempre attiva') }}</label>
                    <label><input type="radio" name="always_active" value="0"> {{ __('No, la imposto dopo') }}</label>
                </div>
                <button type="submit" class="max-submit">{{ __('Crea la bozza') }} →</button>
            </div>
        </form>
    </div>
</div>

<script>
(function () {
    const fab = document.getElementById('max-fab');
    const panel = document.getElementById('max-panel');
    const close = document.getElementById('max-close');
    const body = document.getElementById('max-body');
    const steps = Array.from(body.querySelectorAll('.max-step'));
    const imageInput = document.getElementById('max-image-input');
    const nextImage = document.getElementById('max-next-image');
    const promoSource = document.getElementById('max-promo-source');
    const generateFlyerBtn = document.getElementById('max-generate-flyer');

    function showStep(name) {
        steps.forEach(s => { s.hidden = s.dataset.step !== name; });
    }

    function goNext(fromEl) {
        const currentStep = fromEl.closest('.max-step');
        const idx = steps.indexOf(currentStep);
        const next = steps[idx + 1];
        if (next) showStep(next.dataset.step);
    }

    const toggle = () => {
        panel.hidden = !panel.hidden;
        if (!panel.hidden) showStep('greeting');
    };
    fab.addEventListener('click', toggle);
    document.querySelectorAll('[data-max-open]').forEach((b) => b.addEventListener('click', toggle));
    close.addEventListener('click', () => {
        panel.hidden = true;
        sessionStorage.setItem('maxDismissed', '1');
    });

    // Si apre da solo solo su schermi larghi: altrimenti copre la home appena entri.
    if (!sessionStorage.getItem('maxDismissed') && window.innerWidth >= 1200) {
        setTimeout(() => {
            panel.hidden = false;
            showStep('greeting');
        }, 1200);
    }

    body.querySelectorAll('[data-next-target]').forEach(btn => {
        btn.addEventListener('click', () => showStep(btn.dataset.nextTarget));
    });

    body.querySelectorAll('[data-next]').forEach(btn => {
        btn.addEventListener('click', () => {
            if (btn.dataset.disableField) {
                const field = document.getElementById(btn.dataset.disableField);
                if (field) field.disabled = true;
            }
            goNext(btn);
        });
    });

    if (generateFlyerBtn) {
        generateFlyerBtn.addEventListener('click', () => {
            promoSource.value = 'svg';
            imageInput.required = false;
            imageInput.disabled = true;
            goNext(generateFlyerBtn);
        });
    }

    if (imageInput) {
        imageInput.addEventListener('change', () => {
            nextImage.disabled = !imageInput.files.length;
        });
    }

    document.querySelectorAll('.max-mascot-pupil').forEach(el => {
        el.addEventListener('animationend', e => {
            if (e.animationName === 'max-mascot-look-intro') {
                el.classList.remove('max-mascot-intro');
                el.classList.add('max-mascot-idle');
            }
        });
    });

    const promoForm = document.getElementById('max-promo-form');
    promoForm?.addEventListener('submit', function () {
        const btn = promoForm.querySelector('.max-submit');
        if (!btn || btn.disabled) return;
        btn.disabled = true;
        btn.style.opacity = '0.6';
        btn.textContent = @json(__('Creazione in corso…'));
    });
})();
</script>
