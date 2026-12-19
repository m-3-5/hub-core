{{--
    Avatar animato di Max Junior (video originali di Muse, non ritoccati): tondo, con un fotogramma fisso finché il video non c'è.
    Max Junior è sempre quello seduto al PC che si muove (scelta di Max, 19/12/2026).
    Parametri: $size (px), $id. Da JS: maxJuniorMovimento('crea') o 'idle' (torna al PC).
    Il video si carica dopo la pagina (data-src), così non rallenta l'apertura.
--}}
@php
    $size = (int) ($size ?? 60);
    $base = asset('images/max-junior');
@endphp
<span class="mj-ava" style="width:{{ $size }}px;height:{{ $size }}px">
    <video @if (! empty($id)) id="{{ $id }}" @endif class="mj-video" muted loop playsinline autoplay preload="none"
        poster="{{ $base }}/max-junior-pc.jpg"
        data-src="{{ $base }}/max-junior-lavora-pc.mp4"
        data-mj-idle="{{ $base }}/max-junior-lavora-pc.mp4"
        data-mj-lavora="{{ $base }}/max-junior-lavora-pc.mp4"
        data-mj-crea="{{ $base }}/max-junior-crea.mp4"
        width="{{ $size }}" height="{{ $size }}" aria-hidden="true"></video>
</span>
@once
<style>
    .mj-ava { display: inline-flex; border-radius: 50%; overflow: hidden; background: #fff; flex: none; }
    .mj-ava video { width: 100%; height: 100%; object-fit: cover; display: block; transform: scale(1.2); transform-origin: 42% 38%; } /* solo inquadratura: il video resta quello originale */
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
    // Cambia movimento: 'lavora' e 'idle' = al PC (sempre lui), 'crea' = la sfera.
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
