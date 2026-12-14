<?php

namespace App\Http\Controllers;

use App\Services\GuestAccount;
use App\Support\EmailLogin;
use App\Support\PontePiramide;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/** Fase 8: passaggio con un tocco tra piramide35.com e inm35.it (vedi App\Support\PontePiramide). */
class PontePiramideController extends Controller
{
    /** Arrivo da piramide35.com con il biglietto: si entra con la stessa email (se manca, nasce l'account «privato» come con il link via email). */
    public function daPiramide(Request $request): RedirectResponse
    {
        $dati = PontePiramide::leggi((string) $request->query('t'), 'p2h');
        if (! $dati) {
            return redirect()->route('email-login.show', ['next' => '/app'])
                ->with('error', __('Il passaggio da Piramide 3.5 è scaduto. Entra con il link via email.'));
        }

        $esiste = User::whereRaw('LOWER(email) = ?', [$dati['email']])->first();
        // Lo staff entra solo con la password, come per il link via email
        if ($esiste?->isSuperAdmin()) {
            return redirect()->route('admin.login');
        }
        $user = $esiste ?? EmailLogin::userFor($dati['email']);

        if ($request->user() && $request->user()->id !== $user->id) {
            Auth::logout();
        }
        if (! $user->email_verified_at) {
            $user->forceFill(['email_verified_at' => now()])->save();
        }
        Auth::login($user, true);
        $request->session()->regenerate();

        return redirect()->to(PontePiramide::percorso($dati['vai']));
    }

    /** Verso piramide35.com: chi è dentro con un'email verificata ci arriva già dentro; gli altri arrivano e basta. */
    public function versoPiramide(Request $request): RedirectResponse
    {
        $base = config('hub.annunci_condivisi.piramide_url');
        $vai = PontePiramide::percorso($request->query('vai'));
        $user = $request->user();

        if ($user && $user->email_verified_at && PontePiramide::attivo() && ! str_ends_with(strtolower($user->email), GuestAccount::GUEST_EMAIL_DOMAIN)) {
            return redirect()->away($base.'/app/da-inm35?'.http_build_query(['t' => PontePiramide::crea($user->email, $vai, 'h2p')]));
        }

        return redirect()->away($base.$vai);
    }
}
