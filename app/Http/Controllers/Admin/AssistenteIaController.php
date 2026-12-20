<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Operatore\OperatoreConsenso;
use App\Models\Tenant;
use App\Support\Operatore\ConsensoTesto;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Consenso del titolare all'assistente IA Max Junior, con la spunta (Max 19/12/2026).
 * Lo accetta solo chi fa parte dell'attività (non Max al posto di un cliente, nemmeno in «vista cliente»);
 * Max lo dà solo per le attività di M 3.5 (config hub.attivita_titolare_max). Revocare possono sia il titolare sia Max.
 */
class AssistenteIaController extends Controller
{
    public function show(Request $request, Tenant $tenant): View
    {
        return view('admin.assistente-ia.show', [
            'tenant' => $tenant,
            'parti' => ConsensoTesto::parti($tenant),
            'consenso' => OperatoreConsenso::valido($tenant->id),
            'puoAccettare' => $request->user()->puoFirmarePer($tenant),
        ]);
    }

    public function accetta(Request $request, Tenant $tenant): RedirectResponse
    {
        abort_unless($request->user()->puoFirmarePer($tenant), 403, __('Il consenso lo dà solo il titolare dell\'attività.'));

        $dati = $request->validate([
            'nome_titolare' => ['required', 'string', 'min:3', 'max:120'],
            'accetto' => ['accepted'],
        ], [
            'accetto.accepted' => __('Per attivare Max Junior metti la spunta.'),
            'nome_titolare.required' => __('Scrivi il tuo nome e cognome.'),
        ]);

        if (! OperatoreConsenso::attivo($tenant->id)) {
            OperatoreConsenso::revoca($tenant->id, $request->user()->id); // consensi di versioni vecchie
            OperatoreConsenso::create([
                'tenant_id' => $tenant->id,
                'user_id' => $request->user()->id,
                'nome_titolare' => trim(strip_tags($dati['nome_titolare'])),
                'versione' => OperatoreConsenso::VERSIONE,
                'lingua' => app()->getLocale(),
                'testo' => ConsensoTesto::comeTesto($tenant),
                'ip' => $request->ip(),
                'accettato_il' => now(),
            ]);
            ActivityLog::record($tenant, 'operatore.consenso_dato', input: [
                'versione' => OperatoreConsenso::VERSIONE,
                'da' => $request->user()->email,
                'come' => $request->user()->getAttribute('is_super_admin') ? 'super_admin_titolare' : 'titolare',
            ]);
        }

        return back()->with('success', __('Grazie: consenso registrato. Max Junior può lavorare per la tua attività.'));
    }

    public function revoca(Request $request, Tenant $tenant): RedirectResponse
    {
        if (OperatoreConsenso::revoca($tenant->id, $request->user()->id) > 0) {
            ActivityLog::record($tenant, 'operatore.consenso_revocato');
        }

        return back()->with('success', __('Consenso revocato: Max Junior non lavora più per la tua attività.'));
    }
}
