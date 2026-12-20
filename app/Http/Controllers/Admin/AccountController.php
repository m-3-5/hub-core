<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Tenant;
use App\Models\ActivityLog;
use App\Models\User;
use App\Notifications\CambioEmailCodiceNotification;
use App\Support\AccountClosure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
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
            'emailInAttesa' => Cache::get(self::chiaveEmail(request()->user()))['email'] ?? null,
        ]);
    }

    public const CODICE_MINUTI = 30;

    private static function chiaveEmail(User $user): string
    {
        return 'cambio-email:'.$user->id;
    }

    /** Passo 1: la nuova email di accesso riceve un codice di 6 cifre. Niente cambia finché il codice non torna giusto. */
    public function emailCodice(Request $request, Tenant $tenant): RedirectResponse
    {
        $user = $request->user();
        $request->merge(['nuova_email' => Str::lower(trim((string) $request->input('nuova_email')))]);
        $dati = $request->validate([
            'nuova_email' => ['required', 'email:rfc', 'max:190', 'unique:users,email', 'not_regex:/@guest\.hub-core\.local$/i'],
        ], [
            'nuova_email.unique' => __('Questa email è già usata da un altro account.'),
        ]);

        $codice = (string) random_int(100000, 999999);
        Cache::put(self::chiaveEmail($user), ['email' => $dati['nuova_email'], 'hash' => Hash::make($codice), 'tentativi' => 0], now()->addMinutes(self::CODICE_MINUTI));

        try {
            Notification::route('mail', $dati['nuova_email'])->notify(new CambioEmailCodiceNotification($codice));
        } catch (\Throwable $e) {
            Log::warning('Codice cambio email non inviato', ['message' => $e->getMessage()]);

            return back()->withErrors(['nuova_email' => __('Non riesco a mandare l\'email adesso: riprova tra poco.')]);
        }

        return redirect()->to(route('admin.account.show', $tenant).'#accesso')
            ->with('success', __('Ti abbiamo mandato un codice a :email: scrivilo qui sotto.', ['email' => $dati['nuova_email']]));
    }

    /** Passo 2: codice giusto = l'email di accesso cambia. Attività, credito, token, consensi e collegamenti restano dove sono (sono legati all'account, non all'email). */
    public function emailConferma(Request $request, Tenant $tenant): RedirectResponse
    {
        $user = $request->user();
        $request->validate(['codice' => ['required', 'digits:6']], ['codice.digits' => __('Il codice ha 6 cifre.')]);
        $chiave = self::chiaveEmail($user);
        $attesa = Cache::get($chiave);

        if (! $attesa) {
            return back()->withErrors(['codice' => __('Il codice è scaduto: chiedine uno nuovo.')]);
        }
        if (! Hash::check((string) $request->input('codice'), $attesa['hash'])) {
            $attesa['tentativi']++;
            $attesa['tentativi'] >= 5 ? Cache::forget($chiave) : Cache::put($chiave, $attesa, now()->addMinutes(self::CODICE_MINUTI));

            return back()->withErrors(['codice' => __('Codice sbagliato.')]);
        }
        if (User::whereRaw('LOWER(email) = ?', [$attesa['email']])->exists()) {
            Cache::forget($chiave);

            return back()->withErrors(['codice' => __('Questa email è già usata da un altro account.')]);
        }

        $vecchia = $user->email;
        $user->forceFill(['email' => $attesa['email'], 'email_verified_at' => now()])->save();
        Cache::forget($chiave);
        ActivityLog::record($tenant, 'account.email_cambiata', input: ['da' => $vecchia, 'a' => $attesa['email']]);

        return redirect()->to(route('admin.account.show', $tenant).'#accesso')
            ->with('success', __('Fatto: da ora entri con :email. Se è una Gmail, puoi usare anche «Continua con Google».', ['email' => $attesa['email']]));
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
