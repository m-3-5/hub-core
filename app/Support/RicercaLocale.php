<?php

namespace App\Support;

use App\Http\Controllers\Api\ClassifiedFeedController;
use App\Models\ClassifiedAd;
use App\Models\Promo;
use App\Models\Tenant;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Ricerca interna nel comune: il cittadino non sfoglia cataloghi, chiede «c'è?».
 * Ordine: 1) aziende ed enti del comune (nome, settore, «cosa facciamo», parole imparate, servizi/prodotti anche non pubblicati,
 * promo); 2) annunci dei privati del comune. Della scheda escono solo nome, contatti e la cosa trovata: mai il catalogo.
 */
class RicercaLocale
{
    /** Parole che non dicono cosa si cerca. */
    private const VUOTE = ['cerco', 'cerchiamo', 'cercasi', 'vorrei', 'voglio', 'serve', 'servono', 'mi', 'un', 'una', 'uno', 'il', 'lo', 'la', 'le', 'gli', 'i',
        'di', 'da', 'del', 'della', 'dei', 'per', 'che', 'chi', 'con', 'in', 'a', 'al', 'alla', 'e', 'o', 'qualcuno', 'qualcosa', 'dove', 'posso', 'comprare',
        'trovare', 'avere', 'fare', 'fa', 'fate', 'buongiorno', 'ciao', 'salve', 'grazie', 'senise', 'paese', 'zona', 'vicino', 'non', 'sono', 'ho', 'c', 'ce',
        'looking', 'for', 'need', 'the', 'an', 'je', 'cherche', 'besoin', 'de', 'des', 'du', 'une',
        'stasera', 'oggi', 'domani', 'subito', 'urgente', 'bravo', 'brava', 'buon', 'buono', 'buona', 'qui', 'qua', 'mio', 'mia', 'nel', 'nella', 'sul', 'sulla', 'rotto', 'rotta', 'rotti', 'rotte', 'funziona', 'funzionano', 'aggiustare', 'riparare',
        'trouver', 'acheter', 'pour', 'avec', 'les', 'pres', 'moi', 'chez', 'est', 'ici', 'where', 'can', 'find', 'buy', 'near', 'me', 'my', 'and',
        // Fase 9: spagnolo e tedesco
        'necesito', 'busco', 'buscamos', 'quiero', 'donde', 'puedo', 'comprar', 'encontrar', 'hay', 'alguien', 'algo', 'el', 'los', 'las', 'para', 'por', 'en',
        'cerca', 'hoy', 'esta', 'noche', 'que', 'quien', 'hola', 'gracias', 'y', 'ich', 'suche', 'brauche', 'brauchen', 'wo', 'kann', 'kaufen', 'finden', 'gibt',
        'es', 'ein', 'eine', 'einen', 'der', 'das', 'den', 'dem', 'fur', 'fuer', 'mit', 'im', 'bei', 'nahe', 'mir', 'mein', 'meine', 'heute', 'abend', 'dringend',
        'hallo', 'danke', 'und', 'jemand', 'etwas', 'ist',
        // Senise, dati Google (15/12/2026): «a domicilio», «prezzo», «in offerta» dicono come, non cosa
        'domicilio', 'consegna', 'pagamento', 'prezzo', 'prezzi', 'costo', 'offerta', 'migliore', 'economico', 'economica',
        'domenica', 'festivi', 'festivo', 'usato', 'usati', 'usate', 'home', 'service', 'services'];

    /** Il prodotto del magazzino trovato dall'ultima trovaIn (per contare le ricerche). */
    private static ?int $ultimoProdotto = null;

    /** Il prezzo (centesimi) della cosa trovata dall'ultima trovaIn, se ne ha uno. */
    private static ?int $ultimoPrezzo = null;

    /** Se la cosa trovata è una promo: [true, scadenza Y-m-d o null]. */
    private static ?array $ultimaPromo = null;

    /**
     * Radici delle parole utili (minuscole, senza accenti, senza l'ultima vocale: «trapani» e «trapano» → «trapan»).
     *
     * @return array<int, string>
     */
    /** «d.r.a.m. snc» → «dram snc», «s.n.c.» → «snc»: le sigle coi puntini si cercano come una parola (caso D.R.A.M., 28/12/2026). */
    public static function senzaPuntiniSigle(string $testo): string
    {
        return (string) preg_replace_callback('/(?<![a-z0-9])(?:[a-z0-9]\.\s?){2,}[a-z0-9]?(?![a-z0-9])/', fn ($m) => str_replace(['.', ' '], '', $m[0]).' ', $testo);
    }

