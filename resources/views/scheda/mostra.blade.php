@php
    use Illuminate\Support\Facades\URL;
    $firma = fn (string $rotta) => URL::temporarySignedRoute($rotta, now()->addDays(60), ['tenant' => $t]);
    $scelto = old('mestiere', $t->mestiere);
    $spuntati = (array) old('servizi', $t->servizi ?? []);
    $campo = 'width:100%;min-height:52px;padding:12px 14px;border:1px solid #d9d9e3;border-radius:14px;font:inherit;font-size:16px;box-sizing:border-box;background:#fff';
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ __('La tua scheda · :primo', ['primo' => $t->name]) }}</title>
    @include('layouts.partials.favicon')
    <meta name="robots" content="noindex">
    <meta name="theme-color" content="#4f46e5">
    @include('classifieds.partials.mobile-css')
@include('layouts.partials.ui')
<style>
    .sc-g{display:grid;gap:8px;margin:8px 0 4px}
    .sc-s{display:flex;gap:12px;align-items:flex-start;min-height:52px;padding:12px 14px;border:1px solid #e5e5ee;border-radius:14px;background:#fff;cursor:pointer}
    .sc-s input{width:22px;height:22px;flex:none;margin-top:2px}
    .sc-s small{display:block;color:#777;font-size:.82rem}
    .sc-s:has(input:checked){border-color:#4f46e5;background:#f3f1ff}
    .sc-box{border:1px solid #e5e5ee;border-radius:18px;padding:16px;margin:16px 0;background:#fafaff}
    .sc-box h2{font-size:1.15rem;margin:0 0 6px}
    .sc-l{display:block;font-weight:700;margin:12px 0 6px}
    .sc-btn{width:100%;min-height:52px;margin-top:14px}
</style>
</head>
<body>
@include('layouts.partials.public-nav')
<main class="m-wrap">
    <h1>📍 {{ $t->name }}</h1>
    <p class="m-muted">{!! __('Fatevi trovare da chi cerca un servizio o un prodotto nel vostro paese, su <strong>piramide35.com</strong> e <strong>inm35.it</strong>. Il cliente non vede cataloghi: vede solo che ce l\'avete e come contattarvi. Gratis.') !!}</p>
    @if (session('ok'))<p class="m-ok">{{ session('ok') }}</p>@endif
    @if ($errors->any())<p class="m-ok" style="background:#fde8e8;color:#8a1c1c">{{ $errors->first() }}</p>@endif

    <form method="POST" action="{{ $firma('scheda.salva') }}">@csrf
        <div class="sc-box">
            <h2>{{ __('1. Il vostro mestiere') }}</h2>
            <select name="mestiere" id="sc-mestiere" style="{{ $campo }}">
                <option value="">{{ __('— Scegli —') }}</option>
                @foreach ($mestieri as $k => [$ico, $nome])
                    <option value="{{ $k }}" @selected($scelto === $k)>{{ $nome }}</option>
                @endforeach
            </select>
            @foreach ($mestieri as $k => [$ico, $nome, $servizi])
                <div class="sc-g" data-mestiere="{{ $k }}" @if ($scelto !== $k) hidden @endif>
                    <span class="sc-l">{{ __('2. Spuntate quello che fate') }}</span>
                    @foreach ($servizi as $sk => [$snome, $parole])
                        <label class="sc-s"><input type="checkbox" name="servizi[]" value="{{ $sk }}" @checked($scelto === $k && in_array($sk, $spuntati, true))><span>{{ $snome }}</span></label>
                    @endforeach
                </div>
            @endforeach
            <label class="sc-l" for="sc-altro">{{ __('Altro (quello che manca nella lista)') }}</label>
            <textarea name="servizi_altro" id="sc-altro" rows="2" maxlength="500" style="{{ $campo }}" placeholder="{{ __('Es. riparazione tapparelle, consegna a domicilio') }}">{{ old('servizi_altro', $t->servizi_altro) }}</textarea>
        </div>

        <div class="sc-box">
            <h2>{{ __('3. Dove lavorate') }}</h2>
            <label class="sc-l" for="sc-comune">{{ __('Comune della sede') }}</label>
            <input id="sc-comune" name="comune" value="{{ old('comune', $t->comune) }}" maxlength="80" required placeholder="{{ __('Es. Senise') }}" style="{{ $campo }}" autocomplete="address-level2">
            <label class="sc-l" for="sc-serviti">{{ __('Altri comuni dove andate (separati da virgola)') }}</label>
            <textarea id="sc-serviti" name="comuni_serviti" rows="2" maxlength="1500" style="{{ $campo }}" placeholder="{{ __('Es. Chiaromonte, Francavilla in Sinni, Noepoli') }}">{{ old('comuni_serviti', \App\Support\Mestieri::comuniInTesto(collect(explode('|', (string) $t->comuni_serviti))->reject(fn ($c) => $c === mb_strtolower((string) $t->comune))->implode('|'))) }}</textarea>
        </div>

        <div class="sc-box">
            <h2>{{ __('4. Come vi contattano') }}</h2>
            <label class="sc-l" for="sc-tel">{{ __('Telefono (si vede nella risposta)') }}</label>
            <input id="sc-tel" name="phone" type="tel" value="{{ old('phone', $t->phone) }}" maxlength="60" style="{{ $campo }}">
            <label class="sc-l" for="sc-sito">{{ __('Sito o pagina Facebook (facoltativo)') }}</label>
            <input id="sc-sito" name="website" type="url" value="{{ old('website', $t->website) }}" maxlength="255" placeholder="https://" style="{{ $campo }}">
            <label class="sc-s" style="margin-top:12px"><input type="hidden" name="riceve_domande" value="0"><input type="checkbox" name="riceve_domande" value="1" @checked(old('riceve_domande', $t->riceve_domande))>
                <span>{!! __('Avvisatemi per email quando un cliente del mio paese cerca qualcosa che potrei avere<small>Al massimo 5 al giorno. Rispondete con un tocco: «Sì, ce l\'ho» o «No».</small>') !!}</span></label>
        </div>
        <button class="m-btn sc-btn" type="submit">{{ __('Salva la scheda') }}</button>
    </form>

    <details class="sc-box">
        <summary style="cursor:pointer;font-weight:700;min-height:32px">{{ __('Il vostro mestiere non c\'è?') }}</summary>
        <form method="POST" action="{{ $firma('scheda.mestiere') }}">@csrf
            <label class="sc-l" for="sc-nuovo">{{ __('Scrivete il vostro mestiere') }}</label>
            <input id="sc-nuovo" name="nome" maxlength="60" required placeholder="{{ __('Es. Fotografo, Sarta, Geometra') }}" style="{{ $campo }}">
            <p class="m-muted m-small">{{ __('Prepariamo con l\'intelligenza artificiale la lista dei servizi tipici: voi spuntate quelli giusti.') }}</p>
            <button class="m-btn m-btn--sm sc-btn" type="submit">{{ __('Prepara la lista') }}</button>
        </form>
    </details>

    <div class="sc-box">
        <h2>{{ __('5. I vostri prodotti (per i negozi)') }}</h2>
        <p class="m-muted">{!! __('Caricate il vostro elenco così come lo avete: <strong>Excel (.xlsx) o CSV</strong>, anche esportato dal gestionale. Fino a 500 prodotti (5.000 con Premium). Non si vede da nessuna parte: serve solo a rispondere «sì, ce l\'hanno» a chi cerca.') !!}</p>
        <p>{!! __('<strong>Prodotti caricati: :primo</strong>', ['primo' => e(number_format($prodotti, 0, ',', '.'))]) !!}</p>
        <form method="POST" action="{{ $firma('scheda.prodotti') }}" enctype="multipart/form-data">@csrf
            <input type="file" name="file" accept=".xlsx,.csv,.txt" required style="{{ $campo }};padding:10px">
            <button class="m-btn sc-btn" type="submit">{{ __('Carica e controlla') }}</button>
        </form>
        <a class="m-btn sc-btn" href="{{ route('magazzino.index', $t) }}" style="display:flex;align-items:center;justify-content:center;background:#0f766e">{{ __('📦 Apri il Magazzino (scansione, carico e scarico)') }}</a>
        @if ($prodotti > 0)
            <form method="POST" action="{{ $firma('scheda.prodotti.togli') }}">@csrf
                <button class="m-btn m-btn--sm sc-btn" type="submit" style="background:#eee;color:#333">{{ __('Togli tutti i prodotti') }}</button>
            </form>
        @endif
    </div>
</main>
<script>
{
    const sel = document.getElementById('sc-mestiere');
    sel?.addEventListener('change', () => document.querySelectorAll('[data-mestiere]').forEach(g => { g.hidden = g.dataset.mestiere !== sel.value; }));
}
</script>
</body>
</html>
