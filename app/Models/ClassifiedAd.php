<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;

class ClassifiedAd extends Model
{
    // Fase 1: solo immobili. Per aggiungere altri tipi di annuncio basta una riga qui
    // (eventuali campi specifici vanno in FEATURE_LABELS / colonna "features").
    public const CATEGORIES = [
        'affitto' => 'Affitto',
        'vacanze' => 'Case vacanza',
        'vendita' => 'Vendita immobili',
        // Oggetti e beni usati o nuovi: l'unica categoria acquistabile online con il pagamento protetto.
        'oggetti' => 'Oggetti in vendita',
        // Auto, moto, scooter, ricambi (sezione «Motori» della bacheca condivisa con piramide35.com, Max 2/12/2026).
        'motori' => 'Auto e moto',
        // Servizi offerti da persone e professionisti: traduzioni, lezioni, ripetizioni… (nessun pagamento protetto).
        'servizi' => 'Servizi e lezioni',
        // Libri e altri prodotti che si comprano altrove (es. Amazon): l'annuncio porta al link, non c'è pagamento da noi.
        'libri' => 'Libri',
        // Annunci dei privati del paese (anche da piramide35.com): chi cerca qualcosa e il lavoro (offro o cerco).
        'cerco' => 'Cerco',
        'lavoro' => 'Lavoro',
    ];

    /** I tre tipi semplici dei privati (link da piramide35.com e API) → categorie vere. */
    public const PRIVATE_TYPES = [
        'vendo' => ['label' => 'Vendo', 'icon' => '🏷️', 'category' => 'oggetti', 'categories' => ['oggetti', 'motori', 'vendita']],
        'cerco' => ['label' => 'Cerco', 'icon' => '🔎', 'category' => 'cerco', 'categories' => ['cerco']],
        'lavoro' => ['label' => 'Lavoro', 'icon' => '💼', 'category' => 'lavoro', 'categories' => ['lavoro']],
    ];

    /** Quanto resta online un annuncio (privati e attività): 3 mesi, poi si rinnova (Max 2/12/2026). */
    public const PRIVATE_DAYS = 90;

    /** Quanti giorni prima della scadenza parte l'avviso con il tasto «Rinnova». */
    public const WARN_DAYS = 7;

    /** Stati in più per i privati: «email» = aspetta il clic sul link, «review» = lo controlla Max, «rejected» = non approvato. */
    public const STATUS_LABELS = [
        'draft' => 'Bozza',
        'email' => 'Conferma la tua email',
        'review' => 'In controllo',
        'published' => 'Online',
        'rejected' => 'Non approvato',
        'sold' => 'Venduto',
    ];

    /**
     * Cosa serve a ciascuna categoria: icona, campi specifici (chiavi di FEATURE_LABELS / TEXT_FEATURES),
     * unità di prezzo che hanno senso e il suggerimento per la descrizione.
     */
    public const CATEGORY_META = [
        'affitto' => ['icon' => '🏠', 'fields' => ['rooms', 'beds', 'bathrooms', 'sqm'], 'units' => ['', 'mese', 'settimana'],
            'hint' => "Descrivi l'immobile: servizi, distanza dal centro, periodo disponibile, regole..."],
        'vacanze' => ['icon' => '🏖️', 'fields' => ['rooms', 'beds', 'bathrooms', 'sqm'], 'units' => ['', 'notte', 'settimana', 'mese'],
            'hint' => 'Descrivi la casa vacanza: posizione, servizi, periodi disponibili, regole della casa...'],
        'vendita' => ['icon' => '🏡', 'fields' => ['rooms', 'bathrooms', 'sqm'], 'units' => [''],
            'hint' => "Descrivi l'immobile: zona, piano, stato, spese, dotazioni..."],
        'oggetti' => ['icon' => '🛍️', 'fields' => ['condition'], 'units' => [''],
            'hint' => "Descrivi l'oggetto: marca, stato, misure, motivo della vendita, ritiro o spedizione..."],
        'motori' => ['icon' => '🚗', 'fields' => ['condition'], 'units' => [''],
            'hint' => 'Marca, modello, anno, chilometri, alimentazione, revisione, stato...'],
        'servizi' => ['icon' => '🎓', 'fields' => ['mode'], 'units' => ['', 'ora', 'pagina'],
            'hint' => 'Descrivi il servizio: cosa offri, per chi, come lavori, come prenotare...'],
        'libri' => ['icon' => '📚', 'fields' => ['author', 'buy_url'], 'units' => [''],
            'hint' => 'Di cosa parla il libro, a chi è rivolto, lingua, numero di pagine, formato (eBook o cartaceo)...'],
        'cerco' => ['icon' => '🔎', 'fields' => [], 'units' => [''],
            'hint' => 'Cosa cerchi, in che stato, quanto vuoi spendere...'],
        'lavoro' => ['icon' => '💼', 'fields' => [], 'units' => ['', 'ora', 'mese'],
            'hint' => 'Offri o cerchi lavoro? Che lavoro, orari, esperienza...'],
    ];

