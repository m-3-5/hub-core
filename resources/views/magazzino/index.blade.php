@php
    $filtri = ['' => __('Tutti'), 'riordinare' => __('Da riordinare'), 'nascosti' => __('Nascosti alla ricerca'), 'vetrina' => __('In vetrina')];
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <title>{{ __('Magazzino · :primo', ['primo' => $t->name]) }}</title>
    <meta name="robots" content="noindex">
    @include('magazzino._testa')
</head>
<body class="hub-app @auth has-shell has-bottom-nav @endauth">
@guest @include('layouts.partials.public-nav') @endguest
@include('layouts.partials.bottom-nav', ['tenant' => $t])
<main class="m-wrap">
    <div class="mg-top">
        <h1>{{ __('📦 Magazzino') }}</h1>
        <span class="m-muted">{{ $t->name }}</span>
    </div>
    @if (session('ok'))<p class="m-ok">{{ session('ok') }}</p>@endif
    @if ($errors->any())<p class="mg-err">{{ $errors->first() }}</p>@endif

    @unless ($attivo)
    <div class="mg-box" id="accendi" style="border-color:#4c2fe0;background:#f6f5ff">
        <h2>{{ __('🔌 Accendi il magazzino') }}</h2>
        <p class="m-small" style="margin-top:0">{{ __('Fino a :n prodotti, e chi cerca nel tuo paese su piramide35.com e inm35.it trova te. Carica a mano, con la scansione o da un file Excel o CSV.', ['n' => number_format(\App\Support\Magazzino::LIMITE_PROVA, 0, ',', '.')]) }}</p>
        <p class="m-small"><b>{{ $prezzi['accendi'] > 0 ? __(':prezzo una volta sola, dal credito (anche dai 15 € in regalo). Niente canone.', ['prezzo' => \App\Support\PayPerUse::euro($prezzi['accendi'])]) : __('Gratis.') }}</b></p>
        <form method="POST" action="{{ route('magazzino.accendi', $t) }}" data-conferma="{{ \App\Support\PayPerUse::conferma($t, 'mag_attiva', $t->id, __('Accendere il magazzino')) }}">@csrf<button class="mg-b mg-b--pieno" type="submit" style="width:100%">{{ $prezzi['accendi'] > 0 ? __('Accendi a :prezzo', ['prezzo' => \App\Support\PayPerUse::euro($prezzi['accendi'])]) : __('Accendi') }}</button></form>
    </div>
    @endunless

    <div class="mg-azioni">{!! __('<a class="mg-b mg-b--pieno" href=":primo">📷 Scansiona</a> <a class="mg-b" href=":secondo">＋ Nuovo prodotto</a>', ['primo' => e(route('magazzino.scansiona', $t)), 'secondo' => e(route('magazzino.nuovo', $t))]) !!}</div>

    @if ($domanda->isNotEmpty())
        {{-- Fase 7: ogni settimana «Hai ancora questi?»; dopo 60 giorni senza risposta il prodotto scende nella ricerca --}}
        <div class="mg-box" id="ancora">
            <h2>{{ __('🤔 Hai ancora questi?') }}</h2>
            <p class="m-muted m-small" style="margin-top:0">{{ __('Un tocco a settimana: così chi cerca nel paese trova solo cose vere. Se un prodotto non è confermato per 60 giorni, scende nella ricerca.') }}@if ($scesi > 0) <b>{{ __(':n prodotti sono già scesi.', ['n' => $scesi]) }}</b>@endif</p>
            <ul class="mg-lista">
                @foreach ($domanda as $p)
                    <li style="display:flex;gap:8px;align-items:center;flex-wrap:wrap">
                        <span style="flex:1;min-width:140px"><b>{{ $p->nome }}</b>@if ($p->daConfermare()) <small class="mg-q--basso">{{ __('da confermare') }}</small>@endif</span>
                        <form method="POST" action="{{ route('magazzino.conferma', $t) }}" style="display:flex;gap:6px">@csrf<input type="hidden" name="prodotti[]" value="{{ $p->id }}">
                            <button class="mg-b mg-b--pieno" name="azione" value="si">{{ __('✅ Sì') }}</button>
                            <button class="mg-b" name="azione" value="finito">{{ __('❌ Finito') }}</button>
                        </form>
                    </li>
                @endforeach
            </ul>
            <form method="POST" action="{{ route('magazzino.conferma', $t) }}" style="margin-top:8px">@csrf
                @foreach ($domanda as $p)<input type="hidden" name="prodotti[]" value="{{ $p->id }}">@endforeach
                <button class="mg-b" name="azione" value="tutti" style="width:100%">{{ __('✅ Sì, li ho ancora tutti') }}</button>
            </form>
        </div>
    @endif

    <div class="mg-box">
        <h2>{{ __('🔎 Ti hanno cercato') }}</h2>
        @if ($cercati > 0)
            <p style="margin:0"><span class="mg-num">{{ $cercati }}</span> {{ __(':primo negli ultimi 30 giorni chi cercava nel paese ha trovato i tuoi prodotti.', ['primo' => $cercati === 1 ? 'volta' : 'volte']) }}</p>
            @if ($piuCercati->isNotEmpty())
                <p class="m-small" style="margin:8px 0 0">{{ __('I più cercati:') }} @foreach ($piuCercati as $c){{ $c->nome }} ({{ $c->n }})@if (! $loop->last), @endif @endforeach</p>
            @endif
        @else
            <p class="m-muted" style="margin:0">{{ __('Negli ultimi 30 giorni nessuna ricerca ha trovato i tuoi prodotti. Più prodotti carichi, più ti trovano.') }}</p>
        @endif
    </div>

    <a class="mg-b {{ $daRispondere ? 'mg-b--pieno' : '' }}" style="margin-bottom:12px" href="{{ route('magazzino.prenotazioni', $t) }}">{{ __('🛒 Prenotazioni:primo', ['primo' => $daRispondere ? ' · '.__(':n da rispondere', ['n' => $daRispondere]) : '']) }}</a>
    @if ($riordinare > 0)
        <a class="mg-b mg-b--rosso" style="margin-bottom:12px" href="{{ route('magazzino.index', [$t, 'filtro' => 'riordinare']) }}">⚠️ {{ $riordinare === 1 ? __(':n prodotto da riordinare', ['n' => $riordinare]) : __(':n prodotti da riordinare', ['n' => $riordinare]) }}</a>
    @endif

    <form method="GET" action="{{ route('magazzino.index', $t) }}" role="search">
        <label class="mg-l" for="mg-q">{{ __('Cerca nel magazzino') }}</label>
        <input class="mg-campo" type="search" id="mg-q" name="q" value="{{ $q }}" placeholder="{{ __('Nome, codice o categoria') }}" enterkeyhint="search">
        @if ($filtro)<input type="hidden" name="filtro" value="{{ $filtro }}">@endif
    </form>

    <nav class="mg-chips" aria-label="{{ __('Filtri') }}">
        @foreach ($filtri as $k => $nome)
            <a class="mg-chip" aria-current="{{ $filtro === $k && $categoria === '' ? 'true' : 'false' }}" href="{{ route('magazzino.index', array_filter([$t->slug, 'filtro' => $k ?: null, 'q' => $q ?: null])) }}">{{ $nome }}</a>
        @endforeach
        @foreach ($categorie as $c)
            <a class="mg-chip" aria-current="{{ $categoria === $c ? 'true' : 'false' }}" href="{{ route('magazzino.index', [$t, 'categoria' => $c]) }}">{{ $c }}</a>
        @endforeach
    </nav>

    <p class="m-small m-muted">{{ __(':primo prodotti su :secondo che puoi caricare.', ['primo' => number_format($totale, 0, ',', '.'), 'secondo' => number_format($limite, 0, ',', '.')]) }}</p>
    @if ($attivo && $totale >= $limite * 0.8)
        <form method="POST" action="{{ route('magazzino.posti', $t) }}" data-conferma="{{ \App\Support\Magazzino::aPagamento($t) ? \App\Support\PayPerUse::conferma($t, 'mag_piu', null, __('Aggiungere prodotti')) : '' }}">@csrf<button class="mg-b" type="submit" style="width:100%">{{ $prezzi['piu'] > 0 ? __('＋ :blocco prodotti: :prezzo una volta sola', ['blocco' => \App\Support\Magazzino::BLOCCO, 'prezzo' => \App\Support\PayPerUse::euro($prezzi['piu'])]) : __('＋ :blocco prodotti', ['blocco' => \App\Support\Magazzino::BLOCCO]) }}</button></form>
    @endif

    @if ($prodotti->isEmpty())
        <p class="m-muted">{{ $totale ? __('Nessun prodotto con questi filtri.') : __('Il magazzino è vuoto: scansiona un prodotto, aggiungilo a mano o carica il tuo Excel qui sotto.') }}</p>
    @else
        <ul class="mg-lista">
            @foreach ($prodotti as $p)
                <li>
                    <a class="mg-p" href="{{ route('magazzino.modifica', [$t, $p]) }}">
                        @if ($p->fotoUrl())<img src="{{ $p->fotoUrl() }}" alt="" loading="lazy">@else<span class="mg-ph" aria-hidden="true">📦</span>@endif
                        <span style="min-width:0">
                            <b>{{ $p->nome }}</b>
                            <small>{{ collect([$p->prezzo(), $p->categoria, $p->codice])->filter()->implode(' · ') }}</small>
                            <small>{{ $p->trovabile ? __('🔎 Si trova') : __('🙈 Nascosto') }}{{ $p->in_vetrina ? ' · '.__('🛍️ In vetrina') : '' }}</small>
                        </span>
                        <span class="mg-q {{ $p->daRiordinare() ? 'mg-q--basso' : '' }}" aria-label="{{ __('Quantità') }}">{{ $p->quantita ?? '—' }}</span>
                    </a>
                </li>
            @endforeach
        </ul>
        <div style="margin-top:12px">{{ $prodotti->links() }}</div>
    @endif

    <div class="mg-box">
        <h2>{{ __('📄 Excel e gestionale') }}</h2>
        <p class="m-muted m-small" style="margin-top:0">{{ __('Carica l\'elenco così come lo hai (Excel .xlsx o CSV, anche dal gestionale): stesso codice = stesso prodotto, si aggiorna. Foto e storico restano.') }}</p>
        <form method="POST" action="{{ route('magazzino.importa', $t) }}" enctype="multipart/form-data">@csrf
            <input class="mg-campo" type="file" name="file" accept=".xlsx,.csv,.txt" required style="padding:10px">
            <button class="mg-b mg-b--pieno" type="submit" style="width:100%;margin-top:8px">{{ __('Carica e controlla') }}</button>
        </form>
        {{-- Fase 7: file sempre aggiornato --}}
        <details style="margin-top:10px" @if ($file || $errors->has('url')) open @endif>
            <summary style="min-height:48px;display:flex;align-items:center;font-weight:700;cursor:pointer">{{ __('🔄 File sempre aggiornato (Google Drive, Dropbox, tuo sito)') }}</summary>
            @if ($file)
                <p class="m-small" style="margin-top:0">{{ __('Collegato: lo rileggiamo ogni notte.') }} <span class="m-muted" style="word-break:break-all">{{ $file['url'] }}</span></p>
                @if (! empty($file['errore']))<p class="mg-err">{{ __('Ultima lettura non riuscita:') }} {{ $file['errore'] }}</p>
                @elseif (! empty($file['esito']))<p class="m-muted m-small">{{ __('Ultima lettura:') }} {{ \Illuminate\Support\Carbon::parse($file['ultimo'])->timezone('Europe/Rome')->format('d/m H:i') }} · {{ $file['esito'] }}</p>@endif
                <form method="POST" action="{{ route('magazzino.file.togli', $t) }}">@csrf @method('DELETE')<button class="mg-b" type="submit">{{ __('Scollega il file') }}</button></form>
            @else
                <p class="m-muted m-small" style="margin-top:0">{{ __('Metti il tuo Excel o CSV su Google Drive o Dropbox, condividilo con «chiunque abbia il link» e incolla il link qui: ogni notte prendiamo prezzi e quantità nuove. Nella prima riga servono i titoli (Nome, Codice, Prezzo, Quantità).') }}</p>
                <form method="POST" action="{{ route('magazzino.file', $t) }}">@csrf
                    <input class="mg-campo" type="url" name="url" required maxlength="500" placeholder="https://drive.google.com/…" value="{{ old('url') }}">
                    <button class="mg-b mg-b--pieno" type="submit" style="width:100%;margin-top:8px">{{ __('Collega e leggi adesso') }}</button>
                </form>
            @endif
        </details>
        {{-- Fase 8: il ponte con il gestionale --}}
        <details id="ponte" style="margin-top:10px" @if (session('chiave_ponte')) open @endif>
            <summary style="min-height:48px;display:flex;align-items:center;font-weight:700;cursor:pointer">{{ __('🔌 Collega il gestionale (per il tuo tecnico)') }}</summary>
            <p class="m-muted m-small" style="margin-top:0">{{ __('Il tuo gestionale manda da solo l\'elenco dei prodotti a inm35, con una chiave solo tua. Lo puoi spegnere quando vuoi.') }}</p>
            @if (session('chiave_ponte'))
                <p class="m-ok">{{ __('Ecco la chiave: copiatela adesso, non la mostriamo più.') }}</p>
                <input class="mg-campo" readonly value="{{ session('chiave_ponte') }}" onclick="this.select()" style="font-family:monospace">
            @endif
            @if ($ponte)
                <p class="m-small">{{ __('Ponte acceso.') }} @if (! empty($ponte['ultimo'])){{ __('Ultimo invio:') }} {{ \Illuminate\Support\Carbon::parse($ponte['ultimo'])->timezone('Europe/Rome')->format('d/m H:i') }} · {{ $ponte['esito'] }}@else{{ __('Ancora nessun invio.') }}@endif</p>
                <pre style="white-space:pre-wrap;word-break:break-all;font-size:.75rem;background:#f4f4f8;padding:10px;border-radius:10px">POST {{ route('api.magazzino.ponte', $t->slug) }}