    public static function radici(string $testo): array
    {
        $parole = preg_split('/[^a-z0-9]+/', self::senzaPuntiniSigle(Str::lower(Str::ascii($testo))), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $radici = [];
        foreach ($parole as $p) {
            // «aperto», «adesso», «di turno», «orari» non dicono cosa si cerca: diventano l'ordine «prima chi è aperto» (Orari)
            if (strlen($p) < 3 || in_array($p, self::VUOTE, true) || in_array($p, Orari::PAROLE_APERTO, true)) {
                continue;
            }
            $radici[] = strlen($p) > 4 ? preg_replace('/[aeiou]$/', '', $p) : $p;
        }

        return array_slice(array_values(array_unique($radici)), 0, 6);
    }

    /**
     * @return array{attivita: array<int, array>, annunci: array<int, array>}
     */
    /**
     * @param  bool  $registra  true per le ricerche vere dei cittadini: conta i prodotti trovati (resoconto del Magazzino 35)
     */
    public static function cerca(string $testo, ?string $comune, bool $registra = false, bool $varianti = true): array
    {
        self::$corretta = null;
        $risultati = self::cercaFrase($testo, $comune, $registra);
        // Niente con le parole scritte: si prova la stessa frase nelle altre lingue (pharmacie → farmacia, farmacia → pharmacie). Senza IA.
        if ($varianti && ! $risultati['attivita'] && ! $risultati['annunci']) {
            foreach (RicercaLingue::varianti($testo) as $altra) {
                $trovati = self::cercaFrase($altra, $comune, $registra);
                if ($trovati['attivita'] || $trovati['annunci']) {
                    return $trovati;
                }
            }
            // Ancora niente: errori di battitura («farmaca» → farmacia). La frase corretta resta in $corretta anche se non trova
            // niente qui, così la ricerca sulla mappa e nelle schede (RicercaWeb) usa quella.
            if ($corretta = Correttore::correggi($testo, $comune)) {
                self::$corretta = $corretta;

                return self::cercaFrase($corretta, $comune, $registra);
            }
        }

        return $risultati;
    }

    /** Se l'ultima cerca() ha corretto un errore di battitura: la frase corretta («Forse cercavi…»), altrimenti null. */
    public static ?string $corretta = null;

    /** Vero per le parole che non dicono cosa si cerca («vorrei», «cerco», «senise»…): il Correttore non le tocca. */
    public static function parolaVuota(string $parola): bool
    {
        return in_array($parola, self::VUOTE, true) || in_array($parola, Orari::PAROLE_APERTO, true);
    }

    /** @return array{attivita: array<int, array>, annunci: array<int, array>} */
    private static function cercaFrase(string $testo, ?string $comune, bool $registra): array
    {
        $radici = self::radici($testo);
        if (! $radici) {
            return ['attivita' => [], 'annunci' => []];
        }

        $attivita = [];
        $aperto = Orari::vuoleAperto($testo);
        foreach (self::aziendeDel($comune) as $t) {
            if ($cosa = self::trovaIn($t, $radici)) {
                if ($registra && self::$ultimoProdotto) {
                    DB::table('prodotti_cercati')->insert(['tenant_id' => $t->id, 'prodotto_id' => self::$ultimoProdotto, 'testo' => Str::limit($testo, 200, ''),
                        'comune' => $comune ? Str::limit($comune, 80, '') : null, 'created_at' => now()]);
                }
                $attivita[] = [
                    'id' => $t->id,
                    'nome' => $t->name,
                    'tipo' => $t->type === 'ente' ? 'ente' : 'azienda',
                    'settore' => $t->settore,
                    'comune' => $t->comune,
                    // Ha la sede altrove ma lavora anche nel comune cercato
                    'anche_qui' => $comune !== null && ! str_starts_with(Str::lower((string) $t->comune), rtrim(self::prefisso($comune), '%')),
                    'telefono' => $t->phone,
                    'sito' => $t->website,
                    // Collaudo 19/12/2026: «Portami lì» anche per chi è iscritto (prima solo per le schede non iscritte)
                    'indirizzo' => $t->address ?: null,
                    'mappa' => $t->address ? 'https://www.google.com/maps/dir/?api=1&destination='.rawurlencode(trim($t->name.', '.$t->address.(str_contains(Str::lower($t->address), Str::lower((string) $t->comune)) ? '' : ', '.$t->comune), ', ')) : null,
                    // Dove porta il nome: sempre dentro inm35.it (Max 21/12/2026); il sito esterno è in «sito», col suo tasto «Sito ufficiale ↗»
                    'link' => $interno = self::link($t),
                    // La scheda su inm35.it, aperta sul servizio cercato se c'è (Max 16/12/2026: «Sito» di M 3.5 riapriva l'app di piramide)
                    'scheda' => self::scheda($t, $radici) ?? $interno,
                    'cosa' => $cosa,
                    'prezzo_centesimi' => self::$ultimoPrezzo,
                    'prezzo' => self::$ultimoPrezzo ? '€ '.number_format(self::$ultimoPrezzo / 100, 2, ',', '.') : null,
                    // Il prodotto del magazzino trovato: si può mettere nei desideri o prenotare
                    'prodotto_id' => self::$ultimoProdotto,
                    // Promo attiva: piramide35 mette l'etichetta «Promo» con la scadenza
                    'promo' => self::$ultimaPromo !== null,
                    'scade' => self::$ultimaPromo[1] ?? null,
                    // «Aperto ora · chiude alle 20:00» dagli orari del sito; senza orari «Orari non indicati» (motivo per completare la scheda)
                ] + Orari::stato(Orari::daTenant($t));
            }
            if (count($attivita) >= 8) {
                break;
            }
        }

        // «farmacia di turno», «gommista aperto ora»: prima chi è aperto adesso, poi chi non ha orari, poi chi è chiuso
        if ($aperto) {
            $attivita = Orari::ordina($attivita);
        }

        $annunci = ClassifiedAd::published()->with('tenant')->latest('published_at')
            ->when($comune, fn ($q) => $q->whereRaw('LOWER(zone) LIKE ?', [self::prefisso($comune)]))
            ->where(function ($q) use ($radici) {
                foreach ($radici as $r) {
                    $q->orWhereRaw('LOWER(title) LIKE ?', ['%'.$r.'%'])->orWhereRaw('LOWER(description) LIKE ?', ['%'.$r.'%']);
                }
            })
            ->limit(6)->get()->map(fn (ClassifiedAd $ad) => ClassifiedFeedController::card($ad))->all();

        return ['attivita' => $attivita, 'annunci' => $annunci];
    }

    /**
     * Le aziende del comune a cui chiedere «ce l'hai?»: hanno acceso l'avviso e fanno qualcosa di vicino a quello che si cerca
     * (stesso settore o una parola in comune). Se nessuna ha parole in comune, nessuna domanda: meglio niente che spam.
     *
     * @return Collection<int, Tenant>
     */
    public static function daInterpellare(string $testo, ?string $comune): Collection
    {
        // anche le parole tradotte in italiano: chi scrive «boulangerie» fa la domanda al panificio
        $radici = array_values(array_unique([...self::radici($testo), ...self::radici(RicercaLingue::varianti($testo)[0] ?? '')]));
        if (! $radici || ! $comune) {
            return collect();
        }

        return self::aziendeDel($comune)->filter(fn (Tenant $t) => $t->riceve_domande
            && self::contiene(Str::lower(Str::ascii($t->settore.' '.$t->cosa_facciamo.' '.$t->parole_imparate.' '.$t->name.' '.Mestieri::testoServizi($t))), $radici, true))
            ->values();
    }

    /** @return Collection<int, Tenant> */
    private static function aziendeDel(?string $comune): Collection
    {
        if (! $comune) {
            return collect();
        }

        $nome = rtrim(self::prefisso($comune), '%');

        // Il comune della sede oppure uno dei «comuni dove lavoro» della scheda a spunta
        return Tenant::query()->where('type', '!=', 'privato')->whereNotNull('comune')
            ->where(fn ($q) => $q->whereRaw('LOWER(comune) LIKE ?', [self::prefisso($comune)])->orWhere('comuni_serviti', 'like', '%|'.$nome.'|%'))
            ->orderBy('name')->limit(500)->get();
    }

    /** Cosa ha trovato in quell'azienda («Trapano», «idraulico»…) o null. Guarda anche i servizi e prodotti non pubblicati. */
    private static function trovaIn(Tenant $t, array $radici): ?string
    {
        self::$ultimoProdotto = null;
        self::$ultimoPrezzo = null;
        self::$ultimaPromo = null;
        $servizio = DB::table('payable_services')->where('tenant_id', $t->id)->where('status', 'active')
            ->where(function ($q) use ($radici) {
                foreach ($radici as $r) {
                    $q->orWhereRaw('LOWER(title) LIKE ?', ['%'.$r.'%'])->orWhereRaw('LOWER(description) LIKE ?', ['%'.$r.'%']);
                }
            })->first(['title', 'amount_cents']);
        if ($servizio) {
            self::$ultimoPrezzo = $servizio->amount_cents > 0 ? (int) $servizio->amount_cents : null;

            return $servizio->title;
        }

        // Prodotti del Magazzino 35 «trovabili» (non si vedono in giro): basta la parola più precisa; prima quelli disponibili
        $principale = collect($radici)->sortByDesc(fn ($x) => strlen($x))->first();
        // Tra quelli con la parola più precisa vince chi ha più parole della domanda («quintolo secchio» → il secchio, non la spugna)
        $prodotto = DB::table('prodotti_ricerca')->where('tenant_id', $t->id)->where('trovabile', true)->where('testo', 'like', '%'.$principale.'%')
            ->orderByRaw('case when quantita = 0 then 1 else 0 end')
            // Fase 7: non confermato da 60 giorni = scende (prima chi il negozio ha confermato di recente)
            ->orderByRaw('case when confermato_il is null or confermato_il < ? then 1 else 0 end', [now()->subDays(\App\Models\ProdottoMagazzino::GIORNI_CONFERMA)])->orderBy('id')->limit(200)->get(['id', 'nome', 'testo', 'prezzo_centesimi'])
            // a parità vince chi ha la parola quasi intera («tasselli» → i tasselli, non il tassellatore; «8» → «8 mm», non «800W»)
            ->sortByDesc(fn ($p) => count(array_filter($radici, fn ($r) => str_contains($p->testo, $r))) * 100
                + count(array_filter($radici, fn ($r) => preg_match('/(?<![\pL\pN])'.preg_quote($r, '/').'[\pL\pN]{0,3}(?![\pL\pN])/u', $p->testo))))->first();
        if ($prodotto) {
            self::$ultimoProdotto = (int) $prodotto->id;
            self::$ultimoPrezzo = $prodotto->prezzo_centesimi > 0 ? (int) $prodotto->prezzo_centesimi : null;

            return $prodotto->nome;
        }

        $promo = Promo::query()->active()->where('tenant_id', $t->id)
            ->where(function ($q) use ($radici) {
                foreach ($radici as $r) {
                    $q->orWhereRaw('LOWER(title) LIKE ?', ['%'.$r.'%'])->orWhereRaw('LOWER(description) LIKE ?', ['%'.$r.'%']);
                }
            })->first(['title', 'ends_at']);
        if ($promo) {
            self::$ultimaPromo = [true, $promo->ends_at?->format('Y-m-d')];

            return $promo->title;
        }

        $scheda = Str::lower(Str::ascii($t->name.' '.$t->settore.' '.$t->cosa_facciamo.' '.$t->parole_imparate.' '.Mestieri::testoServizi($t)));
        if (! self::contiene($scheda, $radici)) {
            // Chi ha spuntato i servizi o ha un magazzino suo decide da solo cosa ha: niente parole vicine
            if ($t->mestiere || DB::table('prodotti_ricerca')->where('tenant_id', $t->id)->exists()) {
                return null;
            }
            // «come Google»: «salvavita» o «corrente saltata» trovano chi nella scheda scrive «impianti elettrici» o «elettricista»
            // solo se è la parola principale a dire il mestiere e almeno metà delle parole va nella stessa direzione:
            // «saldatrice elettrica» o «trapano elettrico speciale» restano attrezzi, non un elettricista
            $perParola = array_map(fn ($r) => RicercaWeb::categorie([$r]), $radici);
            $tipi = array_values(array_filter(RicercaWeb::categorie([collect($radici)->sortByDesc(fn ($r) => strlen($r))->first()]),
                fn ($t) => count(array_filter($perParola, fn ($c) => in_array($t, $c, true))) >= (int) ceil(count($radici) / 2)));
            $forti = RicercaWeb::radiciDeiTipi($tipi);
            if (! $forti || ! collect($forti)->contains(fn ($r) => str_contains($scheda, $r))) {
                return null;
            }
        }

        // Il servizio spuntato che corrisponde, se c'è (es. «Guasti e riparazioni»)
        $m = Mestieri::tutti(true)[$t->mestiere] ?? null;
        foreach ((array) $t->servizi as $k) {
            $s = $m[2][$k] ?? null;
            if ($s && self::contiene(Str::lower(Str::ascii($s[0].' '.$s[1])), $radici, true)) {
                return $s[0];
            }
        }

        return $t->settore ?: ($m[1] ?? $t->name);
    }

    /** La promo/servizio pubblicato dell'attività che somiglia di più a quello cercato; senza, l'elenco delle sue promo; senza promo, niente. */
    public static function scheda(Tenant $t, array $radici): ?string
    {
        $promo = $t->promos()->published()->latest('id')->limit(100)->get(['id', 'tenant_id', 'slug', 'title', 'description']);
        if ($promo->isEmpty()) {
            return null;
        }
        $forti = RicercaWeb::radiciDeiTipi(RicercaWeb::categorie($radici));
        $corte = array_map(fn ($r) => mb_substr($r, 0, 6), array_filter($radici, fn ($r) => mb_strlen($r) >= 6));
        $migliore = $promo->map(function ($p) use ($radici, $forti, $corte) {
            $testo = Str::lower(Str::ascii($p->title.' '.$p->description));
            $punti = 3 * count(array_filter($radici, fn ($r) => str_contains($testo, $r)))
                + 2 * count(array_filter($forti, fn ($r) => str_contains($testo, $r)))
                + count(array_filter($corte, fn ($r) => str_contains($testo, $r)))
                + (str_contains(Str::lower(Str::ascii($p->title)), (string) ($radici[0] ?? '~')) ? 2 : 0);

            return [$p, $punti];
        })->sortByDesc(fn ($x) => $x[1])->first();

        return $migliore[1] > 0 ? $migliore[0]->setRelation('tenant', $t)->publicUrl() : route('promo.archive', $t);
    }

    /**
     * La pagina dell'attività dentro inm35.it: il sito fatto con l'IA se è online, poi la vetrina del magazzino, poi le sue promo.
     * Max 21/12/2026: mai il sito esterno (M 3.5 riapriva piramide35.com); quello ha il suo tasto «Sito ufficiale ↗».
     */
    public static function link(Tenant $t): ?string
    {
        $sito = class_exists(\M35\HubSitebuilder\Models\GeneratedSite::class) ? $t->generatedSite : null;
        if ($sito && $sito->isLive()) {
            return route('site.public.show', $t);
        }

        // La vetrina vuota dà 404: si linka solo se ha almeno un prodotto «in vetrina»
        return Magazzino::vetrinaAttiva($t) && \App\Models\ProdottoMagazzino::where('tenant_id', $t->id)->where('in_vetrina', true)->exists()
            ? route('vetrina.show', $t) : route('promo.archive', $t);
    }

    /** Almeno metà delle radici (o almeno una, se $basta) sono nel testo: «vorrei del metano per la macchina» trova il distributore; serve sempre la parola più precisa. */
    private static function contiene(string $testo, array $radici, bool $basta = false): bool
    {
        $dentro = array_filter($radici, fn ($r) => str_contains($testo, $r));

        if ($basta) {
            return count($dentro) > 0;
        }
        // La parola più lunga (la più precisa: «saldatrice», non «elettrica») deve esserci sempre
        $principale = collect($radici)->sortByDesc(fn ($r) => strlen($r))->first();

        return in_array($principale, $dentro, true) && count($dentro) >= max(1, (int) ceil(count($radici) / 2));
    }

    private static function prefisso(string $comune): string
    {
        // «Senise (PZ)» e «Senise» sono lo stesso paese
        return str_replace(['%', '_'], '', mb_strtolower(trim((string) preg_replace('/\s*\(.*$/', '', $comune)))).'%';
    }
}
