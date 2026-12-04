<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\RichiestaRicerca;
use App\Models\Tenant;
use App\Support\Impostazioni;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * Schede per la ricerca nel comune (solo Max): comune, settore e «cosa facciamo» di tutte le aziende ed enti,
 * e schede nuove «solo per la ricerca» per chi non è iscritto (clienti di piramide35.com, Comune, Pro Loco…):
 * nessun account, nessuna email, nessun pagamento. Servono solo a farli trovare a chi cerca nel suo paese.
 */
class SchedeRicercaController extends Controller
{
    public function index(Request $request): View
    {
        abort_unless($request->user()->isSuperAdmin(), 403);

        return view('admin.schede-ricerca.index', [
            'schede' => Tenant::query()->where('type', '!=', 'privato')->withCount('users')->with('users:id,email')
                ->orderByRaw('comune IS NULL')->orderBy('comune')->orderBy('name')->get(),
            'domandeAccese' => Impostazioni::domandeAziende(),
            'ricerche' => RichiestaRicerca::query()->latest()->limit(15)->get(),
            'proposti' => DB::table('mestieri_proposti')->where('stato', 'da_approvare')->get(),
            'prodotti' => DB::table('prodotti_ricerca')->selectRaw('tenant_id, count(*) as n')->groupBy('tenant_id')->pluck('n', 'tenant_id'),
        ]);
    }

    /** Mestiere proposto dall'IA: approvato vale per tutte le aziende, scartato sparisce dall'elenco. */
    public function mestiere(Request $request, string $chiave, string $azione): RedirectResponse
    {
        abort_unless($request->user()->isSuperAdmin(), 403);
        DB::table('mestieri_proposti')->where('chiave', $chiave)->update(['stato' => $azione === 'approva' ? 'approvato' : 'scartato', 'updated_at' => now()]);

        return redirect()->route('admin.schede-ricerca.index')->with('success', $azione === 'approva' ? 'Mestiere approvato: ora è nell\'elenco per tutti.' : 'Mestiere scartato.');
    }

    /** Interruttore «domande alle aziende» (vince sul .env). */
    public function domande(Request $request): RedirectResponse
    {
        abort_unless($request->user()->isSuperAdmin(), 403);
        $accese = $request->boolean('accese');
        Impostazioni::set('ricerca.domande_aziende', $accese ? '1' : '0');

        return redirect()->route('admin.schede-ricerca.index')->with('success', $accese
            ? 'Domande alle aziende ACCESE: partono solo a chi ha spuntato «Avvisami» nel Profilo.'
            : 'Domande alle aziende spente.');
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless($request->user()->isSuperAdmin(), 403);
        $d = $this->dati($request, true);

        $tenant = Tenant::create([
            'name' => $d['name'],
            'type' => $d['type'],
            'slug' => $this->slug($d['name']),
            'plan' => 'demo',
            'subscription_status' => 'free',
            'settings' => ['solo_ricerca' => true, 'source' => 'scheda-ricerca'],
        ] + $this->campi($d));

        return redirect()->route('admin.schede-ricerca.index')->with('success', 'Scheda creata: «'.$tenant->name.'».');
    }

    public function update(Request $request, Tenant $tenant): RedirectResponse
    {
        abort_unless($request->user()->isSuperAdmin() && $tenant->type !== 'privato', 403);
        $d = $this->dati($request, false);
        $tenant->update($this->campi($d) + (isset($d['name']) ? ['name' => $d['name']] : []));

        return redirect()->route('admin.schede-ricerca.index')->with('success', 'Aggiornata: «'.$tenant->name.'».');
    }

    private function dati(Request $request, bool $nuova): array
    {
        return $request->validate([
            'name' => [$nuova ? 'required' : 'nullable', 'string', 'max:120'],
            'type' => [$nuova ? 'required' : 'nullable', 'in:azienda,ente'],
            'comune' => ['required', 'string', 'max:80'],
            'settore' => ['nullable', 'string', 'max:80'],
            'cosa_facciamo' => ['nullable', 'string', 'max:3000'],
            'phone' => ['nullable', 'string', 'max:60'],
            'website' => ['nullable', 'url', 'max:255'],
            'address' => ['nullable', 'string', 'max:255'],
        ], ['comune.required' => 'Scrivi il comune: senza, la ricerca non la trova.']);
    }

    private function campi(array $d): array
    {
        $pulito = fn (string $k) => trim((string) ($d[$k] ?? '')) ?: null;

        return [
            'comune' => $pulito('comune'),
            'settore' => $pulito('settore'),
            'cosa_facciamo' => $pulito('cosa_facciamo'),
            'phone' => $pulito('phone'),
            'website' => $pulito('website'),
            'address' => $pulito('address'),
        ];
    }

    private function slug(string $nome): string
    {
        $base = Str::slug($nome) ?: 'scheda';
        $slug = $base;
        for ($i = 2; Tenant::where('slug', $slug)->exists(); $i++) {
            $slug = $base.'-'.$i;
        }

        return $slug;
    }
}
