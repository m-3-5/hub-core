@php
    $T = \App\Support\AiutoMagazzino::TESTI;
    $intro = [
        'it' => ['Guida al Magazzino 35', 'Il magazzino dal telefono per negozi ed enti di inm35.it: i vostri prodotti, carico e scarico, scorte, e soprattutto farvi trovare da chi cerca nel paese su piramide35.com e inm35.it. Ogni pagina ha il suo tasto ❓ con questo aiuto.', 'Come entrare: dall\'app inm35.it (tessera «Magazzino») oppure dal link personale della vostra scheda, senza password.'],
        'en' => ['Magazzino 35 guide', 'Stock from your phone for inm35.it shops and organisations: your products, loads and unloads, stock levels, and above all being found by people searching in town on piramide35.com and inm35.it. Every page has its ❓ button with this help.', 'How to enter: from the inm35.it app ("Magazzino" tile) or from the personal link of your profile, no password.'],
        'fr' => ['Guide du Magazzino 35', 'Le stock depuis le téléphone pour les commerces et organismes d\'inm35.it : vos produits, entrées et sorties, niveaux de stock, et surtout être trouvé par ceux qui cherchent en ville sur piramide35.com et inm35.it. Chaque page a son bouton ❓ avec cette aide.', 'Comment entrer : depuis l\'app inm35.it (tuile « Magazzino ») ou depuis le lien personnel de votre fiche, sans mot de passe.'],
    ][$lingua];
@endphp
<!DOCTYPE html>
<html lang="{{ $lingua }}">
<head>
    <title>{{ __(':primo · inm35.it', ['primo' => $intro[0]]) }}</title>
    <meta name="description" content="{{ \Illuminate\Support\Str::limit($intro[1], 155) }}">
    @include('magazzino._testa')
</head>
<body>
@include('layouts.partials.public-nav')
<main class="m-wrap">
    <nav class="mg-chips" aria-label="{{ __('Lingua') }}">
        @foreach (\App\Support\AiutoMagazzino::LINGUE as $k => $nome)<a class="mg-chip" aria-current="{{ $k === $lingua ? 'true' : 'false' }}" href="{{ route('magazzino.guida', ['lingua' => $k]) }}" hreflang="{{ $k }}">{{ $nome }}</a>@endforeach
    </nav>
    <h1 style="font-size:1.4rem">📘 {{ $intro[0] }}</h1>
    <p>{{ $intro[1] }}</p>
    <p class="m-muted">{{ $intro[2] }}</p>
    @foreach ($T as $pagina => $lingue)
        @php [$titolo, $punti] = $lingue[$lingua]; @endphp
        <section class="mg-box" id="{{ $pagina }}">
            <h2>{{ $titolo }}</h2>
            <ul style="padding-left:20px;margin:0;line-height:1.55">@foreach ($punti as $p)<li style="margin:6px 0">{{ $p }}</li>@endforeach</ul>
        </section>
    @endforeach
</main>
</body>
</html>
