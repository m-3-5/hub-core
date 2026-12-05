@extends('layouts.admin')

@section('title', __('Modifica :primo', ['primo' => $kind['singular']]).' — '.$tenant->name)

@section('content')
<div class="card" style="max-width:640px">
    <h1 style="margin:0 0 8px">{{ __('Modifica :primo', ['primo' => $kind['singular']]) }}</h1>
    <p style="margin:0 0 20px;color:#666">{{ __('Aggiorna titolo, descrizione, prezzo e foto. Le modifiche vengono sincronizzate su Stripe.') }}</p>

    @error('stripe')
        <p class="error">{{ $message }}</p>
    @enderror

    @if ($service->coverImageUrl())
        <img src="{{ $service->coverImageUrl() }}" alt="{{ $service->title }}"
             style="width:100%;max-width:280px;aspect-ratio:4/3;object-fit:cover;border-radius:12px;margin-bottom:16px;display:block">
    @else
        <div style="width:100%;max-width:280px;aspect-ratio:4/3;border-radius:12px;margin-bottom:16px;background:linear-gradient(135deg,#fdf2f8,#fff);display:flex;flex-direction:column;align-items:center;justify-content:center;gap:6px;color:#b8879e">
            <svg width="36" height="36" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5">
                <path d="M3 7a2 2 0 0 1 2-2h2l1.5-2h7L17 5h2a2 2 0 0 1 2 2v10a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V7Z"/>
                <circle cx="12" cy="13" r="3.5"/>
            </svg>
            <span style="font-size:.8rem">{{ __('Nessuna foto — verrà usata quella di default') }}</span>
        </div>
    @endif

    <form method="POST" action="{{ route('admin.'.$kind['route'].'.update', [$tenant, $service]) }}" enctype="multipart/form-data">
        @csrf
        @method('PUT')

        <label for="title">{{ __('Titolo :primo *', ['primo' => $kind['singular']]) }}</label>
        <input type="text" name="title" id="title" value="{{ old('title', $service->title) }}" required maxlength="120"
               style="width:100%;padding:10px;margin-bottom:16px;border:1px solid #ddd;border-radius:8px">

        <label for="description">{{ __('Descrizione') }}</label>
        <textarea name="description" id="description" rows="4" maxlength="2000"
                  style="width:100%;padding:10px;margin-bottom:16px;border:1px solid #ddd;border-radius:8px">{{ old('description', $service->description) }}</textarea>

        <label for="amount">{{ __('Prezzo (€) *') }}</label>
        <input type="number" name="amount" id="amount" value="{{ old('amount', number_format($service->amount_cents / 100, 2, '.', '')) }}" required min="0.5" step="0.01"
               style="width:100%;padding:10px;margin-bottom:16px;border:1px solid #ddd;border-radius:8px">

        <label for="cover_image">{{ __('Foto :primo', ['primo' => $kind['singular']]) }}</label>
        <input type="file" name="cover_image" id="cover_image" accept="image/*" style="margin-bottom:12px">
        @if ($service->cover_image_path)
            <label style="display:flex;align-items:center;gap:8px;margin-bottom:16px;font-weight:500">
                <input type="checkbox" name="remove_cover_image" value="1" @checked(old('remove_cover_image'))>
                {{ __('Rimuovi foto attuale') }}
            </label>
        @endif

        @if ($kind['type'] === 'service')
            <label for="duration_minutes">{{ __('Durata in minuti (facoltativa)') }}</label>
            <input type="number" name="duration_minutes" id="duration_minutes" min="5" max="1440" value="{{ old('duration_minutes', $service->durationMinutes()) }}" style="width:100%;max-width:200px;padding:10px;margin-bottom:16px;border:1px solid #ddd;border-radius:8px">
            @error('duration_minutes')<p class="error">{{ $message }}</p>@enderror
        @endif

        <label style="display:flex;align-items:center;gap:8px;margin-bottom:10px;font-weight:500">
            <input type="checkbox" name="promo_label" value="1" @checked(old('promo_label', $service->onPromo()))>
            {{ __('Etichetta «In promo»') }}
        </label>
        <label for="promo_until">{{ __('In promo fino al') }}</label>
        <input type="date" name="promo_until" id="promo_until" value="{{ old('promo_until', $service->onPromo() ? $service->promoUntil()->toDateString() : '') }}" style="width:100%;max-width:220px;padding:10px;margin-bottom:16px;border:1px solid #ddd;border-radius:8px">
        @error('promo_until')<p class="error">{{ $message }}</p>@enderror

        <label style="display:flex;align-items:center;gap:8px;margin-bottom:20px;font-weight:500">
            <input type="checkbox" name="published_to_site" value="1" @checked(old('published_to_site', $service->published_to_site))>
            {{ __('Mostra sul sito (API / :primo)', ['primo' => $tenant->website ? preg_replace('#^https?://#', '', $tenant->website) : __('il tuo sito')]) }}
        </label>

        <button type="submit" class="btn">{{ __('Salva modifiche') }}</button>
        <a href="{{ route('admin.'.$kind['route'].'.show', [$tenant, $service]) }}" class="btn btn-secondary" style="margin-left:8px">{{ __('Annulla') }}</a>
    </form>
</div>
@endsection
