@extends('layouts.admin')

@section('title', __('Nuova promo — :nome', ['nome' => $tenant->name]))

@section('content')
<div class="card">
    <h1>{{ __('Nuova promo — :primo', ['primo' => $tenant->name]) }}</h1>

    @if ($promoQuota['remaining'] <= 0)
        <p class="ui-note">{{ __('Promo del mese finite.') }} @include('layouts.partials.costs-link')</p>
    @endif

    <form method="POST" action="{{ route('admin.promos.store', $tenant) }}" enctype="multipart/form-data" id="promo-form">
        @csrf

        <input type="hidden" name="visual_tier" value="base">

        <fieldset style="border:0;padding:0;margin:0 0 24px" id="panel-base">
            <legend style="font-weight:700;margin-bottom:12px">{{ __('Immagine della promo') }}</legend>
            <input type="hidden" name="promo_source" value="upload" id="promo_source">
            <label for="image">{{ __('Carica il volantino / immagine promo') }}</label>
            <input type="file" name="image" id="image" accept="image/*" required>
        </fieldset>

        <label style="display:flex;align-items:center;gap:8px;font-weight:normal;margin-bottom:12px">
            <input type="checkbox" name="always_active" value="1" checked id="always_active">
            {{ __('Promo sempre attiva (senza data di scadenza)') }}
        </label>

        <div id="date-fields" style="display:none;grid-template-columns:1fr 1fr;gap:16px;margin-bottom:16px">
            <div>
                <label for="starts_at">{{ __('Inizio') }}</label>
                <input type="datetime-local" name="starts_at" id="starts_at"
                    style="width:100%;padding:10px;border:1px solid #ddd;border-radius:8px">
            </div>
            <div>
                <label for="ends_at">{{ __('Scadenza') }}</label>
                <input type="datetime-local" name="ends_at" id="ends_at"
                    style="width:100%;padding:10px;border:1px solid #ddd;border-radius:8px">
            </div>
        </div>

        <label style="display:flex;align-items:center;gap:8px;font-weight:normal;margin-bottom:24px">
            <input type="checkbox" name="skip_ai" value="1">
            {{ __('Crea senza IA sui testi (solo immagine + testi predefiniti)') }}
        </label>

        @error('visual_tier')<p class="error" style="color:#c62828;margin-bottom:12px">{{ $message }}</p>@enderror
        @error('promo_source')<p class="error" style="color:#c62828;margin-bottom:12px">{{ $message }}</p>@enderror
        @error('image')<p class="error" style="color:#c62828;margin-bottom:12px">{{ $message }}</p>@enderror
        @error('ends_at')<p class="error" style="color:#c62828;margin-bottom:12px">{{ $message }}</p>@enderror

        <button type="submit" class="btn" id="submit-btn">{{ __('Crea bozza e anteprima') }}</button>
        <a href="{{ route('admin.promos.index', $tenant) }}" class="btn btn-secondary" style="margin-left:8px">{{ __('← Tutte le promo') }}</a>
    </form>
</div>

<script>
(function () {
    const submitBtn = document.getElementById('submit-btn');

    const alwaysActive = document.getElementById('always_active');
    const dateFields = document.getElementById('date-fields');
    alwaysActive?.addEventListener('change', function () {
        dateFields.style.display = this.checked ? 'none' : 'grid';
    });

    const form = document.getElementById('promo-form');
    form?.addEventListener('submit', function () {
        if (submitBtn.disabled) return;
        submitBtn.disabled = true;
        submitBtn.style.opacity = '0.6';
        submitBtn.textContent = {{ \Illuminate\Support\Js::from(__('Creazione in corso… (può richiedere qualche secondo)')) }};
    });
})();
</script>
@endsection
