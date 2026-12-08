<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Tenant;
use App\Support\AccountClosure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Pagina «Account»: spegni il sito, elimina l'account (con 30 giorni per ripensarci). */
class AccountController extends Controller
{
    public function show(Tenant $tenant): View
    {
        return view('admin.account.show', [
            'tenant' => $tenant,
            'site' => $tenant->generatedSite,
            'blockers' => $tenant->isClosing() ? [] : AccountClosure::blockers($tenant),
            'graceDays' => AccountClosure::GRACE_DAYS,
        ]);
    }

    public function close(Request $request, Tenant $tenant): RedirectResponse
    {
        $request->validate(['capito' => ['accepted']], ['capito.accepted' => __('Spunta «Ho capito» per continuare.')]);

        if ($blockers = AccountClosure::blockers($tenant)) {
            return back()->withErrors(['capito' => $blockers[0]]);
        }

        AccountClosure::request($tenant, $request->user());

        return redirect()->route('admin.account.show', $tenant)
            ->with('success', __('Fatto: tutto è offline. Il :data cancelliamo l\'account. Fino ad allora puoi annullare.', ['data' => $tenant->fresh()->delete_after?->format('d/m/Y')]));
    }

    public function cancel(Tenant $tenant): RedirectResponse
    {
        AccountClosure::cancel($tenant);

        return redirect()->route('admin.account.show', $tenant)->with('success', __('Eliminazione annullata: tutto è tornato come prima.'));
    }
}
