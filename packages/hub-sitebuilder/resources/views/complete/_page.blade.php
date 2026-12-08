{{-- «Completa il tuo sito»: pagine da app sul telefono, una cosa per schermata, tasto fisso in basso. --}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <title>@yield('title') | {{ $tenant->name }}</title>
    @include('quick-site._head')
    <meta name="referrer" content="no-referrer">
    <style>
        .cs-top { display: flex; align-items: center; gap: 10px; min-height: 48px; }
        .cs-back { display: inline-flex; align-items: center; justify-content: center; width: 48px; height: 48px; border-radius: 14px; background: var(--card); color: var(--ink); text-decoration: none; font-size: 1.4rem; flex: none; }
        .cs-top span { font-weight: 800; color: var(--c-dark); overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .cs-free { display: inline-block; font-size: .85rem; font-weight: 800; color: #166534; background: #e8f7ee; padding: 5px 12px; border-radius: 99px; }
        .cs-pick { display: flex; align-items: center; gap: 16px; padding: 16px; border: 2px dashed var(--line); border-radius: 20px; background: var(--card); cursor: pointer; margin: 0 0 14px; position: relative; }
        .cs-pick input[type=file] { position: absolute; opacity: 0; width: 1px; height: 1px; }
        .cs-pick .ico { flex: none; width: 84px; height: 84px; border-radius: 18px; background: var(--paper); display: grid; place-items: center; font-size: 2.2rem; overflow: hidden; border: 1px solid var(--line); }
        .cs-pick .ico img { width: 100%; height: 100%; object-fit: contain; }
        .cs-pick b { display: block; font-size: 1.1rem; }
        .cs-pick small { color: var(--muted); }
        .cs-more { margin: 14px 0; }
        .cs-more summary { cursor: pointer; font-weight: 800; color: var(--c-dark); min-height: 44px; display: flex; align-items: center; }
        .cs-more p { color: var(--muted); margin: 6px 0; }
        @media (prefers-color-scheme: dark) { .cs-free { background: #12301f; color: #86efac; } }
    </style>
    @stack('head')
</head>
<body>
<main class="qs">
    <div class="cs-top">
        <a class="cs-back" href="{{ $back }}" aria-label="{{ __('Indietro') }}">←</a>
        <span>{{ $tenant->name }}</span>
    </div>
    @if ($errors->any())<div class="qs-err" role="alert" style="margin-top:12px">{{ $errors->first() }}</div>@endif
    @yield('content')
</main>
@yield('bar')
<script>
    // Foto rimpicciolite sul telefono prima dell'invio (meno attesa, meno peso).
    window.csShrink = async function (input, max) {
        const files = [...input.files].slice(0, max);
        if (!files.length || !window.DataTransfer || !window.createImageBitmap) return files;
        const dt = new DataTransfer();
        for (const f of files) {
            try {
                const bmp = await createImageBitmap(f);
                const k = Math.min(1, 1600 / Math.max(bmp.width, bmp.height));
                const c = document.createElement('canvas');
                c.width = Math.round(bmp.width * k); c.height = Math.round(bmp.height * k);
                c.getContext('2d').drawImage(bmp, 0, 0, c.width, c.height);
                const png = f.type === 'image/png';
                const blob = await new Promise(r => c.toBlob(r, png ? 'image/png' : 'image/jpeg', 0.85));
                dt.items.add(blob ? new File([blob], f.name.replace(/\.\w+$/, '') + (png ? '.png' : '.jpg'), { type: blob.type }) : f);
            } catch (e) { dt.items.add(f); }
        }
        input.files = dt.files;
        return [...input.files];
    };
    // Un solo invio: il tasto dice che sta lavorando (il controllo delle foto può durare qualche secondo).
    document.querySelectorAll('form[data-busy]').forEach(f => f.addEventListener('submit', () => {
        const b = document.querySelector('[form="' + f.id + '"][type=submit], #' + f.id + ' [type=submit]');
        if (b) { b.disabled = true; b.textContent = f.dataset.busy; }
    }));
</script>
@stack('scripts')
</body>
</html>
