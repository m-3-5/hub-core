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
    // Max Junior (l'assistente di Muse) lavora sui dati dell'attività SOLO col consenso del titolare: lo stato si vede sempre
    $mjAttivo = \App\Models\Operatore\OperatoreConsenso::valido($tenant->id) !== null;
@endphp
<section class="mjh" aria-label="Max Junior">
    <div class="mjh__band">
        <span class="mjh__ava">@include('partials.max-junior-avatar', ['size' => 80])</span>
        <p class="mjh__bubble">
            @if ($nome !== '')<small>{{ __('Ciao :nome!', ['nome' => $nome]) }}</small>@endif
            <b>{{ $frase }}</b>
        </p>
    </div>
    <div class="mjh__nums">
        <a href="{{ route('admin.customer-tickets.index', $tenant) }}" class="{{ ($overview['messages_new'] ?? 0) > 0 ? 'is-hot' : '' }}"><b>{{ (int) ($overview['messages_new'] ?? 0) }}</b><span>{{ __('messaggi nuovi') }}</span></a>
        <a href="{{ route('admin.promos.index', $tenant) }}"><b>{{ (int) ($overview['promos_active'] ?? 0) }}</b><span>{{ __('promo attive') }}</span></a>
        <div><b>{{ $terzo[0] }}</b><span>{{ $terzo[1] }}</span></div>
    </div>
    <a class="mjh__stato {{ $mjAttivo ? 'is-on' : '' }}" href="{{ route('admin.assistente-ia.show', $tenant) }}">
        @if ($mjAttivo)
            <i aria-hidden="true"></i> {{ __('Max Junior è attivo: prepara bozze, tu approvi prima che vadano online.') }} <u>{{ __('Gestisci o revoca') }}</u>
        @else
            <i aria-hidden="true"></i> {{ __('Max Junior non è attivo: non legge i tuoi dati.') }} <u>{{ __('Attivalo') }}</u>
        @endif
    </a>
</section>
