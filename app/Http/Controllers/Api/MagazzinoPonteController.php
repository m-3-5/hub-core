<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Tenant;
use App\Support\ListinoFile;
use App\Support\Magazzino;
use App\Support\PonteMagazzino;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;

/** Fase 8: riceve l'elenco dei prodotti dal gestionale del negozio (JSON o CSV). Formato in docs/PONTE-MAGAZZINO.md. */
class MagazzinoPonteController extends Controller
{
    public function ricevi(Request $request, string $tenantSlug): JsonResponse
    {
        $tenant = Tenant::query()->where('slug', $tenantSlug)->first();
        if (! $tenant || ! PonteMagazzino::valida($tenant, $request->bearerToken())) {
            return response()->json(['ok' => false, 'errore' => 'Chiave non valida o ponte spento.'], 401);
        }
        if (! Magazzino::attivo($tenant)) {
            return response()->json(['ok' => false, 'errore' => 'Il magazzino non è acceso: accendetelo da inm35.it.'], 402);
        }

        if (str_contains((string) $request->header('Content-Type'), 'json')) {
            $prodotti = $request->json('prodotti');
            if (! is_array($prodotti) || $prodotti === []) {
                return response()->json(['ok' => false, 'errore' => 'Manca «prodotti»: un elenco di oggetti con almeno «nome».'], 422);
            }
            $righe = PonteMagazzino::righeDaJson($prodotti);
            $mappa = PonteMagazzino::mappa();
        } else {
            $corpo = $request->getContent();
            if ($corpo === '' || strlen($corpo) > 10 * 1024 * 1024) {
                return response()->json(['ok' => false, 'errore' => 'Mandate un CSV (prima riga: i titoli) o un JSON, massimo 10 MB.'], 422);
            }
            $tmp = tempnam(sys_get_temp_dir(), 'ponte');
            file_put_contents($tmp.'.csv', $corpo);
            try {
                $tutte = ListinoFile::leggi($tmp.'.csv', 'ponte.csv');
            } catch (RuntimeException $e) {
                return response()->json(['ok' => false, 'errore' => $e->getMessage()], 422);
            } finally {
                @unlink($tmp.'.csv');
                @unlink($tmp);
            }
            $mappa = ListinoFile::indovinaColonne($tutte[0] ?? []);
            if (($mappa['nome'] ?? null) === null) {
                return response()->json(['ok' => false, 'errore' => 'Nel CSV serve la prima riga con i titoli, almeno «nome».'], 422);
            }
            $righe = array_slice($tutte, 1);
        }

        $esito = ListinoFile::salva($tenant, $righe, $mappa, 'Gestionale');
        PonteMagazzino::ricorda($tenant, ['ultimo' => now()->toIso8601String(), 'esito' => Magazzino::esito($esito)]);

        return response()->json(['ok' => true] + $esito);
    }
}
