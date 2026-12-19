{{-- Riquadro grande in cima alla home dell'app: «Sito web a 1 €» (o «Il tuo sito» se c'è già).
     $siteUrl: dove porta; $hasSite: il sito esiste già; $launchEur: prezzo di partenza. --}}
<a class="ah-hero" href="{{ $siteUrl }}">
    <span class="ah-hero__ic">@include('layouts.partials.icon', ['name' => 'globe', 'size' => 30])</span>
    <span class="ah-hero__t">
        @if ($hasSite)
            <b>{{ __('Il tuo sito') }}</b>
            <small>{{ __('Modificalo quando vuoi') }}</small>
        @else
            <b>{{ __('Sito web a :prezzo €', ['prezzo' => $launchEur]) }}</b>
            <small>{{ __('Pronto subito, lo scrive l\'IA') }}</small>
        @endif
    </span>
    <span class="ah-hero__go">{{ $hasSite ? __('Apri') : __('Crealo') }} @include('layouts.partials.icon', ['name' => 'arrow', 'size' => 18])</span>
</a>
@unless ($hasSite)
    {{-- Le due strade spiegate in una riga (segnalazione di Max Junior, Max 19/12/2026) --}}
    <div class="ah-paths">
        <p>{!! __('<b>Sito a 1 € con Max Junior</b>: ti fa domande, prepara il sito in bozza, tu approvi prima della pubblicazione.') !!}</p>
        <a href="{{ isset($tenant) && $tenant instanceof \App\Models\Tenant ? route('admin.sito-noi.show', $tenant) : route('appuntamento.show') }}">{!! __('<b>Te lo facciamo noi</b>: Max di M 3.5 costruisce il tuo sito su inm35.it entro 3-5 giorni lavorativi dai materiali completi. Spazio, mantenimento e assistenza di base compresi. Dominio personale escluso.') !!} <u>{{ __('Scopri') }}</u></a>
    </div>
@endunless
