@extends('layouts.admin')

@section('title', $promo->title)

@section('content')
@php
    $previewUrl = route('admin.promos.preview', [$tenant, $promo]);
    $statusLabel = $promo->isPublished() ? 'Pubblicata' : 'Bozza';
    $statusColor = $promo->isPublished() ? '#2e7d32' : '#e65100';
    $ownSiteTicket = $promo->isPublished() && ! $tenant->hasAutoSiteSync()
        ? $tenant->tickets()->where('context_type', 'site-integration')->where('context_id', $promo->id)->latest()->first()
        : null;
@endphp

@error('moderation')
    <div class="alert" style="background:#fdecea;color:#b71c1c">{{ $message }}</div>
@enderror

<div class="card" style="margin-bottom:20px">
    <div style="display:flex;flex-wrap:wrap;justify-content:space-between;align-items:flex-start;gap:16px">
        <div>
            <h1 style="margin:0 0 8px">{{ $promo->title }}</h1>
            <p style="color:#666;margin:0">{{ $tenant->name }}</p>
            <span style="display:inline-block;margin-top:10px;padding:6px 12px;border-radius:999px;font-size:13px;font-weight:600;background:{{ $statusColor }}20;color:{{ $statusColor }}">
                {{ $statusLabel }}
            </span>
            @if ($promo->importedFromLabel())
                <span style="font-size:13px;color:#1877F2;margin-left:8px;font-weight:600">· {{ $promo->importedFromLabel() }}</span>
                @if ($promo->sourceUrl())<a href="{{ $promo->sourceUrl() }}" target="_blank" rel="noopener" style="font-size:13px;margin-left:6px">{{ __('Vedi il post originale ↗') }}</a>@endif
            @endif
            @if ($promo->always_active)
                <span style="font-size:13px;color:#888;margin-left:8px">{{ __('· Sempre attiva') }}</span>
            @elseif ($promo->ends_at)
                <span style="font-size:13px;color:#888;margin-left:8px">{{ __('· Scade :primo', ['primo' => $promo->ends_at->format('d/m/Y H:i')]) }}</span>
            @endif
        </div>
        <div style="display:flex;flex-wrap:wrap;gap:10px">
            @if ($promo->isDraft() && $tenant->isGuestPending())
                <a class="btn" href="{{ route('guest.claim', ['promo' => $promo->id]) }}">{{ __('Pubblica') }}</a>
            @elseif ($promo->isDraft())
                <form method="POST" action="{{ route('admin.promos.publish', [$tenant, $promo]) }}" data-conferma="{{ \App\Support\PayPerUse::conferma($tenant, 'promo', $promo->id) }}">
                    @csrf
                    <button type="submit" class="btn">{{ $promo->isImported() ? __('Approva e pubblica') : __('Pubblica su :nome', ['nome' => $tenant->name]) }}</button>
                </form>
            @elseif ($tenant->hasAutoSiteSync())
                <form method="POST" action="{{ route('admin.promos.publish', [$tenant, $promo]) }}" data-conferma="{{ \App\Support\PayPerUse::conferma($tenant, 'promo', $promo->id) }}">
                    @csrf
                    <button type="submit" class="btn btn-secondary">{{ __('Aggiorna il sito') }}</button>
                </form>
            @endif
            <a class="btn btn-secondary" href="{{ route('admin.promos.edit', [$tenant, $promo]) }}">{{ __('Modifica') }}</a>
            <a class="btn btn-secondary" href="{{ $previewUrl }}" target="_blank">{{ __('Anteprima a schermo intero') }}</a>
            <form method="POST" action="{{ route('admin.promos.destroy', [$tenant, $promo]) }}" onsubmit="return confirm('Eliminare questa promo?');">
                @csrf
                @method('DELETE')
                <button type="submit" class="btn btn-danger">{{ __('Elimina') }}</button>
            </form>
        </div>
    </div>
</div>

