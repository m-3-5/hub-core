@extends('layouts.admin')

@section('title', __('Account — :nome', ['nome' => $tenant->name]))

@section('content')
<style>
    .acc { max-width: 560px; margin: 0 auto; }
    .acc-card { background: #fff; border-radius: 20px; padding: 20px; box-shadow: 0 2px 16px rgba(15,23,42,.06); margin-bottom: 16px; }
    .acc-card h2 { margin: 0 0 6px; font-size: 1.1rem; }
    .acc-card p, .acc-card li { color: #555; font-size: .95rem; line-height: 1.45; }
    .acc-card ul { padding-left: 20px; margin: 8px 0 14px; }
    .acc-btn { display: flex; width: 100%; min-height: 52px; align-items: center; justify-content: center; border: 0; border-radius: 14px; font-size: 1rem; font-weight: 700; cursor: pointer; text-decoration: none; }
    .acc-btn-grey { background: #eef2f7; color: #1e293b; }
    .acc-btn-red { background: #dc2626; color: #fff; }
    .acc-btn-green { background: #16a34a; color: #fff; }
    .acc-check { display: flex; gap: 10px; align-items: flex-start; margin: 0 0 14px; font-size: .95rem; }
    .acc-check input { width: 22px; height: 22px; flex-shrink: 0; margin-top: 1px; }
    .acc-state { display: inline-block; padding: 4px 10px; border-radius: 999px; font-size: .85rem; font-weight: 700; }
</style>

<div class="acc">
    <p style="margin:0 0 8px"><a href="{{ route('admin.profile.edit', $tenant) }}" style="display:inline-flex;align-items:center;min-height:44px">{{ __('← Profilo') }}</a></p>
    <h1 style="margin:0 0 16px;font-size:1.4rem">⚙️ {{ __('Account') }}</h1>
    @error('tagline')<div class="alert alert-warning">{{ $message }}</div>@enderror

    @php $io = auth()->user(); $gmail = str_ends_with(strtolower($io->email), '@gmail.com') || str_ends_with(strtolower($io->email), '@googlemail.com'); @endphp
    <div class="acc-card" id="accesso">
        <h2>🔑 {{ __('Accesso') }}</h2>
        <p style="margin:0 0 4px">{{ __('Entri con questa email:') }}</p>
        <p style="margin:0 0 10px;font-size:1.05rem;font-weight:700;color:#0f172a;word-break:break-all">{{ $io->email }}</p>
        <p style="margin:0 0 14px">
            @if ($gmail)
                ✅ {{ __('È una Gmail: puoi entrare anche con «Continua con Google».') }}
            @else
                {{ __('Per entrare con «Continua con Google» l\'email di accesso deve essere la tua Gmail: cambiala qui sotto.') }}
            @endif
        </p>
        <details @if ($errors->has('nuova_email') || $errors->has('codice') || $emailInAttesa) open @endif>
            <summary style="cursor:pointer;min-height:44px;display:flex;align-items:center;font-weight:700;color:#2563eb">✏️ {{ __('Cambia email di accesso') }}</summary>
            <p style="font-size:.9rem">{{ __('Attività, credito, token, consensi e Facebook restano tutti: cambia solo l\'email con cui entri.') }}</p>
            <form method="POST" action="{{ route('admin.account.email', $tenant) }}" style="margin-bottom:12px">
                @csrf
                <label for="nuova_email" style="font-weight:600">{{ __('Nuova email') }}</label>
                <input type="email" id="nuova_email" name="nuova_email" value="{{ old('nuova_email', $emailInAttesa) }}" required autocomplete="email" style="width:100%;min-height:48px;padding:0 12px;border:1px solid #cbd5e1;border-radius:12px;font-size:1rem;margin:6px 0 10px">
                @error('nuova_email')<p style="color:#b91c1c;margin:0 0 10px">{{ $message }}</p>@enderror
                <button class="acc-btn acc-btn-grey" type="submit">📩 {{ __('Mandami il codice') }}</button>
            </form>
            @if ($emailInAttesa)
                <form method="POST" action="{{ route('admin.account.email.conferma', $tenant) }}">
                    @csrf
                    <label for="codice" style="font-weight:600">{{ __('Codice arrivato a :email', ['email' => $emailInAttesa]) }}</label>
                    <input type="text" id="codice" name="codice" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" required autocomplete="one-time-code" style="width:100%;min-height:52px;padding:0 12px;border:1px solid #cbd5e1;border-radius:12px;font-size:1.4rem;letter-spacing:.3em;text-align:center;margin:6px 0 10px">
                    @error('codice')<p style="color:#b91c1c;margin:0 0 10px">{{ $message }}</p>@enderror
                    <button class="acc-btn acc-btn-green" type="submit">✅ {{ __('Conferma la nuova email') }}</button>
                </form>
            @endif
        </details>
    </div>

    @if ($tenant->isClosing())
        <div class="acc-card" style="border:2px solid #dc2626">
            <h2>🗑️ {{ __('Account in eliminazione') }}</h2>
            <p>{{ __('Tutto è offline. Il :data cancelliamo l\'account per sempre.', ['data' => $tenant->delete_after?->format('d/m/Y')]) }}</p>
            <form method="POST" action="{{ route('admin.account.cancel', $tenant) }}">
                @csrf
                <button class="acc-btn acc-btn-green" type="submit">↩️ {{ __('Annulla l\'eliminazione') }}</button>
            </form>
        </div>
    @else
        @if ($site && $site->isPublished())
            <div class="acc-card">
                <h2>🌐 {{ __('Il tuo sito') }}
                    @if ($site->isOffline())
                        <span class="acc-state" style="background:#fee2e2;color:#991b1b">{{ __('Offline') }}</span>
                    @else
                        <span class="acc-state" style="background:#dcfce7;color:#166534">{{ __('Online') }}</span>
                    @endif
                </h2>
                <p>{{ $site->isOffline() ? __('Nessuno lo vede. Resta salvato: lo riaccendi quando vuoi.') : __('Lo vedono tutti. Se lo spegni resta salvato e lo riaccendi quando vuoi.') }}</p>
                <form method="POST" action="{{ route('admin.sitebuilder.visibility', $tenant) }}" @unless ($site->isOffline()) onsubmit="return confirm({{ \Illuminate\Support\Js::from(__('Spegnere il sito? Nessuno lo vedrà finché non lo riaccendi.')) }})" @endunless>
                    @csrf
                    <button class="acc-btn {{ $site->isOffline() ? 'acc-btn-green' : 'acc-btn-grey' }}" type="submit">
                        {{ $site->isOffline() ? '💡 '.__('Riaccendi il sito') : '⏻ '.__('Spegni il sito') }}
                    </button>
                </form>
            </div>
        @endif

        <div class="acc-card">
            <h2>🗑️ {{ __('Elimina account') }}</h2>
            <ul>
                <li>{{ __('Sito, promo, annunci e prodotti vanno offline subito.') }}</li>
                <li>{{ __('Dopo :giorni giorni cancelliamo tutto per sempre: dati, foto, testi e chat.', ['giorni' => $graceDays]) }}</li>
                <li>{{ __('Prima di allora puoi annullare.') }}</li>
                <li>{{ __('Teniamo solo fatture e ricevute per 10 anni, come chiede la legge.') }}</li>
            </ul>

            @if ($blockers)
                <div class="alert alert-warning" style="margin-bottom:0">
                    <strong>{{ __('Prima devi sistemare questo:') }}</strong>
                    <ul style="margin:6px 0 0">
                        @foreach ($blockers as $b)<li>{{ $b }}</li>@endforeach
                    </ul>
                </div>
            @else
                <form method="POST" action="{{ route('admin.account.close', $tenant) }}" onsubmit="return confirm({{ \Illuminate\Support\Js::from(__('Eliminare l\'account? Hai :giorni giorni per annullare.', ['giorni' => $graceDays])) }})">
                    @csrf
                    <label class="acc-check">
                        <input type="checkbox" name="capito" value="1" required>
                        <span>{{ __('Ho capito: dopo :giorni giorni non si potrà più recuperare niente.', ['giorni' => $graceDays]) }}</span>
                    </label>
                    @error('capito')<p style="color:#b91c1c;margin:0 0 10px">{{ $message }}</p>@enderror
                    <button class="acc-btn acc-btn-red" type="submit">{{ __('Elimina account') }}</button>
                </form>
            @endif
        </div>
    @endif

    <p style="font-size:.85rem;color:#777;text-align:center"><a href="{{ route('privacy') }}#eliminazione">{{ __('Come trattiamo i tuoi dati') }}</a></p>
</div>
@endsection
