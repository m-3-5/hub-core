<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#6366f1">
    <title>{{ (($forSite ?? false) || old('first_module') === 'website') ? __('Crea il tuo sito — Hub Core') : __('Registrati — Hub Core') }}</title>
    <meta name="robots" content="noindex">
    @include('layouts.partials.favicon')
    @include('layouts.partials.wizard-css', ['color' => '#4c2fe0'])
@include('layouts.partials.ui')
</head>
<body>
@php
    $offer = (int) config('services.hub_billing.launch_offer_price_eur', 1);
    $monthly = (int) config('services.hub_billing.monthly_price_eur', 9);
    $forSite = (bool) ($forSite ?? false) || old('first_module') === 'website';
    $premiumMonthly = (int) config('services.hub_billing.tiers.premium.monthly', 19);
    $freeDays = (int) config('services.hub_billing.free_days', 30);
@endphp
<div class="wz">
    <div class="wz-top">
        <a class="wz-x" href="{{ route('welcome') }}" id="wz-exit" aria-label="{{ __('Esci') }}">✕</a>
        <div class="wz-progress"><i id="wz-bar"></i></div>
        <div class="wz-count" id="wz-count"></div>
    </div>

    <form id="wz-form" class="wz-stage" method="POST" action="{{ route('registration.store') }}" novalidate>
        @csrf
        @if ($errors->any())
            <div class="banner bad">{{ $errors->first() }}</div>
        @endif

        <input type="hidden" name="type" id="f-type" value="{{ old('type') }}">
        <input type="hidden" name="first_module" id="f-module" value="{{ old('first_module', $forSite ? 'website' : '') }}">
        <input type="hidden" name="source" value="{{ old('source', $source ?? '') }}">
        <input type="hidden" name="company_name" id="f-company" value="{{ old('company_name') }}">
        <input type="hidden" name="contact_name" id="f-contact" value="{{ old('contact_name') }}">
        <input type="hidden" name="email" id="f-email" value="{{ old('email') }}">
        <input type="hidden" name="phone" id="f-phone" value="{{ old('phone') }}">

        <section class="wz-step" data-step="type">
            @if ($forSite)
            <span class="ai">{{ __('✨ Il tuo sito con l\'IA') }}</span>
            <h1>{{ __('Per chi è il sito?') }}</h1>
            <p class="sub">{{ __('Registrati gratis: poi l\'IA scrive il sito per te.') }}</p>
            @else
            <h1>{{ __('Come vuoi usare Hub Core?') }}</h1>
            <p class="sub">{{ __('Scegli: ti preparo lo spazio giusto.') }}</p>
            @endif
            <div class="choices">
                <button type="button" class="choice" data-type="azienda"><span class="ico">🏢</span><span>{!! __('<b>Azienda</b><small>Negozio, studio, attività con clienti</small>') !!}</span></button>
                <button type="button" class="choice" data-type="privato"><span class="ico">👤</span><span>{!! __('<b>Privato</b><small>:primo</small>', ['primo' => e($forSite ? __('Il tuo sito personale') : __('Annunci gratis, e il tuo sito a 1 €'))]) !!}</span></button>
                <button type="button" class="choice" data-type="ente"><span class="ico">🏛️</span><span>{!! __('<b>Ente o associazione</b><small>Eventi, comunicazioni, iniziative</small>') !!}</span></button>
            </div>
            <div class="err" id="err-type"></div>
            <p class="hint" style="text-align:center;margin:14px 0 0">{!! __('Hai già un account? <a href=":primo" style="display:inline-flex;min-height:48px;align-items:center;font-weight:700">Accedi</a>', ['primo' => e(route('admin.login'))]) !!}</p>
            @if (\App\Http\Controllers\GoogleLoginController::configured())
                <div style="margin-top:22px">
                    <p class="hint" style="text-align:center;margin:0 0 10px">{{ __('Più veloce: niente email da confermare') }}</p>
                    @include('layouts.partials.google-button', ['googleParams' => ['per' => $forSite ? 'sito' : null, 'ref' => $source ?? null], 'googleLabel' => __('Registrati con Google'), 'googleOr' => false])
                </div>
            @endif
        </section>

        <section class="wz-step" data-step="module">
            <h1>{{ __('Da dove vuoi cominciare?') }}</h1>
            <p class="sub">{{ __('Attivo subito il primo modulo, gli altri li aggiungi quando vuoi.') }}</p>
            <div class="choices">
                <button type="button" class="choice" data-module="promo"><span class="ico">✨</span><span>{!! __('<b>Promo</b><small>Volantini e offerte online in pochi tocchi</small>') !!}</span></button>
                <button type="button" class="choice" data-module="services"><span class="ico">💆</span><span>{!! __('<b>Servizi e prodotti</b><small>Vendi con pagamento online</small>') !!}</span></button>
            </div>
            <div class="err" id="err-module"></div>
        </section>

        <section class="wz-step" data-step="company">
            <h1 id="h-company">{{ __('Come si chiama la tua attività?') }}</h1>
            <p class="sub" id="sub-company">{{ __('Lo useremo per personalizzare tutto quello che crei.') }}</p>
            <input class="field" id="in-company" type="text" maxlength="120" autocomplete="organization" placeholder="{{ __('Es. Salone Anna') }}">
            <div class="err" id="err-company"></div>
        </section>

        <section class="wz-step" data-step="contact">
            <h1>{{ __('E tu come ti chiami?') }}</h1>
            <p class="sub">{{ __('Così so come chiamarti.') }}</p>
            <input class="field" id="in-contact" type="text" maxlength="120" autocomplete="name" placeholder="{{ __('Es. Anna Rossi') }}">
            <div class="err" id="err-contact"></div>
        </section>

        <section class="wz-step" data-step="email">
            <h1>{{ __('Qual è la tua email?') }}</h1>
            <p class="sub">{{ __('Ti mando un link per confermare: serve per entrare e per recuperare l\'account.') }}</p>
            <input class="field" id="in-email" type="email" inputmode="email" maxlength="190" autocomplete="email" placeholder="{{ __('la-tua-email@esempio.it') }}">
            <div class="err" id="err-email"></div>
        </section>

        <section class="wz-step" data-step="phone">
            <h1>{{ __('Vuoi lasciarmi un telefono?') }}</h1>
            <p class="sub">{{ __('Facoltativo: ti serve solo se vuoi essere richiamato.') }}</p>
            <input class="field" id="in-phone" type="tel" inputmode="tel" maxlength="30" autocomplete="tel" placeholder="{{ __('es. 333 1234567') }}">
            <div class="err" id="err-phone"></div>
        </section>

        <section class="wz-step" data-step="review">
            <h1>{{ __('Tutto pronto?') }}</h1>
            <p class="sub" id="sub-review"></p>
            <div class="sum"><div class="sum-body"><div class="rows" id="sum-rows" style="margin-top:0;border-top:0"></div></div></div>
            <p class="hint" id="note-offer"></p>
            <p class="hint">{{ __('Registrandoti accetti che usiamo i tuoi dati solo per gestire il tuo account. Puoi cancellarli quando vuoi.') }} <a href="{{ route('privacy') }}" target="_blank" rel="noopener">{{ __('Leggi la privacy') }}</a></p>
        </section>
    </form>

    <div class="wz-bar">
        <div class="wz-bar-in">
            <button type="button" class="btn ghost" id="b-back" hidden>{{ __('Indietro') }}</button>
            <button type="button" class="btn main" id="b-next">{{ __('Avanti') }}</button>
        </div>
    </div>
