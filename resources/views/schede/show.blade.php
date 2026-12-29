@extends('guides.layout')

{{-- Scheda pubblica di un'attività trovata (Max 19/12/2026): dati di lavoro, fonte e data, «Prendila» e «Toglila». --}}
@section('title', \App\Support\SchedaGoogle::titolo($a))
@section('description', \App\Support\SchedaGoogle::descrizione($a))
{{-- Dati per Google (Max 20/12/2026): solo quello che si vede già nella pagina --}}
@push('head')<script type="application/ld+json">{!! \App\Support\SchedaGoogle::json(\App\Support\SchedaGoogle::perScheda($a)) !!}</script>@endpush
@unless ($indicizza) @section('robots', 'noindex, follow') @endunless
@section('back_url', route('schede.comune', \Illuminate\Support\Str::slug($a->comune)))
@section('top', $a->comune)

@section('content')
<style>
    .sc-stato { display: inline-block; font-size: .82rem; font-weight: 800; padding: 4px 12px; border-radius: 999px; background: #fef9c3; color: #854d0e; }
    .sc-stato--ok { background: #dcfce7; color: #166534; }
    .sc-dati { background: #fff; border: 1px solid var(--line); border-radius: 20px; padding: 6px 16px; margin: 16px 0; }
    .sc-dati div { display: flex; gap: 12px; padding: 12px 0; border-top: 1px solid var(--line); align-items: center; }
    .sc-dati div:first-child { border-top: 0; }
    .sc-dati a { color: var(--accent); font-weight: 700; word-break: break-word; }
    .sc-box { background: #fff; border: 1px solid var(--line); border-radius: 20px; padding: 16px; margin: 16px 0; }
    .sc-box h2 { margin: 0 0 6px; font-size: 1.1rem; }
    .sc-box form { margin: 0; }
    .sc-box textarea, .sc-box input[type=email], .sc-box input[type=text], .sc-box input[type=tel] { width: 100%; border: 1px solid var(--line); border-radius: 12px; padding: 10px; font: inherit; margin: 6px 0; }
    .sc-box button { min-height: 48px; border: 0; border-radius: 14px; padding: 12px 18px; font: inherit; font-weight: 800; cursor: pointer; }
    .sc-prendi { background: linear-gradient(135deg, var(--accent), var(--accent2)); color: #fff; }
    .sc-servizi { display: grid; grid-template-columns: repeat(auto-fill, minmax(140px, 1fr)); gap: 8px; }
    .sc-box .sc-servizio { display: flex; flex-direction: column; align-items: flex-start; gap: 2px; text-align: left; background: #f8fafc; border: 1px solid var(--line); color: inherit; padding: 10px 12px; }
    .sc-servizio span { font-size: 1.3rem; }
    .sc-servizio small { color: var(--accent); font-weight: 700; }
    .sc-togli { background: #fee2e2; color: #991b1b; }
    .sc-trappola { position: absolute; left: -9999px; }
    .sc-esterno { display: inline-flex; align-items: center; min-height: 44px; padding: 8px 16px; border-radius: 999px; background: #eef2ff; color: #3730a3; font-weight: 700; text-decoration: none; }
</style>

<h1>{{ $a->nome }}</h1>
<p class="lead">{{ implode(' · ', array_filter([$a->categoria, $a->comune])) }}</p>
<span class="sc-stato {{ $a->stato === 'esiste' ? 'sc-stato--ok' : '' }}">{{ $a->stato === 'esiste' ? '✅ '.__('Verificata') : '⚠️ '.__('Da verificare') }}</span>

<div class="sc-dati">
    @if ($a->indirizzo)<div>📍 <span>{{ $a->indirizzo }} · <a href="{{ $a->mappa() }}" target="_blank" rel="noopener nofollow">{{ __('Portami lì') }}</a></span></div>@endif
    {{-- gli orari della scheda (29/12/2026): quelli scritti e se adesso è aperto --}}
    @if ($a->orari)<div>🕒 <span>{{ $a->orari }} @include('schede.partials.aperto', ['stato' => \App\Support\Orari::stato(\App\Support\Orari::leggi($a->orari))])</span></div>@endif
    @if ($a->telefono)<div>📞 <a href="tel:{{ preg_replace('/[^0-9+]/', '', $a->telefono) }}">{{ $a->telefono }}</a></div>@endif
    {{-- Max 21/12/2026: il tasto per uscire dice dove si va: «🌐 Sito ufficiale ↗» oppure «Facebook ↗» col pallino --}}
    @if ($esterno = \App\Support\LinkEsterno::tasto($a->link(), 'sc-esterno'))<div>{!! $esterno !!}</div>@endif
    <div>🗂️ <span class="small">{{ __('Fonte') }}:
        @foreach ($fonti as $f)
            @if ($f['url'])<a href="{{ $f['url'] }}" target="_blank" rel="noopener nofollow">{{ $f['nome'] }}</a>@else{{ $f['nome'] }}@endif{{ $loop->last ? '' : ', ' }}
        @endforeach
        · {{ __('aggiornata il :data', ['data' => $a->updated_at->format('d/m/Y')]) }}</span></div>
</div>

<p class="small">{{ __('Questi dati vengono da fonti pubbliche e possono essere vecchi: prima di andare, chiama.') }}</p>

{{-- Max 21/12/2026: «Sei il titolare?», «Vuoi creare un sito web gratis?» e i servizi che paga con i 15 € in regalo. Tutti i tasti aprono il sito veloce già compilato. --}}
@php
    $ppu = config('services.hub_billing.pay_per_use');
    $regalo = intdiv((int) ($ppu['welcome_credit_cents'] ?? 1500), 100);
    $inclusi = (int) ($ppu['included_with_site'] ?? 3);
    $euro = fn ($c) => str_replace('.', ',', rtrim(rtrim(number_format(((int) $c) / 100, 2, '.', ''), '0'), '.')).' €';
    $servizi = [
        'promo' => ['🏷️', __('Promo'), __(':n incluse col sito', ['n' => $inclusi])],
        'prodotti' => ['🛍️', __('Prodotti'), __(':n inclusi col sito', ['n' => $inclusi])],
        'servizi' => ['🛠️', __('Servizi'), __(':n inclusi col sito', ['n' => $inclusi])],
        'magazzino' => ['📦', __('Magazzino digitale'), $euro($ppu['magazzino_cents'] ?? 100)],
        'annunci' => ['📢', __('Annunci'), __('gratis')],
        'google' => ['🔎', __('Fatti trovare su Google'), $euro(100)],
    ];
@endphp
<div class="sc-box">
    <h2>🙋 {{ __('Sei il titolare?') }}</h2>
    <p style="margin:0 0 4px;font-weight:800">{{ __('Vuoi creare un sito web gratis?') }}</p>
    <p class="small">{{ $regalo > 0 ? __('Ricevi :n € di credito in regalo: il sito costa 1 € e lo paghi con quelli. L\'IA lo scrive in 5 minuti partendo da questi dati.', ['n' => $regalo]) : __('Il sito costa 1 €. L\'IA lo scrive in 5 minuti partendo da questi dati.') }}</p>
    <form method="POST" action="{{ route('schede.prendi', $a->id) }}">@csrf
        <p class="small" style="margin:10px 0 0;font-weight:700">{{ __('Prima dicci chi sei: ti contattiamo per verificare che sei il titolare.') }}</p>
        <input type="text" name="nome" value="{{ old('nome', auth()->user()?->name) }}" required minlength="3" maxlength="120" autocomplete="name" placeholder="{{ __('Nome e cognome') }}" aria-label="{{ __('Nome e cognome') }}">
        <input type="tel" name="telefono" value="{{ old('telefono') }}" required maxlength="40" autocomplete="tel" inputmode="tel" placeholder="{{ __('Il tuo cellulare') }}" aria-label="{{ __('Il tuo cellulare') }}">
        <label style="display:flex;gap:10px;align-items:flex-start;margin:6px 0 12px;font-size:.92rem;min-height:44px">
            <input type="checkbox" name="consenso" value="1" required style="width:24px;height:24px;flex:none;margin-top:2px" @checked(old('consenso'))>
            <span>{{ __('Autorizzo M 3.5 a chiamarmi o scrivermi (anche su WhatsApp) per verificare che sono il titolare.') }}</span>
        </label>
        @if ($errors->any())<p style="color:#991b1b;font-weight:700;margin:0 0 10px">{{ $errors->first() }}</p>@endif
        <button class="sc-prendi" type="submit" name="vuole" value="sito">🌐 {{ __('Crea il sito web gratis') }}</button>
        <p class="small" style="margin:14px 0 6px;font-weight:700">{{ $regalo > 0 ? __('Con i :n € in regalo puoi anche:', ['n' => $regalo]) : __('Puoi anche:') }}</p>
        <div class="sc-servizi">
            @foreach ($servizi as $chiave => [$icona, $nome, $prezzo])
                <button class="sc-servizio" type="submit" name="vuole" value="{{ $chiave }}"><span>{{ $icona }}</span><b>{{ $nome }}</b><small>{{ $prezzo }}</small></button>
            @endforeach
        </div>
        <p class="small" style="margin:8px 0 0">{{ __('Si parte dal sito: poi trovi tutto nell\'app.') }}</p>
    </form>
</div>

<div class="sc-box">
    <h2>🗑️ {{ __('Toglila') }}</h2>
    <p class="small">{{ __('Non vuoi che questa scheda compaia, o i dati sono sbagliati? La togliamo subito da qui e dalle ricerche, senza domande.') }}</p>
    <details>
        <summary style="cursor:pointer;min-height:44px;display:flex;align-items:center;font-weight:700">{{ __('Togli questa scheda') }}</summary>
        <form method="POST" action="{{ route('schede.togli', $a->id) }}">@csrf
            <textarea name="motivo" rows="2" maxlength="1000" placeholder="{{ __('Perché? (facoltativo)') }}"></textarea>
            <input type="email" name="email" maxlength="190" placeholder="{{ __('La tua email, se vuoi una risposta (facoltativa)') }}">
            <input class="sc-trappola" type="text" name="sito" tabindex="-1" autocomplete="off" aria-hidden="true">
            <button class="sc-togli" type="submit">{{ __('Togli subito') }}</button>
        </form>
    </details>
</div>

<p class="small"><a href="{{ route('privacy') }}#schede">{{ __('Come trattiamo questi dati') }}</a></p>
@endsection
