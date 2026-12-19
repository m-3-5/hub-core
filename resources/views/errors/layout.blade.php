{{--
    Pagine di errore di inm35.it (collaudo 19/12/2026: prima c'erano quelle inglesi di Laravel).
    Pagina da sola, senza database né sessione: deve aprirsi anche quando il resto è rotto.
    Parametri: $codice, $titolo, $testo, $azioni (bool: tasti «Torna indietro» e «Vai alla home»).
--}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#6366f1">
    <meta name="robots" content="noindex">
    <title>{{ $titolo }} · inm35.it</title>
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body { min-height: 100vh; display: flex; align-items: center; justify-content: center; padding: 24px 16px; font-family: -apple-system, "Segoe UI", system-ui, sans-serif; background: radial-gradient(120% 80% at 50% 0%, #eef0ff 0%, #f6f6fa 60%); color: #17171f; line-height: 1.5; }
        .err { width: 100%; max-width: 420px; text-align: center; }
        .err img { display: block; margin: 0 auto; width: 112px; height: 112px; border-radius: 50%; object-fit: cover; box-shadow: 0 10px 30px rgba(79, 70, 229, .25); border: 4px solid #fff; }
        .err .codice { display: inline-block; margin-top: 18px; padding: 4px 12px; border-radius: 999px; background: #e0e7ff; color: #4338ca; font-weight: 700; font-size: .85rem; letter-spacing: .04em; }
        .err h1 { margin-top: 10px; font-size: 1.6rem; line-height: 1.2; }
        .err p { margin-top: 10px; color: #55556a; }
        .err .tasti { display: grid; gap: 10px; margin-top: 24px; }
        .err a { display: flex; align-items: center; justify-content: center; min-height: 52px; border-radius: 16px; font-weight: 700; text-decoration: none; }
        .err a.pieno { background: #4f46e5; color: #fff; }
        .err a.vuoto { background: #fff; color: #17171f; border: 1px solid #e3e3ee; }
        .err .marchio { margin-top: 28px; font-size: .85rem; color: #8a8a9a; }
        .err .marchio a { display: inline; min-height: 0; color: inherit; font-weight: 600; }
    </style>
</head>
<body>
<main class="err">
    <img src="{{ asset('images/max-junior/max-junior-pc.jpg') }}" alt="Max Junior">
    <span class="codice">{{ $codice }}</span>
    <h1>{{ $titolo }}</h1>
    <p>{{ $testo }}</p>
    @if ($azioni ?? true)
        <div class="tasti">
            <a class="pieno" href="{{ url('/') }}">{{ __('Vai alla home') }}</a>
            <a class="vuoto" href="javascript:history.back()">{{ __('Torna indietro') }}</a>
        </div>
    @endif
    <p class="marchio"><a href="{{ url('/') }}">inm35.it</a> · M 3.5 S.R.L.</p>
</main>
</body>
</html>
