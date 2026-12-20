@extends('layouts.admin')

@section('title', __('Collegamenti'))

@section('content')
@php
    $nomiPermessi = [
        'attivita:leggi' => __('Leggere i dati dell\'attività (nome, orari, contatti pubblici)'),
        'sito:leggi' => __('Leggere il sito'),
        'sito:bozza' => __('Preparare bozze del sito'),
        'promo:leggi' => __('Leggere le promo'),
        'promo:bozza' => __('Preparare bozze di promo'),
        'approvazioni:richiedi' => __('Chiederti di approvare una bozza'),
        'approvazioni:leggi' => __('Sapere se hai approvato o rifiutato'),
    ];
    $sceglibili = array_diff($scope, ['approvazioni:richiedi', 'approvazioni:leggi']);
@endphp
<div class="cl">
    @if ($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif

    <p class="cl-back"><a href="{{ route('admin.profile.edit', $tenant) }}">← {{ __('Profilo attività') }}</a></p>
    <h1>🔌 {{ __('Collegamenti') }}</h1>

    <a class="cl-mj" href="{{ route('admin.assistente-ia.show', $tenant) }}">
        <img src="{{ asset('images/max-junior/max-junior-idle.jpg') }}" alt="" width="48" height="48" onerror="this.remove()">
        <span><b>{{ __('Max Junior è la strada consigliata') }}</b><br>{{ __('Non serve nessuna chiave: attivalo e ti prepara le bozze, tu approvi.') }}</span>
    </a>

    <section class="cl-box">
        <h2>🧩 {{ __('Collega il tuo assistente IA') }} <span class="cl-tag">{{ __('Per esperti') }}</span></h2>
        <p>{{ __('Se usi già un tuo assistente IA (per esempio ChatGPT, Claude o un tuo programma), puoi dargli una chiave che vale solo per questa attività.') }}</p>
        <div class="cl-due">
            <div class="cl-si"><b>✅ {{ __('Può') }}</b><ul><li>{{ __('leggere i dati pubblici della tua attività') }}</li><li>{{ __('preparare bozze di sito e promo') }}</li></ul></div>
            <div class="cl-no"><b>⛔ {{ __('Non può mai') }}</b><ul><li>{{ __('pubblicare senza il tuo sì') }}</li><li>{{ __('pagamenti, prezzi o cancellazioni') }}</li><li>{{ __('scrivere ai tuoi clienti') }}</li><li>{{ __('vedere altre attività') }}</li></ul></div>
        </div>
        <p class="cl-small">{{ __('Ogni cosa che fa resta nel registro qui sotto. Puoi revocare la chiave quando vuoi: smette di funzionare subito. Non consuma i token di Max Junior.') }} {{ __('Puoi avere fino a 3 chiavi attive.') }}</p>
    </section>

    @if ($chiaveNuova)
        <section class="cl-box cl-nuova">
            <h2>🔑 {{ __('La tua chiave nuova') }}</h2>
            <p><b>{{ __('Copiala adesso: non la vedrai più.') }}</b> {{ __('Incollala solo nel tuo assistente. Non mandarla a nessuno, nemmeno a noi.') }}</p>
            <div class="cl-chiave"><code id="cl-chiave">{{ $chiaveNuova }}</code><button type="button" class="btn btn-secondary" onclick="navigator.clipboard.writeText(document.getElementById('cl-chiave').textContent);this.textContent='{{ __('Copiata ✓') }}'">{{ __('Copia') }}</button></div>
        </section>
    @endif

    <details class="cl-box cl-tec">
        <summary><b>🛠️ {{ __('Istruzioni tecniche per il tuo assistente') }}</b></summary>
        <p class="cl-small">{{ __('Dai al tuo assistente questo indirizzo e la chiave. Ogni richiesta porta la chiave nell\'intestazione Authorization.') }}</p>
        <pre>{{ url('/api/operatore/v1') }}
Authorization: Bearer inm35op_…

GET   /me
GET   /attivita/{{ $tenant->slug }}
GET   /attivita/{{ $tenant->slug }}/sito
POST  /attivita/{{ $tenant->slug }}/sito/bozza
GET   /attivita/{{ $tenant->slug }}/promo
POST  /attivita/{{ $tenant->slug }}/promo
POST  /approvazioni
GET   /approvazioni</pre>
        <p class="cl-small">{{ __('Le richieste POST e PATCH vogliono anche l\'intestazione Idempotency-Key (un codice diverso per ogni richiesta). Al massimo 60 richieste al minuto.') }}</p>
    </details>

    @if ($inAttesa->isNotEmpty())
        <section class="cl-box cl-hot">
            <h2>📝 {{ __('Bozze da approvare') }} ({{ $inAttesa->count() }})</h2>
            @foreach ($inAttesa as $a)
                @php $o = $oggetti[$a->id] ?? ['titolo' => $a->tipo, 'link' => null]; @endphp
                <div class="cl-bozza">
                    @php $img = \App\Support\Operatore\Approvazioni::immagineUrl($a); @endphp
                    @if ($img && ! in_array($a->tipo, \App\Support\Operatore\Proposte::TIPI, true))<img src="{{ $img }}" alt="" loading="lazy" style="display:block;width:100%;max-width:320px;aspect-ratio:4/3;object-fit:cover;border-radius:12px;margin:0 0 8px">@endif
                    <p><b>{{ ['sito' => '🌐', 'promo' => '📣'][$a->tipo] ?? '' }} {{ $o['titolo'] ?: __('Bozza') }}</b> <span class="cl-small">· {{ $a->created_at->timezone('Europe/Rome')->format('d/m H:i') }}</span>
                        @if ($o['link'])<br><a href="{{ $o['link'] }}">{{ __('Guarda la bozza') }}</a>@endif</p>
                    @include('partials.operatore-prima-dopo', ['a' => $a])
                    @if ($titolare)
                        <div class="cl-azioni">
                            <form method="POST" action="{{ route('admin.collegamenti.approva', [$tenant, $a]) }}">@csrf<button class="btn btn-primary">✅ {{ in_array($a->tipo, \App\Support\Operatore\Proposte::TIPI, true) ? __('Sì, metti la nuova') : __('Approva e pubblica') }}</button></form>
                            <form method="POST" action="{{ route('admin.collegamenti.rifiuta', [$tenant, $a]) }}">@csrf<button class="btn btn-secondary">{{ __('Rifiuta') }}</button></form>
                        </div>
                    @endif
                </div>
            @endforeach
        </section>
    @endif

    <section class="cl-box">
        <h2>🔑 {{ __('Le tue chiavi') }}</h2>
        @forelse ($chiavi as $k)
            @php $attiva = ! $k->revocato_il && $k->scade_il->isFuture(); @endphp
            <div class="cl-k {{ $attiva ? '' : 'is-off' }}">
                <div>
                    <b>{{ $k->nome }}</b> <code>{{ $k->prefisso }}…</code><br>
                    <span class="cl-small">
                        @if ($k->revocato_il) {{ __('Revocata il :data', ['data' => $k->revocato_il->timezone('Europe/Rome')->format('d/m/Y')]) }}
                        @elseif (! $attiva) {{ __('Scaduta') }}
                        @else {{ __('Scade il :data', ['data' => $k->scade_il->timezone('Europe/Rome')->format('d/m/Y')]) }} · {{ $k->usato_il ? __('ultimo uso :data', ['data' => $k->usato_il->timezone('Europe/Rome')->format('d/m H:i')]) : __('mai usata') }}
                        @endif
                    </span>
                </div>
                @if ($attiva)
                    <form method="POST" action="{{ route('admin.collegamenti.revoca', [$tenant, $k]) }}" onsubmit="return confirm('{{ __('Revocare la chiave? Smette di funzionare subito.') }}')">@csrf<button class="btn btn-secondary">{{ __('Revoca') }}</button></form>
                @endif
            </div>
        @empty
            <p class="cl-small">{{ __('Nessuna chiave ancora.') }}</p>
        @endforelse

        @if ($titolare)
            <details class="cl-crea" @if ($errors->any()) open @endif>
                <summary class="btn btn-primary">+ {{ __('Crea una chiave') }}</summary>
                <form method="POST" action="{{ route('admin.collegamenti.crea', $tenant) }}">
                    @csrf
                    <label>{{ __('Nome della chiave') }}<input type="text" name="nome" maxlength="60" required value="{{ old('nome', __('Il mio assistente')) }}"></label>
                    <label>{{ __('Vale per') }}
                        <select name="giorni">@foreach ([7, 30, 90] as $g)<option value="{{ $g }}" @selected((int) old('giorni', 30) === $g)>{{ trans_choice(':n giorno|:n giorni', $g, ['n' => $g]) }}</option>@endforeach</select>
                    </label>
                    <fieldset><legend>{{ __('Cosa può fare') }}</legend>
                        @foreach ($sceglibili as $s)
                            <label class="cl-check"><input type="checkbox" name="scope[]" value="{{ $s }}" @checked(in_array($s, old('scope', ['attivita:leggi', 'sito:leggi', 'promo:leggi', 'promo:bozza']), true))> {{ $nomiPermessi[$s] ?? $s }}</label>
                        @endforeach
                        <p class="cl-small">{{ __('Ogni bozza arriva qui e va online solo se la approvi tu.') }}</p>
                    </fieldset>
                    <label class="cl-check"><input type="checkbox" name="capito" value="1" required> {{ __('Ho capito: la chiave è come una password, la tengo solo io e la revoco se serve.') }}</label>
                    <button class="btn btn-primary">{{ __('Crea la chiave') }}</button>
                </form>
            </details>
        @endif
    </section>

    <section class="cl-box">
        <h2>📜 {{ __('Registro') }}</h2>
        @forelse ($registro as $r)
            <p class="cl-reg"><span>{{ $r->created_at->timezone('Europe/Rome')->format('d/m H:i') }}</span> <b>{{ $r->metodo }}</b> {{ \Illuminate\Support\Str::after($r->percorso, 'v1/') }} <span class="{{ $r->status >= 400 ? 'cl-err' : 'cl-ok' }}">{{ $r->status >= 400 ? '⚠️' : '✓' }} {{ $r->status }}</span></p>
        @empty
            <p class="cl-small">{{ __('Ancora nessuna richiesta.') }}</p>
        @endforelse
    </section>
</div>
@endsection
