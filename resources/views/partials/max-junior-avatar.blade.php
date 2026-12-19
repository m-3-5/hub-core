{{--
    Avatar animato di Max Junior (video originali di Muse, non ritoccati): tondo, con un fotogramma fisso finché il video non c'è.
    Parametri: $size (px), $id (per cambiare movimento da JS: data-mj-src con «idle», «lavora», «crea").
    Il video si carica dopo la pagina (data-src), così non rallenta l'apertura.
--}}
@php
    $size = (int) ($size ?? 60);
    $base = asset('images/max-junior');
@endphp
<span class="mj-ava" style="width:{{ $size }}px;height:{{ $size }}px">
    <video @if (! empty($id)) id="{{ $id }}" @endif class="mj-video" muted loop playsinline autoplay preload="none"
        poster="{{ $base }}/max-junior-idle.jpg"
        data-src="{{ $base }}/max-junior-idle.mp4"
        data-mj-idle="{{ $base }}/max-junior-idle.mp4"
        data-mj-lavora="{{ $base }}/max-junior-lavora-pc.mp4"
        data-mj-crea="{{ $base }}/max-junior-crea.mp4"
        width="{{ $size }}" height="{{ $size }}" aria-hidden="true"></video>
</span>
@once
<style>
    .mj-ava { display: inline-flex; border-radius: 50%; overflow: hidden; background: #fff; flex: none; }
    .mj-ava video { width: 100%; height: 100%; object-fit: cover; display: block; transform: scale(1.5); transform-origin: 45% 22%; } /* solo inquadratura sul viso: il video resta quello originale */
</style>
<script>
    window.addEventListener('load', function () {
        const reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        if (reduce) return; // chi chiede meno movimento vede solo il fotogramma fisso
        document.querySelectorAll('video.mj-video[data-src]').forEach(function (v) {
            v.src = v.dataset.src;
            v.removeAttribute('data-src');
            v.play().catch(function () {});
        });
    });
    // Cambia movimento: maxJuniorMovimento('lavora') mentre risponde, 'idle' dopo.
    window.maxJuniorMovimento = function (quale) {
        document.querySelectorAll('video.mj-video').forEach(function (v) {
            const src = v.dataset['mj' + quale.charAt(0).toUpperCase() + quale.slice(1)];
            if (!src || v.dataset.src || v.getAttribute('src') === src) return;
            v.src = src;
            v.play().catch(function () {});
        });
    };
</script>
@endonce
