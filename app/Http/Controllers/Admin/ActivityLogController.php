<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Tenant;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Registro attività leggibile (pezzo 4, Max 19/12/2026): filtri per attività, tipo, esito e data; email e telefoni coperti. */
class ActivityLogController extends Controller
{
    public function index(Request $request): View
    {
        abort_unless(auth()->user()?->isSuperAdmin(), 403);

        $f = $request->validate([
            'tenant' => ['nullable', 'string', 'max:120'],
            'tipo' => ['nullable', 'string', 'max:80'],
            'esito' => ['nullable', 'in:ok,errore'],
            'dal' => ['nullable', 'date'],
            'al' => ['nullable', 'date'],
            'q' => ['nullable', 'string', 'max:80'],
        ]);

        $logs = ActivityLog::with(['tenant', 'user'])
            ->when($f['tenant'] ?? null, fn ($q, $v) => $q->whereHas('tenant', fn ($t) => $t->where('slug', $v)))
            ->when($f['tipo'] ?? null, fn ($q, $v) => $q->where('event', $v))
            ->when($f['dal'] ?? null, fn ($q, $v) => $q->where('created_at', '>=', \Illuminate\Support\Carbon::parse($v)->startOfDay()))
            ->when($f['al'] ?? null, fn ($q, $v) => $q->where('created_at', '<=', \Illuminate\Support\Carbon::parse($v)->endOfDay()))
            ->when($f['q'] ?? null, fn ($q, $v) => $q->where(fn ($w) => $w->where('input', 'like', '%'.addcslashes($v, '%_').'%')->orWhere('output', 'like', '%'.addcslashes($v, '%_').'%')))
            ->latest()
            ->limit(200)
            ->get()
            ->when(($f['esito'] ?? null) === 'errore', fn ($c) => $c->filter(fn ($l) => self::errore($l)))
            ->when(($f['esito'] ?? null) === 'ok', fn ($c) => $c->reject(fn ($l) => self::errore($l)))
            ->values();

        return view('admin.activity.index', [
            'logs' => $logs,
            'f' => $f,
            'tipi' => ActivityLog::query()->select('event')->distinct()->orderBy('event')->pluck('event'),
            'attivita' => Tenant::query()->orderBy('name')->get(['slug', 'name']),
        ]);
    }

    /** Un movimento è andato male se nell'uscita c'è un errore. */
    public static function errore(ActivityLog $log): bool
    {
        $o = (array) $log->output;

        return ! empty($o['error']) || ! empty($o['errore']) || (isset($o['ok']) && $o['ok'] === false) || (isset($o['status']) && is_numeric($o['status']) && (int) $o['status'] >= 400);
    }

    /** Valori leggibili e coperti: email a metà, numeri di telefono a metà, testi lunghi accorciati, identificativi tecnici nascosti. */
    public static function leggibile(mixed $dati): array
    {
        $righe = [];
        foreach ((array) $dati as $k => $v) {
            if (in_array($k, ['token', 'password', 'secret', 'hash', 'ip', 'ip_hash', 'user_agent', 'session', 'csrf', '_token'], true)) {
                continue;
            }
            if (is_array($v)) {
                $v = collect($v)->flatten()->filter(fn ($x) => is_scalar($x))->take(6)->implode(', ');
            }
            if (! is_scalar($v) || $v === '') {
                continue;
            }
            $v = preg_replace_callback('/([A-Za-z0-9._%+-])[A-Za-z0-9._%+-]*(@[A-Za-z0-9.-]+)/', fn ($m) => $m[1].'•••'.$m[2], (string) $v);
            // identificativi Stripe (cus_, pi_, cs_, acct_, sub_, pm_, ch_, in_, re_, seti_…) a metà (Max Junior 19/12/2026)
            $v = preg_replace_callback('/\b((?:cus|pi|cs|acct|sub|pm|ch|in|re|seti|evt|price|prod|txn|po|tr)_(?:test_|live_)?)([A-Za-z0-9]{6,})/', fn ($m) => $m[1].'•••'.substr($m[2], -4), $v);
            $v = preg_replace_callback('/\+?\d[\d\s]{7,}\d/', fn ($m) => substr(preg_replace('/\s+/', '', $m[0]), 0, 4).'••••'.substr(preg_replace('/\s+/', '', $m[0]), -2), $v);
            $righe[str_replace('_', ' ', (string) $k)] = \Illuminate\Support\Str::limit($v, 160);
            if (count($righe) >= 8) {
                break;
            }
        }

        return $righe;
    }
}