Authorization: Bearer m35_…
Content-Type: application/json

{"prodotti":[{"codice":"8001234567890","nome":"Trapano 18V","prezzo":"89,90","quantita":3}]}</pre>
                <div class="mg-azioni" style="margin-bottom:0">
                    <form method="POST" action="{{ route('magazzino.ponte', $t) }}">@csrf<button class="mg-b" type="submit">{{ __('Nuova chiave') }}</button></form>
                    <form method="POST" action="{{ route('magazzino.ponte.togli', $t) }}">@csrf @method('DELETE')<button class="mg-b" type="submit">{{ __('Spegni il ponte') }}</button></form>
                </div>
            @else
                <form method="POST" action="{{ route('magazzino.ponte', $t) }}">@csrf<button class="mg-b mg-b--pieno" type="submit" style="width:100%">{{ __('Crea la chiave') }}</button></form>
            @endif
        </details>
        <div class="mg-azioni" style="margin-bottom:0">{!! __('<a class="mg-b" href=":primo">⬇️ Scarica Excel</a> <a class="mg-b" href=":secondo">⬇️ Scarica CSV</a>', ['primo' => e(route('magazzino.esporta', [$t, 'xlsx'])), 'secondo' => e(route('magazzino.esporta', [$t, 'csv']))]) !!}</div>
        <details style="margin-top:10px">
            <summary style="min-height:48px;display:flex;align-items:center;font-weight:700;cursor:pointer">{{ __('Modelli Excel vuoti per settore') }}</summary>
            <div class="mg-chips" style="flex-wrap:wrap">
                @foreach (\App\Support\Magazzino::MODELLI as $k => [$nome])
                    <a class="mg-chip" href="{{ route('magazzino.modello', [$t, $k]) }}">{{ $nome }}</a>
                @endforeach
            </div>
        </details>
    </div>

    <div class="mg-box">
        <h2>{{ __('🛍️ Vetrina pubblica') }}</h2>
        @if ($vetrina)
            <p class="m-small" style="margin-top:0">{!! __('Attiva. I prodotti «in vetrina» si vedono qui, con prezzo e foto: <a href=":primo" target="_blank" rel="noopener">:secondo</a>', ['primo' => e(route('vetrina.show', $t)), 'secondo' => e(route('vetrina.show', $t))]) !!}</p>
            <div style="display:grid;grid-template-columns:1fr 1fr;gap:8px">
                <form method="POST" action="{{ route('magazzino.vetrina.tutti', [$t, 'metti']) }}">@csrf<button class="mg-b mg-b--pieno" type="submit" style="width:100%">{{ __('Metti tutti in vetrina') }}</button></form>
                <form method="POST" action="{{ route('magazzino.vetrina.tutti', [$t, 'togli']) }}" data-conferma="{{ __('Togliere tutti i prodotti dalla vetrina?') }}">@csrf<button class="mg-b" type="submit" style="width:100%">{{ __('Togli tutti') }}</button></form>
            </div>
        @else
            <p class="m-small m-muted" style="margin-top:0">{{ __('Per ora i tuoi prodotti non si vedono da nessuna parte: chi cerca trova solo te e i tuoi contatti.') }}</p>
            <p class="m-small">{{ __('Con la vetrina i prodotti che scegli «in vetrina» si vedono in una pagina tua, con prezzo e foto, anche su Google.') }}</p>
            <form method="POST" action="{{ route('magazzino.vetrina.compra', $t) }}" data-conferma="{{ \App\Support\PayPerUse::conferma($t, 'mag_vetrina', $t->id, __('Accendere la vetrina')) }}">@csrf<button class="mg-b mg-b--pieno" type="submit" style="width:100%">{{ $prezzi['vetrina'] > 0 ? __('Accendi la vetrina: :prezzo una volta sola', ['prezzo' => \App\Support\PayPerUse::euro($prezzi['vetrina'])]) : __('Accendi la vetrina') }}</button></form>
            <p class="m-small m-muted">{!! __('Per vendere qualche prodotto sul tuo sito, con pagamento, usa <a href=":primo">«Prodotti»</a>.', ['primo' => e(route('admin.wizard.show', [$t, 'product']))]) !!}</p>
        @endif
        @if ($max)
            <form method="POST" action="{{ route('magazzino.vetrina', $t) }}">@csrf
                <button class="mg-b" type="submit" style="width:100%">{{ __('Max: :primo la vetrina', ['primo' => ($t->settings['vetrina'] ?? false) ? 'spegni' : 'accendi']) }}</button>
            </form>
        @endif
    </div>
</main>
@include('magazzino._aiuto', ['pagina' => 'elenco'])
</body>
</html>
