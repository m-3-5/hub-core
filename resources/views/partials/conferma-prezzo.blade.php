{{-- Conferma col prezzo prima di scalare il credito (Max Junior 19/12/2026): ogni <form data-conferma="…"> chiede prima di partire. --}}
@once
<script>
document.addEventListener('submit', function (e) {
    var f = e.target, t = f && f.getAttribute ? f.getAttribute('data-conferma') : '';
    if (t && !f.__confermato) {
        if (!window.confirm(t)) { e.preventDefault(); e.stopImmediatePropagation(); f.__annullato = true; setTimeout(function () { f.__annullato = false; }, 300); return; }
        f.__confermato = true;
    }
}, true);
</script>
@endonce
