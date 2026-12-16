<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Prenotazione;
use App\Models\Tenant;
use App\Support\Prenotazioni;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * API firmate (piramide35 → inm35.it) delle prenotazioni: prenota, le mie, una con la chat, scrivi, annulla.
 * Il cliente è riconosciuto dall'email che piramide35 ha già verificato (accesso con codice o Google).
 */
class PrenotazioniApiController extends Controller
{
    public function prenota(Request $request): JsonResponse
    {
        $d = $request->validate([
            'tenant_id' => ['required', 'integer'],
            'prodotto_id' => ['nullable', 'integer'],
            'prodotto' => ['required', 'string', 'min:2', 'max:250'],
            'quantita' => ['nullable', 'integer', 'min:1', 'max:99'],
            'messaggio' => ['nullable', 'string', 'max:1000'],
            'email' => ['required', 'email', 'max:190'],
            'nome' => ['nullable', 'string', 'max:120'],
            'rif' => ['nullable', 'string', 'max:60'],
            'comune' => ['nullable', 'string', 'max:80'],
            'origine' => ['nullable', 'regex:/^[a-z0-9_-]{1,40}$/i'],
            'lingua' => ['nullable', \Illuminate\Validation\Rule::in(\App\Support\Lingua::accettate())],
        ]);
        $t = Tenant::query()->where('type', '!=', 'privato')->find($d['tenant_id']);
        if (! $t) {
            return response()->json(['message' => 'Attività non trovata.'], 404);
        }
        // Niente raffiche: al massimo 10 prenotazioni aperte per cliente
        if (Prenotazione::where('cliente_email', Str::lower($d['email']))->whereIn('stato', ['in_attesa', 'proposta'])->count() >= 10) {
            return response()->json(['message' => 'Hai già 10 prenotazioni in attesa.'], 429);
        }

        return response()->json(['prenotazione' => Prenotazioni::crea($t, $d)->load('tenant')->perCliente()], 201);
    }

    public function mie(Request $request): JsonResponse
    {
        $email = Str::lower($request->validate(['email' => ['required', 'email']])['email']);

        return response()->json(['prenotazioni' => Prenotazione::with('tenant')->where('cliente_email', $email)->latest('updated_at')->limit(50)->get()
            ->map(fn (Prenotazione $p) => $p->perCliente())->all()]);
    }

    public function una(Request $request): JsonResponse
    {
        $p = $this->sua($request);

        return $p ? response()->json(['prenotazione' => $p->load('tenant', 'messaggi')->perCliente(true)]) : response()->json(['message' => 'Non trovata.'], 404);
    }

    public function scrivi(Request $request): JsonResponse
    {
        $testo = $request->validate(['testo' => ['required', 'string', 'min:1', 'max:2000']])['testo'];
        $p = $this->sua($request);
        if (! $p || $p->stato === 'annullata') {
            return response()->json(['message' => 'Non trovata.'], 404);
        }
        Prenotazioni::scrivi($p, 'cliente', $testo);

        return response()->json(['prenotazione' => $p->fresh()->load('tenant', 'messaggi')->perCliente(true)]);
    }

    public function annulla(Request $request): JsonResponse
    {
        $p = $this->sua($request);
        if (! $p || ! $p->aperta()) {
            return response()->json(['message' => 'Non si può annullare.'], 422);
        }
        Prenotazioni::annulla($p);

        return response()->json(['ok' => true]);
    }

    private function sua(Request $request): ?Prenotazione
    {
        $d = $request->validate(['id' => ['required', 'integer'], 'email' => ['required', 'email']]);

        return Prenotazione::where('id', $d['id'])->where('cliente_email', Str::lower($d['email']))->first();
    }
}
