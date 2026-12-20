@extends('layouts.admin')

@section('title', __('Operatori e bot'))

@section('content')
<style>
    .op { max-width: 720px; margin: 0 auto; }
    .op h1 { margin: 0 0 6px; font-size: 1.35rem; }
    .op h2 { margin: 22px 0 8px; font-size: 1.05rem; }
    .op-box { background: #fff; border: 1px solid #e5e7eb; border-radius: 16px; padding: 14px; margin-bottom: 12px; }
    .op-riga { display: flex; flex-wrap: wrap; align-items: center; gap: 8px; justify-content: space-between; padding: 8px 0; border-top: 1px solid #f1f5f9; }
    .op-riga:first-of-type { border-top: 0; }
    .op label { display: block; font-weight: 600; margin: 10px 0 4px; }
    .op input[type=text], .op input[type=number] { width: 100%; min-height: 48px; padding: 0 12px; border: 1px solid #cbd5e1; border-radius: 12px; font-size: 1rem; }
    .op .btn { min-height: 48px; }
    .op-scope { display: grid; grid-template-columns: repeat(auto-fill, minmax(190px, 1fr)); gap: 4px 10px; }
    .op-scope label { font-weight: 400; margin: 0; display: flex; gap: 8px; align-items: center; min-height: 40px; }
    .op-chiave { background: #fef9c3; border: 2px solid #ca8a04; border-radius: 16px; padding: 14px; margin-bottom: 14px; }
    .op-chiave code { display: block; word-break: break-all; background: #fff; padding: 10px; border-radius: 10px; font-size: .95rem; margin: 8px 0; user-select: all; }
    .op-piccolo { color: #64748b; font-size: .88rem; }
    .op-no { color: #b91c1c; font-weight: 700; }
    .op-si { color: #166534; font-weight: 700; }
    .op table { width: 100%; border-collapse: collapse; font-size: .85rem; }
    .op td { padding: 6px 4px; border-top: 1px solid #f1f5f9; vertical-align: top; }
</style>
<div class="op">
    @if ($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif

    <h1>🤖 {{ __('Operatori e bot') }}</h1>
    <p class="op-piccolo">{{ __('Un operatore (es. Max Junior) lavora con una chiave sua: solo le attività che scegli, solo bozze. Pubblicare e rispondere ai clienti lo approvi tu.') }}</p>
    <p><a class="btn btn-primary" href="{{ route('admin.operatori.approvazioni') }}">{{ __('Da approvare') }} ({{ $inAttesa }})</a></p>

    @php
        $mjSpento = \App\Support\JuniorPresenza::spentoDaMax();
        $mjLettura = \App\Support\JuniorPresenza::ultimaLetturaMaxJunior();
        $mjPresente = ! $mjSpento && $mjLettura && $mjLettura->gt(now()->subMinutes(\App\Support\JuniorPresenza::MINUTI));
    @endphp
    <div class="op-box" style="display:flex;flex-wrap:wrap;gap:10px;align-items:center;justify-content:space-between;border:2px solid {{ $mjPresente ? '#10b981' : '#f59e0b' }}">
        <div>
            <b>🔀 {{ __('Interruttore Max Junior') }}</b><br>
            <span class="op-piccolo">
                @if ($mjSpento) ⚫ {{ __('Spento da te: per tutti risponde Max automatico.') }}
                @elseif ($mjPresente) 🟢 {{ __('Collegato: ultima lettura alle :ora. Con consenso e token risponde Junior.', ['ora' => $mjLettura->timezone('Europe/Rome')->format('H:i')]) }}
                @else 🟠 {{ __('Non collegato da più di :n minuti: risponde Max automatico finché non torna.', ['n' => \App\Support\JuniorPresenza::MINUTI]) }}@if ($mjLettura) {{ __('Ultima lettura: :data.', ['data' => $mjLettura->timezone('Europe/Rome')->format('d/m H:i')]) }}@endif
                @endif
                {{ __('Senza token risponde sempre Max automatico.') }}
            </span>
        </div>
        <form method="post" action="{{ route('admin.operatori.interruttore') }}">@csrf
            <button class="btn {{ $mjSpento ? 'btn-primary' : 'btn-secondary' }}">{{ $mjSpento ? '🟢 '.__('Accendi Max Junior') : '⚫ '.__('Spegni Max Junior') }}</button>
        </form>
    </div>

    @if ($tokenNuovo)
        <div class="op-chiave">
            <b>🔑 {{ __('Chiave per :nome', ['nome' => $tokenNuovo['operatore']->nome]) }}</b>
            <p class="op-piccolo">{{ __('Copiala adesso e incollala tu nell\'inserimento sicuro dell\'operatore. Non si vedrà più: se la perdi, revocala e creane un\'altra. Non mandarla in chat.') }}</p>
            <code>{{ $tokenNuovo['chiaro'] }}</code>
            <span class="op-piccolo">{{ __('Scade il :data', ['data' => $tokenNuovo['token']->scade_il->timezone('Europe/Rome')->format('d/m/Y')]) }}</span>
        </div>
    @endif

    <h2>{{ __('Operatori') }}</h2>
    @forelse ($operatori as $op)
        <div class="op-box">
            <div class="op-riga">
                <b>{{ $op->nome }}</b>
                <span class="{{ $op->attivo ? 'op-si' : 'op-no' }}">{{ $op->attivo ? __('Attivo') : __('Disattivato') }}</span>
                <form method="post" action="{{ route('admin.operatori.attiva', $op) }}">@csrf
                    <button class="btn btn-secondary">{{ $op->attivo ? __('Disattiva') : __('Riattiva') }}</button>
                </form>
            </div>

            @foreach ($op->token as $t)
                <div class="op-riga">
                    <div>
                        <b>{{ $t->nome }}</b> <span class="op-piccolo">{{ $t->prefisso }}…</span><br>
                        <span class="op-piccolo">{{ __('Attività') }}: @if ($t->segueConsensi()) <b>{{ __('tutte quelle che danno il consenso') }}</b> @else {{ collect($t->tenant_ids)->map(fn ($id) => $tenantNomi[$id] ?? '#'.$id)->implode(', ') }} @endif</span><br>
                        <span class="op-piccolo">{{ __('Scade il :data', ['data' => $t->scade_il->timezone('Europe/Rome')->format('d/m/Y')]) }}
                            · {{ $t->usato_il ? __('Usata il :data', ['data' => $t->usato_il->timezone('Europe/Rome')->format('d/m/Y H:i')]) : __('Mai usata') }}</span>
                    </div>
                    @if ($t->revocato_il)
                        <span class="op-no">{{ __('Revocata') }}</span>
                    @elseif ($t->scade_il->isPast())
                        <span class="op-no">{{ __('Scaduta') }}</span>
                    @else
                        <div style="display:flex;gap:6px;flex-wrap:wrap">
                        @if (! $t->segueConsensi() && ! $op->delTitolare())
                            <form method="post" action="{{ route('admin.operatori.segui', $t) }}" onsubmit="return confirm(@js(__('Da adesso la chiave vale per tutte le attività che danno il consenso a Max Junior (e per nessun\'altra). Chi revoca sparisce subito. Confermi?')))">@csrf
                                <button class="btn btn-secondary">{{ __('Segui i consensi') }}</button>
                            </form>
                        @endif
                        @if ($t->segueConsensi() && $t->mancanoPermessiNuovi() && ! $op->delTitolare())
                            <form method="post" action="{{ route('admin.operatori.segui', $t) }}">@csrf
                                <button class="btn btn-primary">🔓 {{ __('Dai i nuovi permessi') }}</button>
                            </form>
                        @endif
                        <form method="post" action="{{ route('admin.operatori.revoca', $t) }}" onsubmit="return confirm(@js(__('Revocare questa chiave? Smette subito di funzionare.')))">@csrf
                            <button class="btn btn-danger">{{ __('Revoca') }}</button>
                        </form>
                        </div>
                    @endif
                </div>
            @endforeach

            <details>
                <summary class="op-piccolo" style="cursor:pointer;min-height:40px;display:flex;align-items:center">➕ {{ __('Nuova chiave') }}</summary>
                <form method="post" action="{{ route('admin.operatori.token', $op) }}">@csrf
                    <label>{{ __('Nome della chiave') }}</label>
                    <input type="text" name="nome" value="{{ old('nome', __('Prova')) }}" required maxlength="80">
                    <label>{{ __('Attività (slug, separati da virgola)') }}</label>
                    <input type="text" name="attivita" value="{{ old('attivita', 'prova-max-junior') }}" required>
                    <label>{{ __('Permessi') }}</label>
                    <div class="op-scope">
                        @foreach ($scope as $s)
                            <label><input type="checkbox" name="scope[]" value="{{ $s }}" checked> {{ $s }}</label>
                        @endforeach
                    </div>
                    <label>{{ __('Giorni di validità') }}</label>
                    <input type="number" name="giorni" value="{{ old('giorni', 90) }}" min="1" max="365" required>
                    <p style="margin-top:12px"><button class="btn btn-primary">{{ __('Crea la chiave') }}</button></p>
                </form>
            </details>
        </div>
    @empty
        <p class="op-piccolo">{{ __('Nessun operatore ancora.') }}</p>
    @endforelse

    <div class="op-box">
        <form method="post" action="{{ route('admin.operatori.store') }}">@csrf
            <label>{{ __('Nuovo operatore') }}</label>
            <input type="text" name="nome" placeholder="Max Junior" required maxlength="80">
            <p style="margin-top:12px"><button class="btn btn-primary">{{ __('Crea operatore') }}</button></p>
        </form>
    </div>

    <h2>{{ __('Consensi dei titolari') }}</h2>
    <div class="op-box">
        <p class="op-piccolo">{{ __('Max Junior vede un\'attività solo se il titolare ha messo la spunta in «Assistente IA» (dal profilo dell\'attività).') }}</p>
        @forelse ($consensi as $c)
            <div class="op-riga">
                <span><b>{{ $c->tenant?->name ?? '#'.$c->tenant_id }}</b> · {{ $c->nome_titolare }}@if ($c->prova) ({{ __('prova') }})@endif<br>
                    <span class="op-piccolo">{{ $c->accettato_il->timezone('Europe/Rome')->format('d/m/Y H:i') }} · v{{ $c->versione }}</span></span>
                <span class="{{ $c->revocato_il || $c->versione !== \App\Models\Operatore\OperatoreConsenso::VERSIONE ? 'op-no' : 'op-si' }}">{{ $c->revocato_il ? __('Revocato') : ($c->versione === \App\Models\Operatore\OperatoreConsenso::VERSIONE ? __('Valido') : __('Da rinnovare')) }}</span>
            </div>
        @empty
            <p class="op-piccolo">{{ __('Nessun consenso ancora.') }}</p>
        @endforelse
    </div>

    <h2>{{ __('Registro delle chiamate') }}</h2>
    <div class="op-box" style="overflow-x:auto">
        @if ($registro->isEmpty())
            <p class="op-piccolo">{{ __('Nessuna chiamata ancora.') }}</p>
        @else
            <table>
                @foreach ($registro as $r)
                    <tr>
                        <td class="op-piccolo">{{ $r->created_at?->timezone('Europe/Rome')->format('d/m H:i:s') }}</td>
                        <td><b>{{ $r->metodo }}</b> {{ $r->percorso }}</td>
                        <td class="{{ $r->status < 400 ? 'op-si' : 'op-no' }}">{{ $r->status }}</td>
                    </tr>
                @endforeach
            </table>
        @endif
    </div>
</div>
@endsection
