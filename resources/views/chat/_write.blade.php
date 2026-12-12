{{-- Campo per scrivere, fisso in basso come nelle app. $action --}}
<form method="POST" action="{{ $action }}" class="ch-write">
    @csrf
    <textarea name="body" rows="1" maxlength="2000" required placeholder="{{ __('Scrivi un messaggio…') }}" aria-label="{{ __('Scrivi un messaggio…') }}"></textarea>
    <button type="submit" aria-label="{{ __('Invia') }}">➤</button>
</form>
<style>
    .ch-write{position:sticky;bottom:0;display:flex;gap:8px;align-items:flex-end;padding:10px 0 calc(10px + env(safe-area-inset-bottom));background:linear-gradient(to top,#fff 75%,rgba(255,255,255,0));z-index:5}
    .ch-write textarea{flex:1;min-height:52px;max-height:140px;padding:13px 14px;border:1px solid #d9d9e3;border-radius:26px;font:inherit;font-size:16px;resize:none;box-sizing:border-box}
    .ch-write button{flex:none;width:52px;height:52px;border-radius:50%;border:0;background:#0f766e;color:#fff;font-size:1.3rem;cursor:pointer}
</style>
