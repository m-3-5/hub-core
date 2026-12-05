@php
    $filtri = ['' => 'Tutti', 'riordinare' => 'Da riordinare', 'nascosti' => 'Nascosti alla ricerca', 'vetrina' => 'In vetrina'];
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <title>Magazzino · {{ $t->name }}</title>
    <meta name="robots" content="noindex">
    @include('magazzino._testa')
</head>
<body>
@include('layouts.partials.public-nav')
<main class="m-wrap">
    <div class="mg-top">
        <h1>📦 Magazzino</h1>
        <span class="m-muted">{{ $t->name }}</span>
    </div>
    @if (session('ok'))<p class="m-ok">{{ session('ok') }}</p>@endif
    @if ($errors->any())<p class="mg-err">{{ $errors->first() }}</p>@endif

    <div class="mg-azioni">
        <a class="mg-b mg-b--pieno" href="{{ route('magazzino.scansiona', $t) }}">📷 Scansiona</a>
        <a class="mg-b" href="{{ route('magazzino.nuovo', $t) }}">＋ Nuovo prodotto</a>
    </div>

    <div class="mg-box">
        <h2>🔎 Vi hanno cercato</h2>
        @if ($cercati > 0)
            <p style="margin:0"><span class="mg-num">{{ $cercati }}</span> {{ $cercati === 1 ? 'volta' : 'volte' }} negli ultimi 30 giorni chi cercava nel paese ha trovato i vostri prodotti.</p>
            @if ($piuCercati->isNotEmpty())
                <p class="m-small" style="margin:8px 0 0">I più cercati: @foreach ($piuCercati as $c){{ $c->nome }} ({{ $c->n }})@if (! $loop->last), @endif @endforeach</p>
            @endif
        @else
            <p class="m-muted" style="margin:0">Negli ultimi 30 giorni nessuna ricerca ha trovato i vostri prodotti. Più prodotti caricate, più vi trovano.</p>
        @endif
    </div>

    <a class="mg-b {{ $daRispondere ? 'mg-b--pieno' : '' }}" style="margin-bottom:12px" href="{{ route('magazzino.prenotazioni', $t) }}">🛒 Prenotazioni{{ $daRispondere ? ' · '.$daRispondere.' da rispondere' : '' }}</a>
    @if ($riordinare > 0)
        <a class="mg-b mg-b--rosso" style="margin-bottom:12px" href="{{ route('magazzino.index', [$t, 'filtro' => 'riordinare']) }}">⚠️ {{ $riordinare }} {{ $riordinare === 1 ? 'prodotto da riordinare' : 'prodotti da riordinare' }}</a>
    @endif

    <form method="GET" action="{{ route('magazzino.index', $t) }}" role="search">
        <label class="mg-l" for="mg-q">Cerca nel magazzino</label>
        <input class="mg-campo" type="search" id="mg-q" name="q" value="{{ $q }}" placeholder="Nome, codice o categoria" enterkeyhint="search">
        @if ($filtro)<input type="hidden" name="filtro" value="{{ $filtro }}">@endif
    </form>

    <nav class="mg-chips" aria-label="Filtri">
        @foreach ($filtri as $k => $nome)
            <a class="mg-chip" aria-current="{{ $filtro === $k && $categoria === '' ? 'true' : 'false' }}" href="{{ route('magazzino.index', array_filter([$t->slug, 'filtro' => $k ?: null, 'q' => $q ?: null])) }}">{{ $nome }}</a>
        @endforeach
        @foreach ($categorie as $c)
            <a class="mg-chip" aria-current="{{ $categoria === $c ? 'true' : 'false' }}" href="{{ route('magazzino.index', [$t, 'categoria' => $c]) }}">{{ $c }}</a>
        @endforeach
    </nav>

    <p class="m-small m-muted">{{ number_format($totale, 0, ',', '.') }} prodotti su {{ number_format($limite, 0, ',', '.') }} del vostro piano.</p>

    @if ($prodotti->isEmpty())
        <p class="m-muted">{{ $totale ? 'Nessun prodotto con questi filtri.' : 'Il magazzino è vuoto: scansionate un prodotto, aggiungetelo a mano o caricate il vostro Excel qui sotto.' }}</p>
    @else
        <ul class="mg-lista">
            @foreach ($prodotti as $p)
                <li>
                    <a class="mg-p" href="{{ route('magazzino.modifica', [$t, $p]) }}">
                        @if ($p->fotoUrl())<img src="{{ $p->fotoUrl() }}" alt="" loading="lazy">@else<span class="mg-ph" aria-hidden="true">📦</span>@endif
                        <span style="min-width:0">
                            <b>{{ $p->nome }}</b>
                            <small>{{ collect([$p->prezzo(), $p->categoria, $p->codice])->filter()->implode(' · ') }}</small>
                            <small>{{ $p->trovabile ? '🔎 Si trova' : '🙈 Nascosto' }}{{ $p->in_vetrina ? ' · 🛍️ In vetrina' : '' }}</small>
                        </span>
                        <span class="mg-q {{ $p->daRiordinare() ? 'mg-q--basso' : '' }}" aria-label="Quantità">{{ $p->quantita ?? '—' }}</span>
                    </a>
                </li>
            @endforeach
        </ul>
        <div style="margin-top:12px">{{ $prodotti->links() }}</div>
    @endif

    <div class="mg-box">
        <h2>📄 Excel e gestionale</h2>
        <p class="m-muted m-small" style="margin-top:0">Caricate l'elenco così come lo avete (Excel .xlsx o CSV, anche dal gestionale): stesso codice = stesso prodotto, si aggiorna. Foto e storico restano.</p>
        <form method="POST" action="{{ route('magazzino.importa', $t) }}" enctype="multipart/form-data">@csrf
            <input class="mg-campo" type="file" name="file" accept=".xlsx,.csv,.txt" required style="padding:10px">
            <button class="mg-b mg-b--pieno" type="submit" style="width:100%;margin-top:8px">Carica e controlla</button>
        </form>
        <div class="mg-azioni" style="margin-bottom:0">
            <a class="mg-b" href="{{ route('magazzino.esporta', [$t, 'xlsx']) }}">⬇️ Scarica Excel</a>
            <a class="mg-b" href="{{ route('magazzino.esporta', [$t, 'csv']) }}">⬇️ Scarica CSV</a>
        </div>
        <details style="margin-top:10px">
            <summary style="min-height:48px;display:flex;align-items:center;font-weight:700;cursor:pointer">Modelli Excel vuoti per settore</summary>
            <div class="mg-chips" style="flex-wrap:wrap">
                @foreach (\App\Support\Magazzino::MODELLI as $k => [$nome])
                    <a class="mg-chip" href="{{ route('magazzino.modello', [$t, $k]) }}">{{ $nome }}</a>
                @endforeach
            </div>
        </details>
    </div>

    <div class="mg-box">
        <h2>🛍️ Vetrina pubblica</h2>
        @if ($vetrina)
            <p class="m-small" style="margin-top:0">Attiva. I prodotti «in vetrina» si vedono qui, con prezzo e foto: <a href="{{ route('vetrina.show', $t) }}" target="_blank" rel="noopener">{{ route('vetrina.show', $t) }}</a></p>
        @else
            <p class="m-small m-muted" style="margin-top:0">Per ora i vostri prodotti non si vedono da nessuna parte: chi cerca trova solo voi e i vostri contatti. La vetrina pubblica (anche su Google) è compresa in Premium, oppure si attiva a parte.</p>
        @endif
        @if ($max)
            <form method="POST" action="{{ route('magazzino.vetrina', $t) }}">@csrf
                <button class="mg-b" type="submit" style="width:100%">Max: {{ ($t->settings['vetrina'] ?? false) ? 'spegni' : 'accendi' }} la vetrina</button>
            </form>
        @endif
    </div>
</main>
@include('magazzino._aiuto', ['pagina' => 'elenco'])
</body>
</html>
