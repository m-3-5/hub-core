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
        'prodotti:bozza' => __('Preparare bozze di prodotti e servizi'),
        'richieste:leggi' => __('Leggere le richieste che fai a Junior'),
        'richieste:aggiorna' => __('Dirti a che punto è il lavoro (Ricevuta, Sto creando, Bozza pronta)'),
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
            <div class="cl-si"><b>✅ {{ __('Può') }}</b><ul><li>{{ __('leggere i dati pubblici della tua attività') }}</li><li>{{ __('preparare bozze di sito e promo') }}</li><li>{{ __('fare le richieste che chiedi a Junior') }}</li></ul></div>
            <div class="cl-no"><b>⛔ {{ __('Non può mai') }}</b><ul><li>{{ __('pubblicare senza il tuo sì') }}</li><li>{{ __('pagamenti, prezzi o cancellazioni') }}</li><li>{{ __('scrivere ai tuoi clienti') }}</li><li>{{ __('vedere altre attività') }}</li></ul></div>
        </div>
        <p class="cl-small">{{ __('Ogni cosa che fa resta nel registro qui sotto. Puoi revocare la chiave quando vuoi: smette di funzionare subito. Non consuma i token di Max Junior.') }} {{ __('Puoi avere fino a 3 chiavi attive.') }}</p>
    </section>

    @php $suo = \App\Support\JuniorPresenza::assistenteDelTitolare($tenant); @endphp
    <section class="cl-box" id="muse">
        <h2>🤝 {{ __('Il tuo Muse (o un altro agente) al posto di Max Junior') }}</h2>
        <p class="cl-stato {{ $suo ? 'cl-ok' : '' }}">
            @if ($suo) 🟢 {{ __('Il tuo assistente è collegato: le richieste a Junior le prepara lui (ultima lettura alle :ora). Non consuma token.', ['ora' => $suo->usato_il->timezone('Europe/Rome')->format('H:i')]) }}
            @else ⚪ {{ __('Nessun tuo assistente collegato: le richieste le prepara Max Junior. Se anche lui non c\'è, risponde Max automatico.') }}
            @endif
        </p>
        <p>{{ __('Nell\'app lo chiami sempre «Junior»: cambia solo chi lavora dietro. Collegarlo è facoltativo e ci vogliono 5 minuti.') }}</p>
        <ol class="cl-passi">
            <li>{{ __('Crea una chiave qui sotto e spunta anche «Leggere le richieste che fai a Junior» e «Dirti a che punto è il lavoro».') }}</li>
            <li>{{ __('Nel tuo assistente incolla la chiave nel posto sicuro per le password (mai nella chat).') }}</li>
            <li>{{ __('Copia le istruzioni qui sotto e dalle al tuo assistente.') }}</li>
            <li>{{ __('Fai una richiesta a Junior dalla chat: entro 5 minuti qui compare il pallino verde.') }}</li>
        </ol>
        @php
            $istruzioni = __('Sei Junior, l\'assistente di «:nome» su inm35.it. Indirizzo: :url. Usa la chiave nell\'intestazione Authorization: Bearer. Ogni 5 minuti leggi GET /richieste?contesto=1. Per ogni richiesta «nuova» metti subito PATCH /richieste/{id} con stato in_lavoro. Prepara la bozza: POST /attivita/:slug/promo, /prodotti/bozza, /sito/bozza oppure /promo/{id}/proposta e /sito/proposta per migliorare quello che è online (con immagine se serve). Poi POST /approvazioni se serve e PATCH /richieste/{id} con stato pronta e approvazione_id. Ogni POST e PATCH vuole l\'intestazione Idempotency-Key. Non pubblicare mai: decide il titolare.', ['nome' => $tenant->name, 'url' => url('/api/operatore/v1'), 'slug' => $tenant->slug]);
        @endphp
        <div class="cl-chiave"><code id="cl-istr" style="white-space:pre-wrap">{{ $istruzioni }}</code><button type="button" class="btn btn-secondary" onclick="navigator.clipboard.writeText(document.getElementById('cl-istr').textContent);this.textContent='{{ __('Copiata ✓') }}'">{{ __('Copia') }}</button></div>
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
POST  /attivita/{{ $tenant->slug }}/prodotti/bozza
POST  /attivita/{{ $tenant->slug }}/promo/{id}/proposta
POST  /attivita/{{ $tenant->slug }}/sito/proposta
GET   /richieste?contesto=1
PATCH /richieste/{id}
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
                        <br><a href="{{ route('admin.aiuto.bozza', [$tenant, $a->id]) }}">👀 {{ __('Apri l\'anteprima') }}</a></p>
                    @include('partials.operatore-prima-dopo', ['a' => $a])
                    @if (! $titolare)
                        <p class="cl-small">👤 {{ __('La decide il titolare dell\'attività dalla sua app.') }}</p>
                    @endif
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

        @if ($puoCreare)
            <details class="cl-crea" @if ($errors->any() || $chiavi->isEmpty()) open @endif>
                <summary class="btn btn-primary">+ {{ __('Crea una chiave') }}</summary>
                <form method="POST" action="{{ route('admin.collegamenti.crea', $tenant) }}">
                    @csrf
                    @unless ($titolare)
                        <p class="cl-small">🛡️ {{ __('Crei la chiave per «:nome»: vale solo per questa attività. Le bozze le approva il titolare.', ['nome' => $tenant->name]) }}</p>
                    @endunless
                    <label>{{ __('Nome della chiave') }}<input type="text" name="nome" maxlength="60" required value="{{ old('nome', __('Il mio assistente')) }}"></label>
                    <label>{{ __('Vale per') }}
                        <select name="giorni">@foreach ([7, 30, 90] as $g)<option value="{{ $g }}" @selected((int) old('giorni', 30) === $g)>{{ trans_choice(':n giorno|:n giorni', $g, ['n' => $g]) }}</option>@endforeach</select>
                    </label>
                    <fieldset><legend>{{ __('Cosa può fare') }}</legend>
                        @foreach ($sceglibili as $s)
                            <label class="cl-check"><input type="checkbox" name="scope[]" value="{{ $s }}" @checked(in_array($s, old('scope', ['attivita:leggi', 'sito:leggi', 'promo:leggi', 'promo:bozza', 'prodotti:bozza', 'richieste:leggi', 'richieste:aggiorna']), true))> {{ $nomiPermessi[$s] ?? $s }}</label>
                        @endforeach
                        <p class="cl-small">{{ __('Ogni bozza arriva qui e va online solo se la approvi tu.') }}</p>
                    </fieldset>
                    <label class="cl-check"><input type="checkbox" name="capito" value="1" required> {{ __('Ho capito: la chiave è come una password, la tengo solo io e la revoco se serve.') }}</label>
                    <button class="btn btn-primary">{{ __('Crea la chiave') }}</button>
                </form>
            </details>
        @else
            <p class="cl-small">🔒 {{ __('La chiave la crea il titolare dell\'attività.') }}</p>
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
