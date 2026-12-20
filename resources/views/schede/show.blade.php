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
    .sc-box textarea, .sc-box input[type=email] { width: 100%; border: 1px solid var(--line); border-radius: 12px; padding: 10px; font: inherit; margin: 6px 0; }
    .sc-box button { min-height: 48px; border: 0; border-radius: 14px; padding: 12px 18px; font: inherit; font-weight: 800; cursor: pointer; }
    .sc-prendi { background: linear-gradient(135deg, var(--accent), var(--accent2)); color: #fff; }
    .sc-togli { background: #fee2e2; color: #991b1b; }
    .sc-trappola { position: absolute; left: -9999px; }
</style>

<h1>{{ $a->nome }}</h1>
<p class="lead">{{ implode(' · ', array_filter([$a->categoria, $a->comune])) }}</p>
<span class="sc-stato {{ $a->stato === 'esiste' ? 'sc-stato--ok' : '' }}">{{ $a->stato === 'esiste' ? '✅ '.__('Verificata') : '⚠️ '.__('Da verificare') }}</span>

<div class="sc-dati">
    @if ($a->indirizzo)<div>📍 <span>{{ $a->indirizzo }} · <a href="{{ $a->mappa() }}" target="_blank" rel="noopener nofollow">{{ __('Portami lì') }}</a></span></div>@endif
    @if ($a->telefono)<div>📞 <a href="tel:{{ preg_replace('/[^0-9+]/', '', $a->telefono) }}">{{ $a->telefono }}</a></div>@endif
    @if ($a->link())<div>🔗 <a href="{{ $a->link() }}" target="_blank" rel="noopener nofollow">{{ preg_replace('#^https?://(www\.)?#', '', rtrim($a->link(), '/')) }}</a></div>@endif
    <div>🗂️ <span class="small">{{ __('Fonte') }}:
        @foreach ($fonti as $f)
            @if ($f['url'])<a href="{{ $f['url'] }}" target="_blank" rel="noopener nofollow">{{ $f['nome'] }}</a>@else{{ $f['nome'] }}@endif{{ $loop->last ? '' : ', ' }}
        @endforeach
        · {{ __('aggiornata il :data', ['data' => $a->updated_at->format('d/m/Y')]) }}</span></div>
</div>

<p class="small">{{ __('Questi dati vengono da fonti pubbliche e possono essere vecchi: prima di andare, chiama.') }}</p>

<div class="sc-box">
    <h2>🙋 {{ __('Sei il titolare? Prendila') }}</h2>
    <p class="small">{{ __('Crea il sito della tua attività in 5 minuti con l\'IA, partendo da questi dati: poi aggiungi orari, foto, promo e prodotti. Il sito costa 1 € e ricevi 15 € di credito in regalo.') }}</p>
    <form method="POST" action="{{ route('schede.prendi', $a->id) }}">@csrf
        <button class="sc-prendi" type="submit">🌐 {{ __('Prendila e crea il sito') }}</button>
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
