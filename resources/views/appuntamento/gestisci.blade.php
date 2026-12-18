{{-- Solo per Max (italiano): la richiesta con Conferma / Rifiuta e i prossimi appuntamenti. --}}
<!DOCTYPE html>
<html lang="it">
<head>
    <title>Appuntamento n. {{ $a->id }} · Agenda</title>
    <meta name="robots" content="noindex">
    @include('magazzino._testa')
</head>
<body>
<main class="m-wrap">
    <h1 style="font-size:1.3rem;margin:0">📅 {{ $quando }}</h1>
    <p class="m-muted">{{ $a->nome }}{{ $a->attivita ? ' · '.$a->attivita : '' }} · {{ $a->email }}{{ $a->telefono ? ' · '.$a->telefono : '' }} · lingua {{ strtoupper($a->lingua) }}</p>
    @if ($a->messaggio)<p style="white-space:pre-line;background:#fff;border:1px solid #e5e5ee;border-radius:14px;padding:12px">{{ $a->messaggio }}</p>@endif
    @if (session('ok'))<p class="m-ok">{{ session('ok') }}</p>@endif
    @if ($errors->any())<p class="mg-err">{{ $errors->first() }}</p>@endif

    @if ($a->stato === 'richiesta')
        <div class="mg-box">
            <h2>Rispondi</h2>
            <form method="POST" action="{{ route('appuntamento.rispondi', $a) }}">@csrf
                <label class="mg-l" for="ap-testo">Messaggio per il cliente (facoltativo)</label>
                <textarea class="mg-campo" id="ap-testo" name="testo" rows="2" maxlength="2000" placeholder="Es. vengo io da te, portami il logo"></textarea>
                <div class="mg-azioni">
                    <button class="mg-b mg-b--pieno" type="submit" name="stato" value="confermato">✅ Confermo</button>
                    <button class="mg-b mg-b--rosso" type="submit" name="stato" value="rifiutato">❌ Non posso</button>
                </div>
            </form>
        </div>
    @else
        <p><strong>{{ $a->stato === 'confermato' ? '✅ Confermato' : '❌ Rifiutato' }}</strong>{{ $a->risposta ? ' · «'.$a->risposta.'»' : '' }}</p>
        @if ($a->stato === 'confermato')<p><a class="mg-b" href="{{ $a->linkGoogle($a->nome.' · M 3.5') }}" target="_blank" rel="noopener">Aggiungi al mio Google Calendar</a></p>@endif
    @endif

    <div class="mg-box">
        <h2>Il tuo calendario</h2>
        @if ($ics)
            <p style="margin:0 0 8px">In Google Calendar: <b>Altri calendari → + → Da URL</b> e incolla questo link. Gli appuntamenti compaiono da soli (Google li aggiorna ogni qualche ora).</p>
            <input class="mg-campo" readonly value="{{ $ics }}" onclick="this.select()" aria-label="Link del calendario">
        @else
            <p style="margin:0">Per collegare Google Calendar serve HUB_AGENDA_ICS_TOKEN nel .env (una parola segreta lunga).</p>
        @endif
    </div>

    <h2 style="font-size:1.05rem">Prossimi appuntamenti</h2>
    <ul class="mg-lista">
        @forelse ($prossimi as $p)
            <li><a class="mg-p" style="grid-template-columns:minmax(0,1fr) auto" href="{{ route('appuntamento.gestisci', $p) }}"><span><b>{{ $p->inizioRoma()->locale('it')->isoFormat('ddd D MMM, HH:mm') }} · {{ $p->nome }}</b><small>{{ $p->attivita ?: $p->email }}</small></span><span class="mg-q">{{ $p->stato === 'confermato' ? '✅' : '⏳' }}</span></a></li>
        @empty
            <li class="m-muted">Nessun appuntamento in arrivo.</li>
        @endforelse
    </ul>
</main>
</body>
</html>
