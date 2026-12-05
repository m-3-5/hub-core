@extends('layouts.admin')

@section('title', $kind['new'].' — '.$tenant->name)

@section('content')
<div class="card" style="max-width:640px">
    <h1 style="margin:0 0 8px">{{ __(':primo a pagamento', ['primo' => $kind['new']]) }}</h1>
    <p style="margin:0 0 20px;color:#666">{{ __('Genera un link Stripe con carta e gli altri metodi attivi sul conto Stripe della tua attività (Klarna, Scalapay, ecc.).') }}</p>

    @if ($kind['quota'])
    <div class="alert" style="background:#eef2ff;color:#312e81;margin-bottom:20px">{!! __('Servizi demo rimasti: <strong>:primo</strong> su :secondo.', ['primo' => e($quota['remaining']), 'secondo' => e($quota['included'])]) !!}</div>
    @endif

    @error('quota')
        <p class="alert alert-warning">{{ $message }}</p>
    @enderror
    @error('stripe')
        <p class="error">{{ $message }}</p>
    @enderror

    <form method="POST" action="{{ route('admin.'.$kind['route'].'.store', $tenant) }}" enctype="multipart/form-data">
        @csrf
        <label for="title">{{ __('Titolo :primo *', ['primo' => $kind['singular']]) }}</label>
        <input type="text" name="title" id="title" value="{{ old('title') }}" required maxlength="120"
               placeholder="{{ __('es. Piega + trattamento ricostruzione') }}" style="width:100%;padding:10px;margin-bottom:16px;border:1px solid #ddd;border-radius:8px">

        <label for="description">{{ __('Descrizione') }}</label>
        <textarea name="description" id="description" rows="4" maxlength="2000" placeholder="{{ __('Breve descrizione per il cliente') }}"
                  style="width:100%;padding:10px;margin-bottom:16px;border:1px solid #ddd;border-radius:8px">{{ old('description') }}</textarea>

        <label for="amount">{{ __('Prezzo (€) *') }}</label>
        <input type="number" name="amount" id="amount" value="{{ old('amount') }}" required min="0.5" step="0.01"
               placeholder="45.00" style="width:100%;padding:10px;margin-bottom:16px;border:1px solid #ddd;border-radius:8px">

        <label for="cover_image">{{ __('Foto :primo (opzionale)', ['primo' => $kind['singular']]) }}</label>
        <input type="file" name="cover_image" id="cover_image" accept="image/*" style="margin-bottom:16px">

        <label style="display:flex;align-items:center;gap:8px;margin-bottom:20px;font-weight:500">
            <input type="checkbox" name="published_to_site" value="1" @checked(old('published_to_site'))>
            {{ __('Mostra sul sito (API / :primo — quando collegato)', ['primo' => $tenant->website ? preg_replace('#^https?://#', '', $tenant->website) : __('il tuo sito')]) }}
        </label>

        <button type="submit" class="btn">{{ __('Crea link di pagamento') }}</button>
        <a href="{{ route('admin.'.$kind['route'].'.index', $tenant) }}" class="btn btn-secondary" style="margin-left:8px">{{ __('Annulla') }}</a>
    </form>
</div>
@endsection
