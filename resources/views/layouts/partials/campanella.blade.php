{{-- La campanella degli avvisi (Max 21/12/2026): ricevute e avvisi del credito; pallino rosso con quelli nuovi --}}
@auth
    @php($nuoviAvvisi = auth()->user()->unreadNotifications()->count())
    <a href="{{ route('admin.notifiche') }}" class="hub-bell {{ $classe ?? '' }}" aria-label="{{ $nuoviAvvisi ? __('Avvisi: :n nuovi', ['n' => $nuoviAvvisi]) : __('Avvisi') }}">
        @include('layouts.partials.icon', ['name' => 'bell', 'size' => 22])
        @if ($nuoviAvvisi)<span class="hub-bell__n">{{ $nuoviAvvisi > 9 ? '9+' : $nuoviAvvisi }}</span>@endif
    </a>
    @once
        <style>
            .hub-bell { position: relative; display: inline-grid; place-items: center; width: 44px; height: 44px; border-radius: 12px; color: inherit; text-decoration: none; flex: none; }
            .hub-bell:hover { background: rgba(127,127,127,.15); }
            .hub-bell__n { position: absolute; top: 3px; right: 2px; min-width: 18px; height: 18px; padding: 0 5px; border-radius: 9px; background: #dc2626; color: #fff; font-size: .7rem; font-weight: 800; display: grid; place-items: center; line-height: 1; }
        </style>
    @endonce
@endauth
