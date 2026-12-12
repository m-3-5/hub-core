{{-- Testa comune del percorso veloce dal QR dei manifesti: grafica da app sul telefono, tasti grandi, poco testo. --}}
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="robots" content="noindex">
<meta name="theme-color" content="#6366f1">
@include('layouts.partials.favicon')
<style>
    :root { --c: #6366f1; --c-dark: #4338ca; --c-soft: #eef0ff; --ink: #16162a; --muted: #5e6072; --paper: #fff; --card: #f6f6fb; --line: #e2e2ec; --wa: #16a34a; --err: #b91c1c; }
    * { box-sizing: border-box; }
    html, body { margin: 0; }
    body { font-family: system-ui, -apple-system, 'Segoe UI', Roboto, sans-serif; color: var(--ink); background: var(--paper); line-height: 1.45; font-size: 18px; }
    .qs { max-width: 560px; margin: 0 auto; padding: 18px 18px 140px; }
    .qs-brand { display: flex; justify-content: space-between; align-items: center; font-weight: 800; color: var(--c-dark); font-size: 1rem; min-height: 40px; }
    .qs-brand a { color: inherit; text-decoration: none; }
    .qs-lang { display: flex; gap: 4px; }
    .qs-lang a { min-width: 40px; min-height: 36px; display: inline-flex; align-items: center; justify-content: center; border-radius: 10px; color: var(--muted); font-size: .85rem; font-weight: 800; text-decoration: none; }
    .qs-lang a[aria-current] { background: var(--c-soft); color: var(--c-dark); }
    .qs-gift { display: inline-flex; gap: 6px; align-items: center; background: #fff4d6; color: #8a5a00; font-weight: 800; font-size: .95rem; padding: 8px 14px; border-radius: 99px; margin-top: 14px; }
    .qs h1 { font-size: clamp(1.8rem, 8vw, 2.4rem); line-height: 1.12; letter-spacing: -.02em; margin: 12px 0 8px; text-wrap: balance; }
    .qs-sub { color: var(--muted); margin: 0 0 18px; }
    .qs-field { display: block; margin: 0 0 16px; }
    .qs-field b { display: block; font-size: 1.05rem; margin-bottom: 6px; }
    .qs-field small { color: var(--muted); font-weight: 400; font-size: .9rem; }
    .qs-field input, .qs-field textarea { width: 100%; font: inherit; font-size: 1.1rem; padding: 14px 16px; border: 2px solid var(--line); border-radius: 16px; background: var(--paper); color: var(--ink); }
    .qs-field textarea { min-height: 120px; resize: vertical; }
    .qs-field input:focus, .qs-field textarea:focus { outline: none; border-color: var(--c); box-shadow: 0 0 0 4px var(--c-soft); }
    .qs-btn { display: flex; align-items: center; justify-content: center; gap: 10px; width: 100%; min-height: 60px; padding: 0 22px; border: 0; border-radius: 18px; background: var(--c); color: #fff; font: inherit; font-weight: 800; font-size: 1.15rem; text-decoration: none; cursor: pointer; box-shadow: 0 10px 24px rgba(99,102,241,.32); }
    .qs-btn:active { transform: scale(.98); }
    .qs-btn--wa { background: var(--wa); box-shadow: 0 10px 24px rgba(22,163,74,.28); }
    .qs-btn--light { background: var(--card); color: var(--ink); box-shadow: none; border: 2px solid var(--line); }
    .qs-err { background: #fdecec; color: var(--err); border-radius: 14px; padding: 12px 14px; font-weight: 600; margin: 0 0 14px; }
    .qs-ok { background: #e8f7ee; color: #166534; border-radius: 14px; padding: 12px 14px; font-weight: 600; margin: 0 0 14px; }
    .qs-help { display: flex; align-items: center; justify-content: center; gap: 8px; color: var(--wa); font-weight: 800; text-decoration: none; min-height: 52px; margin-top: 10px; }
    .qs-note { color: var(--muted); font-size: .9rem; text-align: center; margin: 8px 0 0; }
    .qs-bar { position: fixed; left: 0; right: 0; bottom: 0; z-index: 30; padding: 12px 16px calc(12px + env(safe-area-inset-bottom)); background: var(--paper); box-shadow: 0 -8px 24px rgba(20,20,50,.12); }
    .qs-bar > * { max-width: 560px; margin-left: auto; margin-right: auto; }
    @media (prefers-color-scheme: dark) {
        :root { --c: #818cf8; --c-dark: #a5b4fc; --c-soft: #23244a; --ink: #ececf4; --muted: #a6a8bb; --paper: #111118; --card: #1b1b26; --line: #2f2f40; }
        .qs-gift { background: #3a2f12; color: #fcd57a; }
    }
</style>
