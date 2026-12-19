@php
    $nuovo = ! $p->exists;
    $prezzo = old('prezzo', $p->prezzo_centesimi === null ? '' : number_format($p->prezzo_centesimi / 100, 2, ',', ''));
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <title>{{ __(':primo · Magazzino', ['primo' => $nuovo ? __('Nuovo prodotto') : $p->nome]) }}</title>
    <meta name="robots" content="noindex">
    @include('magazzino._testa')
</head>
<body class="hub-app @auth has-shell has-bottom-nav @endauth">
@guest @include('layouts.partials.public-nav') @endguest
@include('layouts.partials.bottom-nav', ['tenant' => $t])
<main class="m-wrap">
    <p style="margin:0 0 8px">{!! __('<a href=":primo" style="display:inline-flex;align-items:center;min-height:48px">← Magazzino</a>', ['primo' => e(route('magazzino.index', $t))]) !!}</p>
    <h1 style="font-size:1.3rem;margin:0 0 8px">{{ $nuovo ? __('Nuovo prodotto') : $p->nome }}</h1>
    @if (session('ok'))<p class="m-ok">{{ session('ok') }}</p>@endif
    @if ($errors->any())<p class="mg-err">{{ $errors->first() }}</p>@endif

    @unless ($nuovo)
        <div class="mg-box">
            <h2>{{ __('Carico e scarico') }}</h2>
            <div class="mg-pm">
                <form method="POST" action="{{ route('magazzino.muovi', [$t, $p]) }}">@csrf
                    <input type="hidden" name="variazione" value="-1">
                    <button class="meno" type="submit" style="width:100%;height:100%" aria-label="{{ __('Scarica uno (venduto)') }}">−1</button>
                </form>
                <div class="ora">{!! __('<b class=":primo" style="background:none">:secondo</b><small>pezzi</small>', ['primo' => e($p->daRiordinare() ? 'mg-q--basso' : ''), 'secondo' => e($p->quantita ?? 0)]) !!}</div>
                <form method="POST" action="{{ route('magazzino.muovi', [$t, $p]) }}">@csrf
                    <input type="hidden" name="variazione" value="1">
                    <button class="piu" type="submit" style="width:100%;height:100%" aria-label="{{ __('Carica uno (arrivato)') }}">+1</button>
                </form>
            </div>
            @if ($p->daRiordinare())<p class="mg-err" style="margin:10px 0 0">{{ __('⚠️ Sotto la scorta minima (:primo): da riordinare.', ['primo' => $p->scorta_minima]) }}</p>@endif
            <details style="margin-top:10px">
                <summary style="min-height:48px;display:flex;align-items:center;font-weight:700;cursor:pointer">{{ __('Carico o scarico di più pezzi') }}</summary>
                <form method="POST" action="{{ route('magazzino.muovi', [$t, $p]) }}">@csrf
                    <label class="mg-l" for="mg-var">{{ __('Quanti? (es. 12 arrivati, −3 venduti)') }}</label>
                    <input class="mg-campo" id="mg-var" type="number" name="variazione" inputmode="numeric" step="1" required>
                    <label class="mg-l" for="mg-nota">{{ __('Nota (facoltativa)') }}</label>
                    <input class="mg-campo" id="mg-nota" type="text" name="nota" maxlength="120" placeholder="{{ __('Es. arrivo fornitore, reso, rotto') }}">
                    <button class="mg-b mg-b--pieno" type="submit" style="width:100%;margin-top:8px">{{ __('Registra') }}</button>
                </form>
            </details>
        </div>

        <div class="mg-box">
            <h2>{{ __('Chi lo vede') }}</h2>
            <div class="mg-int">
                <span>{!! __('<b>🔎 Si trova nella ricerca del paese</b><small>Chi cerca questo prodotto vede il tuo negozio e i contatti (non il prezzo).</small>') !!}</span>
                <form method="POST" action="{{ route('magazzino.interruttore', [$t, $p, 'trovabile']) }}">@csrf<button class="mg-sw" type="submit" aria-pressed="{{ $p->trovabile ? 'true' : 'false' }}" aria-label="{{ __('Si trova nella ricerca') }}"></button></form>
            </div>
            <div class="mg-int">
                <span>{!! __('<b>🛍️ In vetrina</b><small>:primo</small>', ['primo' => e($vetrina ? __('Si vede nella tua vetrina pubblica, con foto e prezzo.') : __('La vetrina pubblica non è ancora attiva per te.'))]) !!}</span>
                <form method="POST" action="{{ route('magazzino.interruttore', [$t, $p, 'in_vetrina']) }}">@csrf<button class="mg-sw" type="submit" aria-pressed="{{ $p->in_vetrina ? 'true' : 'false' }}" aria-label="{{ __('In vetrina') }}" @disabled(! $vetrina && ! $p->in_vetrina)></button></form>
            </div>
            <p class="m-small m-muted" style="margin:6px 0 0">{{ __('🔎 Cercato e trovato :primo :secondo negli ultimi 30 giorni.', ['primo' => $cercato, 'secondo' => $cercato === 1 ? 'volta' : 'volte']) }}</p>
        </div>
    @endunless

    <form method="POST" action="{{ $nuovo ? route('magazzino.salva', $t) : route('magazzino.aggiorna', [$t, $p]) }}" enctype="multipart/form-data">@csrf
        @unless ($nuovo) @method('PUT') @endunless
        <div class="mg-box">
            <h2>{{ $nuovo ? __('Dati del prodotto') : __('Modifica') }}</h2>
            <label class="mg-l" for="mg-nome">{{ __('Nome') }}</label>
            <input class="mg-campo" id="mg-nome" name="nome" required maxlength="250" value="{{ old('nome', $p->nome) }}" @if ($nuovo) autofocus @endif>
            <label class="mg-l" for="mg-codice">{{ __('Codice a barre o codice articolo') }}</label>
            <div style="display:grid;grid-template-columns:minmax(0,1fr) auto;gap:8px">
                <input class="mg-campo" id="mg-codice" name="codice" maxlength="80" value="{{ old('codice', $p->codice) }}" inputmode="text" autocomplete="off">
                <a class="mg-b" href="{{ route('magazzino.scansiona', $t) }}" aria-label="{{ __('Scansiona') }}">📷</a>
            </div>
            <label class="mg-l" for="mg-cat">{{ __('Categoria') }}</label>
            <input class="mg-campo" id="mg-cat" name="categoria" maxlength="120" value="{{ old('categoria', $p->categoria) }}" placeholder="{{ __('Es. Utensili') }}" list="mg-cats">
            <datalist id="mg-cats">@foreach (\App\Models\ProdottoMagazzino::query()->where('tenant_id', $t->id)->whereNotNull('categoria')->distinct()->limit(40)->pluck('categoria') as $c)<option value="{{ $c }}">@endforeach</datalist>
            <div style="display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:8px">
                <span><label class="mg-l" for="mg-prezzo">{{ __('Prezzo €') }}</label><input class="mg-campo" id="mg-prezzo" name="prezzo" inputmode="decimal" maxlength="20" value="{{ $prezzo }}" placeholder="0,00"></span>
                <span><label class="mg-l" for="mg-qta">{{ $nuovo ? __('Pezzi') : __('Pezzi (correzione)') }}</label><input class="mg-campo" id="mg-qta" name="quantita" type="number" min="0" inputmode="numeric" value="{{ old('quantita', $p->quantita) }}"></span>
            </div>
            <label class="mg-l" for="mg-scorta">{{ __('Scorta minima (avviso «da riordinare»)') }}</label>
            <input class="mg-campo" id="mg-scorta" name="scorta_minima" type="number" min="0" inputmode="numeric" value="{{ old('scorta_minima', $p->scorta_minima) }}" placeholder="{{ __('Es. 2') }}">
            <label class="mg-l" for="mg-desc">{{ __('Descrizione (aiuta la ricerca)') }}</label>
            <textarea class="mg-campo" id="mg-desc" name="descrizione" rows="3" maxlength="2000" placeholder="{{ __('Marca, misure, colori, parole con cui la gente lo chiama') }}">{{ old('descrizione', $p->descrizione) }}</textarea>
            <label class="mg-l" for="mg-foto">{{ __('Foto') }}</label>
            @if ($p->fotoUrl())
                <img src="{{ $p->fotoUrl() }}" alt="" style="width:120px;height:120px;object-fit:cover;border-radius:14px;display:block;margin-bottom:8px">
                <label style="display:flex;gap:10px;align-items:center;min-height:48px"><input type="checkbox" name="togli_foto" value="1" style="width:22px;height:22px"> {{ __('Togli la foto') }}</label>
            @endif
            <input class="mg-campo" id="mg-foto" type="file" name="foto" accept="image/*" capture="environment" style="padding:10px">
            <button class="mg-b mg-b--pieno" type="submit" style="width:100%;margin-top:14px">{{ __('Salva') }}</button>
        </div>
    </form>

    @unless ($nuovo)
        @if ($movimenti->isNotEmpty())
            <div class="mg-box">
                <h2>{{ __('Storico') }}</h2>
                <ul class="mg-mov">
                    @foreach ($movimenti as $m)
                        <li><span>{{ $m->created_at?->timezone('Europe/Rome')->format('d/m/Y H:i') }} · {{ $m->nota ?: ($m->variazione > 0 ? 'Carico' : 'Scarico') }}@if ($m->chi) <small class="m-muted">({{ $m->chi }})</small>@endif</span><b style="color:{{ $m->variazione > 0 ? '#4c2fe0' : '#9b1c1c' }}">{{ $m->variazione > 0 ? '+' : '' }}{{ $m->variazione }} → {{ $m->quantita_dopo }}</b></li>
                    @endforeach
                </ul>
            </div>
        @endif
        <form method="POST" action="{{ route('magazzino.togli', [$t, $p]) }}" onsubmit="return confirm('Togliere questo prodotto dal magazzino? Si perde anche lo storico.')">@csrf @method('DELETE')
            <button class="mg-b mg-b--rosso" type="submit" style="width:100%;margin:8px 0 24px">{{ __('Togli dal magazzino') }}</button>
        </form>
    @endunless
</main>
@include('magazzino._aiuto', ['pagina' => 'prodotto'])
</body>
</html>
