@php
    $tenant = $ticket->tenant;
    $subject = $ticket->subjectLabel();
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <title>{{ __('Chat con :nome', ['nome' => $tenant->name]) }}</title>
    <meta name="robots" content="noindex, nofollow">
    <meta name="referrer" content="no-referrer">
    @include('magazzino._testa')
</head>
<body>
@include('layouts.partials.public-nav')
<main class="m-wrap">
    <h1 style="font-size:1.25rem;margin:0">💬 {{ $tenant->name }}</h1>
    @if ($subject)<p class="m-muted" style="margin:4px 0">{{ $subject }}</p>@endif
    @if (session('ok'))<p class="m-ok">{{ session('ok') }}</p>@endif
    @if ($errors->any())<p class="mg-err">{{ $errors->first() }}</p>@endif

    <details class="mg-box" style="margin:10px 0">
        <summary style="cursor:pointer;font-weight:700;min-height:44px;display:flex;align-items:center">{{ __('🛡️ Come stare sicuro') }}</summary>
        <ul style="margin:8px 0 0;padding-left:20px">
            <li>{{ __('Non pagare con ricariche, carte regalo o criptovalute.') }}</li>
            <li>{{ __('Non dare mai codici SMS, OTP o PIN.') }}</li>
            <li>{{ __('Non aprire link strani.') }}</li>
            <li>{{ __('Se puoi, usa il pagamento protetto: i soldi arrivano a chi vende solo dopo la tua conferma.') }}</li>
        </ul>
    </details>

    @include('chat._bubbles', ['me' => 'cliente', 'names' => ['venditore' => $tenant->name, 'max' => 'M 3.5 (Max)', 'cliente' => $ticket->name]])
    @unless ($ticket->isBlocked())
        @include('chat._write', ['action' => route('chat.write', $ticket->chat_token)])
    @endunless
    @include('chat._report', ['action' => route('chat.report', $ticket->chat_token), 'done' => (bool) $ticket->reported_at && ! $ticket->review_closed_at])
    @include('chat._block', ['action' => route('chat.block', $ticket->chat_token), 'me' => 'cliente'])

    <p class="m-small m-muted">{{ __('Il link di questa chat è solo tuo. La chat la leggiamo solo se qualcuno segnala un problema o se vediamo un pericolo di truffa.') }} <a href="{{ route('privacy') }}">{{ __('Privacy') }}</a></p>
</main>
</body>
</html>