</div>

<div class="veil" id="veil"><div><div class="spin"></div><b style="font-size:1.2rem">{{ __('Un attimo…') }}</b><p style="color:#6b6b7b;margin:8px 0 0">{{ __('Ti sto mandando l\'email di conferma.') }}</p></div></div>

<script>
(function () {
    const OFFER = @json($offer), MONTHLY = @json($monthly), FOR_SITE = @json($forSite), PREMIUM = @json($premiumMonthly), FREE_DAYS = @json($freeDays);
    const $ = (id) => document.getElementById(id);
    const form = $('wz-form');
    const sections = Object.fromEntries([...document.querySelectorAll('[data-step]')].map(s => [s.dataset.step, s]));
    const esc = (t) => String(t).replace(/[&<>"]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));
    const TYPES = { azienda: {{ \Illuminate\Support\Js::from(__('Azienda')) }}, privato: {{ \Illuminate\Support\Js::from(__('Privato')) }}, ente: {{ \Illuminate\Support\Js::from(__('Ente')) }} };
    const MODULES = { promo: {{ \Illuminate\Support\Js::from(__('Promo')) }}, services: {{ \Illuminate\Support\Js::from(__('Servizi e prodotti')) }}, website: {{ \Illuminate\Support\Js::from(__('Sito web con l\'IA')) }} };

    const state = {
        type: $('f-type').value, module: $('f-module').value, company: $('f-company').value,
        contact: $('f-contact').value, email: $('f-email').value, phone: $('f-phone').value,
    };
    // Il privato non sceglie il modulo e usa lo stesso nome per tutto.
    // Chi arriva per il sito non sceglie il modulo: è già «Sito web».
    // Per il sito il nome del titolare e il telefono non servono adesso: meno passi, meno abbandoni.
    const steps = () => FOR_SITE ? ['type', 'company', 'email', 'review'] : state.type === 'privato' ? ['type', 'company', 'email', 'phone', 'review']
        : ['type', 'module', 'company', 'contact', 'email', 'phone', 'review'];
    let current = state.type && state.email ? 'review' : 'type';
    let busy = false;

    const err = (k, msg) => { const e = $('err-' + k); if (e) e.textContent = msg || ''; return !msg; };

    function show(id, back) {
        current = id;
        const list = steps(), i = list.indexOf(id);
        Object.values(sections).forEach(s => s.classList.remove('on', 'back'));
        sections[id].classList.add('on');
        if (back) sections[id].classList.add('back');
        $('wz-bar').style.width = ((i + 1) / list.length * 100) + '%';
        $('wz-count').textContent = (i + 1) + '/' + list.length;
        $('b-back').hidden = i === 0;
        $('b-next').textContent = id === 'review' ? {{ \Illuminate\Support\Js::from(__('Registrati')) }} : {{ \Illuminate\Support\Js::from(__('Avanti')) }};
        $('b-next').style.display = (id === 'type' || id === 'module') ? 'none' : '';
        if (id === 'company') {
            const p = state.type === 'privato';
            $('h-company').textContent = p ? {{ \Illuminate\Support\Js::from(__('Come ti chiami?')) }} : (state.type === 'ente' ? {{ \Illuminate\Support\Js::from(__('Come si chiama il tuo ente?')) }} : {{ \Illuminate\Support\Js::from(__('Come si chiama la tua attività?')) }});
            $('sub-company').textContent = p ? {{ \Illuminate\Support\Js::from(__('Nome e cognome.')) }} : {{ \Illuminate\Support\Js::from(__('Lo useremo per personalizzare tutto quello che crei.')) }};
            $('in-company').placeholder = p ? {{ \Illuminate\Support\Js::from(__('Es. Mario Rossi')) }} : {{ \Illuminate\Support\Js::from(__('Es. Salone Anna')) }};
            $('in-company').value = state.company;
        }
        if (id === 'contact') $('in-contact').value = state.contact;
        if (id === 'email') $('in-email').value = state.email;
        if (id === 'phone') $('in-phone').value = state.phone;
        if (id === 'review') renderReview();
        window.scrollTo({ top: 0 });
        const f = { company: 'in-company', contact: 'in-contact', email: 'in-email', phone: 'in-phone' }[id];
        if (f) setTimeout(() => $(f).focus({ preventScroll: true }), 320);
    }

    function go(delta) {
        const list = steps();
        show(list[Math.max(0, Math.min(list.indexOf(current) + delta, list.length - 1))], delta < 0);
    }

    function validate(id) {
        if (id === 'company') {
            state.company = $('in-company').value.trim();
            if (state.type === 'privato') state.contact = state.company;
            return err('company', state.company.length < 2 ? {{ \Illuminate\Support\Js::from(__('Scrivi almeno 2 lettere.')) }} : '');
        }
        if (id === 'contact') {
            state.contact = $('in-contact').value.trim();
            return err('contact', state.contact.length < 2 ? {{ \Illuminate\Support\Js::from(__('Scrivi il tuo nome.')) }} : '');
        }
        if (id === 'email') {
            state.email = $('in-email').value.trim();
            return err('email', /^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(state.email) ? '' : {{ \Illuminate\Support\Js::from(__('Scrivi un indirizzo email valido.')) }});
        }
        if (id === 'phone') {
            state.phone = $('in-phone').value.trim();
            return err('phone', state.phone && !/^[0-9+()\s.\-]{6,30}$/.test(state.phone) ? {{ \Illuminate\Support\Js::from(__('Controlla il numero: usa solo cifre.')) }} : '');
        }
        return true;
    }

    function renderReview() {
        const rows = [];
        const row = (label, value, step) => rows.push(`<div class="row"><span>${label}</span><b>${esc(value || '—')}</b><a data-go="${step}">{{ __('Modifica') }}</a></div>`);
        row({{ \Illuminate\Support\Js::from(__('Tipo')) }}, TYPES[state.type], 'type');
        if (state.type !== 'privato' && !FOR_SITE) row({{ \Illuminate\Support\Js::from(__('Primo modulo')) }}, MODULES[state.module], 'module');
        row(state.type === 'privato' ? {{ \Illuminate\Support\Js::from(__('Nome')) }} : {{ \Illuminate\Support\Js::from(__('Attività')) }}, state.company, 'company');
        if (state.type !== 'privato' && !FOR_SITE) row({{ \Illuminate\Support\Js::from(__('Tuo nome')) }}, state.contact, 'contact');
        row({{ \Illuminate\Support\Js::from(__('Email')) }}, state.email, 'email');
        if (!FOR_SITE) row({{ \Illuminate\Support\Js::from(__('Telefono')) }}, state.phone, 'phone');
        $('sum-rows').innerHTML = rows.join('');
        $('sum-rows').querySelectorAll('[data-go]').forEach(a => a.addEventListener('click', () => show(a.dataset.go)));
        $('sub-review').textContent = {{ \Illuminate\Support\Js::from(__('Ti mando un\'email: un clic e il tuo spazio è attivo.')) }};
        $('note-offer').textContent = state.type === 'privato' && !FOR_SITE
            ? {{ \Illuminate\Support\Js::from(__('Registrarsi è gratis, come gli annunci. Paghi col credito solo se pubblichi altro o ti fai il sito.')) }}
            : FOR_SITE
            ? {{ \Illuminate\Support\Js::from(__('Il sito costa 1 €, già coperto dai 15 € di credito in regalo. Niente carta, nessun canone mensile obbligatorio.')) }}
            : {{ \Illuminate\Support\Js::from(__('Registrarsi è gratis. Paghi col credito solo quello che pubblichi. Gli annunci sono gratis.')) }};
    }

    function next() {
        if (busy || !validate(current)) return;
        if (current === 'review') return submit();
        go(1);
    }

    function submit() {
        busy = true;
        $('f-type').value = state.type;
        $('f-module').value = state.type === 'privato' && !FOR_SITE ? '' : state.module;
        $('f-company').value = state.company;
        $('f-contact').value = state.type === 'privato' || FOR_SITE ? state.company : state.contact;
        $('f-email').value = state.email;
        $('f-phone').value = state.phone;
        if (state.type === 'privato' && !FOR_SITE) $('f-module').disabled = true;
        $('veil').classList.add('on');
        form.submit();
    }

    document.querySelectorAll('[data-type]').forEach(b => b.addEventListener('click', () => {
        state.type = b.dataset.type;
        document.querySelectorAll('[data-type]').forEach(x => x.classList.toggle('on', x === b));
        if (state.type !== 'privato' && !state.module && !FOR_SITE) { show('module'); return; }
        go(1);
    }));
    document.querySelectorAll('[data-module]').forEach(b => b.addEventListener('click', () => {
        state.module = b.dataset.module;
        document.querySelectorAll('[data-module]').forEach(x => x.classList.toggle('on', x === b));
        go(1);
    }));

    $('b-next').addEventListener('click', next);
    $('b-back').addEventListener('click', () => { if (!busy) go(-1); });
    form.addEventListener('keydown', (e) => { if (e.key === 'Enter') { e.preventDefault(); next(); } });

    show(current);
})();
</script>
</body>
</html>