    /** Campi di testo libero / link specifici di alcune categorie. */
    public const INPUT_FEATURES = [
        'author' => ['label' => 'Autore', 'type' => 'text', 'max' => 120, 'placeholder' => 'Nome e cognome'],
        'buy_url' => ['label' => "Link per l'acquisto (Amazon o altro sito)", 'type' => 'url', 'max' => 500, 'placeholder' => 'https://www.amazon.it/...'],
    ];

    /** Campi a scelta (non numerici) specifici di alcune categorie. */
    public const TEXT_FEATURES = [
        'condition' => ['label' => 'Condizione', 'options' => ['nuovo' => 'Nuovo', 'come_nuovo' => 'Come nuovo', 'usato' => 'Usato']],
        'mode' => ['label' => 'Modalità', 'options' => ['online' => 'Online', 'presenza' => 'In presenza', 'entrambe' => 'Online e in presenza']],
    ];

    public const PRICE_UNITS = [
        '' => 'Prezzo fisso',
        'mese' => 'al mese',
        'settimana' => 'a settimana',
        'notte' => 'a notte',
        'ora' => 'all\'ora',
        'pagina' => 'a pagina',
    ];

    public const FEATURE_LABELS = [
        'rooms' => 'Locali',
        'beds' => 'Posti letto',
        'bathrooms' => 'Bagni',
        'sqm' => 'm²',
    ];

    protected $fillable = [
        'tenant_id', 'slug', 'category', 'title', 'zone', 'price', 'price_unit', 'protected_sale', 'description',
        'features', 'images', 'thumb', 'videos', 'contact_name', 'contact_phone', 'contact_email', 'status', 'source',
        'published_at', 'expires_at', 'expiry_warned_at',
    ];

