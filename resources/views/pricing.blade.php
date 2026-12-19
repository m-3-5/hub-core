<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <title>{{ __('Prezzi — Hub Core') }}</title>
    @include('layouts.partials.favicon')
    <meta name="description" content="{{ __('Prezzi di Hub Core: annunci gratis; promo, prodotti e servizi 1 € l\'uno, meno se pubblichi di più; paghi col credito (15 € in regalo), nessun canone mensile obbligatorio. Sito web a 1 €.') }}">
    <link rel="canonical" href="{{ \App\Support\Lingua::canonica(route('pricing.show')) }}">
    <meta property="og:type" content="website">
    <meta property="og:title" content="{{ __('Prezzi — Hub Core') }}">
    <meta property="og:description" content="{{ __('Prezzi di Hub Core: annunci gratis; promo, prodotti e servizi 1 € l\'uno, meno se pubblichi di più; paghi col credito (15 € in regalo), nessun canone mensile obbligatorio. Sito web a 1 €.') }}">
    <meta property="og:url" content="{{ route('pricing.show') }}">
    <meta property="og:image" content="{{ asset('images/og-hub-core.png') }}">
    <meta name="theme-color" content="#6366f1">
    @php
        $free = (int) $hubBilling['free_days'];
        $launch = (int) $hubBilling['launch_offer_price_eur'];
        $trial = (int) $hubBilling['trial_days'];
        $monthly = (int) $hubBilling['monthly_price_eur'];
        $annual = (int) $hubBilling['annual_price_eur'];
        $tiers = $hubBilling['tiers'];
        $ppu = $hubBilling['pay_per_use'];
        $steps = $ppu['steps'];
        $included = (int) $ppu['included_with_site'];
        $billDays = (int) $ppu['bill_after_days'];
        $eur = fn (int $c) => \App\Support\PayPerUse::euro($c);
        $moduleImages = ['promo' => 'welcome-promo.png', 'servizi' => 'welcome-services.png'];
    @endphp
    <style>
        :root { --accent: #6366f1; --accent2: #ec4899; --ink: #15131a; --muted: #767085; --line: #ece9f5; --bg: #f7f6fb; --card: #fff; }
        * { box-sizing: border-box; margin: 0; padding: 0; -webkit-tap-highlight-color: transparent; }
        html { scroll-behavior: smooth; }
        body { font-family: -apple-system, "Segoe UI", system-ui, sans-serif; color: var(--ink); background: var(--bg); line-height: 1.45; padding-bottom: calc(96px + env(safe-area-inset-bottom)); }
        a { color: inherit; }

        .top { position: sticky; top: 0; z-index: 20; background: linear-gradient(135deg, var(--accent), var(--accent2)); color: #fff; padding: calc(12px + env(safe-area-inset-top)) 14px 16px; display: grid; grid-template-columns: auto 1fr auto; align-items: center; gap: 10px; }
        .top h1 { font-size: 1.25rem; font-weight: 800; text-align: center; }
        .top .sub { grid-column: 1 / -1; text-align: center; font-size: .82rem; opacity: .92; margin-top: -4px; }
        .nav-btn { display: inline-flex; align-items: center; gap: 6px; background: rgba(255,255,255,.2); color: #fff; border: 0; border-radius: 999px; padding: 9px 14px; font: inherit; font-weight: 700; font-size: .9rem; cursor: pointer; text-decoration: none; min-height: 40px; }
        .nav-btn:hover { background: rgba(255,255,255,.32); }
        .nav-spacer { width: 1px; }

        .wrap { max-width: 980px; margin: 0 auto; padding: 18px 14px 0; }
        .group-title { font-size: .8rem; font-weight: 800; text-transform: uppercase; letter-spacing: .05em; color: var(--muted); margin: 30px 4px 12px; }

        /* Come funziona il pagamento: 3 tappe a colpo d'occhio */
        .journey { display: grid; gap: 12px; }
        .tap { background: var(--card); border: 1px solid var(--line); border-radius: 20px; padding: 16px 18px; display: flex; gap: 14px; align-items: center; }
        .tap .ico { flex: none; width: 58px; height: 58px; border-radius: 18px; display: grid; place-items: center; font-size: 1.9rem; background: linear-gradient(145deg, #eef2ff, #fdf2f8); }
        .tap b { display: block; font-size: 1.02rem; }
        .tap span { color: var(--muted); font-size: .9rem; }
        .tap .big { color: var(--accent); font-weight: 800; }

        .stack { display: grid; gap: 12px; }
        .plan { background: var(--card); border-radius: 22px; padding: 20px; border: 1px solid var(--line); display: flex; flex-direction: column; gap: 10px; position: relative; }
        .plan.best { border: 2px solid var(--accent); box-shadow: 0 10px 30px rgba(99,102,241,.18); }
        .plan .tag { position: absolute; top: -11px; left: 18px; background: var(--accent); color: #fff; font-size: .7rem; font-weight: 800; padding: 3px 10px; border-radius: 999px; }
        .plan h3 { font-size: 1.05rem; }
        .plan .price { font-size: 2rem; font-weight: 800; line-height: 1; }
        .plan .price small { font-size: .8rem; font-weight: 600; color: var(--muted); }
        .plan ul { list-style: none; display: grid; gap: 7px; font-size: .92rem; flex: 1; }
        .plan li::before { content: '✓'; color: #16a34a; font-weight: 800; margin-right: 8px; }
        .cta { display: block; text-align: center; background: linear-gradient(135deg, var(--accent), var(--accent2)); color: #fff; text-decoration: none; font-weight: 800; border-radius: 14px; padding: 14px; min-height: 48px; }
        .cta.ghost { background: #fff; color: var(--accent); border: 2px solid var(--accent); }

        .module { background: var(--card); border: 1px solid var(--line); border-radius: 22px; overflow: hidden; }
        .module .img { aspect-ratio: 16/9; background: linear-gradient(160deg, #eef2ff, #fdf2f8); display: grid; place-items: center; }
        .module .img img { width: 100%; height: 100%; object-fit: contain; display: block; }
        .module .body { padding: 16px 18px 18px; }
        .module h3 { font-size: 1.02rem; margin-bottom: 10px; }
        .stats { display: grid; grid-template-columns: repeat(2, 1fr); gap: 8px; }
        .stat { background: var(--bg); border-radius: 12px; padding: 10px 12px; }
        .stat .n { font-weight: 800; font-size: 1.05rem; }
        .stat .l { font-size: .7rem; color: var(--muted); font-weight: 600; }

        .addon { background: linear-gradient(135deg, #fdf2ff, #fff); border: 1px dashed #e9c6f5; border-radius: 16px; padding: 14px 16px; display: flex; align-items: center; justify-content: space-between; gap: 12px; margin-top: 12px; }
        .addon b { font-size: 1.05rem; }
        .iva { text-align: center; color: var(--muted); font-size: .76rem; margin: 18px 0 4px; }

        .soon { display: grid; grid-template-columns: repeat(2, 1fr); gap: 10px; }
        .soon div { background: var(--card); border: 1px dashed var(--line); border-radius: 14px; padding: 14px; text-align: center; color: var(--muted); font-size: .8rem; }
        .soon .e { display: block; font-size: 1.6rem; margin-bottom: 4px; }
        .soon strong { display: block; color: var(--ink); font-size: .85rem; }

        details { background: var(--card); border: 1px solid var(--line); border-radius: 14px; padding: 14px 16px; margin-bottom: 10px; }
        summary { font-weight: 700; cursor: pointer; list-style: none; display: flex; justify-content: space-between; gap: 10px; }
        summary::after { content: '+'; color: var(--accent); font-weight: 800; }
        details[open] summary::after { content: '−'; }
        details p { color: var(--muted); margin-top: 8px; font-size: .92rem; }

        footer { text-align: center; padding: 30px 20px 10px; color: var(--muted); font-size: .85rem; }
        footer a { color: var(--accent); text-decoration: none; font-weight: 700; }

        .dock { position: fixed; left: 0; right: 0; bottom: 0; z-index: 30; background: rgba(255,255,255,.96); backdrop-filter: blur(10px); border-top: 1px solid var(--line); padding: 10px 14px calc(10px + env(safe-area-inset-bottom)); display: flex; gap: 10px; }
        .dock .back { flex: none; background: #f1f1f5; color: var(--ink); border: 0; border-radius: 14px; padding: 0 18px; font: inherit; font-weight: 700; cursor: pointer; min-height: 48px; text-decoration: none; display: grid; place-items: center; }
        .dock .cta { flex: 1; }

        @media (min-width: 760px) {
            .top { padding-top: 18px; padding-bottom: 22px; }
            .top h1 { font-size: 1.7rem; }
            .journey { grid-template-columns: repeat(3, 1fr); }
            .tap { flex-direction: column; text-align: center; align-items: center; padding: 22px 18px; }
            .stack.plans { grid-template-columns: repeat(3, 1fr); }
            .stack.modules { grid-template-columns: repeat(2, 1fr); }
            .soon { grid-template-columns: repeat(4, 1fr); }
            .dock { justify-content: center; }
            .dock .cta { flex: 0 1 360px; }
        }
    </style>
@include('layouts.partials.ui')
</head>
<body>
@include('layouts.partials.public-nav')

<header class="top">
    <a class="nav-btn" href="{{ route('welcome') }}" id="back-top" aria-label="{{ __('Torna indietro') }}">{{ __('← Indietro') }}</a>
    <h1>{{ __('Prezzi') }}</h1>
    <a class="nav-btn" href="{{ route('welcome') }}">{{ __('🏠 Home') }}</a>
    <p class="sub">{{ __('Paghi solo quello che pubblichi. Adesso non paghi niente.') }}</p>
</header>

<div class="wrap">
    <div class="group-title" style="margin-top:6px">{{ __('Come si paga, in 3 tappe') }}</div>
    <div class="journey">
        <div class="tap">
            <span class="ico">🚀</span>
            <div><b>{{ __('1 · Pubblichi subito') }}</b><span>{{ __('Promo, prodotto o servizio vanno online') }} <span class="big">{{ __('appena premi «Pubblica»') }}</span>.</span></div>
        </div>
        <div class="tap">
            <span class="ico">🎁</span>
            <div><b>{{ __('2 · Usi il credito') }}</b><span><span class="big">{{ __('15 € in regalo') }}</span> {{ __('la prima volta, senza carta. Poi ricarichi da 5 €.') }}</span></div>
        </div>
        <div class="tap">
            <span class="ico">🎮</span>
            <div><b>{{ __('3 · Ricarichi o giochi') }}</b><span>{{ __('Ricarichi da 5 € (carta, bonifico o contanti) oppure') }} <span class="big">{{ __('vinci credito') }}</span> {{ __('ai giochi di piramide35.com. Nessun canone mensile obbligatorio.') }}</span></div>
        </div>
    </div>

    <div class="group-title">{{ __('Quanto costa') }}</div>
    <div class="stack plans">
        <div class="plan">
            <h3>{{ __('📌 Annunci') }}</h3>
            <div class="price">{{ __('Gratis') }} <small>{{ __('per tutti, sempre') }}</small></div>
            <ul><li>{{ __('Affitti, vendite, servizi') }}</li><li>{{ __('Nessuna carta') }}</li></ul>
        </div>
        <div class="plan best">
            <span class="tag">{{ __('Più pubblichi, meno paghi') }}</span>
            <h3>{{ __('🎯 Promo, prodotti e servizi') }}</h3>
            <div class="price">{{ $eur($steps[1] ?? 100) }} <small>{{ __('l\'uno') }}</small></div>
            <ul>
                @foreach ($steps as $from => $cents)
                    @continue($from === 1)
                    <li>{!! __('Dal :n° nel mese: <b>:prezzo</b>', ['n' => e($from), 'prezzo' => e($eur($cents))]) !!}</li>
                @endforeach
                <li>{{ __('Paghi una volta: modificare non costa') }}</li>
            </ul>
        </div>
        <div class="plan">
            <h3>{{ __('🌐 Sito web') }}</h3>
            <div class="price">1 € <small>{{ __('per partire') }}</small></div>
            <ul><li>{{ __('Fatto con l\'IA in pochi minuti') }}</li><li><b>{{ __(':primo promo, :secondo prodotti e :terzo servizi inclusi', ['primo' => $included, 'secondo' => $included, 'terzo' => $included]) }}</b></li><li>{{ __('Ogni lingua in più: 1 €') }}</li><li>{{ __('SEO per Google: 1 €') }}</li><li>{{ __('Fatti trovare da ChatGPT e Gemini: 1 €') }}</li><li>{{ __('Segnalazione a Google e Bing: 1 €') }}</li></ul>
            <a class="cta ghost" href="{{ route('site.start') }}">{{ __('Sito web a 1 €') }}</a>
        </div>
        @if (\App\Support\Packages::enabled())
            @foreach (\App\Support\Packages::plans() as $pk => $plan)
            <div class="plan">
                <h3>{{ $plan['stars'] }} {{ $plan['label'] }} <small>{{ __('(facoltativo)') }}</small></h3>
                <div class="price">{{ $eur($plan['cents']) }} <small>{{ __('al mese, dal credito ricaricato') }}</small></div>
                <ul>
                    <li>{!! __('<b>:n</b> promo, prodotti e servizi al mese, poi :prezzo l\'una', ['n' => e($plan['items']), 'prezzo' => e($eur(\App\Support\Packages::overCents()))]) !!}</li>
                    <li>{{ __('Sito web incluso') }}</li>
                    @if ($plan['addons'])<li>{{ __('SEO, IA e segnalazione a Google e Bing incluse') }}</li>@endif
                    @if ($plan['langs'] >= 99)<li>{{ __('Tutte le lingue del sito') }}</li>@elseif ($plan['langs'] > 0)<li>{{ __(':primo lingue del sito', ['primo' => $plan['langs']]) }}</li>@endif
                    @if (! empty($plan['vetrina']))<li>{{ __('Vetrina del magazzino e fino a 5.000 prodotti') }}</li>@endif
                    @if ($plan['done_for_you'])<li>{{ __('«Lo facciamo noi»: sito e prime promo') }}</li>@endif
                    @if ($plan['priority'])<li>{{ __('Assistenza prioritaria') }}</li>@endif
                </ul>
            </div>
            @endforeach
            <p class="small" style="margin:4px 0 0;color:#64748b">{{ __('Pacchetti per 3, 6 o 12 mesi: −10%, −15%, −20%. Si rinnovano da soli e li fermi quando vuoi; uscendo paghi :primo a pubblicazione per un mese, poi 1 €.', ['primo' => $eur(\App\Support\Packages::exitCents())]) }}</p>
        @endif
    </div>

    <p class="iva">{{ __('Dal credito si scala esattamente il prezzo indicato: 1 € è 1 €, senza aggiunte.') }}</p>

    @php $feeEx = \M35\HubPayments\Support\StripeFees::example(); @endphp
    <div class="group-title">{{ __('Se vendi: pagamenti protetti e trattenute') }}</div>
    <div class="journey">
        <div class="tap"><span class="ico">🛍️</span><div><b>{{ __('Il cliente paga tramite Hub Core') }}</b><span>{{ __('I soldi sono al sicuro: chi compra è tutelato e chi vende sa di essere pagato.') }}</span></div></div>
        <div class="tap"><span class="ico">📦</span><div><b>{{ __('Dopo la consegna ti arrivano') }}</b><span>{{ __('Quando il cliente conferma, o dopo') }} <span class="big">{{ __('7 giorni') }}</span> {{ __('senza problemi, i soldi vanno sul tuo conto.') }}</span></div></div>
        <div class="tap"><span class="ico">💶</span><div><b>{{ __('Trattenute di Stripe') }}</b><span>{{ __('Stripe trattiene circa') }} <span class="big">{{ \M35\HubPayments\Support\StripeFees::rateLabel() }}</span> {{ __('su ogni pagamento con carta: è un suo costo, sottratto dall\'incasso.') }}</span></div></div>
    </div>
    <p class="iva" style="margin-top:10px">{{ __('Esempio: vendita da :primo € → trattenuta circa :secondo € → ricevi circa :terzo €. Le tariffe le decide Stripe e possono variare (carte extra-UE, bonifici): ti mostriamo sempre l\'importo netto. Puoi sempre vendere anche direttamente sul tuo sito con il tuo conto Stripe, con PayPal o con bonifico.', ['primo' => $feeEx['amount'], 'secondo' => $feeEx['fee'], 'terzo' => $feeEx['net']]) }}</p>
    <div style="display:flex;gap:10px;flex-wrap:wrap;margin-top:12px">
        <a class="cta ghost" style="flex:1;min-width:220px" href="{{ route('guides.index') }}">{{ __('📖 Guide: come ricevere i soldi') }}</a>
        <a class="cta ghost" style="flex:1;min-width:220px" href="{{ route('terms.economic') }}">{{ __('📄 Condizioni economiche') }}</a>
    </div>

    @if ($comingSoon->isNotEmpty())
        <div class="group-title">{{ __('In arrivo') }}</div>
        <div class="soon">
            @foreach ($comingSoon as $module)
                <div><span class="e">{{ $module['emoji'] }}</span><strong>{{ $module['label'] }}</strong>{{ __('da definire') }}</div>
            @endforeach
        </div>
    @endif

    <div class="group-title">{{ __('Domande frequenti') }}</div>
    <details><summary>{{ __('Devo pagare per registrarmi?') }}</summary><p>{{ __('No. Ti registri gratis e prepari tutto quello che vuoi. Paghi solo quando pubblichi una promo, un prodotto o un servizio.') }}</p></details>
    <details><summary>{{ __('Come pago?') }}</summary><p>{{ __('Solo con il credito: la prima volta ti regaliamo 15 € (una volta per titolare), poi ricarichi da 5 € con la carta, con bonifico o in contanti. Puoi anche vincere credito ai giochi di piramide35.com: i primi :primo si usano subito, il resto dopo la prima ricarica da 5 €. Se il credito finisce mentre lavori non ti blocchiamo: puoi andare avanti fino a 5 € e saldi con la ricarica. A ogni acquisto ricevi la ricevuta per email; nella pagina «Pagamenti» dell\'app vedi sempre credito e movimenti.', ['primo' => \App\Support\PayPerUse::euro(\App\Support\PayPerUse::gameFreeCents())]) }}</p></details>
    <details><summary>{{ __('C\'è un abbonamento?') }}</summary><p>{!! __('Nessun canone mensile obbligatorio: se un mese non pubblichi niente, non paghi niente. Il servizio «Te lo facciamo noi» costa 50 € + IVA all\'anno. Solo se pubblichi tantissimo puoi scegliere un <b>pacchetto facoltativo</b> (Base 9 €, Premium 19 €, Business 39 € al mese, con credito ricaricato): prima di comprarlo vedi prezzo e durata; si rinnova da solo finché non lo fermi, e lo fermi quando vuoi da «Pagamenti».') !!}</p></details>
    <details id="sito-fatto-da-noi"><summary>{{ __('E se il sito me lo fate voi?') }}</summary><p>{{ __('Sito fatto da noi su inm35.it: :prezzo + IVA, poi :prezzo + IVA ogni anno. Ti regaliamo :regalo di credito (in più dei 15 € di benvenuto) e per i primi :mesi mesi tutti i servizi sono gratis, sito compreso. Dopo il sito resta online e si rinnova a fine anno; promo, prodotti e servizi si pagano col credito, come per tutti. Puoi pagare anche a rate con Klarna o Scalapay. Lo chiedi dall\'app, in «Pagamenti».', ['prezzo' => $eur(\App\Support\SitoFattoDaNoi::nettoCents()), 'regalo' => $eur(\App\Support\SitoFattoDaNoi::regaloCents()), 'mesi' => \App\Support\SitoFattoDaNoi::mesiGratis()]) }}</p><p><a href="{{ route('appuntamento.show') }}">{{ __('📅 Prendi un appuntamento, anche in sede da te') }}</a></p></details>
    <details id="invita-un-amico"><summary>{{ __('Se invito un amico, cosa ricevo?') }}</summary><p>{{ __('Dal riquadro «Invita un amico» in «Pagamenti» mandi il tuo link. Quando l\'attività che hai invitato si fa il sito e fa una ricarica vera, ricevi :n di credito. Una volta per ogni amico.', ['n' => \App\Support\PayPerUse::euro(\App\Support\Invito::premioCents())]) }}</p></details>
    <details><summary>{{ __('Quanto costa il magazzino digitale?') }}</summary><p>{{ __('Magazzino digitale: si accende con 1 € una volta sola (fino a 300 prodotti, si trovano nella ricerca del paese); ogni 500 prodotti in più 1 €; la vetrina pubblica 1 €. Tutto una volta sola. Modifiche, carico e scarico, file Excel o CSV e prenotazioni sempre gratis. Nei pacchetti Premium e Business 5.000 prodotti e vetrina inclusi.') }}</p></details>
    <details><summary>{{ __('Quanto mi trattiene Stripe quando vendo?') }}</summary><p>{{ __('Su ogni pagamento con carta Stripe applica una commissione, indicativamente :primo (di più per carte extra-UE). È un costo di Stripe e viene sottratto dall\'incasso: nel pannello vedi sempre quanto ricevi netto.', ['primo' => \M35\HubPayments\Support\StripeFees::rateLabel()]) }}</p></details>
    <details><summary>{{ __('Posso vendere anche direttamente, senza Hub Core?') }}</summary><p>{{ __('Sì. Sul tuo sito puoi continuare a incassare con il tuo conto Stripe. I pagamenti protetti valgono per le vendite fatte tramite inm35.it, dove chi compra e chi vende sono tutelati.') }}</p></details>
    <details><summary>{{ __('Sono un privato: pago qualcosa?') }}</summary><p>{{ __('Gli annunci sono sempre gratis. Puoi farti anche il sito (1 €) e pubblicare promo (:primo): paghi col credito, come tutti.', ['primo' => $eur($steps[1] ?? 100)]) }}</p></details>
</div>

@include('layouts.partials.share-bar', ['shareTitle' => 'Prezzi — Hub Core', 'shareUrl' => route('pricing.show'), 'shareSection' => true, 'shareLabel' => 'Condividi questa pagina'])

@include('layouts.partials.app-footer')

<div class="dock">
    <a class="back" href="{{ route('welcome') }}" id="back-dock">{{ __('← Indietro') }}</a>
    <a class="cta" href="{{ route('app.index') }}">{{ __('Apri l\'app') }}</a>
</div>

@include('partials.max-public-chat', ['lift' => 72])

<script>
// «Indietro» torna alla pagina da cui arrivi (anche dentro il sito); se non c'è, porta alla home.
(function () {
    function goBack(e) {
        var internal = document.referrer && document.referrer.indexOf(location.origin) === 0;
        if (internal && history.length > 1) { e.preventDefault(); history.back(); }
    }
    ['back-top', 'back-dock'].forEach(function (id) { var el = document.getElementById(id); if (el) el.addEventListener('click', goBack); });
})();
</script>
</body>
</html>
