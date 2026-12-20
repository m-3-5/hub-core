@extends('layouts.admin')

@section('title', __('Aiuto e assistenza'))

@section('content')
<div class="aiu">
    @if ($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif

    <h1>{{ __('Aiuto e assistenza') }}</h1>

    @if ($daApprovare->isNotEmpty())
        <section class="aiu-box aiu-hot">
            <h2>📝 {{ __('Bozze di Max Junior da approvare') }} ({{ $daApprovare->count() }})</h2>
            @foreach ($daApprovare as $a)
                @php $o = $anteprime[$a->id]; @endphp
                <div class="aiu-bozza">
                    @php $img = \App\Support\Operatore\Approvazioni::immagineUrl($a); @endphp
                    @if ($img)<img src="{{ $img }}" alt="" loading="lazy" style="display:block;width:100%;max-width:320px;aspect-ratio:4/3;object-fit:cover;border-radius:12px;margin:0 0 8px">@endif
                    <p><b>{{ ['sito' => '🌐', 'promo' => '📣'][$a->tipo] ?? '' }} {{ $o['titolo'] ?: __('Bozza') }}</b>@if ($o['link']) · <a href="{{ $o['link'] }}">{{ __('Guarda la bozza') }}</a>@endif</p>
                    @if ($titolare)
                        <div class="aiu-azioni">
                            <form method="POST" action="{{ route('admin.aiuto.approva', [$tenant, $a]) }}" data-conferma="{{ $o['conferma'] }}">@csrf<button class="btn btn-primary">✅ {{ __('Approva e pubblica') }}</button></form>
                            <form method="POST" action="{{ route('admin.aiuto.rifiuta', [$tenant, $a]) }}">@csrf<button class="btn btn-secondary">{{ __('Rifiuta') }}</button></form>
                        </div>
                    @endif
                </div>
            @endforeach
        </section>
    @endif

    <section class="aiu-box">
        @include('partials.max-junior-blocco')
        @if ($richieste->isNotEmpty())
            <h3>{{ __('Le tue richieste') }}</h3>
            @foreach ($richieste as $r)
                <p class="aiu-r"><span>{{ $r->created_at->timezone('Europe/Rome')->format('d/m H:i') }}</span> <b>{{ $r->etichetta() }}</b> {{ \Illuminate\Support\Str::limit($r->testo, 70) }} <em class="aiu-st aiu-st--{{ $r->stato }}">{{ $r->statoTesto() }}</em></p>
            @endforeach
        @endif
    </section>

    <section class="aiu-box">
        <h2>🙋 {{ __('Scrivi a Max') }}</h2>
        <p class="aiu-small">{{ __('Risponde una persona, entro 24 ore.') }}</p>
        <form method="POST" action="{{ route('admin.tickets.store', $tenant) }}" class="mjb__form">
            @csrf
            <input type="hidden" name="context_type" value="aiuto">
            <input type="hidden" name="context_label" value="Aiuto e assistenza">
            <textarea name="message" rows="3" maxlength="2000" required placeholder="{{ __('Scrivi qui la tua domanda') }}"></textarea>
            <button class="btn btn-secondary">✉️ {{ __('Invia a Max') }}</button>
        </form>
        <p class="aiu-small">{{ config('company.email') }} · {{ config('company.phone') }}</p>
    </section>

    <section class="aiu-box aiu-links">
        <a href="{{ route('guides.app') }}" target="_blank">📖 {{ __('Guida all\'app') }}</a>
        <a href="{{ route('admin.assistente-ia.show', $tenant) }}">🤖 {{ __('Consenso Max Junior') }}</a>
        <a href="{{ route('admin.collegamenti.show', $tenant) }}">🔌 {{ __('Collegamenti') }}</a>
    </section>
</div>
@endsection
