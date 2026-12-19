{{-- Stile condiviso di tutte le pagine (foto uguali nelle card, navigazione sempre visibile). Va incluso per ultimo nell'<head>. --}}
{{-- Stessa pagina nelle altre lingue (per Google e Bing) --}}
@if (request()->isMethod('GET'))
@foreach (\App\Support\Lingua::codici() as $codiceLingua)
<link rel="alternate" hreflang="{{ $codiceLingua }}" href="{{ \App\Support\Lingua::canonica(url()->current(), $codiceLingua) }}">
@endforeach
<link rel="alternate" hreflang="x-default" href="{{ url()->current() }}">
@endif
<link rel="stylesheet" href="{{ asset('css/hub-ui.css') }}?v={{ @filemtime(public_path('css/hub-ui.css')) }}">
{{-- Rotellina con scritta («Salvo…», «Ricerca in corso…») su moduli, filtri e chiamate: si attiva da sola --}}
@include('layouts.partials.pwa')
@include('layouts.partials.natale')
@include('layouts.partials.torna-piramide')
<script src="{{ asset('js/hub-busy.js') }}?v={{ @filemtime(public_path('js/hub-busy.js')) }}" defer></script>
<script>
document.addEventListener('DOMContentLoaded', function () {
    // Altezza vera della barra in alto (cambia con lingua e larghezza): la usano le intestazioni che le stanno sotto
    var pub = document.querySelector('.ui-pub');
    if (pub) {
        var misura = function () { document.documentElement.style.setProperty('--ui-pub-h', pub.offsetHeight + 'px'); };
        misura();
        if (window.ResizeObserver) { new ResizeObserver(misura).observe(pub); } else { window.addEventListener('resize', misura); }
    }
    document.querySelectorAll('[data-ui-scroll]').forEach(function (row) {
        var wrap = document.createElement('div');
        wrap.className = 'ui-scroll-wrap';
        if (row.classList.contains('ui-pub__links')) { wrap.style.flex = '1'; }
        row.parentNode.insertBefore(wrap, row);
        wrap.appendChild(row);
        [['prev', '‹', {{ \Illuminate\Support\Js::from(__('Indietro')) }}], ['next', '›', {{ \Illuminate\Support\Js::from(__('Avanti')) }}]].forEach(function (b) {
            var btn = document.createElement('button');
            btn.type = 'button'; btn.className = 'ui-scroll__btn ui-scroll__btn--' + b[0];
            btn.textContent = b[1]; btn.setAttribute('aria-label', b[2]);
            btn.addEventListener('click', function () { row.scrollBy({ left: (b[0] === 'next' ? 1 : -1) * row.clientWidth * 0.7, behavior: 'smooth' }); });
            wrap.appendChild(btn);
        });
        function update() {
            wrap.classList.toggle('can-left', row.scrollLeft > 4);
            wrap.classList.toggle('can-right', row.scrollLeft + row.clientWidth < row.scrollWidth - 4);
        }
        row.addEventListener('scroll', update, { passive: true });
        window.addEventListener('resize', update);
        var active = row.querySelector('.on, .is-active');
        if (active) { row.scrollLeft = Math.max(0, active.offsetLeft - 16); }
        update();
        // trascinamento col mouse (sul telefono basta il dito)
        var down = false, moved = false, startX = 0, startLeft = 0;
        row.addEventListener('pointerdown', function (e) { if (e.pointerType !== 'mouse') return; down = true; moved = false; startX = e.clientX; startLeft = row.scrollLeft; });
        window.addEventListener('pointermove', function (e) {
            if (!down) return;
            var dx = e.clientX - startX;
            if (Math.abs(dx) > 5) { moved = true; row.classList.add('is-dragging'); }
            if (moved) { row.scrollLeft = startLeft - dx; }
        });
        window.addEventListener('pointerup', function () { if (down) { down = false; setTimeout(function () { row.classList.remove('is-dragging'); }, 0); } });
    });
});
</script>
