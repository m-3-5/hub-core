{{-- Link «🚩 Segnala» per annunci, promo e siti (contenuti degli utenti, regola di Google Play).
     $tipo: annuncio | promo | sito; $id: id dell'annuncio/promo o slug dell'attività; $label: testo già tradotto (facoltativo). --}}
<p class="hub-report-link" style="text-align:center;margin:18px 0;font-size:.9rem">
    <a href="{{ route('content-report.create', ['tipo' => $tipo, 'id' => $id]) }}" rel="nofollow" style="display:inline-flex;align-items:center;min-height:44px;padding:0 14px;color:#9b1c1c;text-decoration:underline">{{ $label ?? __('🚩 Segnala questo contenuto') }}</a>
</p>
