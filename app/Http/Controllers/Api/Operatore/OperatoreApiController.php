<?php

namespace App\Http\Controllers\Api\Operatore;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\CustomerTicket;
use App\Models\Operatore\OperatoreApprovazione;
use App\Models\Operatore\OperatoreToken;
use App\Models\Promo;
use App\Models\Tenant;
use App\Notifications\AvvisoPrenotazioneNotification;
use App\Support\Operatore\ImmagineOperatore;
use App\Support\Operatore\Risposta;
use App\Support\Operatore\SitoBozza;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use M35\HubSitebuilder\Services\SiteTranslations;

/**
 * API per gli operatori (Max Junior): solo le attività della sua chiave, solo bozze.
 * Pubblicare e rispondere ai clienti passa sempre da un'approvazione di Max. Docs: docs/API-OPERATORE.md
 * Niente email né telefoni dei clienti nelle risposte.
 */
class OperatoreApiController extends Controller
{
    private const PAGINA = 25;

    // ── Chi sono ────────────────────────────────────────────────────────────

    public function me(Request $request): JsonResponse
    {
        $token = $this->token($request);

        return Risposta::ok([
            'operatore' => ['id' => $token->operatore_id, 'nome' => $token->operatore->nome],
            'token' => [
                'nome' => $token->nome,
                'prefisso' => $token->prefisso,
                'scope' => $token->scope,
                'scade_il' => Risposta::data($token->scade_il),
            ],
            'attivita' => Tenant::whereIn('id', $token->tenant_ids ?? [])->orderBy('name')->pluck('slug'),
            'limiti' => ['chiamate_al_minuto' => 60, 'max_bytes' => 262144],
        ]);
    }

    // ── Attività ────────────────────────────────────────────────────────────

