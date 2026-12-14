<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Tenant;
use App\Services\HubBillingService;
use App\Support\PayPerUse;
use App\Support\SitoFattoDaNoi;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use RuntimeException;

/** «Sito fatto da noi»: la pagina con le regole, il pagamento su Stripe (anche Klarna/Scalapay) e il rinnovo annuale. */
class SitoFattoDaNoiController extends Controller
{
    public function show(Tenant $tenant): View
    {
        abort_if($tenant->type === 'privato', 404);

        return view('admin.sito-noi', [
            'tenant' => $tenant,
            'preso' => SitoFattoDaNoi::preso($tenant),
            'gratisFino' => SitoFattoDaNoi::gratisFino($tenant),
            'scade' => SitoFattoDaNoi::scade($tenant),
            'rinnovoAperto' => SitoFattoDaNoi::rinnovoAperto($tenant),
            'netto' => SitoFattoDaNoi::nettoCents(),
            'totale' => SitoFattoDaNoi::totaleCents(),
            'iva' => SitoFattoDaNoi::ivaPercent(),
            'regalo' => SitoFattoDaNoi::regaloCents(),
            'mesi' => SitoFattoDaNoi::mesiGratis(),
            'benvenuto' => PayPerUse::welcomeCents(),
        ]);
    }

    public function checkout(Tenant $tenant): RedirectResponse
    {
        abort_if($tenant->type === 'privato', 404);
        $rinnovo = SitoFattoDaNoi::preso($tenant);
        if ($rinnovo && ! SitoFattoDaNoi::rinnovoAperto($tenant)) {
            return back()->with('status', __('Il sito è già pagato fino al :data.', ['data' => SitoFattoDaNoi::scade($tenant)?->timezone(config('app.timezone'))->format('d/m/Y')]));
        }

        $secretKey = config('services.hub_billing.secret_key');
        if (! $secretKey) {
            return back()->withErrors(['sito' => __('Il pagamento online non è ancora attivo: scrivici per il bonifico.')]);
        }

        try {
            $session = (new HubBillingService($secretKey))->createSitoNoiSession(
                $tenant, SitoFattoDaNoi::totaleCents(), $rinnovo, route('admin.sito-noi.return', $tenant), route('admin.sito-noi.show', $tenant),
            );
        } catch (RuntimeException $e) {
            report($e);

            return back()->withErrors(['sito' => __('Non riesco ad aprire la pagina di pagamento: riprova tra un momento.')]);
        }

        return redirect()->away($session['url']);
    }

    public function return(Request $request, Tenant $tenant): RedirectResponse
    {
        $ok = SitoFattoDaNoi::fromStripe((string) $request->query('session_id', ''), $tenant);

        return redirect()->route('admin.sito-noi.show', $tenant)->with('status', $ok || SitoFattoDaNoi::preso($tenant->fresh())
            ? __('Pagamento ricevuto, grazie! Ti abbiamo scritto per email.')
            : __('Il pagamento non risulta ancora: se hai pagato, aggiorna la pagina tra un minuto.'));
    }

    /** Max segna un pagamento arrivato con bonifico o in contanti (solo staff). */
    public function manual(Request $request, Tenant $tenant): RedirectResponse
    {
        abort_unless((bool) $request->user()?->isSuperAdmin(), 403);
        $data = $request->validate(['method' => ['required', 'in:bonifico,contanti']]);

        SitoFattoDaNoi::registra($tenant, SitoFattoDaNoi::totaleCents(), 'manuale-'.$data['method'].'-'.now()->format('YmdHis'));

        return back()->with('status', __('Pagamento segnato.'));
    }
}
