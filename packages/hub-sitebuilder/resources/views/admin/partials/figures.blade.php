{{-- Galleria delle figure pronte: un tocco e cambia quella in alto. I pulsanti usano form="f-art" (modulo fuori da quello principale). --}}
<div class="box">
    <p>{!! __('<b>🎨 La figura in alto</b> · l\'abbiamo scelta in base a cosa fai, coi tuoi colori. Cambiala quando vuoi, è gratis.') !!}</p>
    <details>
        <summary class="btn alt" style="list-style:none;text-align:center">{{ __('Scegli un\'altra figura') }}</summary>
        <div class="figs">
            @foreach (\M35\HubSitebuilder\Services\SiteArtLibrary::all() as $figKey => $figLabel)
                <button type="submit" form="f-art" name="figura" value="{{ $figKey }}"><img src="{{ route('admin.sitebuilder.figure', [$tenant, ...explode('/', $figKey)]) }}" alt="" loading="lazy">{{ $figLabel }}</button>
            @endforeach
        </div>
    </details>
</div>
