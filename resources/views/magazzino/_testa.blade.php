{{-- Testa comune delle pagine del Magazzino 35 (telefono prima di tutto: tasti da 48 px, leggibile a 320 px) --}}
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="csrf-token" content="{{ csrf_token() }}">
@include('layouts.partials.favicon')
<meta name="theme-color" content="#0f766e">
@include('classifieds.partials.mobile-css')
@include('layouts.partials.ui')
<style>
    .mg-top{display:flex;gap:8px;align-items:center;justify-content:space-between;flex-wrap:wrap}
    .mg-top h1{margin:0;font-size:1.35rem}
    .mg-azioni{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:8px;margin:14px 0}
    .mg-b{display:flex;align-items:center;justify-content:center;gap:6px;min-height:52px;padding:10px 12px;border-radius:14px;border:1px solid #d6e7e4;background:#fff;color:#0f3d38;font-weight:700;text-decoration:none;font-size:1rem;cursor:pointer;text-align:center}
    .mg-b--pieno{background:#0f766e;border-color:#0f766e;color:#fff}
    .mg-b--rosso{background:#fff5f5;border-color:#f3caca;color:#9b1c1c}
    .mg-campo{width:100%;min-height:52px;padding:12px 14px;border:1px solid #d9d9e3;border-radius:14px;font:inherit;font-size:16px;box-sizing:border-box;background:#fff}
    .mg-l{display:block;font-weight:700;margin:12px 0 6px}
    .mg-box{border:1px solid #e3ecea;border-radius:18px;padding:14px;margin:14px 0;background:#f8fbfa}
    .mg-box h2{font-size:1.05rem;margin:0 0 6px}
    .mg-num{font-size:1.6rem;font-weight:800;color:#0f766e}
    .mg-chips{display:flex;gap:8px;overflow-x:auto;padding:4px 0 8px;scrollbar-width:none}
    .mg-chip{flex:none;display:inline-flex;align-items:center;min-height:44px;padding:0 14px;border-radius:999px;border:1px solid #d6e7e4;background:#fff;color:#0f3d38;text-decoration:none;font-weight:600;white-space:nowrap}
    .mg-chip[aria-current="true"]{background:#0f766e;color:#fff;border-color:#0f766e}
    .mg-lista{list-style:none;margin:0;padding:0;display:grid;gap:8px}
    .mg-p{display:grid;grid-template-columns:56px minmax(0,1fr) auto;gap:10px;align-items:center;padding:10px;border:1px solid #e5e5ee;border-radius:16px;background:#fff;color:inherit;text-decoration:none;min-height:64px}
    .mg-p img,.mg-ph{width:56px;height:56px;border-radius:12px;object-fit:cover;background:#eef5f3;display:flex;align-items:center;justify-content:center;font-size:1.5rem}
    .mg-p b{display:block;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
    .mg-p small{color:#667;display:block;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
    .mg-q{min-width:52px;text-align:center;font-weight:800;font-size:1.1rem;padding:6px 8px;border-radius:12px;background:#eef5f3;color:#0f3d38}
    .mg-q--basso{background:#fde8e8;color:#9b1c1c}
    .mg-pm{display:grid;grid-template-columns:1fr 1.2fr 1fr;gap:8px;align-items:stretch}
    .mg-pm button{min-height:64px;font-size:1.6rem;font-weight:800;border-radius:16px;border:0;cursor:pointer}
    .mg-pm .meno{background:#fde8e8;color:#9b1c1c}
    .mg-pm .piu{background:#0f766e;color:#fff}
    .mg-pm .ora{display:flex;flex-direction:column;align-items:center;justify-content:center;border-radius:16px;background:#fff;border:1px solid #e5e5ee}
    .mg-pm .ora b{font-size:1.9rem;line-height:1}
    .mg-int{display:flex;gap:12px;align-items:center;justify-content:space-between;min-height:56px;padding:10px 12px;border:1px solid #e5e5ee;border-radius:14px;background:#fff;margin:8px 0}
    .mg-int small{display:block;color:#667}
    .mg-sw{flex:none;width:58px;height:34px;border-radius:999px;border:0;background:#cfd8dc;position:relative;cursor:pointer}
    .mg-sw::after{content:"";position:absolute;top:4px;left:4px;width:26px;height:26px;border-radius:50%;background:#fff;transition:left .15s}
    .mg-sw[aria-pressed="true"]{background:#0f766e}
    .mg-sw[aria-pressed="true"]::after{left:28px}
    .mg-mov{list-style:none;margin:0;padding:0;font-size:.92rem}
    .mg-mov li{display:flex;justify-content:space-between;gap:8px;padding:8px 0;border-bottom:1px solid #eef}
    .mg-err{background:#fde8e8;color:#8a1c1c;padding:12px 14px;border-radius:12px}
    @media (max-width:360px){.mg-azioni{grid-template-columns:1fr}}
</style>
