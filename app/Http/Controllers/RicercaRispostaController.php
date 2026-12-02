<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Api\RicercaLocaleController;
use App\Models\RichiestaDomanda;
use App\Notifications\RispostaCittadinoNotification;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Throwable;

/**
 * Tasti «Sì / No» dell'email all'azienda (link firmato). Con «Sì»: la ricerca impara la parola per quell'azienda,
 * il cittadino che ha lasciato l'email viene avvisato, Max riceve una copia.
 */
class RicercaRispostaController extends Controller
{
    public function risposta(RichiestaDomanda $domanda, string $risposta): View
    {
        abort_unless(in_array($risposta, ['si', 'no'], true), 404);
        $domanda->loadMissing('richiesta', 'tenant');
        $prima = $domanda->risposta === null;

        if ($prima) {
            $domanda->update(['risposta' => $risposta, 'risposto_il' => now()]);

            if ($risposta === 'si') {
                $t = $domanda->tenant;
                $t->update(['parole_imparate' => Str::limit(trim($t->parole_imparate."\n".$domanda->richiesta->testo), 2000, '')]);
                $r = $domanda->richiesta;
                $primoSi = $r->stato !== 'risposta';
                $r->update(['stato' => 'risposta']);

                try {
                    if ($primoSi && $r->email) {
                        Notification::route('mail', $r->email)->notify(new RispostaCittadinoNotification($domanda));
                    }
                } catch (Throwable $e) {
                    Log::warning('Risposta al cittadino non inviata', ['domanda' => $domanda->id, 'message' => $e->getMessage()]);
                }
                RicercaLocaleController::avvisaMax($r, 'risposta', [$t->name]);
            }
        }

        return view('ricerca.risposta', ['domanda' => $domanda, 'risposta' => $domanda->risposta]);
    }
}
