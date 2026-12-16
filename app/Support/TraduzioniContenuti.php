<?php

namespace App\Support;

use App\Models\Promo;
use App\Models\Tenant;
use App\Models\TraduzioneContenuto;
use App\Notifications\AvvisoPrenotazioneNotification;
use App\Services\GeminiTextClient;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use M35\HubPayments\Models\PayableService;
use M35\HubSitebuilder\Services\SiteCopyWriter;
use M35\HubSitebuilder\Services\SiteTranslations;
use Throwable;

/**
 * «Traduci» per i contenuti del cliente (Max 16/12/2026): promo, servizi e prodotti, articoli/novità del sito.
 * Solo quando il cliente lo chiede, in due modi:
 *  - subito con l'IA: 0,20 € + IVA per contenuto e lingua, dal credito (PayPerUse, tipo trad_{tipo}_{lingua}); se il testo cambia si ritraduce gratis;
 *  - gratis «chiedi a Max»: resta «richiesta», la fa Max o la notte il comando traduzioni:richieste (senza addebito).
 * Il sito intero ha già le sue lingue (SiteTranslations, 1 € a lingua).
 */
class TraduzioniContenuti
{
    /** tipo => [nome, campi da tradurre] */
    public const TIPI = [
        'promo' => ['Promo', ['title', 'description', 'cta_label']],
        'servizio' => ['Servizi e prodotti', ['title', 'description']],
        'articolo' => ['Articoli e novità', ['title', 'text']],
    ];

    public function __construct(private readonly GeminiTextClient $gemini) {}

    public static function prezzoCents(): int
    {
        return max(0, (int) config('services.hub_billing.pay_per_use.traduzione_cents', 20));
    }

    /** La lingua in cui scrive il cliente (quella del suo sito, altrimenti italiano). */
    public static function linguaDi(Tenant $tenant): string
    {
        return SiteTranslations::base($tenant->generatedSite);
    }

    /** @return array<int, string> le lingue in cui si può tradurre */
    public static function lingue(Tenant $tenant): array
    {
        return array_values(array_diff(array_keys(SiteTranslations::LANGS), [self::linguaDi($tenant)]));
    }

    /**
     * I contenuti del cliente da tradurre, con lo stato di ogni lingua.
     *
     * @return array<string, array<int, array{oggetto: string, nome: string, campi: array<string, string>, lingue: array<string, ?TraduzioneContenuto>}>>
     */
    public static function elenco(Tenant $tenant): array
    {
        $fatte = TraduzioneContenuto::where('tenant_id', $tenant->id)->get()->groupBy(fn ($t) => $t->tipo.'|'.$t->oggetto);
        $out = [];
        foreach (array_keys(self::TIPI) as $tipo) {
            foreach (self::oggetti($tenant, $tipo) as $oggetto => $campi) {
                $righe = $fatte->get($tipo.'|'.$oggetto, collect())->keyBy('lingua');
                $out[$tipo][] = [
                    'oggetto' => (string) $oggetto,
                    'nome' => Str::limit($campi['title'] ?? '', 60),
                    'campi' => $campi,
                    'lingue' => collect(self::lingue($tenant))->mapWithKeys(fn ($l) => [$l => $righe->get($l)])->all(),
                ];
            }
        }

        return $out;
    }

    /** @return array<string, array<string, string>> oggetto => campi originali */
    public static function oggetti(Tenant $tenant, string $tipo): array
    {
        $pulisci = fn (array $campi) => array_map(fn ($v) => trim(strip_tags((string) $v)), $campi);

        return match ($tipo) {
            'promo' => Promo::where('tenant_id', $tenant->id)->whereIn('status', ['published', 'draft'])->latest('id')->limit(30)->get()
                ->mapWithKeys(fn (Promo $p) => [(string) $p->id => $pulisci($p->only(self::TIPI['promo'][1]))])->all(),
            'servizio' => class_exists(PayableService::class) ? PayableService::where('tenant_id', $tenant->id)->where('status', 'active')->latest('id')->limit(40)->get()
                ->mapWithKeys(fn ($s) => [(string) $s->id => $pulisci($s->only(self::TIPI['servizio'][1]))])->all() : [],
            'articolo' => collect($tenant->generatedSite?->answers['news'] ?? [])->filter(fn ($n) => ! empty($n['id']))
                ->mapWithKeys(fn ($n) => [(string) $n['id'] => $pulisci(['title' => $n['title'] ?? '', 'text' => $n['text'] ?? ''])])->all(),
            default => [],
        };
    }

    public static function hash(array $campi): string
    {
        return md5(json_encode($campi, JSON_UNESCAPED_UNICODE));
    }

