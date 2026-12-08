@php
    $termsOk = \M35\HubPayments\Support\SellerTerms::accepted($tenant);
@endphp
@if ($termsOk && ! \M35\HubPayments\Support\SellerTerms::acceptedCurrent($tenant))
    {{-- Versione di prima ancora valida: si vende come prima; la nuova (con la trattenuta) si accetta quando si vuole. --}}
    <p style="margin:0 0 6px;font-size:.82rem;color:#92400e;font-weight:600">{{ __('Nuove condizioni economiche (versione :primo): sui pagamenti protetti Hub Core trattiene :secondo per vendita. Finché non le accetti vendi come prima.', ['primo' => \M35\HubPayments\Support\SellerTerms::VERSION, 'secondo' => \M35\HubPayments\Support\TenantCommission::protectedRateLabel()]) }}</p>
    <label style="display:flex;gap:8px;align-items:flex-start;font-size:.85rem;color:#374151;line-height:1.4;cursor:pointer">
        <input type="checkbox" name="accept_terms" value="1" style="margin-top:3px;width:18px;height:18px;flex:none">
        <span>{!! __('Ho letto e accetto le nuove <a href=":primo" target="_blank">condizioni economiche</a>.', ['primo' => e(route('terms.economic'))]) !!}</span>
    </label>
@elseif ($termsOk)
    <p style="margin:0;font-size:.82rem;color:#2e7d32">{!! __('✓ Condizioni economiche accettate il :primo · <a href=":secondo" target="_blank">rileggile</a>', ['primo' => e(\Illuminate\Support\Carbon::parse(\M35\HubPayments\Support\SellerTerms::acceptedAt($tenant))->locale('it')->translatedFormat('d F Y')), 'secondo' => e(route('terms.economic'))]) !!}</p>
@else
    @if (\M35\HubPayments\Support\SellerTerms::acceptedAt($tenant))
        <p style="margin:0 0 6px;font-size:.82rem;color:#92400e;font-weight:600">{{ __('⚠ Abbiamo aggiornato le condizioni economiche (versione :primo): rileggile e accettale di nuovo per continuare a vendere con i pagamenti protetti.', ['primo' => \M35\HubPayments\Support\SellerTerms::VERSION]) }}</p>
    @endif
    <label style="display:flex;gap:8px;align-items:flex-start;font-size:.85rem;color:#374151;line-height:1.4;cursor:pointer">
        <input type="checkbox" name="accept_terms" value="1" required style="margin-top:3px;width:18px;height:18px;flex:none">
        <span>{!! __('Ho letto e accetto le <a href=":primo" target="_blank">condizioni economiche</a>: i costi di Stripe, dei rimborsi e delle contestazioni sono a carico mio e vengono scalati dai miei incassi.', ['primo' => e(route('terms.economic'))]) !!}</span>
    </label>
@endif
