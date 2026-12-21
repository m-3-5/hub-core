<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Tenant;
use App\Support\PayPerUse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** La campanella (Max 21/12/2026): ricevute e avvisi del credito restano qui, non arrivano più per email uno per uno. */
class NotificheController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();
        $avvisi = $user->notifications()->latest()->limit(60)->get();
        $tenants = Tenant::whereIn('id', $avvisi->pluck('data.tenant_id')->filter()->unique())->get()->keyBy('id');

        $righe = $avvisi->map(function ($n) use ($tenants) {
            $d = $n->data;
            $tenant = $tenants->get($d['tenant_id'] ?? 0);
            $eur = fn ($c) => PayPerUse::euro((int) $c);

            [$icona, $titolo, $testo] = match ($d['tipo'] ?? '') {
                'ricarica' => ['coins', __('Ricarica arrivata: + :n', ['n' => $eur($d['importo_cents'] ?? 0)]), __('Ricevuta n. :numero · credito ora :c', ['numero' => $d['numero'] ?? '', 'c' => $eur($d['credito_cents'] ?? 0)])],
                'ricevuta' => ['card', ($d['descrizione'] ?? '').' · '.$eur($d['importo_cents'] ?? 0), __('Ricevuta n. :numero · credito ora :c', ['numero' => $d['numero'] ?? '', 'c' => $eur($d['credito_cents'] ?? 0)])],
                'fido' => ['shield', __('Credito finito: ricarica per continuare'), __('Stai usando il fido (credito ora :c).', ['c' => $eur($d['credito_cents'] ?? 0)])],
                default => ['bell', (string) ($d['titolo'] ?? __('Avviso')), (string) ($d['testo'] ?? '')],
            };

            return [
                'icona' => $icona, 'titolo' => $titolo, 'testo' => $testo,
                'attivita' => $tenants->count() > 1 ? ($d['tenant_nome'] ?? null) : null,
                'url' => $tenant ? route('admin.credit.show', $tenant) : null,
                'quando' => $n->created_at, 'nuovo' => $n->read_at === null,
            ];
        });

        $user->unreadNotifications()->update(['read_at' => now()]);

        return view('admin.notifiche', ['righe' => $righe]);
    }
}
