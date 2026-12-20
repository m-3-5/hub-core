@extends('layouts.admin')

@section('title', __('Profilo — :nome', ['nome' => $tenant->name]))

@section('content')
<style>
    .profile-wrap { display: grid; grid-template-columns: 1fr 320px; gap: 24px; align-items: start; }
    @media (max-width: 900px) { .profile-wrap { grid-template-columns: 1fr; } }

    .profile-header {
        display: flex; align-items: center; gap: 16px;
        margin-bottom: 24px;
    }
    .profile-avatar {
        width: 64px; height: 64px; border-radius: 20px;
        background: linear-gradient(145deg, var(--pv-color, #6366f1), color-mix(in srgb, var(--pv-color, #6366f1) 60%, #1e1b4b));
        display: grid; place-items: center; overflow: hidden;
        box-shadow: 0 10px 24px rgba(15,23,42,.15); flex-shrink: 0;
    }
    .profile-avatar img { width: 100%; height: 100%; object-fit: cover; }
    .profile-avatar span { color: #fff; font-size: 1.6rem; font-weight: 800; }
    .profile-header h1 { margin: 0 0 4px; font-size: 1.5rem; }
    .profile-header p { margin: 0; color: #666; font-size: .92rem; }

    .pcard { background: #fff; border-radius: 20px; padding: 26px 24px; box-shadow: 0 2px 16px rgba(15,23,42,.06); margin-bottom: 20px; }
    .pcard-head { display: flex; align-items: center; gap: 10px; margin-bottom: 18px; }
    .pcard-icon { font-size: 1.3rem; }
    .pcard-head h2 { margin: 0; font-size: 1.05rem; }
    .pcard-head p { margin: 2px 0 0; color: #888; font-size: .82rem; }

    .pfield { margin-bottom: 16px; }
    .pfield label { display: block; font-weight: 600; font-size: .85rem; margin-bottom: 6px; }
    .pfield input[type=text], .pfield input[type=tel], .pfield input[type=url], .pfield input[type=email], .pfield select {
        width: 100%; padding: 11px 12px; border: 1px solid #e2e8f0; border-radius: 10px; font-family: inherit; font-size: .92rem;
    }
    .pfield input:focus { outline: 2px solid color-mix(in srgb, var(--pv-color, #6366f1) 50%, transparent); outline-offset: 1px; border-color: transparent; }
    .prow { display: grid; grid-template-columns: 1fr 1fr; gap: 14px; }
    @media (max-width: 560px) { .prow { grid-template-columns: 1fr; } }

    .color-row { display: flex; align-items: center; gap: 12px; }
    .color-row input[type=color] { width: 52px; height: 44px; border: 0; border-radius: 12px; padding: 0; cursor: pointer; }

    .logo-row { display: flex; align-items: center; gap: 16px; }
    .logo-preview { width: 64px; height: 64px; border-radius: 14px; object-fit: cover; background: #f1f5f9; flex-shrink: 0; }
    .logo-placeholder { width: 64px; height: 64px; border-radius: 14px; background: #f1f5f9; display: grid; place-items: center; font-size: 1.4rem; color: #94a3b8; flex-shrink: 0; }

    .font-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(200px, 1fr)); gap: 12px; }
    .font-option {
        border: 2px solid #e2e8f0; border-radius: 14px; padding: 14px;
        cursor: pointer; transition: border-color .15s ease;
    }
    .font-option:has(input:checked) { border-color: var(--pv-color, #6366f1); background: color-mix(in srgb, var(--pv-color, #6366f1) 6%, #fff); }
    .font-option input { margin-right: 8px; }
    .font-option strong { font-size: 1rem; }
    .font-option p { margin: 4px 0 0; font-size: .78rem; color: #888; line-height: 1.4; }

    .psubmit {
        width: 100%; padding: 13px; border: 0; border-radius: 12px;
        background: var(--pv-color, #6366f1); color: #fff; font-weight: 700; font-size: .95rem; cursor: pointer;
    }

    .preview-sticky { position: sticky; top: 20px; }
    .preview-card {
        border-radius: 22px; overflow: hidden; box-shadow: 0 20px 50px rgba(15,23,42,.15);
    }
    .preview-hero {
        background: linear-gradient(145deg, var(--pv-color, #6366f1), color-mix(in srgb, var(--pv-color, #6366f1) 55%, #1e1b4b));
        padding: 32px 22px 26px; color: #fff; text-align: center;
    }
    .preview-hero .plogo { width: 56px; height: 56px; border-radius: 14px; margin: 0 auto 14px; background: rgba(255,255,255,.18); display: grid; place-items: center; overflow: hidden; }
    .preview-hero .plogo img { width: 100%; height: 100%; object-fit: cover; }
    .preview-hero h3 { font-family: var(--pv-display); margin: 0 0 6px; font-size: 1.5rem; }
    .preview-hero p { font-family: var(--pv-body); margin: 0; opacity: .9; font-size: .85rem; }
    .preview-body { background: #fff; padding: 20px; }
    .preview-body .pbtn {
        display: block; text-align: center; padding: 11px; border-radius: 10px;
        background: var(--pv-color, #6366f1); color: #fff; font-family: var(--pv-body); font-weight: 600; font-size: .88rem; margin-bottom: 10px;
    }
    .preview-body p { font-family: var(--pv-body); color: #667; font-size: .82rem; line-height: 1.5; margin: 0; }
    .preview-label { font-size: .72rem; font-weight: 700; text-transform: uppercase; letter-spacing: .06em; color: #999; margin-bottom: 10px; }
</style>

@php
    $fontLink = \App\Support\BrandFonts::cssUrl($brandFont);
@endphp
<link rel="stylesheet" href="{{ $fontLink }}" id="font-link">

<div class="profile-header" style="--pv-color: {{ $brandColor }}">
    <div class="profile-avatar">
        @if ($brandLogoUrl)
            <img src="{{ $brandLogoUrl }}" alt="">
        @else
            <span>{{ mb_substr($tenant->name, 0, 1) }}</span>
        @endif
    </div>
    <div>
        <h1>{{ __('Profilo — :primo', ['primo' => $tenant->name]) }}</h1>
        <p>{{ __('Identità e brand di questa attività: come si presenta ai clienti su tutte le pagine pubbliche.') }}</p>
    </div>
</div>

<form method="POST" action="{{ route('admin.profile.update', $tenant) }}" enctype="multipart/form-data" id="profile-form" style="--pv-color: {{ $brandColor }}">
    @csrf
    @method('PUT')

    <div class="profile-wrap">
        <div>
            <div class="pcard">
                <div class="pcard-head">
                    <span class="pcard-icon">🪪</span>
                    <div>
                        <h2>{{ __('Identità') }}</h2>
                        <p>{{ __('I dati di base della tua attività') }}</p>
                    </div>
                </div>
                <div class="pfield">
                    <label for="name">{{ __('Nome attività') }}</label>
                    <input type="text" name="name" id="name" value="{{ old('name', $tenant->name) }}" required>
                </div>
                <div class="pfield">
                    <label for="tagline">{{ __('Frase/slogan (facoltativo)') }}</label>
                    <input type="text" name="tagline" id="tagline" maxlength="160" value="{{ old('tagline', $tagline) }}" placeholder="{{ __('Es. La qualità che cerchi, a due passi da te.') }}">
                    <p style="margin:4px 0 0;font-size:.78rem;color:#999">{{ __('Compare nelle tue pagine promo pubbliche, sotto il nome dell\'attività.') }}</p>
                </div>
                <div class="pfield">
                    <label for="address">{{ __('Indirizzo') }}</label>
                    <input type="text" name="address" id="address" value="{{ old('address', $tenant->address) }}">
                </div>
                @if ($tenant->type !== 'privato')
                <div class="pfield" style="margin-top:14px;padding:14px;border-radius:14px;background:#f5f3ff">
                    <p style="margin:0 0 8px;font-weight:700">{{ __('📍 Fatti trovare da chi cerca nel tuo paese') }}</p>
                    <p style="margin:0 0 10px;font-size:.85rem;color:#555">{{ __('Chi cerca un prodotto o un servizio su inm35.it e piramide35.com trova te. Il cliente non vede il tuo catalogo: vede solo che ce l\'hai e come contattarti.') }}</p>
                    <div class="prow">
                        <div class="pfield">
                            <label for="comune">{{ __('Comune') }}</label>
                            <input type="text" name="comune" id="comune" maxlength="80" value="{{ old('comune', $tenant->comune) }}" placeholder="{{ __('Es. Senise') }}" autocomplete="address-level2">
                        </div>
                        <div class="pfield">
                            <label for="settore">{{ __('Settore') }}</label>
                            <input type="text" name="settore" id="settore" maxlength="80" value="{{ old('settore', $tenant->settore) }}" placeholder="{{ __('Es. Ferramenta, Idraulico, Comune') }}">
                        </div>
                    </div>
                    <div class="pfield">
                        <label for="cosa_facciamo">{{ __('Cosa vendete e cosa fate (una parola o una riga per cosa)') }}</label>
                        <textarea name="cosa_facciamo" id="cosa_facciamo" rows="4" maxlength="3000" placeholder="{{ __('Es. trapani, viti, vernici, chiavi, riparazione tapparelle') }}">{{ old('cosa_facciamo', $tenant->cosa_facciamo) }}</textarea>
                        <p style="margin:4px 0 0;font-size:.78rem;color:#999">{{ __('Non si vede da nessuna parte: serve solo alla ricerca.') }}</p>
                    </div>
                    <label style="display:flex;gap:10px;align-items:flex-start;min-height:48px;font-weight:600">
                        <input type="hidden" name="riceve_domande" value="0">
                        <input type="checkbox" name="riceve_domande" value="1" style="width:22px;height:22px;flex:none" @checked(old('riceve_domande', $tenant->riceve_domande))>
                        <span>{{ __('Avvisami per email quando un cliente del mio paese cerca qualcosa che potrei avere (al massimo 5 al giorno)') }}</span>
                    </label>
                </div>
                @endif
                <div class="prow">
                    <div class="pfield">
                        <label for="phone">{{ __('Telefono') }}</label>
                        <input type="tel" name="phone" id="phone" value="{{ old('phone', $tenant->phone) }}">
                    </div>
                    <div class="pfield">
                        <label for="website">{{ __('Sito web') }}</label>
                        <input type="url" name="website" id="website" value="{{ old('website', $tenant->website) }}" placeholder="https://">
                    </div>
                </div>
                @php $cs = $tenant->settings ?? []; @endphp
                <div class="prow">
                    <div class="pfield">
                        <label for="email_contatto">{{ __('Email per i clienti') }}</label>
                        <input type="email" name="email_contatto" id="email_contatto" maxlength="190" value="{{ old('email_contatto', $cs['email_contatto'] ?? '') }}" placeholder="{{ __('Es. info@tuaattivita.it') }}" autocomplete="email">
                    </div>
                    <div class="pfield">
                        <label for="whatsapp">{{ __('WhatsApp') }}</label>
                        <input type="tel" name="whatsapp" id="whatsapp" maxlength="40" value="{{ old('whatsapp', $cs['whatsapp'] ?? '') }}" placeholder="{{ __('Es. 348 123 4567') }}">
                    </div>
                </div>
                @if ($tenant->type !== 'privato')
                <div class="pfield">
                    <label for="categoria">{{ __('Che cosa sei') }}</label>
                    <select name="categoria" id="categoria" style="width:100%;min-height:48px">
                        <option value="">{{ __('Scegli…') }}</option>
                        @foreach (\App\Http\Controllers\Admin\ProfileController::categorie() as $k => $etichetta)
                            <option value="{{ $k }}" @selected(old('categoria', $cs['categoria'] ?? '') === $k)>{{ $etichetta }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="prow">
                    <div class="pfield">
                        <label for="partita_iva">{{ __('Partita IVA o codice fiscale') }}</label>
                        <input type="text" name="partita_iva" id="partita_iva" maxlength="20" value="{{ old('partita_iva', $cs['partita_iva'] ?? '') }}" autocapitalize="characters">
                    </div>
                    <div class="pfield">
                        <label for="pec">{{ __('PEC') }}</label>
                        <input type="email" name="pec" id="pec" maxlength="190" value="{{ old('pec', $cs['pec'] ?? '') }}">
                    </div>
                </div>
                @endif
                <p style="margin:6px 0 0;font-size:.85rem;color:#555">🔑 {{ __('Entri con :email', ['email' => auth()->user()->email]) }} · <a href="{{ route('admin.account.show', $tenant) }}#accesso">{{ __('cambia email di accesso') }}</a></p>
            </div>

            <div class="pcard">
                <div class="pcard-head">
                    <span class="pcard-icon">🎨</span>
                    <div>
                        <h2>{{ __('Brand') }}</h2>
                        <p>{{ __('Colore, logo e carattere — usati su promo, servizi e tutte le pagine pubbliche') }}</p>
                    </div>
                </div>

                <div class="pfield">
                    <label>{{ __('Colore principale') }}</label>
                    <div class="color-row">
                        <input type="color" name="brand_color" id="brand_color" value="{{ old('brand_color', $brandColor) }}">
                        <span style="font-size:.85rem;color:#888">{{ __('Usato per bottoni, sfondi e i volantini generati') }}</span>
                    </div>
                </div>

                <div class="pfield">
                    <label>{{ __('Logo') }}</label>
                    <div class="logo-row">
                        @if ($brandLogoUrl)
                            <img src="{{ $brandLogoUrl }}" alt="" class="logo-preview" id="logo-preview">
                        @else
                            <div class="logo-placeholder" id="logo-placeholder">🖼️</div>
                        @endif
                        <input type="file" name="logo" accept="image/*" id="logo-input">
                    </div>
                </div>

                <div class="pfield">
                    <label>{{ __('Carattere') }}</label>
                    <div class="font-grid">
                        @foreach ($fontPresets as $key => $preset)
                            <label class="font-option">
                                <input type="radio" name="brand_font" value="{{ $key }}" data-display="{{ $preset['display'] }}" data-body="{{ $preset['body'] }}" data-fonts="{{ \App\Support\BrandFonts::cssUrl($key) }}" @checked(old('brand_font', $brandFont) === $key)>
                                <strong>{{ __($preset['label']) }}</strong>
                                <p>{{ __($preset['description']) }}</p>
                            </label>
                        @endforeach
                    </div>
                </div>
            </div>

            <button type="submit" class="psubmit">{{ __('Salva profilo') }}</button>
        </div>

        <div class="preview-sticky">
            <p class="preview-label">{{ __('Anteprima live') }}</p>
            <div class="preview-card" style="--pv-color: {{ $brandColor }}; --pv-display: {{ $fontPresets[$brandFont]['display'] }}; --pv-body: {{ $fontPresets[$brandFont]['body'] }}" id="preview-card">
                <div class="preview-hero">
                    <div class="plogo" id="preview-logo">
                        @if ($brandLogoUrl)
                            <img src="{{ $brandLogoUrl }}" alt="">
                        @else
                            🏠
                        @endif
                    </div>
                    <h3 id="preview-name">{{ $tenant->name }}</h3>
                    <p>{{ __('Promozioni e servizi') }}</p>
                </div>
                <div class="preview-body">
                    <span class="pbtn">{{ __('Scopri l\'offerta') }}</span>
                    <p>{{ __('Così apparirà il tuo brand su promo e pagine pubbliche.') }}</p>
                </div>
            </div>
        </div>
    </div>
</form>

<p style="margin:8px 0 0"><a href="{{ route('admin.assistente-ia.show', $tenant) }}" style="display:inline-flex;align-items:center;min-height:48px;gap:8px;font-weight:600">🤖 {{ __('Assistente IA Max Junior: consenso') }}</a></p>
<p style="margin:8px 0 0"><a href="{{ route('admin.collegamenti.show', $tenant) }}" style="display:inline-flex;align-items:center;min-height:48px;gap:8px;font-weight:600">🔌 {{ __('Collegamenti: collega il tuo assistente IA (per esperti)') }}</a></p>
<p style="margin:8px 0 24px"><a href="{{ route('admin.account.show', $tenant) }}" style="display:inline-flex;align-items:center;min-height:48px;gap:8px;font-weight:600">⚙️ {{ __('Account: spegni il sito o elimina l\'account') }}</a></p>

<script>
(function () {
    const colorInput = document.getElementById('brand_color');
    const nameInput = document.getElementById('name');
    const previewCard = document.getElementById('preview-card');
    const previewName = document.getElementById('preview-name');
    const profileHeader = document.querySelector('.profile-header');
    const profileForm = document.getElementById('profile-form');
    const fontRadios = document.querySelectorAll('input[name="brand_font"]');
    const fontLink = document.getElementById('font-link');
    const logoInput = document.getElementById('logo-input');
    const previewLogo = document.getElementById('preview-logo');

    colorInput.addEventListener('input', () => {
        previewCard.style.setProperty('--pv-color', colorInput.value);
        profileHeader.style.setProperty('--pv-color', colorInput.value);
        profileForm.style.setProperty('--pv-color', colorInput.value);
    });

    nameInput.addEventListener('input', () => {
        previewName.textContent = nameInput.value || {{ \Illuminate\Support\Js::from(__('La tua attività')) }};
    });

    fontRadios.forEach(radio => {
        radio.addEventListener('change', () => {
            if (!radio.checked) return;
            previewCard.style.setProperty('--pv-display', radio.dataset.display);
            previewCard.style.setProperty('--pv-body', radio.dataset.body);
            fontLink.href = radio.dataset.fonts;
        });
    });

    if (logoInput) {
        logoInput.addEventListener('change', () => {
            const file = logoInput.files[0];
            if (!file) return;
            const url = URL.createObjectURL(file);
            previewLogo.innerHTML = '<img src="' + url + '" alt="">';
        });
    }
})();
</script>
@endsection
