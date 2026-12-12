{{-- Tasto «Segnala un problema» (a scomparsa). $action: dove inviare; $done: già segnalata. --}}
@if (! empty($done))
    <p style="margin:14px 0;padding:12px 14px;border-radius:14px;background:#fff5f5;border:1px solid #f3caca;color:#9b1c1c">{{ __('🚩 Hai segnalato questa chat. La stiamo controllando.') }}</p>
@else
    <details style="margin:14px 0">
        <summary style="display:flex;align-items:center;justify-content:center;min-height:52px;border-radius:14px;border:1px solid #f3caca;background:#fff5f5;color:#9b1c1c;font-weight:700;cursor:pointer;list-style:none">{{ __('🚩 Segnala un problema') }}</summary>
        <form method="POST" action="{{ $action }}" style="margin-top:10px">
            @csrf
            <textarea name="reason" rows="2" maxlength="1000" placeholder="{{ __('Cosa è successo? (facoltativo)') }}" style="width:100%;min-height:52px;padding:12px 14px;border:1px solid #d9d9e3;border-radius:14px;font:inherit;font-size:16px;box-sizing:border-box"></textarea>
            <p style="font-size:.85rem;color:#667;margin:6px 0">{{ __('Leggeremo questa chat per capire cosa è successo.') }}</p>
            <button type="submit" style="width:100%;min-height:52px;border-radius:14px;border:0;background:#c62828;color:#fff;font-weight:700;font-size:1rem;cursor:pointer">{{ __('Invia la segnalazione') }}</button>
        </form>
    </details>
@endif
