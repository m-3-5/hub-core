<article class="svc-card">
    <a href="{{ route('admin.'.$kind['route'].'.show', [$tenant, $service]) }}" class="svc-card__media">
        @if ($service->coverImageUrl())
            <img src="{{ $service->coverImageUrl() }}" alt="{{ $service->title }}">
        @else
            <div class="svc-card__placeholder" aria-hidden="true">
                <svg width="36" height="36" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5">
                    <path d="M3 7a2 2 0 0 1 2-2h2l1.5-2h7L17 5h2a2 2 0 0 1 2 2v10a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V7Z"/>
                    <circle cx="12" cy="13" r="3.5"/>
                </svg>
                <span>{{ __('Nessuna foto') }}</span>
            </div>
        @endif
    </a>
    <div class="svc-card__body">
        <span class="svc-badge {{ $service->published_to_site ? 'svc-badge--live' : 'svc-badge--off' }}">
            {{ $service->published_to_site ? __('● Pubblicato (inm35.it + :sito)', ['sito' => $tenant->website ? preg_replace('#^https?://#', '', $tenant->website) : __('sito')]) : __('Non pubblicato') }}
        </span>
        <h3><a href="{{ route('admin.'.$kind['route'].'.show', [$tenant, $service]) }}">{{ $service->title }}</a></h3>
        <p class="svc-card__price">{{ $service->amountEuros() }} €@unless ($service->payment_url) <span class="svc-badge svc-badge--off" title="{{ __('Senza pagamento online: i clienti chiedono info') }}">{{ __('Vetrina') }}</span>@endunless</p>

        <div class="svc-card__actions">
            <a href="{{ route('admin.'.$kind['route'].'.edit', [$tenant, $service]) }}" class="svc-btn" title="{{ __('Modifica') }}">{{ __('✎ Modifica') }}</a>

            <form method="POST" action="{{ route('admin.'.$kind['route'].'.publish', [$tenant, $service]) }}" class="svc-inline">
                @csrf
                <button type="submit" class="svc-btn" title="{{ $service->published_to_site ? __('Nascondi dal sito') : __('Pubblica sul sito') }}">
                    {{ $service->published_to_site ? __('◎ Nascondi') : __('◉ Pubblica') }}
                </button>
            </form>

            @php $clientLink = $service->payment_url ?: route('services.public.show', [$tenant, $service]); @endphp
            <button type="button" class="svc-btn" title="{{ __('Copia link cliente') }}"
                    onclick="navigator.clipboard.writeText('{{ $clientLink }}');this.textContent='✓ Copiato!';setTimeout(()=>this.textContent='🔗 Link cliente',1500)">
                🔗 Link cliente
            </button>

            <form method="POST" action="{{ route('admin.'.$kind['route'].'.destroy', [$tenant, $service]) }}"
                  onsubmit="return confirm({{ \Illuminate\Support\Js::from(__('Archiviare questo :primo?', ['primo' => $kind['singular']])) }})" class="svc-inline">
                @csrf
                @method('DELETE')
                <button type="submit" class="svc-btn svc-btn--danger" title="{{ __('Elimina') }}">{{ __('🗑 Elimina') }}</button>
            </form>
        </div>
    </div>
</article>
