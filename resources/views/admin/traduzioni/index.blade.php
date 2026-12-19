@extends('layouts.admin')

@section('title', __('Traduci — :nome', ['nome' => $tenant->name]))

@php $L = \M35\HubSitebuilder\Services\SiteTranslations::LANGS; @endphp

@section('content')
<style>
    .tr { max-width: 640px; margin: 0 auto; }
    .tr-hero { padding: 18px 16px; border-radius: 20px; color: #fff; background: linear-gradient(135deg, #0f766e, #4f46e5); margin-bottom: 16px; }
    .tr-hero h1 { margin: 0 0 6px; font-size: 1.35rem; }
    .tr-hero p { margin: 0; opacity: .95; }
    .tr-due { display: grid; grid-template-columns: 1fr 1fr; gap: 8px; margin-top: 12px; font-size: .9rem; }
    .tr-due div { background: rgba(255,255,255,.14); border-radius: 14px; padding: 10px; }
    .tr-sez { margin: 18px 0 8px; font-size: 1.05rem; }
    .tr-voce { background: #fff; border: 1px solid #e5e7eb; border-radius: 16px; padding: 12px; margin-bottom: 10px; }
    .tr-voce > b { display: block; margin-bottom: 8px; }
    .tr-lingua { display: flex; align-items: center; flex-wrap: wrap; gap: 6px; padding: 6px 0; border-top: 1px solid #f1f5f9; }
    .tr-lingua > span { flex: 1 1 120px; font-weight: 600; }
    .tr-lingua form { margin: 0; }
    .tr-lingua .btn { min-height: 48px; padding: 0 12px; font-size: .92rem; }
    .tr-ok { color: #166534; font-weight: 700; }
    .tr-attesa { color: #92400e; font-weight: 700; }
    .tr-vuoto { color: #64748b; }
    details.tr-vedi summary { cursor: pointer; color: #4f46e5; font-weight: 600; }
    @media (max-width: 380px) { .tr-due { grid-template-columns: 1fr; } }
</style>
<div class="tr">
    @if ($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif

    <div class="tr-hero">
        <h1>🌍 {{ __('Traduci i tuoi contenuti') }}</h1>
        <p>{{ __('Promo, servizi, prodotti e articoli: scegli la lingua e premi Traduci.') }}</p>
        <div class="tr-due">
            <div><b>⚡ {{ __('Subito con l\'IA') }}</b><br>{{ __(':primo per lingua, dal credito.', ['primo' => $prezzo]) }}</div>
            <div><b>🙋 {{ __('Chiedi a Max') }}</b><br>{{ __('Gratis, arriva entro un giorno.') }}</div>
        </div>
    </div>
    <p class="tr-vuoto">{{ __('I tuoi testi sono in: :primo. Il sito intero si traduce da «Il tuo sito».', ['primo' => $L[$linguaSito][1].' '.$L[$linguaSito][0]]) }}</p>

    @if ($isMax)
        <form method="POST" action="{{ route('admin.traduzioni.evadi', $tenant) }}">@csrf<button class="btn btn-outline-secondary" style="min-height:48px;width:100%">{{ __('Max: fai adesso le richieste gratis in coda') }}</button></form>
    @endif

    @forelse ($elenco as $tipo => $voci)
        <h2 class="tr-sez">{{ __(\App\Support\TraduzioniContenuti::TIPI[$tipo][0]) }}</h2>
        @foreach ($voci as $v)
            <div class="tr-voce">
                <b>{{ $v['nome'] ?: '—' }}</b>
                @foreach ($v['lingue'] as $lingua => $riga)
                    <div class="tr-lingua">
                        <span>{{ $L[$lingua][1] }} {{ $L[$lingua][0] }}</span>
                        @if ($riga && $riga->stato === 'fatta')
                            <span class="tr-ok">✓ {{ __('Tradotto') }}</span>
                            <details class="tr-vedi"><summary>{{ __('Vedi') }}</summary><p lang="{{ $lingua }}"><b>{{ $riga->campi['title'] ?? '' }}</b><br>{!! nl2br(e($riga->campi['description'] ?? $riga->campi['text'] ?? '')) !!}</p></details>
                        @elseif ($riga && $riga->stato === 'richiesta')
                            <span class="tr-attesa">⏳ {{ __('Chiesto a Max') }}</span>
                        @else
                            @foreach (['traduci' => '⚡ '.__('Traduci').' · '.$prezzo, 'chiedi' => '🙋 '.__('Gratis')] as $azione => $testo)
                                <form method="POST" action="{{ route('admin.traduzioni.'.$azione, $tenant) }}" @if ($azione === 'traduci') onsubmit="return confirm({{ \Illuminate\Support\Js::from(__('Costa :prezzo dal tuo credito, una volta sola. Confermi?', ['prezzo' => $prezzo])) }})" @endif>
                                    @csrf
                                    <input type="hidden" name="tipo" value="{{ $tipo }}"><input type="hidden" name="oggetto" value="{{ $v['oggetto'] }}"><input type="hidden" name="lingua" value="{{ $lingua }}">
                                    <button class="btn {{ $azione === 'traduci' ? 'btn-primary' : 'btn-outline-secondary' }}">{{ $testo }}</button>
                                </form>
                            @endforeach
                        @endif
                    </div>
                @endforeach
            </div>
        @endforeach
    @empty
        <p class="tr-vuoto">{{ __('Non hai ancora promo, servizi, prodotti o articoli da tradurre.') }}</p>
    @endforelse
</div>
@endsection
