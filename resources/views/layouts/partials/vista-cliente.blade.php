{{-- Striscia «Vista cliente»: solo per l'amministratore che sta guardando un'attività come il titolare. --}}
@auth
    @php $vcTenant = \App\Support\VistaCliente::tenant(auth()->user()); @endphp
    @if ($vcTenant)
        <form method="POST" action="{{ route('vista-cliente.esci') }}" class="vc-bar" role="status">
            @csrf
            <span>👀 {{ __('Vista cliente') }} · <b>{{ $vcTenant->name }}</b></span>
            <button type="submit">{{ __('Torna al tuo admin') }}</button>
        </form>
        <style>
            .vc-bar { position: sticky; top: 0; z-index: 1000; display: flex; align-items: center; justify-content: space-between; gap: 8px; margin: 0; padding: 6px 8px 6px 16px; background: #111827; color: #fff; font-size: 14px; }
            .vc-bar span { flex: 1; min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
            .vc-bar button { min-height: 44px; flex: none; padding: 0 14px; border: 0; border-radius: 999px; background: #fbbf24; color: #111827; font-weight: 700; font-size: 14px; cursor: pointer; }
        </style>
    @endif
@endauth
