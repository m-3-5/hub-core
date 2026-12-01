{{-- Tocco natalizio sulle pagine di inm35.it (mai sui siti, promo e prodotti dei clienti): lucine, cappello sul logo e un po' di neve.
     Si accende e si spegne da solo: App\Support\Natale. Non si può toccare né copre i pulsanti. --}}
@if (\App\Support\Natale::show())
<style>
    .nt-lights { position: absolute; top: 0; left: 0; right: 0; height: 18px; z-index: 70; pointer-events: none; overflow: hidden; background: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='150' height='18'%3E%3Cpath d='M0 1Q15 8 30 1Q45 8 60 1Q75 8 90 1Q105 8 120 1Q135 8 150 1' fill='none' stroke='%23166534' stroke-width='1.6'/%3E%3C/svg%3E") repeat-x; }
    .nt-lights i { position: absolute; top: 4px; width: 8px; height: 11px; margin-left: -4px; border-radius: 50% 50% 50% 50% / 38% 38% 62% 62%; background: var(--b); box-shadow: 0 0 7px var(--b); animation: nt-glow 2.4s ease-in-out infinite; }
    @keyframes nt-glow { 50% { opacity: .45; box-shadow: none; } }
    .nt-flake { position: fixed; top: -24px; z-index: 69; pointer-events: none; color: #a9cdf2; opacity: .8; line-height: 1; animation: nt-fall linear 2 forwards; }
    @keyframes nt-fall { to { transform: translate(40px, 108vh) rotate(220deg); } }
    .ui-pub__brand .ui-pub__logo, .ui-foot__brand .ui-pub__logo { position: relative; overflow: visible; }
    .ui-pub__brand .ui-pub__logo::after, .ui-foot__brand .ui-pub__logo::after { content: ""; position: absolute; left: -2px; top: -5px; width: 24px; height: 21px; transform: rotate(-16deg); background: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 54 42'%3E%3Cpath d='M8 32C10 12 24 2 46 14c-6 2-6 8-2 18z' fill='%23dc2626'/%3E%3Crect x='4' y='29' width='44' height='11' rx='5.5' fill='%23fff' stroke='%23d5dae6'/%3E%3Ccircle cx='47' cy='15' r='6' fill='%23fff' stroke='%23d5dae6'/%3E%3C/svg%3E") center / contain no-repeat; pointer-events: none; }
    @media (prefers-reduced-motion: reduce) { .nt-flake { display: none; } .nt-lights i { animation: none; } }
    @media print { .nt-lights, .nt-flake { display: none; } }
</style>
<script>
document.addEventListener('DOMContentLoaded', function () {
    var row = document.createElement('div'), colors = ['#ef4444', '#facc15', '#22c55e', '#38bdf8'];
    row.className = 'nt-lights';
    row.setAttribute('aria-hidden', 'true');
    for (var i = 0; i * 30 + 15 < Math.min(screen.width, 2600); i++) {
        var b = document.createElement('i');
        b.style.cssText = 'left:' + (i * 30 + 15) + 'px;--b:' + colors[i % 4] + ';animation-delay:' + (i % 4) * 0.6 + 's';
        row.appendChild(b);
    }
    document.body.appendChild(row);
    if (matchMedia('(prefers-reduced-motion: reduce)').matches) { return; }
    for (var n = 0; n < 12; n++) {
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
