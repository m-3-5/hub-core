@extends('layouts.admin')

@section('title', $service->title)

@section('content')
<div class="card">
    @if (session('status'))
        <p class="alert">{{ session('status') }}</p>
    @endif
    @error('stripe')
        <p class="error">{{ $message }}</p>
    @enderror

    <div style="display:flex;justify-content:space-between;align-items:flex-start;gap:16px;flex-wrap:wrap;margin-bottom:20px">
        <div>
            <h1 style="margin:0 0 6px">{{ $service->title }}</h1>
            <p style="margin:0;color:#666">{{ __(':primo € · Stripe Payment Link', ['primo' => $service->amountEuros()]) }}</p>
        </div>
        <div style="display:flex;gap:8px;flex-wrap:wrap">
            <a href="{{ route('admin.'.$kind['route'].'.edit', [$tenant, $service]) }}" class="btn btn-secondary">{{ __('Modifica') }}</a>
            <form method="POST" action="{{ route('admin.'.$kind['route'].'.refresh-payment-methods', [$tenant, $service]) }}" style="display:inline">
                @csrf
                <button type="submit" class="btn btn-secondary">{{ __('Rigenera link') }}</button>
            </form>
        </div>
    </div>

    @if ($service->coverImageUrl())
        <img src="{{ $service->coverImageUrl() }}" alt="{{ $service->title }}"
             style="width:100%;max-width:420px;aspect-ratio:4/3;object-fit:cover;border-radius:12px;margin-bottom:20px;display:block">
    @else
        <div style="width:100%;max-width:420px;aspect-ratio:4/3;border-radius:12px;margin-bottom:20px;background:linear-gradient(135deg,#fdf2f8,#fff);display:flex;flex-direction:column;align-items:center;justify-content:center;gap:6px;color:#b8879e">
            <svg width="40" height="40" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5">
                <path d="M3 7a2 2 0 0 1 2-2h2l1.5-2h7L17 5h2a2 2 0 0 1 2 2v10a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V7Z"/>
                <circle cx="12" cy="13" r="3.5"/>
            </svg>
            <span style="font-size:.85rem">{{ __('Nessuna foto') }}</span>
        </div>
    @endif

    @if ($service->description)
        <p style="line-height:1.5">{{ $service->description }}</p>
    @endif

    @if (! $service->payment_url)
    <div style="background:#f6f7fb;border-radius:12px;padding:20px;margin:24px 0">
        <p style="margin:0 0 12px;font-weight:600">{{ __('In vetrina: i clienti vedono «Chiedi info»:primo.', ['primo' => \M35\HubPayments\Support\TenantBankTransfer::isSet($tenant) ? __(' e il bonifico') : '']) }}</p>
        <a class="btn" href="{{ route('admin.payout.setup', $tenant) }}">{{ __('💳 Ricevi pagamenti online') }}</a>
    </div>
    @else
    <div style="background:#f6f7fb;border-radius:12px;padding:20px;margin:24px 0">
        <label style="font-size:.85rem;color:#666">{{ __('Link da inviare al cliente') }}</label>
        <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;margin-top:8px">
            <input type="text" readonly value="{{ $service->payment_url }}" id="payment-url"
                   style="flex:1;min-width:200px;padding:12px;border:1px solid #ddd;border-radius:8px;font-size:.95rem">
            <button type="button" class="btn" onclick="navigator.clipboard.writeText(document.getElementById('payment-url').value);this.textContent='Copiato!'">{{ __('Copia link') }}</button>
            @if (($tenant->settings['whatsapp'] ?? null))
                <a class="btn btn-secondary" target="_blank" rel="noopener"
                   href="https://wa.me/{{ $tenant->settings['whatsapp'] }}?text={{ rawurlencode(__('Ciao! Ecco il link per il servizio «:titolo»: :link', ['titolo' => $service->title, 'link' => $service->payment_url])) }}">WhatsApp</a>
            @endif
        </div>
        <p style="margin:12px 0 0;font-size:.85rem;color:#666">{{ __('Il cliente può pagare con carta o con gli altri metodi attivi sul vostro Stripe (Klarna, Scalapay, ecc.).') }}</p>
    </div>
    @endif

    @if ($service->published_to_site)
        <div style="background:#f6f7fb;border-radius:12px;padding:20px;margin:24px 0">
            <label style="font-size:.85rem;color:#666">{{ __('Pubblicato sul sito') }}</label>
            <p style="margin:8px 0 12px;font-size:.9rem;color:#666">{{ $tenant->website ? __('Visibile su inm35.it e sincronizzato automaticamente su :primo (nessuna azione manuale necessaria).', ['primo' => preg_replace('#^https?://#', '', $tenant->website)]) : __('Visibile su inm35.it e sincronizzato automaticamente sul tuo sito (nessuna azione manuale necessaria).') }}</p>
            <div style="display:flex;gap:8px;flex-wrap:wrap">{!! __('<a class="btn btn-secondary" target="_blank" rel="noopener" href=":primo">Vedi pagina pubblica</a> <a class="btn btn-secondary" target="_blank" rel="noopener" href=":secondo">Apri snippet da incollare sul sito</a>', ['primo' => e(route('services.public.show', [$tenant, $service])), 'secondo' => e(route('client.services.iframe', [$tenant, $service]))]) !!}</div>
        </div>
    @endif

    <form method="POST" action="{{ route('admin.'.$kind['route'].'.publish', [$tenant, $service]) }}" style="margin-bottom:20px;display:inline">
        @csrf
        <button type="submit" class="btn btn-secondary">
            {{ $service->published_to_site ? __('Nascondi dal sito') : __('Pubblica sul sito') }}
        </button>
    </form>

    <form method="POST" action="{{ route('admin.'.$kind['route'].'.destroy', [$tenant, $service]) }}"
          onsubmit="return confirm({{ \Illuminate\Support\Js::from(__('Archiviare questo :primo e disattivare il link Stripe?', ['primo' => $kind['singular']])) }})" style="display:inline;margin-left:8px">
        @csrf
        @method('DELETE')
        <button type="submit" class="btn btn-danger">{{ __('Elimina') }}</button>
    </form>

    <p style="margin-top:24px">{!! __('<a href=":primo">← Torna a :secondo</a>', ['primo' => e(route('admin.'.$kind['route'].'.index', $tenant)), 'secondo' => e(strtolower($kind['plural']))]) !!}</p>
</div>
@endsection
