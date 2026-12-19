{{-- Tocco natalizio discreto sulle pagine di inm35.it (mai sui siti, promo e prodotti dei clienti): cappello sul logo,
     un po' di neve e la slitta di Babbo Natale che passa una volta sola in alto (una volta per visita).
     Si accende e si spegne da solo: App\Support\Natale. Non si può toccare né copre i pulsanti. --}}
@if (\App\Support\Natale::show())
<style>
    .nt-sleigh { position: fixed; top: calc(70px + env(safe-area-inset-top)); left: 0; width: 200px; z-index: 69; pointer-events: none; animation: nt-fly 11s linear 1.2s 1 both; }
    @keyframes nt-fly { from { transform: translate(calc(100vw + 20px), 18px) rotate(-3deg); } 50% { transform: translate(45vw, -6px) rotate(2deg); } to { transform: translate(-220px, 10px) rotate(-3deg); } }
    .nt-flake { position: fixed; top: -24px; z-index: 69; pointer-events: none; color: #a9cdf2; opacity: .8; line-height: 1; animation: nt-fall linear 2 forwards; }
    @keyframes nt-fall { to { transform: translate(40px, 108vh) rotate(220deg); } }
    .ui-pub__brand .ui-pub__logo, .ui-foot__brand .ui-pub__logo { position: relative; overflow: visible; }
    .ui-pub__brand .ui-pub__logo::after, .ui-foot__brand .ui-pub__logo::after { content: ""; position: absolute; left: -2px; top: -5px; width: 24px; height: 21px; transform: rotate(-16deg); background: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 54 42'%3E%3Cpath d='M8 32C10 12 24 2 46 14c-6 2-6 8-2 18z' fill='%23dc2626'/%3E%3Crect x='4' y='29' width='44' height='11' rx='5.5' fill='%23fff' stroke='%23d5dae6'/%3E%3Ccircle cx='47' cy='15' r='6' fill='%23fff' stroke='%23d5dae6'/%3E%3C/svg%3E") center / contain no-repeat; pointer-events: none; }
    @media (max-width: 600px) { .nt-sleigh { width: 110px; top: calc(132px + env(safe-area-inset-top)); opacity: .9; } } /* sotto il menu: prima copriva le etichette (collaudo 19/12/2026) */
    @media (prefers-reduced-motion: reduce) { .nt-flake, .nt-sleigh { display: none; } }
    @media print { .nt-sleigh, .nt-flake { display: none; } }
</style>
<script>
document.addEventListener('DOMContentLoaded', function () {
    if (matchMedia('(prefers-reduced-motion: reduce)').matches) { return; }
    // La slitta passa una volta per visita (non a ogni pagina).
    var seen = false;
    try { seen = sessionStorage.getItem('nt-slitta') === '1'; sessionStorage.setItem('nt-slitta', '1'); } catch (e) {}
    if (!seen) {
        var sl = new Image();
        sl.src = @json(asset('images/natale/slitta.svg'));
        sl.className = 'nt-sleigh';
        sl.alt = '';
        sl.setAttribute('aria-hidden', 'true');
        sl.addEventListener('animationend', function () { sl.remove(); });
        document.body.appendChild(sl);
    }
    for (var n = 0; n < 8; n++) {
        var f = document.createElement('span');
        f.className = 'nt-flake';
        f.setAttribute('aria-hidden', 'true');
        f.textContent = '❄';
        f.style.cssText = 'left:' + (n * 8 + Math.random() * 5) + 'vw;font-size:' + (10 + Math.random() * 10) + 'px;animation-duration:' + (9 + Math.random() * 7) + 's;animation-delay:' + Math.random() * 6 + 's';
        f.addEventListener('animationend', function () { this.remove(); });
        document.body.appendChild(f);
    }
});
</script>
@endif
