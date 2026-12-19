{{-- Finestra «Crea con Max Junior» (Max 19/12/2026): si apre con ogni elemento [data-mj-crea]. Solo per chi fa parte dell'attività. --}}
@if (isset($tenant) && $tenant instanceof \App\Models\Tenant && auth()->check() && auth()->user()->belongsToTenant($tenant) && ! $tenant->isGuestPending())
@once
@php $mj = \App\Support\MaxJuniorStato::per($tenant); $titolare = true; @endphp
<dialog id="mj-crea" class="mjd" aria-labelledby="mj-crea-t">
    <div class="mjd__head">
        <h2 id="mj-crea-t">✨ {{ __('Crea con Max Junior') }}</h2>
        <button type="button" class="mjd__x" data-mj-chiudi aria-label="{{ __('Chiudi') }}">✕</button>
    </div>
    @include('partials.max-junior-blocco')
    <p class="mjd__foot"><a href="{{ route('admin.aiuto.show', $tenant) }}">{{ __('Aiuto e assistenza') }} →</a></p>
</dialog>
<script>
(function () {
    var d = document.getElementById('mj-crea');
    if (!d || !d.showModal) return;
    document.addEventListener('click', function (e) {
        // il video dell'avatar ha data-mj-crea (è il filmato «crea»): non apre la finestra
        if (e.target.closest('[data-junior-apri]')) return;
        var a = e.target.closest('[data-mj-crea]:not(video)');
        // con Junior disponibile (o Max automatico) si apre la chat; la finestra resta per attivarlo
        if (a && window.juniorChat && window.juniorChat.apri(false)) { e.preventDefault(); return; }
        if (a) { e.preventDefault(); d.showModal(); return; }
        if (e.target.closest('[data-mj-chiudi]') || e.target === d) d.close();
    });
    if (new URLSearchParams(location.search).get('max_junior') === '1') d.showModal();
})();
</script>
@endonce
@endif
