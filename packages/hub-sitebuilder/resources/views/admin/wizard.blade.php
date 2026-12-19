@php
    $color = $tenant->primary_color ?: '#6366f1';
    $answers = $site->answers ?? [];
    $published = $site && $site->isPublished();
    $siteUrl = route('site.public.show', $tenant);
    // Dopo un errore del server si riparte dal riepilogo, con quello che aveva scritto.
    $hasOld = old('tagline') !== null;
    // Sito pronto ma non ancora online perché manca la carta: si riparte dal riepilogo.
    $awaitingCard = $site && $site->status === 'awaiting_card';
    $preview = $site && $site->isPreview();
    $start = old('change_message') !== null || $errors->has('change_message') ? ($preview ? 'ready' : 'done')
        : ($hasOld ? 'review' : (request()->boolean('rifai') ? 'describe' : ($published ? 'done' : ($preview ? 'ready' : 'describe'))));
    $siteCents = \App\Support\PayPerUse::exempt($tenant) ? 0 : \App\Support\PayPerUse::priceCents($tenant, \App\Support\PayPerUse::SITE);
    $isMax = (bool) auth()->user()?->isSuperAdmin();
    $ctaChoices = [__('Chiamaci'), __('Scrivici su WhatsApp'), __('Prenota ora'), __('Richiedi un preventivo'), __('Vieni a trovarci')];
    $media = $answers['media'] ?? [];
    $info = $answers['info'] ?? [];
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="{{ $color }}">
    <meta name="robots" content="noindex">
    <title>{{ __('Il tuo sito con l\'IA — :primo', ['primo' => $tenant->name]) }}</title>
    @include('layouts.partials.favicon')
    @include('layouts.partials.wizard-css', ['color' => $color])
    <style>
        .wz-stage { padding-left: 16px; padding-right: 16px; }
        .wz-top { padding-left: 16px; padding-right: 16px; }
        .btn { min-height: 52px; }
        .ai-btn { width: 100%; margin-top: 14px; display: flex; align-items: center; justify-content: center; gap: 10px; }
        .linkish { background: none; border: 0; color: var(--c-dark); font: inherit; font-weight: 700; padding: 14px 4px; min-height: 48px; cursor: pointer; text-decoration: underline; }
        .city { font-size: 1.1rem; margin-top: 12px; }
        .chips .chip { min-height: 48px; }
        .pv { border-radius: 22px; overflow: hidden; border: 2px solid #eceef3; }
        .pv-hero { background: linear-gradient(135deg, var(--c), var(--c-dark)); color: #fff; padding: 28px 20px; }
        .pv-hero small { opacity: .8; font-weight: 700; letter-spacing: .04em; text-transform: uppercase; font-size: .75rem; }
        .pv-hero h2 { margin: 6px 0 14px; font-size: 1.45rem; line-height: 1.2; overflow-wrap: anywhere; }
        .pv-hero span { display: inline-block; background: #fff; color: var(--c-dark); font-weight: 700; padding: 10px 16px; border-radius: 12px; }
        .pv-body { padding: 16px 20px; }
        .pv-body .chips { gap: 8px; }
        .pv-body .chips span { background: var(--c-soft); color: var(--c-dark); font-weight: 600; padding: 8px 12px; border-radius: 99px; font-size: .92rem; }
        .pv-body p { color: #444; margin: 12px 0 0; line-height: 1.5; }
        .pv-more { display: grid; gap: 6px; margin-top: 12px; font-size: .92rem; }
        .pv-more:empty { display: none; }
        .pv-phone { width: min(340px, 100%); height: min(560px, 68vh); margin: 14px auto 18px; border: 9px solid #1d1d2b; border-radius: 34px; overflow: hidden; background: #fff; box-shadow: 0 18px 44px rgba(20,20,50,.2); }
        .pv-phone iframe { width: 100%; height: 100%; border: 0; display: block; }
        .figs { display: grid; grid-template-columns: repeat(auto-fill, minmax(96px, 1fr)); gap: 8px; margin-top: 10px; }
        .figs button { border: 2px solid transparent; border-radius: 14px; background: #fff; padding: 4px 4px 8px; cursor: pointer; font-family: inherit; font-size: .74rem; font-weight: 600; color: #16162a; }
        .figs button:hover { border-color: var(--c); }
        .figs img { width: 100%; aspect-ratio: 5/4; object-fit: contain; display: block; }
        .ask textarea { margin: 10px 0; }
        .ask .chip { position: relative; }
        .ask .chip input { position: absolute; opacity: 0; pointer-events: none; }
        .ask .chip:has(input:checked) { border-color: var(--c); background: var(--c-soft); color: var(--c-dark); }
        .pv-more b { display: block; margin-top: 6px; }
        .pv-more span { display: block; color: var(--muted); }
        .pv-more i { color: var(--c-dark); }
        .pick { position: relative; display: flex; align-items: center; gap: 14px; padding: 14px; border: 2px dashed #d7d8e2; border-radius: 18px; margin-top: 12px; cursor: pointer; min-height: 72px; }
        .pick input { position: absolute; inset: 0; opacity: 0; cursor: pointer; }
        .pick b { display: block; font-size: 1.08rem; }
        .pick small { color: var(--muted); }
        .pick-ico { flex: none; width: 52px; height: 52px; border-radius: 14px; background: var(--c-soft); display: grid; place-items: center; font-size: 1.6rem; overflow: hidden; }
        .pick-ico img { width: 100%; height: 100%; object-fit: cover; }
        .thumbs { display: grid; grid-template-columns: repeat(3, 1fr); gap: 8px; margin-top: 12px; }
        .thumbs img { width: 100%; aspect-ratio: 4/3; object-fit: cover; border-radius: 12px; }
        .review-in { display: grid; gap: 8px; margin-top: 10px; }
        .times { display: grid; grid-template-columns: auto 1fr 1fr; gap: 8px; align-items: center; margin-top: 12px; }
        .times span { color: var(--muted); font-weight: 600; font-size: .95rem; }
        .times .field { font-size: 1.05rem; padding: 12px; min-width: 0; }
        .styles { display: flex; flex-wrap: wrap; gap: 8px; margin-top: 10px; }
        @media (prefers-color-scheme: dark) { .pick { border-color: #2c2c3a; } }
        .done-ico { width: 88px; height: 88px; border-radius: 50%; background: #e8f5e9; display: grid; place-items: center; font-size: 2.6rem; margin: 18px 0 4px; }
        .url { display: block; background: #f6f6fa; border-radius: 14px; padding: 14px 16px; font-weight: 600; overflow-wrap: anywhere; color: var(--ink); text-decoration: none; margin: 10px 0 16px; }
        .stack { display: grid; gap: 12px; }
        .stack .btn, .stack a.btn { display: flex; align-items: center; justify-content: center; text-decoration: none; text-align: center; }
        .box { border: 2px solid #eceef3; border-radius: 18px; padding: 16px; margin-top: 18px; }
        .box p { margin: 0 0 10px; color: #444; font-size: .95rem; line-height: 1.45; }
        .lang-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 8px; }
        .lang { position: relative; display: grid; grid-template-columns: auto 1fr; column-gap: 10px; align-items: center; padding: 12px; border: 2px solid #eceef3; border-radius: 14px; cursor: pointer; text-decoration: none; color: inherit; min-height: 56px; }
        .lang input { position: absolute; opacity: 0; pointer-events: none; }
        .lang span { grid-row: span 2; font-size: 1.6rem; }
        .lang b { font-size: 1rem; }
        .lang small { color: var(--muted); font-size: .82rem; }
        .lang:has(input:checked) { border-color: var(--c); background: var(--c-soft); }
        .lang.on { border-color: #b7e1bf; background: #f1faf3; cursor: default; }
        .lang.on small { color: #2e7d32; font-weight: 600; }
        .addons { display: grid; gap: 8px; }
        .addon { display: grid; grid-template-columns: auto 1fr auto; gap: 10px; align-items: center; padding: 10px 12px; border: 2px solid #eceef3; border-radius: 14px; }
        .addon-ico { font-size: 1.5rem; }
        .addon b { display: block; font-size: .98rem; }
        .addon small { display: block; color: var(--muted); font-size: .82rem; line-height: 1.35; }
        .addon .btn { min-height: 44px; padding: 0 14px; white-space: nowrap; }
        .addon em { font-style: normal; color: #2e7d32; font-weight: 700; font-size: .88rem; white-space: nowrap; }
        .addon.on { border-color: #b7e1bf; background: #f1faf3; }
        .ok { background: #e8f5e9; color: #2e7d32; padding: 12px 16px; border-radius: 14px; margin: 6px 0 10px; font-size: .95rem; }
        @media (prefers-color-scheme: dark) {
            body { background: #121218; color: #ececf1; }
            :root { --ink: #ececf1; --muted: #a3a3b2; }
            .field, .choice, .chip { background: #1b1b24; color: #ececf1; border-color: #2c2c3a; }
            .wz-x, .btn.ghost { background: #23232e; color: #ececf1; }
            .wz-bar { background: linear-gradient(to top, #121218 70%, rgba(18,18,24,0)); }
            .url { background: #1b1b24; color: #ececf1; }
            .pv, .box { border-color: #2c2c3a; }
            .pv-body p, .box p { color: #c9c9d4; }
            .veil { background: rgba(18,18,24,.95); }
        }
    </style>
    @include('layouts.partials.ui')
</head>
<body>
<div class="wz">
    <div class="wz-top">
        <a class="wz-x" href="{{ route('app.home', $tenant) }}" aria-label="{{ __('Esci') }}">✕</a>
        <div class="wz-progress"><i id="wz-bar"></i></div>
        <div class="wz-count" id="wz-count"></div>
    </div>

    <form id="wz-form" class="wz-stage" method="POST" action="{{ route('admin.sitebuilder.generate', $tenant) }}" enctype="multipart/form-data" novalidate>
        @csrf
        @if ($errors->any())
            <div class="banner bad">{{ $errors->first() }}@if (old('more'))<br><small>{{ __('Se avevi scelto foto nuove, sceglile di nuovo al passo «Logo e foto».') }}</small>@endif</div>
        @endif
        @php
            // «Sito creato! Eccolo qui: URL — nota»: la pagina finale mostra già il link, qui resta solo la nota.
            $okMessage = session('success');
            if ($okMessage && str_starts_with($okMessage, 'Sito creato')) {
                $okMessage = str_contains($okMessage, ' — ') ? 'Sito creato! '.ucfirst(\Illuminate\Support\Str::after($okMessage, ' — ')) : null;
            }
        @endphp
        @if ($okMessage)
            <div class="ok">{{ $okMessage }}</div>
        @endif
        @if ($awaitingCard && ! $errors->any())
            <div class="banner bad">{!! __('Il tuo sito è pronto ma non è ancora online: il credito non basta. Ricarica da 5 € e va online da solo.<br><a href=":primo" style="color:inherit;font-weight:700">Ricarica e metti online →</a>', ['primo' => e(route('admin.credit.show', $tenant))]) !!}</div>
        @endif
        @if (session('upgrade_sent'))
            <div class="ok">{{ __('Richiesta inviata! Ti contattiamo per il sito Pro.') }}</div>
        @endif

        @unless ($published)<input type="hidden" name="intent" value="anteprima">@endunless
        <input type="hidden" name="tagline" id="f-tagline" value="{{ old('tagline', $answers['tagline'] ?? '') }}">
        <input type="hidden" name="services" id="f-services" value="{{ old('services', implode(', ', $answers['services'] ?? [])) }}">
        <input type="hidden" name="brands" id="f-brands" value="{{ old('brands', implode(', ', $answers['brands'] ?? [])) }}">
        <input type="hidden" name="cta_label" id="f-cta" value="{{ old('cta_label', $answers['cta_label'] ?? '') }}">
        <input type="hidden" name="extra" id="f-extra" value="{{ old('extra', $answers['extra'] ?? '') }}">
        <input type="hidden" name="phone" id="f-phone" value="{{ old('phone', $tenant->phone) }}">
        <input type="hidden" name="extras" id="f-extras" value="{{ old('extras', json_encode($answers['extras'] ?? new \stdClass)) }}">

        {{-- Sito già online --}}
        <section class="wz-step" data-step="done">
            @if ($site?->isOffline())
            <div class="done-ico">⏸️</div>
            <h1>{{ __('Il tuo sito è offline') }}</h1>
            <p class="sub">{{ __('Nessuno lo vede tranne te. I testi e le foto restano salvati.') }}</p>
            @else
            <div class="done-ico">🎉</div>
            <h1>{{ __('Il tuo sito è online') }}</h1>
            @endif
            @if ($site?->isOffline())
            @elseif ($tenant->isGuestPending())
                <p class="sub">{{ __('Lo vedi solo tu finché non confermi la tua email.') }}</p>
            @else
                <p class="sub">{{ __('Mandalo ai clienti, mettilo su WhatsApp e sui social.') }}</p>
            @endif
            <a class="url" href="{{ $siteUrl }}" target="_blank" rel="noopener">{{ $siteUrl }}</a>
            <div class="stack">
                <a class="btn main" href="{{ $siteUrl }}" target="_blank" rel="noopener">{{ __('Apri il sito') }}</a>
                <button type="button" class="btn alt" id="b-copy">{{ __('Copia il link') }}</button>
                <a class="btn ghost" href="https://wa.me/?text={{ rawurlencode($tenant->name.' — '.$siteUrl) }}" target="_blank" rel="noopener">{{ __('Invia su WhatsApp') }}</a>
                <button type="button" class="btn ghost" data-goto="describe">{{ __('✨ Rifallo con l\'IA') }}</button>
            </div>
            @if ($site?->isPublished())
            @if ($site?->isPublished())
            <div class="box" id="completa">
                <p>{!! __('<b>✅ Completa il tuo sito</b> · foto, orari, marchi e vendite: un tasto per cosa.') !!}</p>
                @include('hub-sitebuilder::complete._list', ['items' => \M35\HubSitebuilder\Services\SiteCompletion::items($tenant, $site)])
            </div>
            @include('hub-sitebuilder::admin.partials.ask-max')
            <div class="box">
                <p>{!! __('<b>:primo</b> · :secondo Puoi cambiarlo quando vuoi, gratis.', ['primo' => e($site->isOffline() ? __('⏸️ Sito offline') : __('🟢 Sito online')), 'secondo' => e($site->isOffline() ? __('nessuno lo vede tranne te.') : __('lo vedono tutti.'))]) !!}</p>
                <button type="submit" form="f-visibility" class="btn {{ $site->isOffline() ? 'main' : 'ghost' }}" style="width:100%">{{ $site->isOffline() ? __('Rimetti online') : ($isMax ? __('Blocca il sito (solo Max lo riapre)') : __('Metti offline')) }}</button>
            </div>
            @endif
            @include('hub-sitebuilder::admin.partials.figures')
            @endif
            <div class="box langs-box">
                @php
                    $Tr = \M35\HubSitebuilder\Services\SiteTranslations::class;
                    $activeLangs = $Tr::active($site);
                    $langCents = \App\Support\PayPerUse::priceCents($tenant, 'lang_x');
                    $langEur = \App\Support\PayPerUse::euro($langCents);
                @endphp
                <p>{!! __('<b>🌍 Il tuo sito in altre lingue</b> · :primo per lingua, una volta sola. Lo traduce l\'IA e si aggiorna da solo quando cambi i testi.', ['primo' => e($langEur)]) !!}</p>
                @php $siteLang = $Tr::LANGS[$Tr::base($site)]; @endphp
                <p style="margin:6px 0 0;font-size:.9rem">{{ __('Il tuo sito è scritto in: :primo', ['primo' => $siteLang[1].' '.$siteLang[0]]) }} · <a href="{{ route('admin.traduzioni.index', $tenant) }}">{{ __('Traduci promo, servizi e articoli') }}</a></p>
                <div class="lang-grid">
                    @foreach (array_intersect_key($Tr::LANGS, array_flip($Tr::others($site))) as $code => [$native, $flag, $itName])
                        @if (in_array($code, $activeLangs, true))
                            <a class="lang on" href="{{ route('site.public.lang', [$tenant, $code]) }}" target="_blank" rel="noopener"><span>{{ $flag }}</span><b>{{ app()->getLocale() === 'it' ? ucfirst($itName) : $native }}</b><small>{{ $site?->published_at && ! $site->isOffline() ? __('✓ Online · Vedi') : __('✓ Pronta · online col sito') }}</small></a>
                        @else
                            <label class="lang"><input type="checkbox" name="langs[]" value="{{ $code }}" form="f-langs" data-lang><span>{{ $flag }}</span><b>{{ app()->getLocale() === 'it' ? ucfirst($itName) : $native }}</b><small>{{ $langEur }}</small></label>
                        @endif
                    @endforeach
                </div>
                @if (count($activeLangs) < count($Tr::others($site)))
                    <button type="submit" class="btn main" style="width:100%;margin-top:12px" form="f-langs" id="b-langs" disabled data-cents="{{ $langCents }}">{{ __('Scegli una o più lingue') }}</button>
                    <p style="margin:8px 0 0;font-size:.85rem">{{ __('Si scala dal tuo credito (la prima volta 15 € in regalo).') }}</p>
                @endif
            </div>
            <div class="box">
                <p>{!! __('<b>⚡ Fatti trovare</b> · :primo per opzione, una volta sola. Tutto automatico.', ['primo' => e($langEur)]) !!}</p>
                <div class="addons">
                    @foreach (\M35\HubSitebuilder\Services\SiteAddons::ADDONS as $addonKey => [$addonIco, $addonTitle, $addonText])
                        @php $addonOn = \M35\HubSitebuilder\Services\SiteAddons::active($site, $addonKey); @endphp
                        <div class="addon {{ $addonOn ? 'on' : '' }}">
                            <span class="addon-ico" aria-hidden="true">{{ $addonIco }}</span>
                            <div><b>{{ __($addonTitle) }}</b><small>{{ __($addonText) }}</small></div>
                            @if ($addonOn)
                                <em>{{ __('✓ Attiva') }}</em>
                            @else
                                <button type="submit" class="btn alt" form="f-addon" formaction="{{ route('admin.sitebuilder.addon', [$tenant, $addonKey]) }}" data-addon>{{ $langEur }}</button>
                            @endif
                        </div>
                    @endforeach
                </div>
                <p style="margin:10px 0 0;font-size:.85rem">{{ __('Nessuno può garantire il primo posto su Google: noi prepariamo il sito bene e lo segnaliamo. Google di solito arriva in qualche giorno o settimana.') }}</p>
            </div>
            @if (\App\Services\FacebookPages::enabled())
            <div class="box">
                <p>{!! __('<b>📘 Pubblica da Facebook</b> · scrivi #promo in un post con foto: diventa una promo e compare qui nel sito.') !!}</p>
                <a class="btn ghost" style="width:100%" href="{{ route('admin.facebook.show', $tenant) }}">{{ \App\Services\FacebookPages::connection($tenant) ? __('Facebook collegato ✓') : __('Collega Facebook') }}</a>
            </div>
            @endif
            <div class="box">
                <p>{!! __('<b>Cambiare i testi dal telefono, senza password:</b> ti mandiamo un link segreto per email.') !!}</p>
                @if ($hasRealEmail)
                    <button type="submit" class="btn ghost" style="width:100%" form="f-link">{{ __('Mandami il link') }}</button>
                @else
                    <p style="color:#b45309">{{ __('Serve una email vera del titolare: aggiungila dal Profilo.') }}</p>
                @endif
            </div>
            <div class="box">
                <p>{!! __('<b>Vuoi di più?</b> Più pagine, dominio tuo, fatto su misura da noi.') !!}</p>
                <button type="submit" class="btn ghost" style="width:100%" form="f-pro">{{ __('Chiedi un sito Pro') }}</button>
            </div>
        </section>

        @if ($preview)
        {{-- Anteprima vera: si guarda, si chiede a Max o si mette online --}}
        <section class="wz-step" data-step="ready">
            @if ($site->isWithMax())
                <span class="ai">{{ __('✋ Ci lavora Max') }}</span>
                <h1>{{ __('Max sta sistemando il tuo sito') }}</h1>
                <p class="sub">{{ __('Appena ha finito ti arriva un\'email: lo guardi e lo metti online. Intanto puoi aggiungere foto o testi.') }}</p>
            @else
                <span class="ai">{{ __('👀 Anteprima: la vedi solo tu') }}</span>
                <h1>{{ __('Ecco il tuo sito!') }}</h1>
                <p class="sub">{{ __('Scorrilo qui sotto. Ti piace? Mettilo online. Vuoi qualcosa di speciale? Lo fa Max.') }}</p>
            @endif
            <div class="pv-phone"><iframe src="{{ $siteUrl }}" title="{{ __('Anteprima del sito') }}" loading="lazy"></iframe></div>
            <div class="stack">
                @if (! $site->isWithMax())
                    <button type="submit" form="f-publish" class="btn main" data-once="{{ __('Un attimo…') }}">{{ __('🚀 Metti online:primo', ['primo' => $siteCents > 0 ? ' · '.__(':n dal credito', ['n' => \App\Support\PayPerUse::euro($siteCents)]) : '']) }}</button>
                @elseif ($isMax)
                    <button type="submit" form="f-max-done" class="btn main" data-once="{{ __('Un attimo…') }}">{{ __('✅ Ho finito: avvisa il cliente') }}</button>
                @endif
                <button type="button" class="btn ghost" data-goto="review">{{ __('✏️ Modifico io') }}</button>
                <a class="btn ghost" href="{{ $siteUrl }}" target="_blank" rel="noopener">{{ __('Guardalo a schermo intero') }}</a>
                @if ($site->isWithMax() && ! $isMax)
                    <button type="submit" form="f-cancel" class="linkish">{{ __('Ci ho ripensato: lo pubblico così') }}</button>
                @endif
            </div>
            @unless ($site->isWithMax())@include('hub-sitebuilder::admin.partials.ask-max')@endunless
            @include('hub-sitebuilder::admin.partials.figures')
        </section>
        @endif

        <section class="wz-step" data-step="describe">
            <span class="ai">{{ __('✨ Scrive l\'IA') }}</span>
            <h1>{{ __('Cosa fa :primo?', ['primo' => $tenant->name]) }}</h1>
            <p class="sub">{{ __('Poche parole, come le diresti a un amico. Al resto pensa l\'IA.') }}</p>
            <textarea class="field" id="in-describe" maxlength="600" style="min-height:140px" placeholder="{{ __('Es. Parrucchiera per donna a Rossano: tagli, colore, sposa. Prezzi onesti, su appuntamento.') }}"></textarea>
            <input class="field city" id="in-city" type="text" maxlength="80" placeholder="{{ __('Città (facoltativo)') }}" autocomplete="address-level2">
            @unless ($published)
                {{-- Lingua del sito (Max 16/12/2026): di base quella in cui usi inm35.it; le altre lingue si aggiungono dopo --}}
                @php $baseLang = \M35\HubSitebuilder\Services\SiteTranslations::forNewSite(old('lingua', $site?->answers['lingua'] ?? null)); @endphp
                <label class="sub" for="in-lingua" style="display:block;margin:10px 0 4px">{{ __('In che lingua è il tuo sito?') }}</label>
                <select class="field" id="in-lingua" name="lingua" style="min-height:48px">
                    @foreach (\M35\HubSitebuilder\Services\SiteTranslations::LANGS as $code => [$native, $flag])
                        <option value="{{ $code }}" @selected($code === $baseLang)>{{ $flag }} {{ $native }}</option>
                    @endforeach
                </select>
            @endunless
            <div class="err" id="err-describe"></div>
            <button type="button" class="btn main ai-btn" id="b-ai">{{ __('✨ Scrivi il sito con l\'IA') }}</button>
            <div style="text-align:center"><button type="button" class="linkish" data-goto="tagline">{{ __('Preferisco scrivere io') }}</button></div>
        </section>

        <section class="wz-step" data-step="tagline">
            <span class="ai" id="ai-tag" hidden>{{ __('✨ Proposta dell\'IA: cambiala come vuoi') }}</span>
            <h1>{{ __('La frase in prima pagina') }}</h1>
            <p class="sub">{{ __('La prima cosa che legge chi arriva sul sito.') }}</p>
            <textarea class="field" id="in-tagline" maxlength="200" style="min-height:110px" placeholder="{{ __('Es. Il tuo prossimo taglio, come lo hai sempre immaginato') }}"></textarea>
            <div class="err" id="err-tagline"></div>
        </section>

        <section class="wz-step" data-step="services">
            <h1>{{ __('Cosa offri?') }}</h1>
            <p class="sub">{{ __('Servizi o prodotti principali: uno per riga.') }}</p>
            <textarea class="field" id="in-services" maxlength="1000" placeholder="{{ __('Taglio&#10;Colore&#10;Acconciatura sposa') }}"></textarea>
            <div class="err" id="err-services"></div>
            <p class="sub" style="margin-top:18px">{!! __('<b>Marchi trattati</b> (facoltativo): uno per riga.') !!}</p>
            <textarea class="field" id="in-brands" maxlength="600" style="min-height:90px" placeholder="{{ __('Es. Bticino&#10;Urmet&#10;Comelit') }}"></textarea>
        </section>

        <section class="wz-step" data-step="about">
            <h1>{{ __('Chi siete') }}</h1>
            <p class="sub">{{ __('Due righe per presentarvi. Facoltativo.') }}</p>
            <textarea class="field" id="in-about" maxlength="1000" style="min-height:150px" placeholder="{{ __('Facoltativo') }}"></textarea>
            <div class="err" id="err-about"></div>
        </section>

        <section class="wz-step" data-step="cta">
            <h1>{{ __('Cosa deve fare chi visita il sito?') }}</h1>
            <p class="sub">{{ __('È il pulsante grande in prima pagina.') }}</p>
            <div class="chips" id="cta-chips">
                @foreach ($ctaChoices as $choice)
                    <button type="button" class="chip" data-cta="{{ $choice }}">{{ $choice }}</button>
                @endforeach
            </div>
            <input class="field city" id="in-cta" type="text" maxlength="60" placeholder="{{ __('Oppure scrivi tu') }}">
            <div class="err" id="err-cta"></div>
        </section>

        <section class="wz-step" data-step="phone">
            <h1>{{ __('Il numero per i clienti') }}</h1>
            <p class="sub">{{ __('Serve al pulsante «Chiamaci» e a WhatsApp. Facoltativo.') }}</p>
            <input class="field" id="in-phone" type="tel" inputmode="tel" maxlength="30" autocomplete="tel" placeholder="{{ __('es. 333 1234567') }}">
            <div class="err" id="err-phone"></div>
        </section>

        {{-- Passi facoltativi: arricchiscono la pagina (galleria, mappa, orari, social, recensioni). --}}
        <input type="hidden" name="more" value="1">

        <section class="wz-step" data-step="photos">
            <span class="ai">{{ __('📷 Facoltativo, ma fa la differenza') }}</span>
            <h1>{{ __('Logo e foto') }}</h1>
            <p class="sub">{{ __('Dal telefono: il tuo logo e fino a 6 foto vere (locale, lavori, prodotti).') }}</p>
            <label class="pick">
                <input type="file" name="logo" id="in-logo" accept="image/*">
                <span class="pick-ico" id="logo-prev">@if (! empty($media['logo']))<img src="{{ \Illuminate\Support\Facades\Storage::disk('public')->url($media['logo']) }}" alt="">@else 🏷️ @endif</span>
                <span>{!! __('<b>Logo</b><small>Quadrato va benissimo</small>') !!}</span>
            </label>
            <label class="pick">
                <input type="file" name="photos[]" id="in-photos" accept="image/*" multiple>
                <span class="pick-ico">🖼️</span>
                <span>{!! __('<b>Foto</b><small id="photos-note">:primo</small>', ['primo' => e(count($media['photos'] ?? []) ? __(':n foto già nel sito: sceglierne di nuove le sostituisce', ['n' => count($media['photos'])]) : __('Fino a 6'))]) !!}</span>
            </label>
            <div class="thumbs" id="thumbs">
                @foreach ($media['photos'] ?? [] as $p)<img src="{{ \Illuminate\Support\Facades\Storage::disk('public')->url($p) }}" alt="">@endforeach
            </div>
            @if (! empty($media['photos']) || ! empty($media['logo']))
                <label class="toggle"><input type="checkbox" name="remove_photos" value="1"> {{ __('Togli le foto dal sito') }}</label>
                @if (! empty($media['logo']))<label class="toggle"><input type="checkbox" name="remove_logo" value="1"> {{ __('Togli il logo') }}</label>@endif
            @endif
            <div class="err" id="err-photos"></div>
        </section>

        <section class="wz-step" data-step="where">
            <span class="ai">{{ __('📍 Facoltativo') }}</span>
            <h1>{{ __('Dove e quando') }}</h1>
            <p class="sub">{{ __('Indirizzo per la mappa e i tuoi orari.') }}</p>
            <input class="field city" name="address" id="in-address" type="text" maxlength="200" autocomplete="street-address" placeholder="{{ __('Via, numero, città') }}" value="{{ old('address', $tenant->address) }}">
            <p class="hint" style="margin-top:18px">{!! __('<b>Giorni di apertura</b> (così il sito mostra «Aperto ora»)') !!}</p>
            @include('hub-sitebuilder::partials.hours', ['schedule' => $info['schedule'] ?? null, 'ids' => true])
            <p class="hint">{{ __('Orario continuato? Compila solo «Mattina» (es. 9:00 – 19:00).') }}</p>
            <textarea class="field city" name="hours" id="in-hours" maxlength="300" style="min-height:80px" placeholder="{{ __('Note sugli orari (facoltativo): es. domenica su prenotazione') }}">{{ old('hours', $info['hours'] ?? '') }}</textarea>
            <div class="err" id="err-where"></div>
        </section>

        <section class="wz-step" data-step="social">
            <span class="ai">{{ __('✨ Facoltativo') }}</span>
            <h1>{{ __('Ancora qualcosa?') }}</h1>
            <p class="sub">{{ __('Social, partita IVA e cosa dicono di te i clienti.') }}</p>
            <input class="field city" name="facebook" id="in-facebook" type="text" maxlength="200" placeholder="{{ __('Pagina Facebook (es. facebook.com/latuaattivita)') }}" value="{{ old('facebook', $info['facebook'] ?? '') }}">
            <input class="field city" name="instagram" id="in-instagram" type="text" maxlength="200" placeholder="{{ __('Instagram (es. @latuaattivita)') }}" value="{{ old('instagram', $info['instagram'] ?? '') }}">
            <input class="field city" name="vat" id="in-vat" type="text" autocapitalize="characters" maxlength="24" placeholder="{{ __('Partita IVA (11 cifre)') }}" value="{{ old('vat', $info['vat'] ?? '') }}">
            <p class="hint" style="margin-top:18px">{!! __('<b>Frasi vere dei tuoi clienti</b> (max 3, solo se te le hanno dette davvero)') !!}</p>
            @for ($i = 0; $i < 3; $i++)
                <div class="review-in">
                    <textarea class="field" name="reviews[{{ $i }}][text]" maxlength="300" style="min-height:70px;font-size:1rem" placeholder="{{ __('«Gentilissimi e veloci, consigliati!»') }}">{{ old("reviews.$i.text", $info['reviews'][$i]['text'] ?? '') }}</textarea>
                    <input class="field" name="reviews[{{ $i }}][name]" maxlength="60" style="font-size:1rem" placeholder="{{ __('Nome (es. Maria R.)') }}" value="{{ old("reviews.$i.name", $info['reviews'][$i]['name'] ?? '') }}">
                </div>
            @endfor
            <div class="err" id="err-social"></div>
        </section>

        <section class="wz-step" data-step="review">
            <h1>{{ $published ? __('Controlla le modifiche') : __('Ci siamo quasi') }}</h1>
            <p class="sub">{{ $published ? __('Poi premi «Salva».') : __('Tocca «Modifica» per cambiare qualcosa, poi guardi l\'anteprima vera.') }}</p>
            <div class="pv">
                <div class="pv-hero"><small>{{ $tenant->name }}</small><h2 id="pv-tagline"></h2><span id="pv-cta"></span></div>
                <div class="pv-body"><div class="chips" id="pv-services"></div><p id="pv-about"></p><div class="pv-more" id="pv-more"></div></div>
            </div>
            <div class="rows" id="sum-rows"></div>
            <p class="hint" style="margin-top:18px">{!! __('<b>Stile della pagina</b> (caratteri e forme): l\'IA ne ha scelto uno, puoi cambiarlo.') !!}</p>
            <div class="chips styles" id="styles">
                @foreach (\App\Support\BrandFonts::PRESETS as $key => $preset)
                    <button type="button" class="chip" data-style="{{ $key }}" style="font-family: {{ $preset['display'] }}">{{ $preset['label'] }}</button>
                @endforeach
            </div>
            @foreach (array_keys(\App\Support\BrandFonts::PRESETS) as $presetKey)<link rel="stylesheet" href="{{ \App\Support\BrandFonts::cssUrl($presetKey) }}" media="print" onload="this.media='all'">@endforeach
            <p class="hint">{{ __('Prima di andare online l\'IA controlla che i testi siano seri (niente spam o cose vietate).') }}</p>
        </section>
    </form>
    <form id="f-visibility" method="POST" action="{{ route('admin.sitebuilder.visibility', $tenant) }}" hidden @unless ($site?->isOffline()) onsubmit="return confirm({{ \Illuminate\Support\Js::from(__('Mettere il sito offline? Nessuno lo vedrà finché non lo rimetti online.')) }})" @endunless>@csrf</form>
    <form id="f-art" method="POST" action="{{ route('admin.sitebuilder.art', $tenant) }}" data-art hidden>@csrf</form>
    <form id="f-publish" method="POST" action="{{ route('admin.sitebuilder.publish', $tenant) }}" hidden data-conferma="{{ \App\Support\PayPerUse::conferma($tenant, \App\Support\PayPerUse::SITE, $tenant->generatedSite?->id, __('Mettere online il sito')) }}">@csrf</form>
    <form id="f-cancel" method="POST" action="{{ route('admin.sitebuilder.cancel-max', $tenant) }}" hidden>@csrf</form>
    @if ($isMax)<form id="f-max-done" method="POST" action="{{ route('admin.sitebuilder.max-done', $tenant) }}" hidden>@csrf</form>@endif
    <form id="f-ask" method="POST" action="{{ route('admin.sitebuilder.ask-max', $tenant) }}" hidden>@csrf</form>
    <form id="f-addon" method="POST" action="{{ route('admin.sitebuilder.show', $tenant) }}" hidden>@csrf</form>
    <form id="f-langs" method="POST" action="{{ route('admin.sitebuilder.languages', $tenant) }}" hidden>@csrf</form>
    <form id="f-link" method="POST" action="{{ route('admin.sitebuilder.edit-link', $tenant) }}" hidden>@csrf</form>
    <form id="f-pro" method="POST" action="{{ route('admin.tickets.store', $tenant) }}" hidden>
        @csrf
        <input type="hidden" name="context_type" value="site-upgrade">
        <input type="hidden" name="context_label" value="Richiesta sito Pro">
        <input type="hidden" name="message" value="Vorrei passare a un sito Pro con dominio mio, partendo dal sito semplice già creato con Max.">
    </form>

    <div class="wz-bar" id="wz-bar-actions">
        <div class="wz-bar-in">
            <button type="button" class="btn ghost" id="b-back" hidden>{{ __('Indietro') }}</button>
            <button type="button" class="btn main" id="b-next">{{ __('Avanti') }}</button>
        </div>
    </div>
</div>

<div class="veil" id="veil"><div><div class="spin"></div><b style="font-size:1.2rem" id="veil-title">{{ __('Un attimo…') }}</b><p style="color:var(--muted);margin:8px 0 0" id="veil-text"></p></div></div>

<script>
(function () {
    const $ = (id) => document.getElementById(id);
    const form = $('wz-form');
    const csrf = form.querySelector('input[name=_token]').value;
    const SUGGEST = @json(route('admin.sitebuilder.suggest', $tenant));
    const SITE_URL = @json($siteUrl);
    const sections = Object.fromEntries([...document.querySelectorAll('[data-step]')].map(s => [s.dataset.step, s]));
    // Pochi passi: il resto (chi siete, pulsante, orari, social) si aggiunge dal riepilogo.
    const LONG = ['describe', 'tagline', 'services', 'phone', 'photos', 'review'], SHORT = ['describe', 'phone', 'photos', 'review'];
    const PUBLISHED = @json((bool) $published), END = ['done', 'ready'];
    let ORDER = LONG, editing = false;
    const TXT = {{ \Illuminate\Support\Js::from(['tagline' => __('Scrivi una frase (almeno 3 lettere).'), 'services' => __('Scrivi almeno un servizio o prodotto.'), 'phone' => __('Controlla il numero: usa solo cifre.'), 'photos6' => __('Al massimo 6 foto: togline qualcuna.'), 'daysNoTime' => __('Hai scelto i giorni: scrivi anche a che ora apri e chiudi.'), 'timeNoDays' => __('Hai scritto gli orari: scegli anche i giorni.'), 'vat' => __('Controlla la partita IVA: 11 cifre in Italia, oppure il numero IVA del tuo paese (es. FR12345678901).'), 'fb' => __('Scrivi l\'indirizzo della pagina Facebook (es. facebook.com/latuaattivita).'), 'keep6' => __('Ne tengo solo 6.'), 'chosen' => __(':n foto scelte'), 'why' => __('Perché sceglierci'), 'faq' => __(':n domande frequenti'), 'edit' => __('Modifica'), 'rTagline' => __('Frase'), 'rServices' => __('Offri'), 'rBrands' => __('Marchi'), 'rAbout' => __('Chi siete'), 'rCta' => __('Pulsante'), 'rPhone' => __('Telefono'), 'rPhotos' => __('Foto'), 'newPhotos' => __(':n nuove'), 'inSite' => __(':n già nel sito'), 'newLogo' => __('nuovo'), 'logoInSite' => __('già nel sito'), 'rAddress' => __('Indirizzo'), 'rHours' => __('Orari'), 'and' => __('e'), 'rVat' => __('P.IVA'), 'rReviews' => __('Frasi clienti'), 'days' => __('Lun,Mar,Mer,Gio,Ven,Sab,Dom'), 'moment' => __('Un attimo…'), 'describe' => __('Scrivi qualche parola in più (almeno 10 lettere).'), 'aiWriting' => __('L\'IA sta scrivendo…'), 'fewSecs' => __('Ci vogliono pochi secondi.'), 'aiDown' => __('L\'IA non risponde: scrivi tu i testi, oppure riprova.'), 'offline' => __('Connessione assente: riprova tra poco, oppure scrivi tu i testi.'), 'saving' => __('Salvo le modifiche…'), 'creating' => __('Sto creando la tua anteprima…'), 'checking' => __('Controllo testi e foto: fino a un minuto.'), 'copied' => __('Link copiato ✓'), 'copyLink' => __('Copia il link:'), 'chooseLangs' => __('Scegli una o più lingue'), 'add1' => __('Aggiungi 1 lingua'), 'addN' => __('Aggiungi :n lingue'), 'translating' => __('L\'IA sta traducendo…'), 'confLangs' => __('Aggiungi :n lingue: :prezzo dal tuo credito, una volta sola. Confermi?'), 'confAddon' => __('Costa :prezzo dal tuo credito, una volta sola. Confermi?')]) }};
    const LOC = {{ \Illuminate\Support\Js::from(str_replace('_', '-', app()->getLocale())) }};
    const esc = (t) => String(t).replace(/[&<>"]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));

    const state = {
        tagline: $('f-tagline').value,
        services: $('f-services').value.split(',').map(s => s.trim()).filter(Boolean),
        brands: $('f-brands').value.split(',').map(s => s.trim()).filter(Boolean),
        about: $('f-extra').value,
        cta: $('f-cta').value || 'Chiamaci',
        phone: $('f-phone').value,
        extras: (() => { try { return JSON.parse($('f-extras').value || '{}') || {}; } catch (e) { return {}; } })(),
    };
    let current = @json($start);
    let busy = false;

    const err = (k, msg) => { const e = $('err-' + k); if (e) e.textContent = msg || ''; return !msg; };

    function show(id, back) {
        current = id;
        Object.values(sections).forEach(s => s.classList.remove('on', 'back'));
        sections[id].classList.add('on');
        if (back) sections[id].classList.add('back');
        const i = ORDER.indexOf(id);
        $('wz-bar').style.width = END.includes(id) ? '100%' : ((i < 0 ? ORDER.length : i + 1) / ORDER.length * 100) + '%';
        // Al primo passo non si sa ancora quanti passi ci saranno (con l'IA 4, a mano 6): niente numero che poi cambia.
        $('wz-count').textContent = END.includes(id) || i < 0 || id === 'describe' ? '' : (i + 1) + '/' + ORDER.length;
        // Sul primo passo e sulla pagina finale i tasti sono dentro la schermata.
        $('wz-bar-actions').hidden = END.includes(id) || id === 'describe';
        $('b-back').hidden = i === 0;
        $('b-next').textContent = id === 'review' ? (PUBLISHED ? {{ \Illuminate\Support\Js::from(__('Salva')) }} : {{ \Illuminate\Support\Js::from(__('Guarda l\'anteprima')) }}) : (editing || i < 0 ? {{ \Illuminate\Support\Js::from(__('Fatto')) }} : {{ \Illuminate\Support\Js::from(__('Avanti')) }});
        if (id === 'tagline') $('in-tagline').value = state.tagline;
        if (id === 'services') { $('in-services').value = state.services.join('\n'); $('in-brands').value = state.brands.join('\n'); }
        if (id === 'about') $('in-about').value = state.about;
        if (id === 'cta') { $('in-cta').value = state.cta; markCta(); }
        if (id === 'phone') $('in-phone').value = state.phone;
        if (id === 'review') renderReview();
        window.scrollTo({ top: 0 });
        const f = { tagline: 'in-tagline', services: 'in-services', phone: 'in-phone' }[id];
        if (f) setTimeout(() => $(f).focus({ preventScroll: true }), 320);
    }

    function go(delta) {
        const i = ORDER.indexOf(current);
        // Aperto da «Modifica»: si torna al riepilogo.
        if (editing || i < 0) { editing = false; return show('review', delta < 0); }
        show(ORDER[Math.max(0, Math.min(i + delta, ORDER.length - 1))], delta < 0);
    }

    function markCta() {
        document.querySelectorAll('[data-cta]').forEach(c => c.classList.toggle('on', c.dataset.cta === state.cta));
    }

    function validate(id) {
        if (id === 'tagline') {
            state.tagline = $('in-tagline').value.replace(/\s+/g, ' ').trim();
            return err('tagline', state.tagline.length < 3 ? TXT.tagline : '');
        }
        if (id === 'services') {
            state.services = $('in-services').value.split(/\n|,/).map(s => s.trim()).filter(Boolean).slice(0, 20);
            state.brands = $('in-brands').value.split(/\n|,/).map(s => s.trim()).filter(Boolean).slice(0, 30);
            return err('services', state.services.length ? '' : TXT.services);
        }
        if (id === 'about') { state.about = $('in-about').value.trim(); return true; }
        if (id === 'cta') {
            state.cta = $('in-cta').value.trim() || 'Contattaci';
            return true;
        }
        if (id === 'phone') {
            state.phone = $('in-phone').value.trim();
            return err('phone', state.phone && !/^[0-9+()\s.\-]{6,30}$/.test(state.phone) ? TXT.phone : '');
        }
        if (id === 'photos') {
            return err('photos', $('in-photos').files.length > 6 ? TXT.photos6 : '');
        }
        if (id === 'where') {
            const anyDay = document.querySelector('[name="days[]"]:checked:not(:disabled)');
            const okTimes = ($('in-open1').value && $('in-close1').value) || ($('in-open2').value && $('in-close2').value);
            if (anyDay && !okTimes) return err('where', TXT.daysNoTime);
            if (!anyDay && okTimes) return err('where', TXT.timeNoDays);
            return err('where', '');
        }
        if (id === 'social') {
            const vat = $('in-vat').value.replace(/[\s.\-]/g, '').toUpperCase();
            const fb = $('in-facebook').value.trim();
            if (vat && !/^([A-Z]{2})?[0-9A-Z]{7,14}$/.test(vat)) return err('social', TXT.vat);
            if (fb && !/(facebook|fb)\.com\//i.test(fb)) return err('social', TXT.fb);
            return err('social', '');
        }
        return true;
    }

    // Foto rimpicciolite sul telefono prima dell'invio (max 1600 px): caricamento veloce anche con poca rete.
    async function shrinkFiles(input, max) {
        const files = [...input.files].slice(0, max);
        if (!files.length || !window.DataTransfer) return files;
        const dt = new DataTransfer();
        for (const f of files) {
            try {
                const bmp = await createImageBitmap(f);
                const k = Math.min(1, 1600 / Math.max(bmp.width, bmp.height));
                const c = document.createElement('canvas');
                c.width = Math.round(bmp.width * k); c.height = Math.round(bmp.height * k);
                c.getContext('2d').drawImage(bmp, 0, 0, c.width, c.height);
                const blob = await new Promise(r => c.toBlob(r, f.type === 'image/png' ? 'image/png' : 'image/jpeg', 0.85));
                dt.items.add(blob ? new File([blob], f.name.replace(/\.\w+$/, '') + (f.type === 'image/png' ? '.png' : '.jpg'), { type: blob.type }) : f);
            } catch (e) { dt.items.add(f); }
        }
        input.files = dt.files;
        return [...input.files];
    }

    $('in-photos').addEventListener('change', async () => {
        if ($('in-photos').files.length > 6) err('photos', TXT.keep6);
        const files = await shrinkFiles($('in-photos'), 6);
        $('thumbs').innerHTML = '';
        files.forEach(f => { const i = new Image(); i.src = URL.createObjectURL(f); $('thumbs').appendChild(i); });
        $('photos-note').textContent = TXT.chosen.replace(':n', files.length);
    });
    $('in-logo').addEventListener('change', async () => {
        const [f] = await shrinkFiles($('in-logo'), 1);
        if (f) $('logo-prev').innerHTML = `<img src="${URL.createObjectURL(f)}" alt="">`;
    });

    function renderReview() {
        $('pv-tagline').textContent = state.tagline;
        $('pv-cta').textContent = state.cta;
        $('pv-services').innerHTML = state.services.map(s => `<span>${esc(s)}</span>`).join('');
        $('pv-about').textContent = state.about;
        // Quello che l'IA ha aggiunto in più: punti di forza e domande frequenti.
        const ex = state.extras || {};
        const more = [];
        if ((ex.strengths || []).length) more.push('<b>' + esc(TXT.why) + '</b>' + ex.strengths.map(s => `<span>${esc(s.icon)} ${esc(s.title)}</span>`).join(''));
        if ((ex.faq || []).length) more.push(`<b>${esc(TXT.faq.replace(':n', ex.faq.length))}</b>`);
        if (ex.closing) more.push(`<i>${esc(ex.closing)}</i>`);
        $('pv-more').innerHTML = more.join('');
        markStyle();
        const rows = [];
        const row = (label, value, step) => rows.push(`<div class="row"><span>${label}</span><b>${esc(value || '—')}</b><a data-go="${step}">${esc(TXT.edit)}</a></div>`);
        row(TXT.rTagline, state.tagline, 'tagline');
        row(TXT.rServices, state.services.join(', '), 'services');
        if (state.brands.length) row(TXT.rBrands, state.brands.join(', '), 'services');
        row(TXT.rAbout, state.about ? state.about.slice(0, 60) + (state.about.length > 60 ? '…' : '') : '', 'about');
        row(TXT.rCta, state.cta, 'cta');
        row(TXT.rPhone, state.phone, 'phone');
        const nPhotos = $('in-photos').files.length;
        row(TXT.rPhotos, nPhotos ? TXT.newPhotos.replace(':n', nPhotos) : ($('thumbs').children.length ? TXT.inSite.replace(':n', $('thumbs').children.length) : ''), 'photos');
        row('Logo', $('in-logo').files.length ? TXT.newLogo : (@json(! empty($media['logo'])) ? TXT.logoInSite : ''), 'photos');
        row(TXT.rAddress, $('in-address').value.trim(), 'where');
        const dayNames = [''].concat(TXT.days.split(','));
        const days = [...document.querySelectorAll('[name="days[]"]:checked:not(:disabled)')].map(c => dayNames[c.value]).join(' ');
        const times = [[$('in-open1').value, $('in-close1').value], [$('in-open2').value, $('in-close2').value]].filter(t => t[0] && t[1]).map(t => t.join('-')).join(' ' + TXT.and + ' ');
        // Orari giorno per giorno: «Lun 9:00-13:00 · Mar …».
        const perDay = [...document.querySelectorAll('.hrs-day')].filter(d => d.querySelector('.hrs-open:checked:not(:disabled)')).map(d => {
            const v = k => d.querySelector('[name$="[' + k + ']"]').value;
            const t = [[v('open1'), v('close1')], [v('open2'), v('close2')]].filter(x => x[0] && x[1]).map(x => x.join('-')).join(' ' + TXT.and + ' ');
            return t ? dayNames[d.dataset.day] + ' ' + t : '';
        }).filter(Boolean).join(', ');
        row(TXT.rHours, [perDay || (days && times ? days + ' ' + times : ''), $('in-hours').value.trim()].filter(Boolean).join(' · '), 'where');
        row('Social', [$('in-facebook').value.trim() && 'Facebook', $('in-instagram').value.trim() && 'Instagram'].filter(Boolean).join(', '), 'social');
        row(TXT.rVat, $('in-vat').value.trim(), 'social');
        row(TXT.rReviews, String([...document.querySelectorAll('[name$="[text]"]')].filter(t => t.value.trim()).length || ''), 'social');
        $('sum-rows').innerHTML = rows.join('');
        $('sum-rows').querySelectorAll('[data-go]').forEach(a => a.addEventListener('click', () => { editing = true; show(a.dataset.go); }));
    }

    function veil(on, title, text) {
        $('veil-title').textContent = title || TXT.moment;
        $('veil-text').textContent = text || '';
        $('veil').classList.toggle('on', on);
    }

    async function askAi() {
        const description = $('in-describe').value.trim();
        if (description.length < 10) return err('describe', TXT.describe);
        err('describe', '');
        busy = true;
        veil(true, TXT.aiWriting, TXT.fewSecs);
        try {
            const res = await fetch(SUGGEST, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf },
                body: JSON.stringify({ description, city: $('in-city').value.trim(), lingua: $('in-lingua')?.value }),
            });
            const data = await res.json().catch(() => ({}));
            if (!data.ok) { err('describe', data.message || TXT.aiDown); return; }
            state.tagline = data.tagline;
            state.services = data.services;
            state.about = data.about || '';
            state.cta = data.cta_label || state.cta;
            state.extras = data.extras || {};
            $('ai-tag').hidden = false;
            // Ha scritto tutto l'IA: restano numero e foto, i testi si rivedono nel riepilogo.
            ORDER = SHORT;
            show('phone');
        } catch (e) {
            err('describe', TXT.offline);
        } finally {
            busy = false;
            veil(false);
        }
    }

    function submit() {
        busy = true;
        $('f-tagline').value = state.tagline;
        $('f-services').value = state.services.map(s => s.replace(/,/g, ' ')).join(', ');
        $('f-brands').value = state.brands.map(s => s.replace(/,/g, ' ')).join(', ');
        $('f-extra').value = state.about;
        $('f-cta').value = state.cta;
        $('f-phone').value = state.phone;
        $('f-extras').value = JSON.stringify(state.extras || {});
        veil(true, PUBLISHED ? TXT.saving : TXT.creating, TXT.checking);
        form.submit();
    }

    function next() {
        if (busy || !validate(current)) return;
        if (current === 'review') return submit();
        go(1);
    }

    const DEFAULT_STYLE = @json(\App\Support\BrandFonts::keyForTenant($tenant));
    function markStyle() {
        const current = (state.extras && state.extras.style) || DEFAULT_STYLE;
        document.querySelectorAll('[data-style]').forEach(b => b.classList.toggle('on', b.dataset.style === current));
    }
    document.querySelectorAll('[data-style]').forEach(b => b.addEventListener('click', () => {
        state.extras = state.extras || {};
        state.extras.style = b.dataset.style;
        markStyle();
    }));

    document.querySelectorAll('[data-cta]').forEach(c => c.addEventListener('click', () => {
        state.cta = c.dataset.cta; $('in-cta').value = state.cta; markCta();
    }));
    document.querySelectorAll('[data-goto]').forEach(b => b.addEventListener('click', () => { if (b.dataset.goto === 'tagline') ORDER = LONG; show(b.dataset.goto); }));
    document.querySelectorAll('[data-once]').forEach(b => b.addEventListener('click', () => setTimeout(() => { if (b.form && b.form.__annullato) return; b.disabled = true; b.textContent = b.dataset.once; }, 0)));
    if ($('ask-open')) $('ask-open').addEventListener('click', () => { $('ask-open').hidden = true; $('ask-body').hidden = false; $('in-ask').focus(); });
    $('b-ai').addEventListener('click', () => { if (!busy) askAi(); });
    $('b-next').addEventListener('click', next);
    $('b-back').addEventListener('click', () => { if (!busy) go(-1); });
    $('b-copy').addEventListener('click', async () => {
        try { await navigator.clipboard.writeText(SITE_URL); $('b-copy').textContent = TXT.copied; }
        catch (e) { window.prompt(TXT.copyLink, SITE_URL); }
    });
    // Lingue: il tasto mostra quante e quanto (1 € l'una), e la rotellina mentre l'IA traduce.
    const bLangs = $('b-langs');
    if (bLangs) {
        const eur = (c) => (c / 100).toLocaleString(LOC, { minimumFractionDigits: c % 100 ? 2 : 0 }) + ' €';
        const sync = () => {
            const n = document.querySelectorAll('[data-lang]:checked').length;
            bLangs.disabled = n === 0;
            bLangs.textContent = n === 0 ? TXT.chooseLangs : (n === 1 ? TXT.add1 : TXT.addN.replace(':n', n)) + ' · ' + eur(n * (+bLangs.dataset.cents));
        };
        document.querySelectorAll('[data-lang]').forEach((c) => c.addEventListener('change', sync));
    }
    // Prezzo sempre chiesto prima (segnalazione di Max Junior, 19/12/2026): niente costi scoperti dopo.
    document.querySelectorAll('[data-addon]').forEach((b) => b.addEventListener('click', (e) => {
        if (!window.confirm(TXT.confAddon.replace(':prezzo', b.textContent.trim()))) { e.preventDefault(); return; }
        setTimeout(() => { b.disabled = true; b.textContent = TXT.moment; }, 0);
    }));
    if (bLangs) {
        
        $('f-langs').addEventListener('submit', (e) => {
            const n = document.querySelectorAll('[data-lang]:checked').length;
            const tot = ((n * (+bLangs.dataset.cents)) / 100).toLocaleString(LOC, { minimumFractionDigits: (n * (+bLangs.dataset.cents)) % 100 ? 2 : 0 }) + ' €';
            if (!window.confirm(TXT.confLangs.replace(':n', n).replace(':prezzo', tot))) { e.preventDefault(); return; }
            bLangs.disabled = true; bLangs.textContent = TXT.translating;
        });
    }
    form.addEventListener('keydown', (e) => {
        if (e.key === 'Enter' && e.target.tagName !== 'TEXTAREA') { e.preventDefault(); current === 'describe' ? askAi() : next(); }
    });

    show(current);
})();
</script>
@include('partials.conferma-prezzo')
</body>
</html>