    /** Numero intero per il registro del credito (gli articoli hanno l'id di Facebook, non un numero). */
    public static function numero(string $oggetto): int
    {
        return ctype_digit($oggetto) ? (int) $oggetto : (crc32($oggetto) & 0x7FFFFFFF);
    }

    public static function tipoCredito(string $tipo, string $lingua): string
    {
        return 'trad_'.$tipo.'_'.$lingua;
    }

    /**
     * «Traduci ora» con l'IA, pagata dal credito. Si paga solo se la traduzione è riuscita.
     *
     * @return 'fatta'|'credito'|'ia'|'nonvalido'
     */
    public function traduciOra(Tenant $tenant, string $tipo, string $oggetto, string $lingua): string
    {
        $campi = self::oggetti($tenant, $tipo)[$oggetto] ?? null;
        if (! $campi || ! in_array($lingua, self::lingue($tenant), true)) {
            return 'nonvalido';
        }
        $kind = self::tipoCredito($tipo, $lingua);
        $id = self::numero($oggetto);
        if (! PayPerUse::alreadyPaid($tenant, $kind, $id) && ! PayPerUse::exempt($tenant) && ! PayPerUse::canPay($tenant, self::prezzoCents())) {
            return 'credito';
        }
        $tradotti = $this->traduci($campi, self::linguaDi($tenant), $lingua);
        if (! $tradotti) {
            return 'ia';
        }
        if (! PayPerUse::charge($tenant, $kind, $id, 'Traduzione in '.SiteTranslations::LANGS[$lingua][2].': '.Str::limit($campi['title'] ?? '', 60))) {
            return 'credito';
        }
        self::salva($tenant, $tipo, $oggetto, $lingua, $tradotti, $campi, 'ia');

        return 'fatta';
    }

    /** «Chiedi la traduzione a Max» (gratis): resta in coda, Max viene avvisato. */
    public static function chiediAMax(Tenant $tenant, string $tipo, string $oggetto, string $lingua): bool
    {
        $campi = self::oggetti($tenant, $tipo)[$oggetto] ?? null;
        if (! $campi || ! in_array($lingua, self::lingue($tenant), true)) {
            return false;
        }
        $riga = TraduzioneContenuto::firstOrNew(['tenant_id' => $tenant->id, 'tipo' => $tipo, 'oggetto' => $oggetto, 'lingua' => $lingua]);
        if ($riga->exists && $riga->stato === 'fatta' && $riga->hash === self::hash($campi)) {
            return true;
        }
        $riga->fill(['stato' => 'richiesta', 'modo' => $riga->exists && $riga->modo === 'ia' ? 'ia' : 'max'])->save();

        if ($to = config('mail.leads_monitor_email')) {
            try {
                Notification::route('mail', $to)->notify(new AvvisoPrenotazioneNotification(
                    '[Traduzioni] '.$tenant->name.' chiede una traduzione gratis',
                    [self::TIPI[$tipo][0].': «'.Str::limit($campi['title'] ?? '', 80).'» in '.SiteTranslations::LANGS[$lingua][2].'.',
                        'La fa da sola la notte (traduzioni:richieste), oppure la fai tu prima dalla pagina Traduzioni del cliente.'],
                    'Apri le traduzioni', route('admin.traduzioni.index', $tenant)));
            } catch (Throwable $e) {
                report($e);
            }
        }

        return true;
    }

    /** Le richieste gratis in coda: traduce con l'IA senza addebito (comando notturno o tasto di Max). Ritorna quante fatte. */
    public function evadiRichieste(?Tenant $solo = null, int $limite = 50): int
    {
        $fatte = 0;
        $q = TraduzioneContenuto::where('stato', 'richiesta')->with('tenant')->orderBy('id')->limit($limite);
        if ($solo) {
            $q->where('tenant_id', $solo->id);
        }
        foreach ($q->get() as $riga) {
            $tenant = $riga->tenant;
            $campi = $tenant ? (self::oggetti($tenant, $riga->tipo)[$riga->oggetto] ?? null) : null;
            if (! $campi) {
                $riga->delete(); // il contenuto non c'è più

                continue;
            }
            if ($tradotti = $this->traduci($campi, self::linguaDi($tenant), $riga->lingua)) {
                self::salva($tenant, $riga->tipo, $riga->oggetto, $riga->lingua, $tradotti, $campi, $riga->modo);
                $fatte++;
            }
        }

        return $fatte;
    }

