@extends('layouts.admin')

@section('title', __('Sito fatto da noi — :nome', ['nome' => $tenant->name]))

@php
    $eur = fn (int $c) => \App\Support\PayPerUse::euro($c);
    $d = fn ($x) => $x?->timezone(config('app.timezone'))->format('d/m/Y');
@endphp

@section('content')
<style>
    .sn { max-width: 560px; margin: 0 auto; padding-bottom: 90px; }
    .sn-hero { text-align: center; padding: 24px 16px; border-radius: 22px; color: #fff; background: linear-gradient(135deg, #0f766e, #4f46e5); margin-bottom: 16px; }
    .sn-hero .ico { font-size: 2.6rem; line-height: 1; }
    .sn-hero h1 { margin: 8px 0 4px; font-size: 1.35rem; color: #fff; }
    .sn-hero b { display: block; font-size: 2rem; line-height: 1.1; }
    .sn-hero small { display: block; opacity: .92; margin-top: 6px; font-weight: 600; }
    .sn-tiles { display: grid; grid-template-columns: 1fr 1fr; gap: 10px; margin-bottom: 16px; }
    .sn-tile { background: #f6f7fb; border-radius: 16px; padding: 14px 12px; text-align: center; }
    .sn-tile span { display: block; font-size: 1.9rem; line-height: 1.1; }
    .sn-tile b { display: block; margin-top: 6px; font-size: .95rem; line-height: 1.25; }
    .sn-tile small { display: block; color: #64748b; font-size: .8rem; margin-top: 2px; }
    .sn-ok { background: #f0fdf4; color: #166534; border-radius: 16px; padding: 14px 16px; margin-bottom: 16px; font-weight: 600; }
    .sn-ok p { margin: 4px 0; }
    .sn-more { background: #f6f7fb; border-radius: 16px; padding: 12px 14px; margin-bottom: 16px; }
    .sn-more summary { cursor: pointer; font-weight: 700; }
    .sn-more li { margin: 6px 0; }
    .sn-bar { position: fixed; left: 0; right: 0; bottom: 0; z-index: 40; padding: 12px 16px calc(12px + env(safe-area-inset-bottom)); background: linear-gradient(to top, #fff 75%, transparent); }
    .sn-bar .btn { display: flex; width: 100%; max-width: 560px; margin: 0 auto; min-height: 56px; font-size: 1.08rem; justify-content: center; align-items: center; }
    .sn-bar small { display: block; text-align: center; color: #64748b; font-size: .8rem; margin-top: 4px; }
</style>

<div class="card sn">
    @if (session('status'))<p class="alert">{{ session('status') }}</p>@endif
    @error('sito')<p class="alert alert-error">{{ $message }}</p>@enderror

    <div class="sn-hero">
        <div class="ico" aria-hidden="true">🛠️</div>
        <h1>{{ __('Il tuo sito lo facciamo noi') }}</h1>
        <b>{{ $eur($netto) }} + {{ __('IVA') }}</b>
        <small>{{ __('poi :prezzo + IVA all\'anno · anche a rate con Klarna o Scalapay', ['prezzo' => $eur($netto)]) }}</small>
    </div>
    <div class="sn-cosa">
        <p>{!! __('<b>Te lo facciamo noi</b>: Max di M 3.5 costruisce il tuo sito su inm35.it entro 3-5 giorni lavorativi dai materiali completi. Spazio, mantenimento e assistenza di base compresi. Dominio personale escluso.') !!}</p>
        <p>✅ {{ __('Compresi: grafica iniziale e 2 giri di modifiche, fino a 5 promo, 10 prodotti e 5 servizi, magazzino digitale fino a 30 prodotti, assistenza di base.') }}</p>
        <p>➖ {{ __('Non compreso: il dominio personale (è la strada da 300 € in 3 rate). Modifiche oltre i 2 giri e lavori speciali: con preventivo, sempre col prezzo prima.') }}</p>
    </div>

    @if ($preso)
        <div class="sn-ok">
            <p>✅ {{ __('Sito fatto da noi attivo.') }}</p>
            @if ($gratisFino && $gratisFino->isFuture())<p>🆓 {{ __('Tutti i servizi gratis fino al :data.', ['data' => $d($gratisFino)]) }}</p>@endif
            <p>🔁 {{ __('Rinnovo: :data, :prezzo + IVA.', ['data' => $d($scade), 'prezzo' => $eur($netto)]) }}</p>
        </div>
    @endif

    <div class="sn-tiles">
        <div class="sn-tile"><span aria-hidden="true">🛠️</span><b>{{ __('Lo facciamo noi') }}</b><small>{{ __('su inm35.it, con le tue foto') }}</small></div>
        <div class="sn-tile"><span aria-hidden="true">🎁</span><b>{{ __(':credito di credito in regalo', ['credito' => $eur($regalo)]) }}</b><small>{{ __('in più dei :n di benvenuto', ['n' => $eur($benvenuto)]) }}</small></div>
        <div class="sn-tile"><span aria-hidden="true">🆓</span><b>{{ __(':n mesi tutto gratis', ['n' => $mesi]) }}</b><small>{{ __('tutti i servizi, sito compreso') }}</small></div>
        <div class="sn-tile"><span aria-hidden="true">🌐</span><b>{{ __('Il sito resta online') }}</b><small>{{ __('si rinnova a fine anno') }}</small></div>
    </div>

    <details class="sn-more">
        <summary>{{ __('E dopo i :n mesi?', ['n' => $mesi]) }}</summary>
        <ul>
            <li>{{ __('Il sito resta online e si rinnova a :prezzo + IVA a fine anno.', ['prezzo' => $eur($netto)]) }}</li>
            <li>{{ __('Promo, prodotti e servizi si pagano col credito, come per tutti: usi prima quello in regalo, poi ricarichi da 5 €.') }}</li>
            <li>{{ __('Il regalo arriva solo col primo pagamento, non coi rinnovi.') }}</li>
            <li>{{ __('Ti avvisiamo per email un mese e una settimana prima del rinnovo.') }}</li>
        </ul>
    </details>

    @if (auth()->user()?->isSuperAdmin())
        <form method="POST" action="{{ route('admin.sito-noi.manual', $tenant) }}" class="sn-more" style="display:flex;gap:8px;align-items:center;flex-wrap:wrap">
            @csrf
            <strong style="flex:1 1 100%">{{ __('Solo Max: pagamento arrivato a mano') }}</strong>
            <select name="method" style="flex:1;min-height:44px"><option value="bonifico">{{ __('Bonifico') }}</option><option value="contanti">{{ __('Contanti') }}</option></select>
            <button class="btn" type="submit">{{ __('Segna :prezzo', ['prezzo' => $eur($totale)]) }}</button>
        </form>
    @endif
</div>

@if (! $preso || $rinnovoAperto)
    <form method="POST" action="{{ route('admin.sito-noi.checkout', $tenant) }}" class="sn-bar">
        @csrf
        <button class="btn btn-primary" type="submit">{{ $preso ? __('Rinnova: :totale', ['totale' => $eur($totale)]) : __('Paga :totale', ['totale' => $eur($totale)]) }}</button>
        <small>{{ __(':netto + IVA :iva% · carta, Klarna o Scalapay', ['netto' => $eur($netto), 'iva' => $iva]) }}</small>
    </form>
@endif
@endsection