{{-- Collaudo 19/12/2026: chi ha il sito fatto con l'IA vede già la promo sul suo sito: niente domanda «Non ho un sito» --}}
@if ($promo->isPublished() && ! $tenant->hasAutoSiteSync() && ! $tenant->generatedSite?->isLive())
    <div class="card" style="margin-bottom:20px">
        <h3 style="margin:0 0 8px;font-size:1rem">{{ __('🌐 Vuoi questa promo anche sul tuo sito web?') }}</h3>
        @if ($ownSiteTicket && ! $ownSiteTicket->isAnswered())
            <p style="color:#666;font-size:14px;margin:0">{{ __('Richiesta già inviata il :primo — ti rispondiamo entro 24 ore.', ['primo' => $ownSiteTicket->created_at->format('d/m/Y')]) }}</p>
        @elseif ($ownSiteTicket && $ownSiteTicket->isAnswered())
            <p style="color:#2e7d32;font-size:14px;margin:0 0 10px">{{ __('Risposta ricevuta: :primo', ['primo' => $ownSiteTicket->response]) }}</p>
        @else
            <p style="color:#666;font-size:14px;margin:0 0 14px">{{ __('Qui su :primo è già pubblicata. Se vuoi mostrarla anche sul tuo sito personale, dicci come procedere.', ['primo' => $tenant->name]) }}</p>
            <div style="display:flex;flex-wrap:wrap;gap:10px">
                <form method="POST" action="{{ route('admin.tickets.store', $tenant) }}">
                    @csrf
                    <input type="hidden" name="context_type" value="site-integration">
                    <input type="hidden" name="context_id" value="{{ $promo->id }}">
                    <input type="hidden" name="context_label" value="Promo: {{ $promo->title }}">
                    <input type="hidden" name="message" value="Ho già un sito web e vorrei integrare la promo «{{ $promo->title }}». Contattatemi per procedere.">
                    <button type="submit" class="btn btn-secondary">{{ __('Ho già un sito — chiedi a Max di integrarla') }}</button>
                </form>
                <a class="btn btn-secondary" href="{{ route('admin.sitebuilder.show', $tenant) }}">{{ __('Non ho un sito — crealo con Max') }}</a>
            </div>
        @endif
    </div>
@endif

<div class="admin-grid">
    <div class="card">
        <h2 style="margin:0 0 12px;font-size:1.1rem">{{ __('Anteprima cliente') }}</h2>
        <p style="color:#666;font-size:14px;margin:0 0 16px">{!! __('Così vedrà la promo su hub-core. Su WordPress comparirà nelle card dopo <strong>Pubblica</strong>.') !!}</p>
        <iframe src="{{ $previewUrl }}" title="{{ __('Anteprima promo') }}" class="preview-frame"></iframe>
    </div>

    <div class="card">
        <h2 style="margin:0 0 16px;font-size:1.1rem">{{ __('Contenuto') }}</h2>
        @if ($promo->imageUrl())
            <img src="{{ $promo->imageUrl() }}" alt="" style="max-width:100%;border-radius:8px;margin-bottom:8px">
            <details style="margin-bottom:16px">
                <summary style="cursor:pointer;color:#666;font-size:13px">{{ __('Il volantino non ti convince? Scrivi a Max') }}</summary>
                <form method="POST" action="{{ route('admin.tickets.store', $tenant) }}" style="margin-top:10px">
                    @csrf
                    <input type="hidden" name="context_type" value="promo">
                    <input type="hidden" name="context_id" value="{{ $promo->id }}">
                    <input type="hidden" name="context_label" value="Promo: {{ $promo->title }}">
                    <textarea name="message" rows="3" maxlength="2000" required placeholder="{{ __('Cosa vorresti cambiare?') }}" style="width:100%;padding:10px;border:1px solid #e2e8f0;border-radius:8px;font-family:inherit"></textarea>
                    <button type="submit" class="btn btn-secondary" style="margin-top:8px">{{ __('Invia a Max — risposta entro 24 ore') }}</button>
                </form>
            </details>
        @endif

        @if ($promo->flyerSvgPath())
            <div style="background:#f6f7fb;border-radius:12px;padding:16px;margin-bottom:16px">
                <h3 style="font-size:.95rem;margin:0 0 8px">{{ __('🎬 Video per Instagram/WhatsApp') }}</h3>
                @error('video')<p style="color:#c62828;font-size:13px;margin:0 0 10px">{{ $message }}</p>@enderror
                @if ($promo->variantUrl('video'))
                    <img src="{{ $promo->variantUrl('video') }}" alt="{{ __('Video promo') }}" style="max-width:280px;border-radius:8px;display:block;margin-bottom:10px">
                    <p style="color:#666;font-size:13px;margin:0 0 10px">{{ __('Questo video è già quello mostrato al posto del volantino statico sulla pagina pubblica.') }}</p>
                    <a href="{{ $promo->variantUrl('video') }}" download class="btn btn-secondary" style="margin-right:8px">{{ __('Scarica') }}</a>
                @else
                    <p style="color:#666;font-size:13px;margin:0 0 10px">{{ __('Nessun video creato (il server potrebbe non supportarlo, oppure non è ancora stato generato) — la promo mostra il volantino statico.') }}</p>
                @endif
                <form method="POST" action="{{ route('admin.promos.generate-video', [$tenant, $promo]) }}" style="display:inline">
                    @csrf
                    <button type="submit" class="btn btn-secondary">{{ $promo->variantUrl('video') ? __('Rigenera video') : __('Genera video') }}</button>
                </form>
            </div>

            <div style="background:#f6f7fb;border-radius:12px;padding:16px;margin-bottom:16px">
                <h3 style="font-size:.95rem;margin:0 0 8px">{{ __('🖼️ Pack immagini per i social') }}</h3>
                @error('image_pack')<p style="color:#c62828;font-size:13px;margin:0 0 10px">{{ $message }}</p>@enderror
                @if ($promo->image_variants['pack'] ?? null)
                    <div style="display:flex;flex-wrap:wrap;gap:12px;margin-bottom:10px">
                        @foreach ($promo->image_variants['pack'] as $item)
                            <div style="text-align:center">
                                <img src="{{ \Illuminate\Support\Facades\Storage::disk('public')->url($item['path']) }}" alt="{{ $item['label'] }}" style="max-width:120px;border-radius:8px;display:block;margin-bottom:4px">
                                <a href="{{ \Illuminate\Support\Facades\Storage::disk('public')->url($item['path']) }}" download style="font-size:12px">{{ $item['label'] }}</a>
                            </div>
                        @endforeach
                    </div>
                @else
                    <p style="color:#666;font-size:13px;margin:0 0 10px">{{ __('Se preferisci delle immagini statiche invece del video (quadrata per il feed, verticale per le storie), crea qui il pack pronto da postare.') }}</p>
                @endif
                <form method="POST" action="{{ route('admin.promos.generate-image-pack', [$tenant, $promo]) }}" style="display:inline">
                    @csrf
                    <button type="submit" class="btn btn-secondary">{{ ($promo->image_variants['pack'] ?? null) ? __('Rigenera pack immagini') : __('Crea pack immagini') }}</button>
                </form>
            </div>
        @endif
        <p style="color:#444;line-height:1.6">{{ $promo->description }}</p>

        @if ($promo->offers)
            <h3 style="font-size:1rem;margin:20px 0 10px">{{ __('Offerte') }}</h3>
            <ul style="padding-left:18px;line-height:1.7">
                @foreach ($promo->offers as $offer)
                    <li>
                        <strong>{{ $offer['name'] ?? '' }}</strong>
                        @if (!empty($offer['price'])) — {{ $offer['price'] }} @endif
                        @if (!empty($offer['detail']))<br><span style="color:#666;font-size:14px">{{ $offer['detail'] }}</span>@endif
                    </li>
                @endforeach
            </ul>
        @endif

        @if ($promo->isPublished())
            <p style="margin-top:20px;font-size:14px">{!! __('<a href=":primo" target="_blank">Apri pagina pubblica →</a>', ['primo' => e($promo->publicUrl())]) !!}</p>
        @else
            <p style="margin-top:20px;font-size:14px;color:#e65100;background:#fff3e0;padding:12px;border-radius:8px">{!! __('In bozza: non visibile su :primo finché non clicchi <strong>Pubblica</strong>.', ['primo' => e($tenant->website ? preg_replace('#^https?://#', '', $tenant->website) : $tenant->name)]) !!}</p>
        @endif
    </div>
</div>

@if (auth()->user()->isSuperAdmin())
    <div class="card" style="margin-top:20px">
        <details>
            <summary style="cursor:pointer;font-weight:700">{{ __('🔍 Dati diagnostici (solo super admin)') }}</summary>
            <div style="margin-top:14px;font-size:13px;color:#444;line-height:1.7">
                <p>{!! __('<strong>Creata:</strong> :primo · <strong>Ultima modifica:</strong> :secondo', ['primo' => e($promo->created_at->format('d/m/Y H:i:s')), 'secondo' => e($promo->updated_at->format('d/m/Y H:i:s'))]) !!}</p>
                <p>{!! __('<strong>Slug:</strong> :primo · <strong>Immagine:</strong> :secondo', ['primo' => e($promo->slug), 'secondo' => e($promo->image_path)]) !!}</p>
                <p><strong>{{ __('Origine (promo_source):') }}</strong> {{ $promo->ai_metadata['promo_source'] ?? 'n/d' }}
                    @if (!empty($promo->ai_metadata['generated_without_ai'])) · <span style="color:#c62828">{{ __('generata senza IA (fallback)') }}</span>@endif
                    @if (!empty($promo->ai_metadata['gemini_error'])) · <span style="color:#c62828">{{ __('errore Gemini: :primo', ['primo' => $promo->ai_metadata['gemini_error']]) }}</span>@endif
                </p>
                <p>{!! __('<strong>Hashtag:</strong> :primo', ['primo' => e(implode(' ', $promo->ai_metadata['hashtags'] ?? []) ?: 'n/d')]) !!}</p>
                <p>{!! __('<strong>Offers (grezzo):</strong>') !!}</p>
                <pre style="background:#f6f7fb;padding:10px;border-radius:8px;overflow:auto;font-size:12px">{{ json_encode($promo->offers, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) }}</pre>
                <p>{!! __('<strong>ai_metadata (grezzo):</strong>') !!}</p>
                <pre style="background:#f6f7fb;padding:10px;border-radius:8px;overflow:auto;font-size:12px">{{ json_encode($promo->ai_metadata, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) }}</pre>
                <p>{!! __('<strong>image_variants (grezzo):</strong>') !!}</p>
                <pre style="background:#f6f7fb;padding:10px;border-radius:8px;overflow:auto;font-size:12px">{{ json_encode($promo->image_variants, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) }}</pre>
            </div>
        </details>
    </div>
@endif

{{-- Codice per siti WordPress esterni: serve a Max o al tecnico, non al cliente --}}
@if (auth()->user()?->isSuperAdmin() || $tenant->hasAutoSiteSync())
<div class="card" style="margin-top:20px">
    <h3>{{ __('Integrazione WordPress') }}</h3>
    <p style="font-size:14px;color:#666">{{ __('Popup footer:') }}</p>
    <pre style="background:#1a1a2e;color:#fff;padding:12px;border-radius:8px;overflow:auto;font-size:13px">&lt;script src="{{ route('embed.script', ['tenantSlug' => $tenant->slug]) }}" defer&gt;&lt;/script&gt;</pre>
    <p style="font-size:14px;color:#666;margin-top:16px">{!! __('API sync: <code>:primo</code>', ['primo' => e(route('api.promos.index', ['tenantSlug' => $tenant->slug]))]) !!}</p>
</div>
@endif
@endsection