    /** Di notte: i contenuti cambiati dopo la traduzione si ritraducono gratis (come il sito). Ritorna quante rifatte. */
    public function aggiornaCambiate(int $limite = 50): int
    {
        $rifatte = 0;
        foreach (TraduzioneContenuto::where('stato', 'fatta')->with('tenant')->orderBy('fatta_at')->get()->groupBy(fn ($r) => $r->tenant_id.'|'.$r->tipo) as $righe) {
            $tenant = $righe->first()->tenant;
            $oggetti = $tenant ? self::oggetti($tenant, $righe->first()->tipo) : [];
            foreach ($righe as $riga) {
                $campi = $oggetti[$riga->oggetto] ?? null;
                if (! $campi) {
                    $riga->delete(); // il contenuto non c'è più

                    continue;
                }
                if ($rifatte < $limite && $riga->hash !== self::hash($campi) && ($tradotti = $this->traduci($campi, self::linguaDi($tenant), $riga->lingua))) {
                    self::salva($tenant, $riga->tipo, $riga->oggetto, $riga->lingua, $tradotti, $campi, $riga->modo);
                    $rifatte++;
                }
            }
        }

        return $rifatte;
    }

    /** Contenuto modificato: le lingue già fatte si ritraducono gratis (come il sito). */
    public function aggiorna(Tenant $tenant, string $tipo, string $oggetto): void
    {
        $campi = self::oggetti($tenant, $tipo)[$oggetto] ?? null;
        if (! $campi) {
            return;
        }
        foreach (TraduzioneContenuto::where(['tenant_id' => $tenant->id, 'tipo' => $tipo, 'oggetto' => $oggetto, 'stato' => 'fatta'])->get() as $riga) {
            if ($riga->hash !== self::hash($campi) && ($tradotti = $this->traduci($campi, self::linguaDi($tenant), $riga->lingua))) {
                self::salva($tenant, $tipo, $oggetto, $riga->lingua, $tradotti, $campi, $riga->modo);
            }
        }
    }

    /** I testi tradotti da mostrare, se ci sono (null = si mostra l'originale). @return array<string, string>|null */
    public static function per(int $tenantId, string $tipo, string $oggetto, string $lingua): ?array
    {
        static $cache = [];
        $k = $tenantId.'|'.$tipo.'|'.$lingua;
        $cache[$k] ??= TraduzioneContenuto::where(['tenant_id' => $tenantId, 'tipo' => $tipo, 'lingua' => $lingua, 'stato' => 'fatta'])
            ->pluck('campi', 'oggetto')->all();

        $c = $cache[$k][$oggetto] ?? null;

        return is_array($c) ? array_filter($c, fn ($v) => $v !== '') : null;
    }

    private static function salva(Tenant $tenant, string $tipo, string $oggetto, string $lingua, array $tradotti, array $campi, string $modo): void
    {
        TraduzioneContenuto::updateOrCreate(['tenant_id' => $tenant->id, 'tipo' => $tipo, 'oggetto' => $oggetto, 'lingua' => $lingua],
            ['stato' => 'fatta', 'modo' => $modo, 'campi' => $tradotti, 'hash' => self::hash($campi), 'fatta_at' => now()]);
    }

    /** L'IA traduce i campi (stesse chiavi). null = non ha risposto bene. @return array<string, string>|null */
    public function traduci(array $campi, string $da, string $a): ?array
    {
        if (! $this->gemini->isConfigured() || ! isset(SiteTranslations::LANGS[$a])) {
            return null;
        }
        $json = json_encode($campi, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
        $target = SiteTranslations::LANGS[$a][2];
        $from = SiteTranslations::LANGS[$da][2] ?? 'italiano';
        $prompt = <<<PROMPT
Traduci in {$target} (lingua di partenza: {$from}) questi testi di una piccola attività (promo, prodotto, servizio o articolo). Rispondi SOLO con un JSON con le stesse chiavi.
Regole: traduzione naturale e semplice, come la scriverebbe un madrelingua; non aggiungere né togliere informazioni; lascia invariati nomi propri, nomi dell'attività, marchi, prezzi, numeri, date, orari e città; testi vuoti restano vuoti; niente emoji nuove.

{$json}
PROMPT;
        try {
            $raw = $this->gemini->generate($prompt, json: true, temperature: 0.2, timeout: 45, maxModels: 3);
        } catch (Throwable $e) {
            report($e);

            return null;
        }
        $data = json_decode((string) preg_replace('/^```(?:json)?\s*|\s*```$/i', '', trim($raw)), true);
        if (! is_array($data)) {
            return null;
        }
        $out = [];
        foreach ($campi as $k => $v) {
            // i testi lunghi tengono gli a capo
            $out[$k] = $v === '' ? '' : (in_array($k, ['text', 'description'], true)
                ? Str::limit(trim(strip_tags((string) ($data[$k] ?? ''))), 4000, '')
                : SiteCopyWriter::clean($data[$k] ?? '', 200));
        }

        return ($out['title'] ?? '') !== '' || ($campi['title'] ?? '') === '' ? $out : null;
    }
}
