@php
    $tel = preg_replace('/\D+/', '', (string) $t->phone);
    $wa = $tel ? (str_starts_with($tel, '39') || strlen($tel) > 11 ? $tel : '39'.$tel) : null;
    $ld = ['@context' => 'https://schema.org', '@type' => 'ItemList', 'name' => __('Vetrina di :nome', ['nome' => $t->name]), 'itemListElement' => $prodotti->values()->map(fn ($p, $i) => array_filter([
        '@type' => 'ListItem', 'position' => $i + 1,
        'item' => array_filter(['@type' => 'Product', 'name' => $p->nome, 'image' => $p->fotoUrl(), 'description' => $p->descrizione, 'sku' => $p->codice, 'category' => $p->categoria,
            'offers' => $p->prezzo_centesimi !== null ? ['@type' => 'Offer', 'price' => number_format($p->prezzo_centesimi / 100, 2, '.', ''), 'priceCurrency' => 'EUR',
                'availability' => ($p->quantita === 0 ? 'https://schema.org/OutOfStock' : 'https://schema.org/InStock'), 'seller' => ['@type' => 'LocalBusiness', 'name' => $t->name]] : null]),
    ]))->all()];
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <title>{{ __('Vetrina · :primo:secondo', ['primo' => $t->name, 'secondo' => $t->comune ? ' · '.$t->comune : '']) }}</title>
    <meta name="description" content="I prodotti di {{ $t->name }}{{ $t->comune ? ' a '.$t->comune : '' }}: prezzi, foto e disponibilità.">
    <link rel="canonical" href="{{ route('vetrina.show', $t) }}">
    @include('magazzino._testa')
    <script type="application/ld+json">{!! json_encode($ld, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) !!}</script>
    <style>
        .vt-g{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:10px}
        .vt-c{border:1px solid #e5e5ee;border-radius:16px;overflow:hidden;background:#fff}
        .vt-c img,.vt-c .mg-ph{width:100%;aspect-ratio:1;object-fit:cover;border-radius:0;font-size:2.4rem}
        .vt-c div{padding:8px 10px}
        .vt-c b{display:block;font-size:.95rem;line-height:1.25}
        .vt-p{font-weight:800;color:#0f766e;margin-top:4px}
        @media (min-width:700px){.vt-g{grid-template-columns:repeat(3,minmax(0,1fr))}}
    </style>
</head>
<body>
@include('layouts.partials.public-nav')
<main class="m-wrap">
    <h1 style="font-size:1.35rem;margin:0">🛍️ {{ $t->name }}</h1>
    @if ($t->comune)<p class="m-muted" style="margin:4px 0 0">📍 {{ $t->comune }}</p>@endif
    <div class="mg-azioni">
        @if ($tel)<a class="mg-b" href="tel:{{ $tel }}">{{ __('📞 Chiama') }}</a>@endif
        @if ($wa)<a class="mg-b mg-b--pieno" href="https://wa.me/{{ $wa }}" target="_blank" rel="noopener">{{ __('💬 WhatsApp') }}</a>@endif
        {!! \App\Support\LinkEsterno::tasto($t->website, 'mg-b') !!}
    </div>
    @if ($categorie->count() > 1)
        <nav class="mg-chips" aria-label="{{ __('Categorie') }}">
            <a class="mg-chip" aria-current="{{ $categoria === '' ? 'true' : 'false' }}" href="{{ route('vetrina.show', $t) }}">{{ __('Tutto') }}</a>
            @foreach ($categorie as $c)<a class="mg-chip" aria-current="{{ $categoria === $c ? 'true' : 'false' }}" href="{{ route('vetrina.show', [$t, 'categoria' => $c]) }}">{{ $c }}</a>@endforeach
        </nav>
    @endif
    <div class="vt-g">
        @foreach ($prodotti as $p)
            <article class="vt-c">
                @if ($p->fotoUrl())<img src="{{ $p->fotoUrl() }}" alt="{{ $p->nome }}" loading="lazy">@if ($p->foto_fonte === \App\Support\FotoProdotti::FONTE)<small class="m-muted" style="display:block;font-size:.7rem">{{ __('Foto: Open Food Facts (CC BY-SA)') }}</small>@endif@else<span class="mg-ph" aria-hidden="true">📦</span>@endif
                <div>
                    <b>{{ $p->nome }}</b>
                    @if ($p->prezzo())<div class="vt-p">{{ $p->prezzo() }}</div>@endif
                    @if ($p->quantita !== null)<small class="m-muted">{{ $p->quantita === 0 ? __('Esaurito: chiedete') : __('Disponibile in negozio') }}</small>@endif
                </div>
            </article>
        @endforeach
    </div>
    <div style="margin-top:12px">{{ $prodotti->links() }}</div>
    <p class="m-small m-muted">{{ __('Prezzi e disponibilità sono indicati dal negozio: chiedete conferma prima di passare.') }}</p>
</main>
</body>
</html>
