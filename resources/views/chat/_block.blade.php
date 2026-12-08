{{-- «🚫 Blocca» nella chat. $action: dove inviare; $ticket; $me: cliente | venditore. Solo chi ha bloccato può sbloccare. --}}
@if ($ticket->isBlocked())
    <p style="margin:14px 0;padding:12px 14px;border-radius:14px;background:#f4f4f6;border:1px solid #d9d9e3;color:#333">
        🚫 {{ $ticket->blocked_by === $me ? __('Hai bloccato questa chat. Nessuno dei due può più scrivere.') : __('Questa chat è stata bloccata. Non si possono più mandare messaggi.') }}
    </p>
    @if ($ticket->blocked_by === $me)
        <form method="POST" action="{{ $action }}" style="margin:0 0 14px">
            @csrf
            <button type="submit" style="width:100%;min-height:52px;border-radius:14px;border:1px solid #d9d9e3;background:#fff;font-weight:700;font-size:1rem;cursor:pointer">{{ __('Sblocca la chat') }}</button>
        </form>
    @endif
@else
    <form method="POST" action="{{ $action }}" style="margin:14px 0" onsubmit="return confirm(@js(__('Bloccare questa chat? Nessuno dei due potrà più scrivere.')))">
        @csrf
        <button type="submit" style="width:100%;min-height:52px;border-radius:14px;border:1px solid #d9d9e3;background:#fff;color:#333;font-weight:700;font-size:1rem;cursor:pointer">{{ __('🚫 Blocca questa chat') }}</button>
    </form>
@endif
