{{--
    «Crea con Max Junior» (Max 19/12/2026). Usato nella finestra e nella pagina Aiuto.
    attivo (consenso + token) → solo Max Junior; finiti → Max automatico + messaggi a Max; spento → attiva Max Junior (spunta).
    Variabili: $tenant, $mj = MaxJuniorStato::per($tenant), $titolare (bool)
--}}
@php $mjTipi = ['promo' => '📣 '.__('Promo'), 'sito' => '🌐 '.__('Sito'), 'annuncio' => '📋 '.__('Annuncio'), 'altro' => '✨ '.__('Altro')]; @endphp
<div class="mjb">
    <div class="mjb__top">
        <img src="{{ asset('images/max-junior/max-junior-idle.jpg') }}" alt="" width="56" height="56" onerror="this.remove()">
        <div>
            <b>{{ in_array($mj['stato'], ['finiti', 'assente'], true) ? __('Max automatico') : __('Max Junior') }}</b>
            <span class="mjb__st mjb__st--{{ $mj['stato'] }}">
                @if ($mj['stato'] === 'attivo' && ! empty($mj['suo'])) ● {{ __('Il tuo assistente è collegato') }}
                @elseif ($mj['stato'] === 'attivo') ● {{ __('Attivo · :n token', ['n' => $mj['token']]) }}
                @elseif ($mj['stato'] === 'finiti') ● {{ __('Token di Max Junior finiti') }}
                @elseif ($mj['stato'] === 'assente') ● {{ __('Max Junior adesso non è collegato: risponde Max automatico') }}
                @else ○ {{ __('Non attivo') }}
                @endif
            </span>
        </div>
    </div>

    @if ($mj['stato'] === 'spento')
        <p>{{ __('Max Junior è il tuo assistente IA: gli dici cosa ti serve, prepara la bozza, tu la approvi prima che vada online. Per lavorare ha bisogno del tuo consenso.') }}</p>
        <ul class="mjb__li">
            <li>{{ __('Legge solo i dati della tua attività che servono per il lavoro.') }}</li>
            <li>{{ __('Niente va online senza il tuo sì.') }}</li>
            <li>{{ __('Puoi spegnerlo quando vuoi.') }}</li>
        </ul>
        @if ($titolare)
            <form method="POST" action="{{ route('admin.assistente-ia.accetta', $tenant) }}" class="mjb__form">
                @csrf
                <label>{{ __('Il tuo nome e cognome') }}<input type="text" name="nome_titolare" minlength="3" maxlength="120" required autocomplete="name"></label>
                <label class="mjb__check"><input type="checkbox" name="accetto" value="1" required> {{ __('Ho letto e do il consenso a Max Junior per questa attività.') }} <a href="{{ route('admin.assistente-ia.show', $tenant) }}" target="_blank">{{ __('Leggi tutto') }}</a></label>
                <button class="btn btn-primary mjb__go">✨ {{ __('Attiva Max Junior') }}</button>
            </form>
        @endif
        <p class="mjb__small">{{ __('Intanto puoi fare da solo con Max automatico:') }}</p>
    @elseif ($mj['stato'] === 'attivo')
        <p>{{ __('Dimmi cosa ti serve: preparo la bozza e te la mostro. Va online solo se la approvi tu.') }}</p>
    @else
        <p>{{ __('I token di Max Junior sono finiti: niente è stato tolto da quello che è online. Puoi fare da solo con Max automatico, oppure scrivere a Max: risponde una persona.') }}</p>
    @endif

    @if ($titolare && $mj['stato'] !== 'spento')
        <form method="POST" action="{{ route('admin.aiuto.richiesta', $tenant) }}" class="mjb__form">
            @csrf
            <div class="mjb__chips" role="radiogroup" aria-label="{{ __('Cosa vuoi creare?') }}">
                @foreach ($mjTipi as $k => $l)<label><input type="radio" name="tipo" value="{{ $k }}" @checked($loop->first) required><span>{{ $l }}</span></label>@endforeach
            </div>
            <label>{{ $mj['stato'] === 'attivo' ? __('Cosa deve preparare Max Junior?') : __('Cosa ti serve? Lo leggerà Max') }}
                <textarea name="testo" rows="3" minlength="5" maxlength="2000" required placeholder="{{ __('Es.: una promo per il pane di grano duro a 3 € al chilo, solo questa settimana') }}"></textarea>
            </label>
            <button class="btn btn-primary mjb__go">{{ $mj['stato'] === 'attivo' ? '✨ '.__('Chiedi a Max Junior') : '✉️ '.__('Manda a Max') }}</button>
            @if ($mj['stato'] === 'attivo')<p class="mjb__small">{{ __('I token si scalano solo quando la bozza è pronta, mai oltre il tuo saldo.') }}</p>@endif
        </form>
    @endif

    @if ($mj['stato'] !== 'attivo')
        <div class="mjb__auto">
            <a href="{{ route('admin.wizard.show', [$tenant, 'promo']) }}">📣 {{ __('Crea una promo da solo') }}</a>
            <a href="{{ route('admin.sitebuilder.show', $tenant) }}">🌐 {{ __('Crea il sito con l\'IA') }}</a>
            @if ($mj['stato'] === 'finiti')<a href="{{ route('admin.credit.show', $tenant) }}">🪙 {{ __('Vedi i token') }}</a>@endif
        </div>
    @endif
</div>