    protected function casts(): array
    {
        return [
            'features' => 'array',
            'images' => 'array',
            'videos' => 'array',
            'published_at' => 'datetime',
            'expires_at' => 'datetime',
            'expiry_warned_at' => 'datetime',
            'price' => 'decimal:2',
            'protected_sale' => 'boolean',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    /** Online: pubblicato e non scaduto (gli annunci durano 3 mesi, poi si rinnovano). */
    public function scopePublished(Builder $query): Builder
    {
        return $query->where('status', 'published')
            ->where(fn (Builder $q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()));
    }

    public function isPublished(): bool
    {
        return $this->status === 'published' && ! $this->isExpired();
    }

    public function isExpired(): bool
    {
        return $this->expires_at !== null && $this->expires_at->isPast();
    }

    public function statusLabel(): string
    {
        if ($this->status === 'published' && $this->isExpired()) {
            return __('Scaduto');
        }

        return isset(self::STATUS_LABELS[$this->status]) ? __(self::STATUS_LABELS[$this->status]) : ucfirst((string) $this->status);
    }

    /** Foto piccola (per elenchi e piramide35.com); senza, la prima foto. */
    public function thumbUrl(): ?string
    {
        return $this->thumb ? Storage::disk('public')->url($this->thumb) : $this->coverUrl();
    }

    /** vendo / cerco / lavoro per gli annunci dei privati, null per le altre categorie. */
    public function privateType(): ?string
    {
        foreach (self::PRIVATE_TYPES as $type => $meta) {
            if (in_array($this->category, $meta['categories'], true)) {
                return $type;
            }
        }

        return null;
    }

    /** L'annuncio può essere comprato online con il pagamento protetto: oggetto a prezzo fisso, pubblicato, con l'opzione attiva. */
    public function offersProtectedSale(): bool
    {
        return $this->protected_sale
            && $this->category === 'oggetti'
            && $this->isPublished()
            && $this->price !== null && (float) $this->price > 0
            && empty($this->price_unit);
    }

    public function priceCents(): int
    {
        return (int) round(((float) $this->price) * 100);
    }

    public function isSold(): bool
    {
        return $this->status === 'sold';
    }

    public function categoryLabel(): string
    {
        return isset(self::CATEGORIES[$this->category]) ? __(self::CATEGORIES[$this->category]) : ucfirst($this->category);
    }

    /** @return array<int, string> */
    public function imageUrls(): array
    {
        return collect($this->images ?? [])
            ->map(fn (string $path) => Storage::disk('public')->url($path))
            ->all();
    }

    /** @return array<int, string> */
    public function videoUrls(): array
    {
        return collect($this->videos ?? [])
            ->map(fn (string $path) => Storage::disk('public')->url($path))
            ->all();
    }

    public function coverUrl(): ?string
    {
        return $this->imageUrls()[0] ?? null;
    }

    public function priceLabel(): ?string
    {
        if ($this->price === null) {
            return null;
        }

        $amount = rtrim(rtrim(number_format((float) $this->price, 2, ',', '.'), '0'), ',');
        $unit = $this->price_unit && isset(self::PRICE_UNITS[$this->price_unit]) ? ' '.__(self::PRICE_UNITS[$this->price_unit]) : '';

        return '€ '.$amount.$unit;
    }

    public static function iconFor(?string $category): string
    {
        return self::CATEGORY_META[$category]['icon'] ?? '📌';
    }

    public function categoryIcon(): string
    {
        return self::iconFor($this->category);
    }

    /** @return array<int, string> voci da mostrare (es. «3 Locali», «Condizione: Usato»), solo quelle compilate */
    public function featureChips(): array
    {
        $chips = [];

        foreach (self::FEATURE_LABELS as $key => $label) {
            if (! empty($this->features[$key])) {
                $chips[] = $this->features[$key].' '.__($label);
            }
        }

        foreach (self::TEXT_FEATURES as $key => $meta) {
            $value = $this->features[$key] ?? null;

            if ($value && isset($meta['options'][$value])) {
                $chips[] = __($meta['label']).': '.__($meta['options'][$value]);
            }
        }

        if (! empty($this->features['author'])) {
            $chips[] = __('Autore').': '.$this->features['author'];
        }

        return $chips;
    }

    /** Link esterno dove si compra (solo http/https), oppure null. */
    public function buyUrl(): ?string
    {
        $url = $this->features['buy_url'] ?? null;

        return is_string($url) && preg_match('~^https?://~i', $url) ? $url : null;
    }

    public function buyLabel(): string
    {
        $host = strtolower((string) parse_url((string) $this->buyUrl(), PHP_URL_HOST));

        return str_contains($host, 'amazon.') || str_contains($host, 'amzn.') ? __('Acquista su Amazon') : __('Vai al sito per acquistare');
    }

    /** Altri 3 mesi da oggi (o dalla scadenza, se è ancora futura) e un nuovo avviso alla prossima scadenza. */
    public function renew(): void
    {
        $from = $this->expires_at && $this->expires_at->isFuture() ? $this->expires_at : now();

        $this->update(['expires_at' => $from->copy()->addDays(self::PRIVATE_DAYS), 'expiry_warned_at' => null]);
    }

    /** Si può rinnovare: approvato e non scaduto da più di 30 giorni. */
    public function canRenew(): bool
    {
        return $this->status === 'published' && $this->expires_at !== null && $this->expires_at->gt(now()->subDays(30));
    }

    /** Link firmato dell'email di avviso: rinnova senza entrare (valido fino a 30 giorni dopo la scadenza). */
    public function renewLink(): string
    {
        return URL::temporarySignedRoute('classifieds.renew-link', ($this->expires_at ?? now())->copy()->addDays(30), ['classifiedAd' => $this]);
    }

    /** Da quale sito è nato (inm35 o piramide35): serve per gli avvisi e i link giusti. */
    public function origin(): string
    {
        return $this->source === 'piramide35' ? 'piramide35' : 'inm35';
    }

    public function publicUrl(): string
    {
        return route('classifieds.show', [$this->tenant, $this]);
    }
}