    public function attivita(Request $request): JsonResponse
    {
        $token = $this->token($request);
        $dati = $request->validate([
            'q' => ['nullable', 'string', 'max:80'],
            'cursor' => ['nullable', 'string', 'max:40'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);
        $limit = (int) ($dati['limit'] ?? self::PAGINA);

        $righe = Tenant::with('generatedSite')->whereIn('id', $token->tenant_ids ?? [])
            ->when(filled($dati['q'] ?? null), fn ($q) => $q->where(fn ($w) => $w->where('name', 'like', '%'.$dati['q'].'%')->orWhere('slug', 'like', '%'.$dati['q'].'%')))
            ->when($this->cursore($dati['cursor'] ?? null), fn ($q, $dopo) => $q->where('id', '>', $dopo))
            ->orderBy('id')->limit($limit + 1)->get();

        return $this->pagina($righe, $limit, fn (Tenant $t) => $this->presentaAttivita($t));
    }

    public function unaAttivita(Request $request, string $slug): JsonResponse
    {
        $tenant = $this->tenant($request, $slug);

        return Risposta::ok($this->presentaAttivita($tenant, completa: true));
    }

    // ── Sito ────────────────────────────────────────────────────────────────

    public function sito(Request $request, string $slug): JsonResponse
    {
        $tenant = $this->tenant($request, $slug);

        return Risposta::ok($this->presentaSito($tenant));
    }

    public function creaBozzaSito(Request $request, string $slug, SitoBozza $bozza): JsonResponse
    {
        $tenant = $this->tenant($request, $slug);
        $dati = $request->validate([
            'descrizione' => ['required', 'string', 'min:10', 'max:600'],
            'lingua' => ['required', 'string', 'in:'.implode(',', array_keys(SiteTranslations::LANGS))],
            'citta' => ['nullable', 'string', 'max:80'],
            'conferma_cambio_lingua' => ['nullable', 'boolean'],
        ] + $this->regoleToken());
        if ($stop = $this->tokenNonBastano($tenant, $dati)) {
            return $stop;
        }

        $site = $tenant->generatedSite;
        if ($site?->published_at) {
            return Risposta::errore('sito_pubblicato', 'Il sito di questa attività è già online: per cambiarlo usa POST /attivita/{slug}/sito/proposta (il titolare approva prima/dopo).', 409);
        }
        if ($site && ($attuale = SiteTranslations::base($site)) !== $dati['lingua'] && empty($dati['conferma_cambio_lingua'])) {
            return Risposta::errore('lingua_diversa', 'La bozza esistente è in un\'altra lingua. Rimanda con conferma_cambio_lingua=true per riscriverla.', 409, [
                'lingua_attuale' => $attuale, 'lingua_richiesta' => $dati['lingua'],
            ]);
        }

        $prima = $site ? $this->presentaSito($tenant) : null;
        $esito = $bozza->crea($tenant, trim(strip_tags($dati['descrizione'])), $dati['lingua'], filled($dati['citta'] ?? null) ? trim(strip_tags($dati['citta'])) : null);
        if (! $esito['ok']) {
            return Risposta::errore($esito['code'], $esito['message'], $esito['status']);
        }

        $dopo = $this->presentaSito($tenant->refresh());
        $dopo += $this->scalaToken($tenant, $dati, 'Bozza del sito', 'sito:'.$tenant->generatedSite?->id);
        $this->traccia($request, $tenant, $prima, $dopo, 'sito_bozza', $tenant->generatedSite);

        return Risposta::ok($dopo, 201);
    }

    public function modificaBozzaSito(Request $request, string $slug): JsonResponse
    {
        $tenant = $this->tenant($request, $slug);
        if ($stop = $this->tokenNonBastano($tenant, [])) {
            return $stop;
        }
        $dati = $request->validate([
            'tagline' => ['nullable', 'string', 'max:160'],
            'chi_siamo' => ['nullable', 'string', 'max:1500'],
            'cta' => ['nullable', 'string', 'max:40'],
            'servizi' => ['nullable', 'array', 'min:1', 'max:8'],
            'servizi.*.name' => ['required_with:servizi', 'string', 'max:60'],
            'servizi.*.line' => ['nullable', 'string', 'max:160'],
            'servizi.*.icon' => ['nullable', 'string', 'max:8'],
        ]);

        $site = $tenant->generatedSite;
        if (! $site) {
            return Risposta::errore('sito_assente', 'Questa attività non ha ancora una bozza di sito.', 404);
        }
        if ($site->published_at) {
            return Risposta::errore('sito_pubblicato', 'Il sito è già online: per cambiarlo usa POST /attivita/{slug}/sito/proposta.', 409);
        }

        $prima = $this->presentaSito($tenant);
        $answers = $site->answers ?? [];
        foreach (['tagline' => 'tagline', 'chi_siamo' => 'extra', 'cta' => 'cta_label'] as $campo => $chiave) {
            if (array_key_exists($campo, $dati) && $dati[$campo] !== null) {
                $answers[$chiave] = trim(strip_tags($dati[$campo]));
            }
        }
        if (! empty($dati['servizi'])) {
            // nomi in «services», riga e icona in «extras.service_details»: com'è fatto il sito (con le liste il sito andava in errore)
            $answers = \M35\HubSitebuilder\Services\SiteContent::conServizi($answers, array_map(fn ($s) => [
                'name' => trim(strip_tags($s['name'])),
                'line' => trim(strip_tags($s['line'] ?? '')),
                'icon' => $s['icon'] ?? '',
            ], array_values($dati['servizi'])));
        }
        $site->update(['answers' => $answers, 'last_edited_at' => now()]);

        $dopo = $this->presentaSito($tenant->refresh());
        $this->traccia($request, $tenant, $prima, $dopo, 'sito_modifica', $site);

        return Risposta::ok($dopo);
    }

    /**
     * Foto del sito (al massimo 6) e logo nella bozza del sito (20/12/2026). Solo sulla bozza: il sito online non si tocca.
     * «foto[]» / «foto_base64[]» sostituiscono le foto della bozza; «logo» / «logo_base64» cambia il logo.
     */
    public function immaginiSito(Request $request, string $slug): JsonResponse
    {
        $tenant = $this->tenant($request, $slug);
        if ($stop = $this->tokenNonBastano($tenant, [])) {
            return $stop;
        }
        $site = $tenant->generatedSite;
        if (! $site) {
            return Risposta::errore('sito_assente', 'Questa attività non ha ancora una bozza di sito.', 404);
        }
        if ($site->published_at) {
            return Risposta::errore('sito_pubblicato', 'Il sito è già online: per cambiarlo usa POST /attivita/{slug}/sito/proposta.', 409);
        }
        $haFoto = $request->hasFile('foto') || filled($request->input('foto_base64'));
        $haLogo = ImmagineOperatore::presente($request, 'logo');
        if (! $haFoto && ! $haLogo) {
            return Risposta::errore('dati_non_validi', 'Manda almeno «foto» (fino a 6) o «logo».', 422);
        }

        $prima = $this->presentaSito($tenant);
        $cartella = 'sites/'.$tenant->slug.'/media';
        try {
            $foto = $haFoto ? ImmagineOperatore::salvaTante($request, 'foto', $cartella, 6) : null;
            $logo = $haLogo ? ImmagineOperatore::salva($request, 'logo', $cartella, 800) : null;
        } catch (\RuntimeException $e) {
            return Risposta::errore('immagine_non_valida', $e->getMessage(), 422);
        }

        $answers = $site->answers ?? [];
        $media = $answers['media'] ?? [];
        $answers['media'] = [
            'logo' => $logo ?? ($media['logo'] ?? null),
            'photos' => $foto ?? array_values($media['photos'] ?? []),
        ];
        $site->update(['answers' => $answers, 'last_edited_at' => now()]);

        $dopo = $this->presentaSito($tenant->refresh());
        $this->traccia($request, $tenant, $prima, $dopo, 'sito_immagini', $site);

        return Risposta::ok($dopo);
    }

    /** Salva l'immagine del campo per una bozza, oppure risponde 422 con il motivo. */
    private function immagine(Request $request, string $campo, string $cartella, int $larghezza = 1600): string|JsonResponse|null
    {
        try {
            if (! ImmagineOperatore::presente($request, $campo)) {
                // un'immagine già caricata sul sito dell'attività, per indirizzo (Max Junior 21/12/2026)
                return filled($request->input($campo.'_url'))
                    ? ImmagineOperatore::daIndirizzo((string) $request->input($campo.'_url'), basename($cartella), $cartella)
                    : null;
            }

            return ImmagineOperatore::salva($request, $campo, $cartella, $larghezza);
        } catch (\RuntimeException $e) {
            return Risposta::errore('immagine_non_valida', $e->getMessage(), 422);
        }
    }

    // ── Promo ───────────────────────────────────────────────────────────────

    public function promo(Request $request, string $slug): JsonResponse
    {
        $tenant = $this->tenant($request, $slug);
        $dati = $request->validate(['cursor' => ['nullable', 'string', 'max:40'], 'limit' => ['nullable', 'integer', 'min:1', 'max:100']]);
        $limit = (int) ($dati['limit'] ?? self::PAGINA);

        $righe = $tenant->promos()
            ->when($this->cursore($dati['cursor'] ?? null), fn ($q, $dopo) => $q->where('id', '>', $dopo))
            ->orderBy('id')->limit($limit + 1)->get();

        return $this->pagina($righe, $limit, fn (Promo $p) => $this->presentaPromo($tenant, $p));
    }

    public function creaPromo(Request $request, string $slug): JsonResponse
    {
        $tenant = $this->tenant($request, $slug);
        $dati = $request->validate($this->regolePromo(required: true) + $this->regoleToken());
        if ($stop = $this->tokenNonBastano($tenant, $dati)) {
            return $stop;
        }

        $foto = $this->immagine($request, 'immagine', 'promos/'.$tenant->slug);
        if ($foto instanceof JsonResponse) {
            return $foto;
        }

        $titolo = trim(strip_tags($dati['titolo']));
        $descrizione = filled($dati['descrizione'] ?? null) ? trim(strip_tags($dati['descrizione'])) : null;
        $promo = $tenant->promos()->create([
            'image_path' => $foto,
            'title' => $titolo,
            'slug' => $this->slugUnico($tenant, Str::slug($titolo) ?: 'promo'),
            'description' => $descrizione,
            'offers' => [],
            'cta_label' => filled($dati['cta'] ?? null) ? trim(strip_tags($dati['cta'])) : $this->ctaPredefinita($tenant),
            'cta_url' => $tenant->website,
            'seo_title' => Str::limit($titolo, 70, ''),
            'seo_description' => $descrizione ? Str::limit(trim(preg_replace('/\s+/', ' ', $descrizione)), 155, '…') : null,
            'status' => 'draft',
            'always_active' => empty($dati['scade_il']),
            'ends_at' => $dati['scade_il'] ?? null,
            'ai_metadata' => ['operatore' => $this->token($request)->operatore->nome],
        ]);

        $dopo = $this->presentaPromo($tenant, $promo);
        $dopo += $this->scalaToken($tenant, $dati, 'Bozza promo: '.$titolo, 'promo:'.$promo->id);
        $this->traccia($request, $tenant, null, $dopo, 'promo_bozza', $promo);

        return Risposta::ok($dopo, 201);
    }

    /**
     * Bozza di prodotto o servizio (20/12/2026, «sblocca i limiti di Muse»). Non crea niente nel catalogo:
     * resta dentro la richiesta di approvazione e il prodotto nasce solo quando il titolare (o Max) dice sì.
     * Il prezzo è una proposta: il titolare lo vede prima di approvare e lo può cambiare dopo.
     */
    public function creaBozzaProdotto(Request $request, string $slug): JsonResponse
    {
        $tenant = $this->tenant($request, $slug);
        $dati = $request->validate([
            'tipo' => ['required', 'string', 'in:prodotto,servizio'],
            'titolo' => ['required', 'string', 'min:3', 'max:120'],
            'descrizione' => ['nullable', 'string', 'max:2000'],
            'prezzo' => ['required', 'numeric', 'min:0.5', 'max:99999'],
            'nota' => ['nullable', 'string', 'max:1000'],
        ] + $this->regoleToken());
        if ($tenant->type === 'privato') {
            return Risposta::errore('tipo_non_adatto', 'I privati non hanno prodotti e servizi: usa gli annunci.', 409);
        }
        if ($stop = $this->tokenNonBastano($tenant, $dati)) {
            return $stop;
        }

        $foto = $this->immagine($request, 'immagine', ($dati['tipo'] === 'prodotto' ? 'products' : 'services').'/'.$tenant->slug);
        if ($foto instanceof JsonResponse) {
            return $foto;
        }

        $bozza = [
            'immagine_path' => $foto,
            'titolo' => trim(strip_tags($dati['titolo'])),
            'descrizione' => filled($dati['descrizione'] ?? null) ? trim(strip_tags($dati['descrizione'])) : null,
            'prezzo_cents' => (int) round(((float) $dati['prezzo']) * 100),
        ];
        $approvazione = $this->nuovaApprovazione($request, $tenant, $dati['tipo'], 0, $bozza, $dati['nota'] ?? null);
        $dopo = $this->presentaApprovazione($approvazione);
        $dopo += $this->scalaToken($tenant, $dati, 'Bozza '.$dati['tipo'].': '.$bozza['titolo'], $dati['tipo'].':bozza:'.$approvazione->id);

        return Risposta::ok($dopo, 201);
    }

    public function modificaPromo(Request $request, string $slug, int $id): JsonResponse
    {
        $tenant = $this->tenant($request, $slug);
        $promo = $tenant->promos()->whereKey($id)->first();
        if (! $promo) {
            return Risposta::errore('non_trovato', 'Promo non trovata.', 404);
        }
        if ($stop = $this->tokenNonBastano($tenant, [])) {
            return $stop;
        }
        if (! $promo->isDraft()) {
            return Risposta::errore('promo_non_bozza', 'Questa promo non è una bozza: l\'API cambia solo le bozze.', 409);
        }
        $dati = $request->validate($this->regolePromo(required: false));

        $prima = $this->presentaPromo($tenant, $promo);
        $cambi = [];
        if (filled($dati['titolo'] ?? null)) {
            $cambi['title'] = trim(strip_tags($dati['titolo']));
            $cambi['seo_title'] = Str::limit($cambi['title'], 70, '');
        }
        if (array_key_exists('descrizione', $dati)) {
            $cambi['description'] = filled($dati['descrizione']) ? trim(strip_tags($dati['descrizione'])) : null;
            $cambi['seo_description'] = $cambi['description'] ? Str::limit(trim(preg_replace('/\s+/', ' ', $cambi['description'])), 155, '…') : null;
        }
        if (array_key_exists('cta', $dati)) {
            $cambi['cta_label'] = filled($dati['cta']) ? trim(strip_tags($dati['cta'])) : $this->ctaPredefinita($tenant);
        }
        if (array_key_exists('scade_il', $dati)) {
            $cambi['ends_at'] = $dati['scade_il'];
            $cambi['always_active'] = empty($dati['scade_il']);
        }
        $foto = $this->immagine($request, 'immagine', 'promos/'.$tenant->slug);
        if ($foto instanceof JsonResponse) {
            return $foto;
        }
        if ($foto) {
            $cambi['image_path'] = $foto;
            $cambi['image_variants'] = null; // le varianti vecchie erano della foto di prima
        }
        $promo->update($cambi);

        $dopo = $this->presentaPromo($tenant, $promo->refresh());
        $this->traccia($request, $tenant, $prima, $dopo, 'promo_modifica', $promo);

        return Risposta::ok($dopo);
    }

    // ── Versione migliorata di quello che è già online (20/12/2026) ──────────

    /**
     * Proposta per una promo già pubblicata: resta a parte, online non cambia niente finché il titolare non dice sì.
     * Una sola proposta in attesa per promo: una nuova chiamata la aggiorna (niente doppioni).
     */
    public function proponiPromo(Request $request, string $slug, int $id): JsonResponse
    {
        $tenant = $this->tenant($request, $slug);
        $promo = $tenant->promos()->whereKey($id)->first();
        if (! $promo) {
            return Risposta::errore('non_trovato', 'Promo non trovata.', 404);
        }
        if ($promo->isDraft()) {
            return Risposta::errore('promo_bozza', 'Questa promo è ancora una bozza: cambiala con PATCH /promo/{id}.', 409);
        }
        $dati = $request->validate($this->regolePromo(required: false) + ['nota' => ['nullable', 'string', 'max:1000']] + $this->regoleToken());
        if ($stop = $this->tokenNonBastano($tenant, $dati)) {
            return $stop;
        }
        $foto = $this->immagine($request, 'immagine', 'promos/'.$tenant->slug);
        if ($foto instanceof JsonResponse) {
            return $foto;
        }

        $dopo = [];
        foreach (['titolo', 'descrizione', 'cta'] as $campo) {
            if (filled($dati[$campo] ?? null)) {
                $dopo[$campo] = trim(strip_tags($dati[$campo]));
            }
        }
        if (array_key_exists('scade_il', $dati)) {
            $dopo['scade_il'] = $dati['scade_il'] ? Carbon::parse($dati['scade_il'])->toIso8601String() : null;
        }
        if ($foto) {
            $dopo['immagine'] = $foto;
        }

        return $this->salvaProposta($request, $tenant, 'promo_modifica', $promo->id, $dopo, $dati, 'Proposta promo: '.$promo->title);
    }

    /** Proposta per il sito già online: testi, servizi, foto (max 6) e logo. Il sito online resta com'è fino al sì. */
    public function proponiSito(Request $request, string $slug): JsonResponse
    {
        $tenant = $this->tenant($request, $slug);
        $site = $tenant->generatedSite;
        if (! $site) {
            return Risposta::errore('sito_assente', 'Questa attività non ha ancora un sito.', 404);
        }
        if (! $site->published_at) {
            return Risposta::errore('sito_bozza', 'Il sito non è ancora online: cambia la bozza con PATCH /sito/bozza.', 409);
        }
        $dati = $request->validate([
            'tagline' => ['nullable', 'string', 'max:160'],
            'chi_siamo' => ['nullable', 'string', 'max:1500'],
            'cta' => ['nullable', 'string', 'max:40'],
            'servizi' => ['nullable', 'array', 'min:1', 'max:8'],
            'servizi.*.name' => ['required_with:servizi', 'string', 'max:60'],
            'servizi.*.line' => ['nullable', 'string', 'max:160'],
            'servizi.*.icon' => ['nullable', 'string', 'max:8'],
            'foto_indice' => ['nullable', 'integer', 'min:0', 'max:5'],
            // stile grafico (21/12/2026): solo impostazioni pronte e colori controllati
            'stile' => ['nullable', 'string', 'in:'.implode(',', array_keys(\App\Support\BrandFonts::PRESETS))],
            'disposizione' => ['nullable', 'string', 'in:bg,split,brand,automatica'],
            'colori' => ['nullable', 'array'],
            'colori.*' => ['nullable', 'string', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'nota' => ['nullable', 'string', 'max:1000'],
        ] + $this->regoleToken());
        // Un'immagine con un nome che non conosciamo non si perde in silenzio (Max Junior 21/12/2026: «201 senza foto»)
        if ($sconosciuto = ImmagineOperatore::campoSconosciuto($request, ['foto', 'logo', 'hero'])) {
            return Risposta::errore('campo_sconosciuto', "Campo immagine «{$sconosciuto}» non previsto: usa hero/hero_base64 (foto in alto), foto[]/foto_base64[] (con foto_indice per cambiarne una sola) e logo/logo_base64.", 422);
        }
        if ($stop = $this->tokenNonBastano($tenant, $dati)) {
            return $stop;
        }

        $dopo = [];
        foreach (['tagline', 'chi_siamo', 'cta'] as $campo) {
            if (filled($dati[$campo] ?? null)) {
                $dopo[$campo] = trim(strip_tags($dati[$campo]));
            }
        }
        if (! empty($dati['servizi'])) {
            $dopo['servizi'] = array_map(fn ($x) => [
                'name' => trim(strip_tags($x['name'])),
                'line' => trim(strip_tags($x['line'] ?? '')),
                'icon' => $x['icon'] ?? '',
            ], array_values($dati['servizi']));
        }
        if (filled($dati['stile'] ?? null)) {
            $dopo['stile'] = $dati['stile'];
        }
        if (filled($dati['disposizione'] ?? null)) {
            $dopo['disposizione'] = $dati['disposizione'] === 'automatica' ? null : $dati['disposizione'];
        }
        if (! empty($dati['colori'])) {
            if ($fuori = array_diff(array_keys($dati['colori']), array_keys(\App\Support\Operatore\Proposte::COLORI))) {
                return Risposta::errore('dati_non_validi', 'Colori ammessi: principale, sfondo, testo, tasto. Non: '.implode(', ', $fuori).'.', 422);
            }
            // si cambiano solo i colori mandati; gli altri restano quelli proposti prima o quelli online
            $giaP = OperatoreApprovazione::where('tenant_id', $tenant->id)->where('tipo', 'sito_modifica')->where('oggetto_id', $site->id)->where('stato', 'in_attesa')->first();
            $colori = array_merge((array) ($giaP?->dati['dopo']['colori'] ?? ($site->answers['extras']['colors'] ?? [])), array_filter($dati['colori']));
            $sfondo = $colori['sfondo'] ?? '#ffffff';
            if (self::contrastoBasso($colori['testo'] ?? '#14161a', $sfondo, 4.5) || self::contrastoBasso('#ffffff', $colori['tasto'] ?? $colori['principale'] ?? '#6366f1', 3.0)) {
                return Risposta::errore('contrasto_basso', 'Colori poco leggibili: testo/sfondo almeno 4,5:1, scritta bianca sul tasto almeno 3:1.', 422);
            }
            $dopo['colori'] = $colori;
        }
        $cartella = 'sites/'.$tenant->slug.'/media';
        try {
            // Foto: partono da quelle già proposte (o da quelle online) e si cambia solo quello che arriva.
            // hero = la foto in alto (posizione 0); foto_indice = cambia solo quella foto; foto[] senza indice = tutte nuove.
            $gia = OperatoreApprovazione::where('tenant_id', $tenant->id)->where('tipo', 'sito_modifica')->where('oggetto_id', $site->id)->where('stato', 'in_attesa')->first();
            $base = array_values((array) ($gia?->dati['dopo']['foto'] ?? \App\Support\Operatore\Proposte::leggi($site)['foto']));
            $foto = null;
            if (ImmagineOperatore::presente($request, 'foto')) {
                $nuove = ImmagineOperatore::salvaTante($request, 'foto', $cartella, 6);
                if (isset($dati['foto_indice'])) {
                    if (count($nuove) !== 1) {
                        return Risposta::errore('dati_non_validi', 'Con foto_indice manda una sola foto.', 422);
                    }
                    $foto = $base;
                    $foto[min((int) $dati['foto_indice'], count($foto))] = $nuove[0];
                } else {
                    $foto = $nuove;
                }
            }
            if (ImmagineOperatore::presente($request, 'hero')) {
                $foto ??= $base;
                $foto[0] = ImmagineOperatore::salva($request, 'hero', $cartella);
            }
            if ($foto !== null) {
                $dopo['foto'] = array_slice(array_values($foto), 0, 6);
            }
            if (ImmagineOperatore::presente($request, 'logo')) {
                $dopo['logo'] = ImmagineOperatore::salva($request, 'logo', $cartella, 800);
            }
        } catch (\RuntimeException $e) {
            return Risposta::errore('immagine_non_valida', $e->getMessage(), 422);
        }

        return $this->salvaProposta($request, $tenant, 'sito_modifica', $site->id, $dopo, $dati, 'Proposta sito');
    }

    private static function contrastoBasso(string $a, string $b, float $minimo): bool
    {
        return \App\Support\Operatore\Proposte::contrasto($a, $b) < $minimo;
    }

    private function salvaProposta(Request $request, Tenant $tenant, string $tipo, int $oggettoId, array $dopo, array $dati, string $descrizione): JsonResponse
    {
        if (! $dopo) {
            return Risposta::errore('dati_non_validi', 'Manda almeno un campo da cambiare.', 422);
        }
        $nota = filled($dati['nota'] ?? null) ? $dati['nota'] : null;
        $gia = OperatoreApprovazione::where('tenant_id', $tenant->id)->where('tipo', $tipo)->where('oggetto_id', $oggettoId)->where('stato', 'in_attesa')->first();
        if ($gia) {
            $prima = $this->presentaApprovazione($gia);
            $gia->update([
                'dati' => ['dopo' => array_merge((array) ($gia->dati['dopo'] ?? []), $dopo)],
                'nota' => $nota ? trim(strip_tags($nota)) : $gia->nota,
                'operatore_id' => $this->token($request)->operatore_id,
            ]);
            $risposta = $this->presentaApprovazione($gia->refresh());
            $this->traccia($request, $tenant, $prima, $risposta, 'proposta_aggiornata', $gia);
            $risposta += $this->scalaToken($tenant, $dati, $descrizione, $tipo.':'.$gia->id.':'.now()->timestamp);

            return Risposta::ok($risposta);
        }

        $a = $this->nuovaApprovazione($request, $tenant, $tipo, $oggettoId, ['dopo' => $dopo], $nota);
        $risposta = $this->presentaApprovazione($a);
        $risposta += $this->scalaToken($tenant, $dati, $descrizione, $tipo.':'.$a->id);

        return Risposta::ok($risposta, 201);
    }

    // ── Messaggi dei clienti ────────────────────────────────────────────────

    /** Le richieste dei titolari («Crea con Max Junior»): nuove e in lavoro, solo delle attività col consenso. */
    public function richieste(Request $request): JsonResponse
    {
        $token = $this->token($request);
        $dati = $request->validate([
            'stato' => ['nullable', 'in:'.implode(',', \App\Models\RichiestaMaxJunior::STATI)],
            'cursor' => ['nullable', 'string', 'max:40'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);
        $limit = (int) ($dati['limit'] ?? self::PAGINA);

        // Se il titolare ha collegato il suo assistente e lavora adesso, le sue richieste le prende lui (niente lavoro doppio).
        $loFaIlSuo = $token->operatore?->delTitolare() ? [] : $this->tenantColSuoAssistente();
        $righe = \App\Models\RichiestaMaxJunior::with('tenant')->whereIn('tenant_id', array_diff($token->tenant_ids ?? [], $loFaIlSuo))
            ->when($dati['stato'] ?? null, fn ($q, $v) => $q->where('stato', $v), fn ($q) => $q->whereIn('stato', ['nuova', 'in_lavoro']))
            ->when($this->cursore($dati['cursor'] ?? null), fn ($q, $dopo) => $q->where('id', '>', $dopo))
            ->orderBy('id')->limit($limit + 1)->get();

        $conContesto = $request->boolean('contesto');

        return $this->pagina($righe, $limit, fn ($r) => $this->presentaRichiesta($r) + ($conContesto && $r->tenant ? ['contesto' => $this->contesto($r->tenant)] : []));
    }

    /** @return list<int> attività dove l'assistente del titolare ha letto le richieste negli ultimi minuti */
    private function tenantColSuoAssistente(): array
    {
        return OperatoreToken::query()
            ->whereNull('revocato_il')->where('scade_il', '>', now())
            ->where('usato_il', '>', now()->subMinutes(\App\Support\JuniorPresenza::MINUTI))
            ->whereHas('operatore', fn ($q) => $q->whereNotNull('tenant_id')->where('attivo', true))
            ->with('operatore:id,tenant_id')->get()
            ->filter(fn (OperatoreToken $k) => $k->puo('richieste:leggi'))
            ->map(fn (OperatoreToken $k) => (int) $k->operatore->tenant_id)->unique()->values()->all();
    }

    /** Una richiesta con tutto il contesto dell'attività, per preparare una bozza migliore (20/12/2026). */
    public function unaRichiesta(Request $request, int $id): JsonResponse
    {
        $token = $this->token($request);
        $r = \App\Models\RichiestaMaxJunior::with('tenant')->whereIn('tenant_id', $token->tenant_ids ?? [])->find($id);
        if (! $r) {
            return Risposta::errore('non_trovato', 'Richiesta non trovata.', 404);
        }

        return Risposta::ok($this->presentaRichiesta($r) + ['contesto' => $this->contesto($r->tenant)]);
    }

    /**
     * Tutto quello che serve per migliorare il lavoro: attività, logo, lingua, token, consenso, sito, promo,
     * prodotti e servizi, magazzino e annunci (solo dati che il titolare ha scritto; mai email o telefoni dei clienti).
     */
    private function contesto(Tenant $t): array
    {
        $prodotti = \M35\HubPayments\Models\PayableService::where('tenant_id', $t->id)->where('status', '!=', 'archived')->latest('id')->limit(30)->get();
        $magazzino = \App\Models\ProdottoMagazzino::where('tenant_id', $t->id)->latest('id')->limit(30)->get();
        $annunci = \App\Models\ClassifiedAd::where('tenant_id', $t->id)->latest('id')->limit(10)->get();

        return [
            'attivita' => $this->presentaAttivita($t, true) + [
                'tipo' => $t->type,
                'logo_url' => app(\App\Services\TenantBrandManager::class)->logoUrl($t),
                'sito_web' => $t->website,
            ],
            'consenso' => \App\Models\Operatore\OperatoreConsenso::attivo($t->id),
            'sito' => $this->presentaSito($t),
            'promo' => $t->promos()->latest('id')->limit(20)->get()->map(fn (Promo $p) => $this->presentaPromo($t, $p))->all(),
            'prodotti_servizi' => $prodotti->map(fn ($p) => [
                'id' => $p->id, 'tipo' => $p->type === 'product' ? 'prodotto' : ($p->type === 'service' ? 'servizio' : $p->type),
                'titolo' => $p->title, 'descrizione' => $p->description, 'prezzo_cents' => (int) $p->amount_cents,
                'in_vetrina' => (bool) $p->published_to_site,
                'immagine_url' => $p->cover_image_path ? \Illuminate\Support\Facades\Storage::disk('public')->url($p->cover_image_path) : null,
            ])->all(),
            'magazzino' => $magazzino->map(fn ($m) => [
                'id' => $m->id, 'nome' => $m->nome, 'categoria' => $m->categoria, 'descrizione' => $m->descrizione,
                'prezzo_cents' => $m->prezzo_centesimi, 'quantita' => $m->quantita, 'in_vetrina' => (bool) $m->in_vetrina, 'foto_url' => $m->fotoUrl(),
            ])->all(),
            'annunci' => $annunci->map(fn ($a) => [
                'id' => $a->id, 'titolo' => $a->title, 'categoria' => $a->category, 'stato' => $a->status, 'prezzo' => $a->price,
                'url_pubblico' => $a->status === 'published' ? $a->publicUrl() : null,
            ])->all(),
        ];
    }

    /** Max Junior segna la richiesta: in_lavoro, pronta (con l'approvazione chiesta) o annullata (con una nota per il titolare). */
    public function aggiornaRichiesta(Request $request, int $id): JsonResponse
    {
        $token = $this->token($request);
        $r = \App\Models\RichiestaMaxJunior::with('tenant')->whereIn('tenant_id', $token->tenant_ids ?? [])->find($id);
        if (! $r) {
            return Risposta::errore('non_trovato', 'Richiesta non trovata.', 404);
        }
        $dati = $request->validate([
            'stato' => ['required', 'in:in_lavoro,pronta,annullata'],
            'approvazione_id' => ['nullable', 'integer'],
            'nota' => ['nullable', 'string', 'max:1000'],
        ]);
        if (! empty($dati['approvazione_id']) && ! \App\Models\Operatore\OperatoreApprovazione::where('tenant_id', $r->tenant_id)->whereKey($dati['approvazione_id'])->exists()) {
            return Risposta::errore('dati_non_validi', 'Approvazione non trovata per questa attività.', 422);
        }
        // «Pronta» solo con una bozza vera da approvare (Max 21/12/2026: la chat diceva «bozza pronta» e non c'era niente)
        if ($dati['stato'] === 'pronta' && in_array($r->tipo, ['sito', 'promo', 'prodotto', 'servizio'], true)
            && empty($dati['approvazione_id']) && ! $r->approvazione_id) {
            return Risposta::errore('bozza_mancante', 'Per mettere la richiesta a «pronta» serve approvazione_id: la bozza da approvare. '
                .'Sito già online: POST /attivita/{slug}/sito/proposta. Promo online: POST /attivita/{slug}/promo/{id}/proposta. '
                .'Se non riesci a crearla, lascia la richiesta in_lavoro con una nota oppure usa stato=annullata.', 422);
        }
        $r->update(array_filter([
            'stato' => $dati['stato'],
            'approvazione_id' => $dati['approvazione_id'] ?? null,
            'nota' => isset($dati['nota']) ? trim(strip_tags($dati['nota'])) : null,
        ], fn ($v) => $v !== null));
        // Muse risponde anche nella chat di Junior del titolare (Max 19/12/2026)
        \App\Models\ChatJuniorMessaggio::daMuse($r->fresh());

        return response()->json($this->presentaRichiesta($r->fresh('tenant')));
    }

    private function presentaRichiesta(\App\Models\RichiestaMaxJunior $r): array
    {
        return [
            'id' => $r->id,
            'attivita' => $r->tenant?->slug,
            'tipo' => $r->tipo,
            'testo' => $r->testo,
            'stato' => $r->stato,
            'approvazione_id' => $r->approvazione_id,
            'nota' => $r->nota,
            'creata_il' => Risposta::data($r->created_at),
            'aggiornata_il' => Risposta::data($r->updated_at),
        ];
    }

    public function ticket(Request $request): JsonResponse
    {
        $token = $this->token($request);
        $dati = $request->validate([
            'nuovi' => ['nullable', 'boolean'],
            'attivita' => ['nullable', 'string', 'max:120'],
            'cursor' => ['nullable', 'string', 'max:40'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);
        $limit = (int) ($dati['limit'] ?? self::PAGINA);
        $tenantIds = $token->tenant_ids ?? [];
        if (filled($dati['attivita'] ?? null)) {
            $tenantIds = [$this->tenant($request, $dati['attivita'])->id];
        }

        $righe = CustomerTicket::with('tenant')->withCount('messages')->whereIn('tenant_id', $tenantIds)
            ->when($request->boolean('nuovi'), fn ($q) => $q->where('status', 'new'))
            ->when($this->cursore($dati['cursor'] ?? null), fn ($q, $dopo) => $q->where('id', '>', $dopo))
            ->orderBy('id')->limit($limit + 1)->get();

        return $this->pagina($righe, $limit, fn (CustomerTicket $t) => $this->presentaTicket($t));
    }

    public function unTicket(Request $request, int $id): JsonResponse
    {
        $ticket = $this->trovaTicket($request, $id);
        if ($ticket instanceof JsonResponse) {
            return $ticket;
        }

        return Risposta::ok($this->presentaTicket($ticket->load('messages'), conMessaggi: true));
    }

    /** La risposta non parte: resta in attesa del sì di Max. */
    public function rispondiTicket(Request $request, int $id): JsonResponse
    {
        $ticket = $this->trovaTicket($request, $id);
        if ($ticket instanceof JsonResponse) {
            return $ticket;
        }
        $dati = $request->validate([
            'testo' => ['required', 'string', 'min:2', 'max:2000'],
            'lingua' => ['nullable', 'string', 'max:5'],
            'nota' => ['nullable', 'string', 'max:1000'],
        ]);
        if (! $ticket->hasChat()) {
            return Risposta::errore('ticket_senza_chat', 'Questo cliente non ha lasciato l\'email: la risposta non può arrivargli. Passa a Max.', 409);
        }
        if ($ticket->isBlocked()) {
            return Risposta::errore('ticket_bloccato', 'Questa chat è bloccata.', 409);
        }

        $approvazione = $this->nuovaApprovazione($request, $ticket->tenant, 'risposta_ticket', $ticket->id, [
            'testo' => trim($dati['testo']), 'lingua' => $dati['lingua'] ?? null,
        ], $dati['nota'] ?? null);

        return Risposta::ok($this->presentaApprovazione($approvazione), 201);
    }

    public function passaAMax(Request $request, int $id): JsonResponse
    {
        $ticket = $this->trovaTicket($request, $id);
        if ($ticket instanceof JsonResponse) {
            return $ticket;
        }
        $motivo = $request->validate(['motivo' => ['required', 'string', 'min:3', 'max:1000']])['motivo'];
        $operatore = $this->token($request)->operatore->nome;

        $to = config('mail.leads_monitor_email');
        if ($to) {
            Notification::route('mail', $to)->notify((new AvvisoPrenotazioneNotification(
                '['.$operatore.'] Serve una tua decisione: '.$ticket->tenant->name,
                [$operatore.' passa a te un messaggio di un cliente di '.$ticket->tenant->name.'.', 'Motivo: '.trim(strip_tags($motivo))],
                'Apri il messaggio',
                route('admin.customer-tickets.show', [$ticket->tenant, $ticket]),
            ))->locale('it'));
        }
        $this->traccia($request, $ticket->tenant, null, ['ticket_id' => $ticket->id, 'motivo' => $motivo], 'ticket_passa_a_max', $ticket);

        return Risposta::ok(['ticket_id' => $ticket->id, 'passato_a_max' => true, 'avviso_inviato' => (bool) $to]);
    }

    // ── Approvazioni ────────────────────────────────────────────────────────

    public function chiediApprovazione(Request $request): JsonResponse
    {
        $dati = $request->validate([
            'tipo' => ['required', 'string', 'in:sito,promo'],
            'attivita' => ['required', 'string', 'max:120'],
            'oggetto_id' => ['required_if:tipo,promo', 'nullable', 'integer'],
            'nota' => ['nullable', 'string', 'max:1000'],
        ]);
        $tenant = $this->tenant($request, $dati['attivita']);

        if ($dati['tipo'] === 'sito') {
            $site = $tenant->generatedSite;
            if (! $site || ! filled($site->answers['tagline'] ?? null)) {
                return Risposta::errore('sito_assente', 'Questa attività non ha ancora una bozza di sito.', 404);
            }
            if ($site->published_at) {
                return Risposta::errore('gia_pubblicato', 'Il sito è già online.', 409);
            }
            $oggettoId = $site->id;
        } else {
            $promo = $tenant->promos()->whereKey($dati['oggetto_id'])->first();
            if (! $promo) {
                return Risposta::errore('non_trovato', 'Promo non trovata.', 404);
            }
            if (! $promo->isDraft()) {
                return Risposta::errore('gia_pubblicato', 'La promo non è una bozza.', 409);
            }
            $oggettoId = $promo->id;
        }

        $gia = OperatoreApprovazione::where('tenant_id', $tenant->id)->where('tipo', $dati['tipo'])->where('oggetto_id', $oggettoId)->where('stato', 'in_attesa')->first();
        if ($gia) {
            return Risposta::ok($this->presentaApprovazione($gia));
        }

        $approvazione = $this->nuovaApprovazione($request, $tenant, $dati['tipo'], $oggettoId, null, $dati['nota'] ?? null);

        return Risposta::ok($this->presentaApprovazione($approvazione), 201);
    }

    public function approvazioni(Request $request): JsonResponse
    {
        $token = $this->token($request);
        $dati = $request->validate([
            'aggiornate_dopo' => ['nullable', 'date'],
            'stato' => ['nullable', 'string', 'in:'.implode(',', OperatoreApprovazione::STATI)],
            'cursor' => ['nullable', 'string', 'max:40'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);
        $limit = (int) ($dati['limit'] ?? self::PAGINA);
        OperatoreApprovazione::scadiVecchie();

        $righe = OperatoreApprovazione::with('tenant', 'decisoDa')->where('operatore_id', $token->operatore_id)
            ->whereIn('tenant_id', $token->tenant_ids ?? [])
            ->when(filled($dati['aggiornate_dopo'] ?? null), fn ($q) => $q->where('updated_at', '>', Carbon::parse($dati['aggiornate_dopo'])))
            ->when(filled($dati['stato'] ?? null), fn ($q) => $q->where('stato', $dati['stato']))
            ->when($this->cursore($dati['cursor'] ?? null), fn ($q, $dopo) => $q->where('id', '>', $dopo))
            ->orderBy('id')->limit($limit + 1)->get();

        return $this->pagina($righe, $limit, fn (OperatoreApprovazione $a) => $this->presentaApprovazione($a));
    }

    public function unaApprovazione(Request $request, int $id): JsonResponse
    {
        $token = $this->token($request);
        OperatoreApprovazione::scadiVecchie();
        $a = OperatoreApprovazione::with('tenant', 'decisoDa')->where('operatore_id', $token->operatore_id)
            ->whereIn('tenant_id', $token->tenant_ids ?? [])->find($id);

        return $a ? Risposta::ok($this->presentaApprovazione($a)) : Risposta::errore('non_trovato', 'Approvazione non trovata.', 404);
    }

    // ── Aiuti ───────────────────────────────────────────────────────────────

    private function token(Request $request): OperatoreToken
    {
        return $request->attributes->get('operatore_token');
    }

    /** Solo le attività della chiave: le altre rispondono 404 (come se non esistessero). */
    private function tenant(Request $request, string $slug): Tenant
    {
        $tenant = Tenant::where('slug', $slug)->first();
        abort_unless($tenant && $this->token($request)->vedeTenant($tenant->id), 404);
        $request->attributes->set('operatore_tenant_id', $tenant->id);

        return $tenant;
    }

    private function trovaTicket(Request $request, int $id): CustomerTicket|JsonResponse
    {
        $ticket = CustomerTicket::with('tenant')->find($id);
        if (! $ticket || ! $this->token($request)->vedeTenant($ticket->tenant_id)) {
            return Risposta::errore('non_trovato', 'Messaggio non trovato.', 404);
        }
        $request->attributes->set('operatore_tenant_id', $ticket->tenant_id);

        return $ticket;
    }

    private function nuovaApprovazione(Request $request, Tenant $tenant, string $tipo, int $oggettoId, ?array $dati, ?string $nota): OperatoreApprovazione
    {
        $approvazione = OperatoreApprovazione::create([
            'tenant_id' => $tenant->id,
            'operatore_id' => $this->token($request)->operatore_id,
            'tipo' => $tipo,
            'oggetto_id' => $oggettoId,
            'dati' => $dati,
            'nota' => $nota ? trim(strip_tags($nota)) : null,
            'stato' => 'in_attesa',
        ]);
        $this->traccia($request, $tenant, null, $this->presentaApprovazione($approvazione), 'approvazione_richiesta', $approvazione);

        return $approvazione;
    }

    /** Registro: prima e dopo nella chiamata (operatore_registro) e tra le attività del cliente (ActivityLog). */
    private function traccia(Request $request, Tenant $tenant, ?array $prima, ?array $dopo, string $evento, ?Model $oggetto = null): void
    {
        $request->attributes->set('operatore_prima', $prima);
        $request->attributes->set('operatore_dopo', $dopo);
        $token = $this->token($request);

        ActivityLog::create([
            'tenant_id' => $tenant->id,
            'user_id' => null,
            'event' => 'operatore.'.$evento,
            'subject_type' => $oggetto ? get_class($oggetto) : null,
            'subject_id' => $oggetto?->getKey(),
            'input' => ['operatore' => $token->operatore->nome, 'scope' => $request->attributes->get('operatore_scope'), 'request_id' => Risposta::requestId(), 'prima' => $prima],
            'output' => $dopo ?? [],
        ]);
    }

    private function cursore(?string $cursor): ?int
    {
        if (! filled($cursor)) {
            return null;
        }
        $id = (int) base64_decode(strtr($cursor, '-_', '+/'), true);

        return $id > 0 ? $id : null;
    }

    private function pagina($righe, int $limit, callable $presenta): JsonResponse
    {
        $altre = $righe->count() > $limit;
        $righe = $righe->take($limit);
        $ultimo = $righe->last();

        return Risposta::ok([
            'data' => $righe->map($presenta)->values(),
            'next_cursor' => $altre && $ultimo ? rtrim(strtr(base64_encode((string) $ultimo->id), '+/', '-_'), '=') : null,
        ]);
    }

    private function slugUnico(Tenant $tenant, string $base): string
    {
        $slug = Str::limit($base, 80, '');
        for ($i = 2; $tenant->promos()->where('slug', $slug)->exists(); $i++) {
            $slug = Str::limit($base, 76, '').'-'.$i;
        }

        return $slug;
    }

    /** Il tasto della promo, se il bot non lo scrive: nella lingua del sito dell'attività (niente italiano in un sito francese). */
    private function ctaPredefinita(Tenant $tenant): string
    {
        return __('Scopri l\'offerta', [], $tenant->generatedSite ? SiteTranslations::base($tenant->generatedSite) : 'it');
    }

    private function regolePromo(bool $required): array
    {
        return [
            'titolo' => [$required ? 'required' : 'sometimes', 'string', 'min:3', 'max:300'],
            'descrizione' => ['nullable', 'string', 'max:10000'],
            'cta' => ['nullable', 'string', 'max:60'],
            'scade_il' => ['nullable', 'date', 'after:now'],
        ];
    }

    // ── Token Max Junior (Max 19/12/2026): stima e tetto prima, si scala solo a bozza consegnata, mai sotto zero ──

    private function regoleToken(): array
    {
        return [
            'token_stima' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'token_tetto' => ['nullable', 'integer', 'min:1', 'max:100000', 'gte:token_stima'],
            'token_usati' => ['nullable', 'integer', 'min:0', 'max:100000'],
        ];
    }

    private function tokenTetto(array $dati): int
    {
        // L'assistente del titolare usa la sua IA: non consuma i token di Max Junior.
        if (request()->attributes->get('operatore_token')?->operatore?->delTitolare()) {
            return 0;
        }

        return (int) ($dati['token_tetto'] ?? $dati['token_stima'] ?? 0);
    }

    private function tokenNonBastano(Tenant $tenant, array $dati): ?JsonResponse
    {
        // L'assistente del titolare usa la sua IA: niente token di Max Junior.
        if (request()->attributes->get('operatore_token')?->operatore?->delTitolare()) {
            return null;
        }
        $tetto = $this->tokenTetto($dati);
        \App\Support\TokenMaxJunior::assicuraRegalo($tenant);
        $saldo = \App\Support\TokenMaxJunior::saldo($tenant);
        // (20/12) Con zero token niente bozze, anche se Max Junior non dice la stima.
        if ($saldo['totale'] <= 0 || $saldo['totale'] < $tetto) {
            return Risposta::errore('token_finiti', 'Token Max Junior non bastano per questo lavoro: niente è stato creato. Quello che è online resta online.', 402, [
                'token_saldo' => $saldo['totale'], 'token_tetto' => $tetto,
            ]);
        }

        return null;
    }

    /** Scala alla consegna: i token usati (se detti), altrimenti la stima, mai oltre il tetto. */
    private function scalaToken(Tenant $tenant, array $dati, string $descrizione, string $riferimento): array
    {
        $tetto = $this->tokenTetto($dati);
        if ($tetto === 0) {
            return [];
        }
        $usati = min($tetto, (int) ($dati['token_usati'] ?? $dati['token_stima'] ?? $tetto));
        $ok = \App\Support\TokenMaxJunior::scala($tenant, $usati, $descrizione, $riferimento);

        return ['token' => ['scalati' => $ok ? $usati : 0, 'saldo' => \App\Support\TokenMaxJunior::saldo($tenant)['totale']]];
    }

    private function presentaAttivita(Tenant $t, bool $completa = false): array
    {
        $site = $t->generatedSite;
        $base = [
            'slug' => $t->slug,
            'nome' => $t->name,
            'citta' => $t->comune,
            'lingua' => $site ? SiteTranslations::base($site) : null,
            'sito' => ['stato' => $this->statoSito($t)],
        ];
        if (! $completa) {
            return $base;
        }

        return $base + [
            'settore' => $t->settore,
            'categoria' => $t->settings['categoria'] ?? null,
            'cosa_facciamo' => $t->cosa_facciamo,
            // Solo i contatti pubblici che il titolare ha scritto nel profilo (niente P.IVA, PEC o email di accesso)
            'contatti' => ['telefono' => $t->phone, 'whatsapp' => $t->settings['whatsapp'] ?? null, 'email' => $t->settings['email_contatto'] ?? null, 'indirizzo' => $t->address],
            'promo' => ['bozze' => $t->promos()->where('status', 'draft')->count(), 'pubblicate' => $t->promos()->where('status', 'published')->count()],
            'ticket_nuovi' => $t->customerTickets()->where('status', 'new')->count(),
            'token_max_junior' => (function () use ($t) { \App\Support\TokenMaxJunior::assicuraRegalo($t); return \App\Support\TokenMaxJunior::saldo($t)['totale']; })(),
        ];
    }

    private function statoSito(Tenant $t): string
    {
        $site = $t->generatedSite;

        return match (true) {
            ! $site => 'assente',
            (bool) $site->published_at => 'pubblicato',
            default => 'bozza',
        };
    }

    private function presentaSito(Tenant $tenant): array
    {
        $site = $tenant->generatedSite;
        $a = $site?->answers ?? [];

        return [
            'attivita' => $tenant->slug,
            'stato' => $this->statoSito($tenant),
            'lingua' => $site ? SiteTranslations::base($site) : null,
            'tagline' => $a['tagline'] ?? null,
            'chi_siamo' => $a['extra'] ?? null,
            'cta' => $a['cta_label'] ?? null,
            'servizi' => array_values(array_map(fn ($s) => is_array($s) ? ['name' => $s['name'] ?? '', 'line' => $s['line'] ?? '', 'icon' => $s['icon'] ?? ''] : ['name' => (string) $s, 'line' => '', 'icon' => ''], (array) ($a['services'] ?? []))),
            'logo_url' => filled($a['media']['logo'] ?? null) ? \Illuminate\Support\Facades\Storage::disk('public')->url($a['media']['logo']) : null,
            'foto_url' => array_values(array_map(fn ($f) => \Illuminate\Support\Facades\Storage::disk('public')->url($f), array_filter((array) ($a['media']['photos'] ?? []), 'is_string'))),
            'url_pubblico' => $site?->published_at ? route('site.public.show', $tenant) : null,
            'aggiornato_il' => Risposta::data($site?->last_edited_at ?? $site?->updated_at),
        ];
    }

    private function presentaPromo(Tenant $tenant, Promo $p): array
    {
        return [
            'id' => $p->id,
            'stato' => $p->status,
            'titolo' => $p->title,
            'descrizione' => $p->description,
            'cta' => $p->cta_label,
            'immagine_url' => $p->imageUrl(),
            'scade_il' => Risposta::data($p->ends_at),
            'url_pubblico' => $p->isPublished() ? $p->publicUrl() : null,
            'creato_il' => Risposta::data($p->created_at),
            'aggiornato_il' => Risposta::data($p->updated_at),
        ];
    }

    private function presentaTicket(CustomerTicket $t, bool $conMessaggi = false): array
    {
        $site = $t->tenant?->generatedSite;
        $dati = [
            'id' => $t->id,
            'attivita' => $t->tenant?->slug,
            'lingua_attivita' => $site ? SiteTranslations::base($site) : null,
            'stato' => $t->status,
            // Solo il nome di battesimo: email e telefono restano in inm35.it.
            'cliente' => Str::before(trim((string) $t->name), ' '),
            'ha_chat' => $t->hasChat(),
            'bloccato' => $t->isBlocked(),
            'messaggi' => $t->messages_count ?? $t->messages()->count(),
            'ultimo_messaggio_il' => Risposta::data($t->last_message_at ?? $t->created_at),
            'creato_il' => Risposta::data($t->created_at),
        ];
        if ($conMessaggi) {
            $dati['conversazione'] = $t->messages->map(fn ($m) => [
                'id' => $m->id,
                'da' => $m->sender,
                'testo' => $m->body,
                'il' => Risposta::data($m->created_at),
            ])->values();
            $dati['risposte_in_attesa'] = OperatoreApprovazione::where('tipo', 'risposta_ticket')->where('oggetto_id', $t->id)->where('stato', 'in_attesa')->count();
        }

        return $dati;
    }

    private function presentaApprovazione(OperatoreApprovazione $a): array
    {
        return [
            'id' => $a->id,
            'attivita' => $a->tenant?->slug,
            'tipo' => $a->tipo,
            'oggetto_id' => $a->oggetto_id,
            'stato' => $a->stato,
            'nota' => $a->nota,
            'motivo_rifiuto' => $a->motivo,
            'deciso_da' => $a->decisoDa?->name,
            'deciso_il' => Risposta::data($a->deciso_il),
            'pubblicato' => $a->stato === 'approvata',
            'proposta' => in_array($a->tipo, \App\Support\Operatore\Proposte::TIPI, true) ? [
                'cambi' => \App\Support\Operatore\Proposte::differenze($a),
                'tornata_a_prima' => filled($a->dati['ripristinata_il'] ?? null),
            ] : null,
            'bozza' => in_array($a->tipo, ['prodotto', 'servizio'], true) ? array_merge((array) $a->dati, [
                'immagine_url' => filled($a->dati['immagine_path'] ?? null) ? \Illuminate\Support\Facades\Storage::disk('public')->url($a->dati['immagine_path']) : null,
            ]) : null,
            'url_pubblicato' => $a->url_pubblicato,
            'link_pannello' => route('admin.operatori.approvazioni'),
            // l'anteprima grande che vede il titolare (sito con le modifiche, foto prima/dopo, Approva/Rifiuta/Modifica)
            'anteprima_url' => $a->tenant && in_array($a->tipo, \App\Support\Operatore\BozzaAnteprima::TIPI, true) ? route('admin.aiuto.bozza', [$a->tenant, $a->id]) : null,
            'anteprima_sito_url' => $a->tenant && in_array($a->tipo, ['sito', 'sito_modifica'], true) ? route('admin.aiuto.bozza.sito', [$a->tenant, $a->id]) : null,
            'creato_il' => Risposta::data($a->created_at),
            'aggiornato_il' => Risposta::data($a->updated_at),
        ];
    }
}
