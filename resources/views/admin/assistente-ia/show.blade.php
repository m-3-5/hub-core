@extends('layouts.admin')

@section('title', __('Assistente IA Max Junior'))

@section('content')
<style>
    .cs { max-width: 680px; margin: 0 auto; }
    .cs h1 { margin: 0 0 6px; font-size: 1.35rem; }
    .cs-box { background: #fff; border: 1px solid #e5e7eb; border-radius: 16px; padding: 16px; margin-bottom: 14px; }
    .cs-box h2 { font-size: 1rem; margin: 14px 0 6px; }
    .cs-box ul { margin: 0; padding-left: 20px; }
    .cs-box li { margin: 4px 0; }
    .cs-stato { border-radius: 16px; padding: 14px 16px; margin-bottom: 14px; font-weight: 600; }
    .cs-si { background: #dcfce7; color: #166534; }
    .cs-no { background: #f1f5f9; color: #334155; }
    .cs label.cs-spunta { display: flex; gap: 12px; align-items: flex-start; font-weight: 600; margin: 14px 0; cursor: pointer; }
    .cs label.cs-spunta input { width: 26px; height: 26px; flex: none; margin-top: 2px; }
    .cs input[type=text] { width: 100%; min-height: 48px; padding: 0 12px; border: 1px solid #cbd5e1; border-radius: 12px; font-size: 1rem; }
    .cs .btn { min-height: 52px; width: 100%; font-size: 1.05rem; }
    .cs-piccolo { color: #64748b; font-size: .88rem; }
</style>
<div class="cs">
    @if ($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif

    <h1>🤖 {{ __('Assistente IA Max Junior') }}</h1>
    <p class="cs-piccolo">{{ __('Max Junior prepara bozze per la tua attività; niente parte senza un sì. Può lavorare solo dopo il tuo consenso.') }}</p>

    @if ($consenso)
        <div class="cs-stato cs-si">
            ✅ {{ __('Consenso dato da :nome il :data.', ['nome' => $consenso->nome_titolare, 'data' => $consenso->accettato_il->timezone('Europe/Rome')->format('d/m/Y H:i')]) }}
        </div>
    @else
        <div class="cs-stato cs-no">⏸️ {{ __('Max Junior è spento per questa attività: manca il consenso.') }}</div>
    @endif

    <div class="cs-box">
        <h2 style="margin-top:0">{{ $parti['titolo'] }}</h2>
        <p>{{ $parti['intro'] }}</p>
        <h2>{{ __('Cosa fa') }}</h2>
        <ul>@foreach ($parti['fa'] as $r)<li>{{ $r }}</li>@endforeach</ul>
        <h2>{{ __('Cosa non fa') }}</h2>
        <ul>@foreach ($parti['non_fa'] as $r)<li>{{ $r }}</li>@endforeach</ul>
        @foreach ($parti['altro'] as $r)<p>{{ $r }}</p>@endforeach
        <p class="cs-piccolo"><a href="{{ route('privacy') }}#assistente" target="_blank" rel="noopener">{{ __('Leggi la privacy') }}</a></p>
    </div>

    @if ($consenso)
        <form method="POST" action="{{ route('admin.assistente-ia.revoca', $tenant) }}" onsubmit="return confirm(@js(__('Revocare il consenso? Max Junior si ferma subito per la tua attività.')))">
            @csrf
            <button class="btn btn-danger">{{ __('Revoca il consenso') }}</button>
        </form>
    @elseif ($puoAccettare)
        <form method="POST" action="{{ route('admin.assistente-ia.accetta', $tenant) }}" class="cs-box">
            @csrf
            <label for="nome_titolare" style="font-weight:600">{{ __('Il tuo nome e cognome (titolare o legale rappresentante)') }}</label>
            <input type="text" id="nome_titolare" name="nome_titolare" value="{{ old('nome_titolare', auth()->user()->name) }}" required minlength="3" maxlength="120" autocomplete="name">
            <label class="cs-spunta">
                <input type="checkbox" name="accetto" value="1" required>
                <span>{{ $parti['spunta'] }}</span>
            </label>
            <button class="btn btn-primary">{{ __('Attiva Max Junior') }}</button>
        </form>
    @else
        <div class="cs-stato cs-no">
            🔒 {{ __('Il consenso lo dà solo il titolare dell\'attività, dal suo account.') }}
            @if (auth()->user()->getAttribute('is_super_admin'))
                <br><span class="cs-piccolo">{{ __('Questa non è una delle tue attività: tu puoi solo revocare il consenso, non darlo al posto del cliente.') }}</span>
            @endif
        </div>
    @endif
</div>
@endsection
