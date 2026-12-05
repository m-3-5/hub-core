@php
    $nuovo = ! $p->exists;
    $prezzo = old('prezzo', $p->prezzo_centesimi === null ? '' : number_format($p->prezzo_centesimi / 100, 2, ',', ''));
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <title>{{ $nuovo ? 'Nuovo prodotto' : $p->nome }} · Magazzino</title>
    <meta name="robots" content="noindex">
    @include('magazzino._testa')
</head>
<body>
@include('layouts.partials.public-nav')
<main class="m-wrap">
    <p style="margin:0 0 8px"><a href="{{ route('magazzino.index', $t) }}" style="display:inline-flex;align-items:center;min-height:48px">← Magazzino</a></p>
    <h1 style="font-size:1.3rem;margin:0 0 8px">{{ $nuovo ? 'Nuovo prodotto' : $p->nome }}</h1>
    @if (session('ok'))<p class="m-ok">{{ session('ok') }}</p>@endif
    @if ($errors->any())<p class="mg-err">{{ $errors->first() }}</p>@endif

    @unless ($nuovo)
        <div class="mg-box">
            <h2>Carico e scarico</h2>
            <div class="mg-pm">
                <form method="POST" action="{{ route('magazzino.muovi', [$t, $p]) }}">@csrf
                    <input type="hidden" name="variazione" value="-1">
                    <button class="meno" type="submit" style="width:100%;height:100%" aria-label="Scarica uno (venduto)">−1</button>
                </form>
                <div class="ora"><b class="{{ $p->daRiordinare() ? 'mg-q--basso' : '' }}" style="background:none">{{ $p->quantita ?? 0 }}</b><small>pezzi</small></div>
                <form method="POST" action="{{ route('magazzino.muovi', [$t, $p]) }}">@csrf
                    <input type="hidden" name="variazione" value="1">
                    <button class="piu" type="submit" style="width:100%;height:100%" aria-label="Carica uno (arrivato)">+1</button>
                </form>
            </div>
            @if ($p->daRiordinare())<p class="mg-err" style="margin:10px 0 0">⚠️ Sotto la scorta minima ({{ $p->scorta_minima }}): da riordinare.</p>@endif
            <details style="margin-top:10px">
                <summary style="min-height:48px;display:flex;align-items:center;font-weight:700;cursor:pointer">Carico o scarico di più pezzi</summary>
                <form method="POST" action="{{ route('magazzino.muovi', [$t, $p]) }}">@csrf
                    <label class="mg-l" for="mg-var">Quanti? (es. 12 arrivati, −3 venduti)</label>
                    <input class="mg-campo" id="mg-var" type="number" name="variazione" inputmode="numeric" step="1" required>
                    <label class="mg-l" for="mg-nota">Nota (facoltativa)</label>
                    <input class="mg-campo" id="mg-nota" type="text" name="nota" maxlength="120" placeholder="Es. arrivo fornitore, reso, rotto">
                    <button class="mg-b mg-b--pieno" type="submit" style="width:100%;margin-top:8px">Registra</button>
                </form>
            </details>
        </div>

        <div class="mg-box">
            <h2>Chi lo vede</h2>
            <div class="mg-int">
                <span><b>🔎 Si trova nella ricerca del paese</b><small>Chi cerca questo prodotto vede il vostro negozio e i contatti (non il prezzo).</small></span>
                <form method="POST" action="{{ route('magazzino.interruttore', [$t, $p, 'trovabile']) }}">@csrf<button class="mg-sw" type="submit" aria-pressed="{{ $p->trovabile ? 'true' : 'false' }}" aria-label="Si trova nella ricerca"></button></form>
            </div>
            <div class="mg-int">
                <span><b>🛍️ In vetrina</b><small>{{ $vetrina ? 'Si vede nella vostra vetrina pubblica, con foto e prezzo.' : 'La vetrina pubblica non è ancora attiva per voi.' }}</small></span>
                <form method="POST" action="{{ route('magazzino.interruttore', [$t, $p, 'in_vetrina']) }}">@csrf<button class="mg-sw" type="submit" aria-pressed="{{ $p->in_vetrina ? 'true' : 'false' }}" aria-label="In vetrina" @disabled(! $vetrina && ! $p->in_vetrina)></button></form>
            </div>
            <p class="m-small m-muted" style="margin:6px 0 0">🔎 Cercato e trovato {{ $cercato }} {{ $cercato === 1 ? 'volta' : 'volte' }} negli ultimi 30 giorni.</p>
        </div>
    @endunless

    <form method="POST" action="{{ $nuovo ? route('magazzino.salva', $t) : route('magazzino.aggiorna', [$t, $p]) }}" enctype="multipart/form-data">@csrf
        @unless ($nuovo) @method('PUT') @endunless
        <div class="mg-box">
            <h2>{{ $nuovo ? 'Dati del prodotto' : 'Modifica' }}</h2>
            <label class="mg-l" for="mg-nome">Nome</label>
            <input class="mg-campo" id="mg-nome" name="nome" required maxlength="250" value="{{ old('nome', $p->nome) }}" @if ($nuovo) autofocus @endif>
            <label class="mg-l" for="mg-codice">Codice a barre o codice articolo</label>
            <div style="display:grid;grid-template-columns:minmax(0,1fr) auto;gap:8px">
                <input class="mg-campo" id="mg-codice" name="codice" maxlength="80" value="{{ old('codice', $p->codice) }}" inputmode="text" autocomplete="off">
                <a class="mg-b" href="{{ route('magazzino.scansiona', $t) }}" aria-label="Scansiona">📷</a>
            </div>
            <label class="mg-l" for="mg-cat">Categoria</label>
            <input class="mg-campo" id="mg-cat" name="categoria" maxlength="120" value="{{ old('categoria', $p->categoria) }}" placeholder="Es. Utensili" list="mg-cats">
            <datalist id="mg-cats">@foreach (\App\Models\ProdottoMagazzino::query()->where('tenant_id', $t->id)->whereNotNull('categoria')->distinct()->limit(40)->pluck('categoria') as $c)<option value="{{ $c }}">@endforeach</datalist>
            <div style="display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:8px">
                <span><label class="mg-l" for="mg-prezzo">Prezzo €</label><input class="mg-campo" id="mg-prezzo" name="prezzo" inputmode="decimal" maxlength="20" value="{{ $prezzo }}" placeholder="0,00"></span>
                <span><label class="mg-l" for="mg-qta">{{ $nuovo ? 'Pezzi' : 'Pezzi (correzione)' }}</label><input class="mg-campo" id="mg-qta" name="quantita" type="number" min="0" inputmode="numeric" value="{{ old('quantita', $p->quantita) }}"></span>
            </div>
            <label class="mg-l" for="mg-scorta">Scorta minima (avviso «da riordinare»)</label>
            <input class="mg-campo" id="mg-scorta" name="scorta_minima" type="number" min="0" inputmode="numeric" value="{{ old('scorta_minima', $p->scorta_minima) }}" placeholder="Es. 2">
            <label class="mg-l" for="mg-desc">Descrizione (aiuta la ricerca)</label>
            <textarea class="mg-campo" id="mg-desc" name="descrizione" rows="3" maxlength="2000" placeholder="Marca, misure, colori, parole con cui la gente lo chiama">{{ old('descrizione', $p->descrizione) }}</textarea>
            <label class="mg-l" for="mg-foto">Foto</label>
            @if ($p->fotoUrl())
                <img src="{{ $p->fotoUrl() }}" alt="" style="width:120px;height:120px;object-fit:cover;border-radius:14px;display:block;margin-bottom:8px">
                <label style="display:flex;gap:10px;align-items:center;min-height:48px"><input type="checkbox" name="togli_foto" value="1" style="width:22px;height:22px"> Togli la foto</label>
            @endif
            <input class="mg-campo" id="mg-foto" type="file" name="foto" accept="image/*" capture="environment" style="padding:10px">
            <button class="mg-b mg-b--pieno" type="submit" style="width:100%;margin-top:14px">Salva</button>
        </div>
    </form>

    @unless ($nuovo)
        @if ($movimenti->isNotEmpty())
            <div class="mg-box">
                <h2>Storico</h2>
                <ul class="mg-mov">
                    @foreach ($movimenti as $m)
                        <li><span>{{ $m->created_at?->format('d/m/Y H:i') }} · {{ $m->nota ?: ($m->variazione > 0 ? 'Carico' : 'Scarico') }}@if ($m->chi) <small class="m-muted">({{ $m->chi }})</small>@endif</span><b style="color:{{ $m->variazione > 0 ? '#0f766e' : '#9b1c1c' }}">{{ $m->variazione > 0 ? '+' : '' }}{{ $m->variazione }} → {{ $m->quantita_dopo }}</b></li>
                    @endforeach
                </ul>
            </div>
        @endif
        <form method="POST" action="{{ route('magazzino.togli', [$t, $p]) }}" onsubmit="return confirm('Togliere questo prodotto dal magazzino? Si perde anche lo storico.')">@csrf @method('DELETE')
            <button class="mg-b mg-b--rosso" type="submit" style="width:100%;margin:8px 0 24px">Togli dal magazzino</button>
        </form>
    @endunless
</main>
@include('magazzino._aiuto', ['pagina' => 'prodotto'])
</body>
</html>
