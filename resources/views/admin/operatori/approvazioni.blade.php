@extends('layouts.admin')

@section('title', __('Da approvare'))

@section('content')
<style>
    .ap { max-width: 720px; margin: 0 auto; }
    .ap h1 { margin: 0 0 6px; font-size: 1.35rem; }
    .ap h2 { margin: 22px 0 8px; font-size: 1.05rem; }
    .ap-box { background: #fff; border: 1px solid #e5e7eb; border-radius: 16px; padding: 14px; margin-bottom: 12px; }
    .ap-tipo { display: inline-block; font-size: .8rem; font-weight: 700; padding: 3px 10px; border-radius: 999px; background: #eef2ff; color: #4338ca; }
    .ap-testo { white-space: pre-line; background: #f8fafc; border-radius: 12px; padding: 10px; margin: 8px 0; }
    .ap-piccolo { color: #64748b; font-size: .88rem; }
    .ap-tasti { display: flex; flex-wrap: wrap; gap: 8px; margin-top: 10px; align-items: flex-start; }
    .ap-tasti form { margin: 0; }
    .ap .btn { min-height: 48px; }
    .ap input[type=text] { min-height: 48px; padding: 0 12px; border: 1px solid #cbd5e1; border-radius: 12px; font-size: 1rem; width: 100%; margin-bottom: 6px; }
</style>
<div class="ap">
    @if ($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif

    <h1>✅ {{ __('Da approvare') }}</h1>
    <p class="ap-piccolo">{{ __('Quello che hanno preparato gli operatori. Approvando: il sito o la promo vanno online, la risposta arriva al cliente.') }}</p>
    <p><a href="{{ route('admin.operatori.index') }}">← {{ __('Operatori e bot') }}</a></p>

    @forelse ($inAttesa as $a)
        @php $o = $oggetti[$a->id] ?? null; @endphp
        <div class="ap-box">
            <span class="ap-tipo">{{ ['sito' => __('Sito'), 'promo' => __('Promo'), 'risposta_ticket' => __('Risposta a un cliente'), 'prodotto' => __('Prodotto'), 'servizio' => __('Servizio'), 'promo_modifica' => __('Promo migliorata'), 'sito_modifica' => __('Sito migliorato')][$a->tipo] ?? $a->tipo }}</span>
            <b>{{ $a->tenant?->name }}</b>
            <div class="ap-piccolo">{{ __('Da :operatore, :quando', ['operatore' => $a->operatore?->nome, 'quando' => $a->created_at->timezone('Europe/Rome')->format('d/m/Y H:i')]) }}@if ($o && $o['lingua']) · {{ strtoupper($o['lingua']) }}@endif</div>
            @if ($a->nota)<p><i>«{{ $a->nota }}»</i></p>@endif

            @if ($o)
                @php $img = \App\Support\Operatore\Approvazioni::immagineUrl($a); @endphp
                @if ($img && ! in_array($a->tipo, \App\Support\Operatore\Proposte::TIPI, true))<img src="{{ $img }}" alt="" loading="lazy" style="display:block;width:100%;max-width:320px;aspect-ratio:4/3;object-fit:cover;border-radius:12px;margin:10px 0 0">@endif
                <p style="margin:10px 0 0"><b>{{ $o['titolo'] }}</b></p>
                @include('partials.operatore-prima-dopo', ['a' => $a])
                @if ($o['testo'])<div class="ap-testo">{{ $o['testo'] }}</div>@endif
                @foreach ($o['righe'] as $riga)<div class="ap-piccolo">{{ $riga }}</div>@endforeach
                <p><a href="{{ $o['link'] }}" target="_blank" rel="noopener">{{ __('Apri e guarda bene') }} ↗</a></p>
            @else
                <p class="ap-piccolo">{{ __('Quello da approvare non c\'è più.') }}</p>
            @endif

            <div class="ap-tasti">
                @if ($o)
                    <form method="post" action="{{ route('admin.operatori.approva', $a) }}">@csrf
                        <button class="btn btn-primary">{{ __('Approva') }}</button>
                    </form>
                @endif
                <form method="post" action="{{ route('admin.operatori.rifiuta', $a) }}" style="flex:1 1 220px">@csrf
                    <input type="text" name="motivo" placeholder="{{ __('Perché no? (facoltativo)') }}" maxlength="1000">
                    <button class="btn btn-secondary">{{ __('Rifiuta') }}</button>
                </form>
            </div>
        </div>
    @empty
        <p class="ap-piccolo">{{ __('Niente da approvare.') }}</p>
    @endforelse

    @if ($decise->isNotEmpty())
        <h2>{{ __('Decise di recente') }}</h2>
        @foreach ($decise as $a)
            <div class="ap-box ap-piccolo">
                {{ $a->tenant?->name }} · {{ $a->tipo }} · <b>{{ $a->stato }}</b>
                @if ($a->decisoDa) · {{ $a->decisoDa->name }}@endif
                · {{ $a->updated_at->timezone('Europe/Rome')->format('d/m/Y H:i') }}
                @if ($a->motivo) · «{{ $a->motivo }}»@endif
                @if ($a->url_pubblicato) · <a href="{{ $a->url_pubblicato }}" target="_blank" rel="noopener">{{ __('apri') }}</a>@endif
                @if (\App\Support\Operatore\Proposte::puoTornare($a))
                    <form method="post" action="{{ route('admin.operatori.ripristina', $a) }}" style="display:inline" onsubmit="return confirm(@js(__('Rimettere la versione di prima?')))">@csrf
                        <button class="btn btn-secondary btn-sm">↩️ {{ __('Torna a prima') }}</button>
                    </form>
                @elseif (filled($a->dati['ripristinata_il'] ?? null)) · ↩️ {{ __('tornata a prima') }}@endif
            </div>
        @endforeach
    @endif
</div>
@endsection
