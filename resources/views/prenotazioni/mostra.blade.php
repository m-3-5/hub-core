<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <title>{{ __('Prenotazione n. :primo · :secondo', ['primo' => $p->id, 'secondo' => $t->name]) }}</title>
    <meta name="robots" content="noindex">
    @include('magazzino._testa')
    <style>
        .pr-chat{list-style:none;margin:0;padding:0;display:flex;flex-direction:column;gap:8px}
        .pr-chat li{max-width:85%;padding:10px 12px;border-radius:16px;background:#fff;border:1px solid #e5e5ee;white-space:pre-line}
        .pr-chat li.az{align-self:flex-end;background:#e6f4f1;border-color:#cfe7e2}
        .pr-chat li.max{align-self:flex-end;background:#f3f1ff;border-color:#e0dbff}
        .pr-chat small{display:block;color:#667;font-size:.75rem;margin-top:4px}
    </style>
</head>
<body>
@include('layouts.partials.public-nav')
<main class="m-wrap">
    <p style="margin:0 0 8px">{!! __('<a href=":primo" style="display:inline-flex;align-items:center;min-height:48px">← Prenotazioni</a>', ['primo' => e(route('magazzino.prenotazioni', $t))]) !!}</p>
    <h1 style="font-size:1.25rem;margin:0">🛒 {{ $p->quantita }} × {{ $p->prodotto_nome }}</h1>
    <p class="m-muted" style="margin:4px 0">{{ $p->cliente_nome ?: 'Cliente' }} · {{ $p->cliente_email }}{{ $p->comune ? ' · '.$p->comune : '' }} · {{ $p->created_at->timezone('Europe/Rome')->format('d/m/Y H:i') }}</p>
    <p style="margin:4px 0"><strong>{{ $p->statoTesto(app()->getLocale()) }}</strong>@if ($p->prodotto) · {{ __('in magazzino: :n pezzi', ['n' => $p->prodotto->quantita ?? '—']) }} @endif</p>
    @if (session('ok'))<p class="m-ok">{{ session('ok') }}</p>@endif
    @if ($errors->any())<p class="mg-err">{{ $errors->first() }}</p>@endif

    @if ($p->aperta())
        <div class="mg-box">
            <h2>{{ __('Rispondi al cliente') }}</h2>
            <div class="mg-azioni" style="margin:8px 0">
                <form method="POST" action="{{ route('prenotazione.rispondi', $p) }}">@csrf<input type="hidden" name="stato" value="confermata"><button class="mg-b mg-b--pieno" type="submit" style="width:100%">{{ __('✅ Confermo') }}</button></form>
                <form method="POST" action="{{ route('prenotazione.rispondi', $p) }}">@csrf<input type="hidden" name="stato" value="non_disponibile"><button class="mg-b mg-b--rosso" type="submit" style="width:100%">{{ __('❌ Non disponibile') }}</button></form>
            </div>
            <form method="POST" action="{{ route('prenotazione.rispondi', $p) }}">@csrf
                <input type="hidden" name="stato" value="proposta">
                <label class="mg-l" for="pr-prop">{{ __('💬 Propongo altro') }}</label>
                <textarea class="mg-campo" id="pr-prop" name="testo" rows="2" maxlength="2000" placeholder="{{ __('Es. arriva giovedì · lo stesso in rosso a 12 € · ne ho solo 1') }}"></textarea>
                <button class="mg-b" type="submit" style="width:100%;margin-top:8px">{{ __('Invia la proposta') }}</button>
            </form>
        </div>
    @endif

    <div class="mg-box">
        <h2>{{ __('Chat con il cliente') }}</h2>
        @if ($p->messaggi->isEmpty())
            <p class="m-muted">{{ __('Nessun messaggio.') }}</p>
        @else
            <ul class="pr-chat">
                @foreach ($p->messaggi as $m)
                    <li class="{{ $m->da === 'azienda' ? 'az' : ($m->da === 'max' ? 'max' : '') }}">{{ $m->testo }}<small>{{ ['cliente' => __('Cliente'), 'azienda' => $t->name, 'max' => 'M 3.5 (Max)'][$m->da] ?? $m->da }} · {{ $m->created_at?->timezone('Europe/Rome')->format('d/m H:i') }}</small></li>
                @endforeach
            </ul>
        @endif
        @if ($p->stato !== 'annullata')
            <form method="POST" action="{{ route('prenotazione.scrivi', $p) }}" style="margin-top:10px">@csrf
                <label class="mg-l" for="pr-msg">{{ __('Scrivi al cliente') }}</label>
                <textarea class="mg-campo" id="pr-msg" name="testo" rows="2" maxlength="2000" required></textarea>
                <button class="mg-b mg-b--pieno" type="submit" style="width:100%;margin-top:8px">{{ __('Invia') }}</button>
            </form>
        @endif
    </div>
    <p class="m-small m-muted">{{ __('Il cliente vede la chat nell\'app piramide35 e riceve un avviso. Il pagamento e il ritiro li decidete voi con lui.') }}@if ($max) <a href="{{ route('admin.prenotazioni.index') }}">{{ __('Tutte le prenotazioni (Max)') }}</a>@endif</p>
</main>
@include('magazzino._aiuto', ['pagina' => 'prenotazione'])
</body>
</html>
