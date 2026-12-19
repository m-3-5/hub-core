{{--
    Fascia in alto nella home dell'app (proposta «C · Max Junior ti guida» con i colori di «A», scelta di Max 19/12/2026):
    Max Junior al PC che saluta, quante cose ci sono da fare e 3 numeri veri.
    Le visite al sito NON ci sono: arrivano solo col contatore senza cookie (pezzo 2).
    Parametri: $tenant, $user, $overview (TenantOverview), $daFare (numero di cose in «Da fare adesso»).
--}}
@php
    $nome = trim(explode(' ', trim((string) ($user->name ?? '')))[0] ?? '');
    $daFare = (int) ($daFare ?? 0);
    $frase = match (true) {
        $daFare === 1 => __('1 cosa da fare oggi'),
        $daFare > 1 => __(':n cose da fare oggi', ['n' => $daFare]),
        default => __('Tutto in ordine. Cosa pubblichiamo oggi?'),
    };
    $terzo = $tenant->type === 'privato'
        ? [(int) ($overview['ads_published'] ?? 0), __('annunci online')]
        : [(int) (($overview['products'] ?? 0) + ($overview['services'] ?? 0)), __('prodotti e servizi')];
    // i prodotti del magazzino contano anche qui, così «da riordinare» e i numeri non si contraddicono
    if ($tenant->type !== 'privato' && ($inMagazzino = \App\Models\ProdottoMagazzino::where('tenant_id', $tenant->id)->count()) > 0) {
        $terzo = [$terzo[0] + $inMagazzino, __('prodotti, servizi e magazzino')];
    }
    // Il percorso in 3 passi: si vede solo il prossimo da fare (segnalazione di Max Junior, 19/12/2026)
    $sitoOnline = (bool) ($tenant->generatedSite?->published_at && ! $tenant->generatedSite->isOffline());
    $passi = [
        [__('Metti online il sito'), $sitoOnline, route('admin.sitebuilder.show', $tenant)],
        [$tenant->type === 'privato' ? __('Pubblica il primo annuncio') : __('Pubblica la prima promo'), $tenant->type === 'privato' ? ($overview['ads_published'] ?? 0) > 0 : ($overview['promos_active'] ?? 0) > 0, $tenant->type === 'privato' ? route('admin.classifieds.index', $tenant) : route('admin.wizard.show', [$tenant, 'promo'])],
        [__('Attiva Max Junior'), null, route('admin.assistente-ia.show', $tenant)],
    ];
    // Max Junior (l'assistente di Muse) lavora sui dati dell'attività SOLO col consenso del titolare: lo stato si vede sempre
    $mjAttivo = \App\Models\Operatore\OperatoreConsenso::valido($tenant->id) !== null;
    $passi[2][1] = $mjAttivo;
    $prossimo = collect($passi)->search(fn ($p) => ! $p[1]);
@endphp
<section class="mjh" aria-label="Max Junior">
    {{-- Tutta la fascia apre la chat di Junior, non solo il tasto sotto (Max 19/12/2026) --}}
    <div class="mjh__band" role="button" tabindex="0" data-junior-apri aria-label="{{ __('Apri la chat di Junior') }}">
        <span class="mjh__ava">@include('partials.max-junior-avatar', ['size' => 80])</span>
        <p class="mjh__bubble">
            @if ($nome !== '')<small>{{ __('Ciao :nome!', ['nome' => $nome]) }}</small>@endif
            <b>{{ $frase }}</b>
            <span class="mjh__chat">💬 {{ __('Tocca per scrivermi') }}</span>
        </p>
    </div>
    {{-- «Crea con Max Junior» (Max 19/12/2026): apre la finestra con consenso, richiesta o Max automatico --}}
    <a class="mjh__crea" href="{{ route('admin.aiuto.show', $tenant) }}" data-mj-crea>✨ {{ __('Crea con Max Junior') }}</a>
    <div class="mjh__nums">
        <a href="{{ route('admin.customer-tickets.index', $tenant) }}" class="{{ ($overview['messages_new'] ?? 0) > 0 ? 'is-hot' : '' }}"><b>{{ (int) ($overview['messages_new'] ?? 0) }}</b><span>{{ __('messaggi nuovi') }}</span></a>
        <a href="{{ route('admin.promos.index', $tenant) }}"><b>{{ (int) ($overview['promos_active'] ?? 0) }}</b><span>{{ __('promo attive') }}</span></a>
        <div><b>{{ $terzo[0] }}</b><span>{{ $terzo[1] }}</span></div>
    </div>
    @if ($prossimo !== false)
        <ol class="mjh__passi" aria-label="{{ __('Il tuo percorso') }}">
            @foreach ($passi as $i => [$testo, $fatto, $url])
                <li class="{{ $fatto ? 'is-done' : ($i === $prossimo ? 'is-next' : '') }}">
                    @if ($i === $prossimo)
                        <a href="{{ $url }}"><i>{{ $i + 1 }}</i><span><small>{{ __('Prossimo passo') }}</small>{{ $testo }}</span><em aria-hidden="true">→</em></a>
                    @else
                        <i>{{ $fatto ? '✓' : $i + 1 }}</i><span>{{ $testo }}</span>
                    @endif
                </li>
            @endforeach
        </ol>
    @endif
    <a class="mjh__stato {{ $mjAttivo ? 'is-on' : '' }}" href="{{ route('admin.assistente-ia.show', $tenant) }}">
        @if ($mjAttivo)
            <i aria-hidden="true"></i> {{ __('Max Junior è attivo: prepara bozze, tu approvi prima che vadano online.') }} <u>{{ __('Gestisci o revoca') }}</u>
        @else
            <i aria-hidden="true"></i> {{ __('Max Junior non è attivo: non legge i tuoi dati.') }} <u>{{ __('Attivalo') }}</u>
        @endif
    </a>
</section>
