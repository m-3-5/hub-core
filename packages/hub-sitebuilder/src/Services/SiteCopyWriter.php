<?php

namespace M35\HubSitebuilder\Services;

use App\Models\Tenant;
use App\Services\GeminiTextClient;
use App\Support\BrandFonts;
use Illuminate\Support\Str;
use Throwable;

/**
 * L'IA (Gemini) scrive i testi del sito partendo da poche parole dell'attività.
 * Restituisce solo proposte: l'utente le vede, le cambia e poi pubblica (il controllo SiteGuard resta alla pubblicazione).
 */
class SiteCopyWriter
{
    public function __construct(private readonly GeminiTextClient $gemini) {}

    /**
     * @return array{tagline: string, services: array<int, string>, about: string, cta_label: string, extras: array<string, mixed>}|null  null se l'IA non risponde
     */
    public function write(Tenant $tenant, string $description, ?string $city = null, string $lang = 'it'): ?array
    {
        if (! $this->gemini->isConfigured()) {
            return null;
        }

        $kind = ['ente' => 'piccola associazione o piccolo ente', 'privato' => 'persona privata (non un’impresa)'][$tenant->type] ?? 'piccola attività';
        $person = $tenant->type === 'privato'
            ? 'È il sito personale di un privato: scrivi in prima persona singolare, non presentarlo come azienda, negozio o professionista; i «servizi» sono ciò che fa o sa fare.'
            : '';
        $where = $city ? "Città/zona: {$city}." : '';
        $styles = implode(', ', array_keys(BrandFonts::PRESETS));
        // Lingua del sito (Max 16/12/2026): dalla Francia il sito nasce in francese
        $lingua = SiteTranslations::LANGS[$lang][2] ?? 'italiano';
        $paese = $lang === 'it' ? ', in Italia' : '';

        $prompt = <<<PROMPT
Scrivi i testi del sito vetrina di: {$kind}{$paese}. I testi vanno scritti in {$lingua}. {$person}
Nome: "{$tenant->name}". {$where}
Cosa fa, con le parole del titolare: "{$description}"

Rispondi SOLO con un JSON con queste chiavi:
- "tagline": frase principale per la prima pagina, max 80 caratteri, concreta e calda, senza punto esclamativo, senza il nome.
- "services": da 3 a 6 servizi o prodotti principali, ognuno un oggetto {"name": max 40 caratteri, "line": una frase che lo spiega, max 90 caratteri, "icon": UNA sola emoji adatta}.
- "strengths": esattamente 3 punti di forza, ognuno {"title": max 30 caratteri, "text": max 90 caratteri, "icon": UNA sola emoji}. Solo cose ricavabili dalla descrizione, niente promesse inventate.
- "about": testo "Chi siamo" di 2-3 frasi brevi (max 350 caratteri), in prima persona (plurale per attività ed enti, singolare per un privato).
- "faq": da 3 a 4 domande frequenti che un cliente farebbe, ognuna {"q": max 80 caratteri, "a": max 200 caratteri}. Se la risposta dipende dal titolare (prezzi esatti, orari) invita a contattare.
- "closing": frase finale che invita a contattare, max 90 caratteri.
- "cta_label": testo del pulsante principale, max 25 caratteri (es. "Chiamaci", "Prenota ora", "Richiedi un preventivo").
- "style": lo stile grafico più adatto tra: {$styles}.
Regole: {$lingua} semplice, come lo scrive un madrelingua; niente link, email, numeri di telefono, indirizzi; non inventare anni di attività, premi, numeri, recensioni o certificazioni.
PROMPT;

        // Gemini a volte risponde a metà o senza JSON valido: si riprova da soli una volta, prima di arrendersi.
        // (Tempi: 3 modelli × 20 s + 2 × 20 s restano dentro i 120 s concessi alla richiesta.)
        $data = null;
        foreach ([[0.7, 3], [0.5, 2]] as [$temperature, $models]) {
            try {
                $raw = $this->gemini->generate($prompt, json: true, temperature: $temperature, timeout: 20, maxModels: $models);
            } catch (Throwable $e) {
                report($e);

                continue;
            }

            $try = json_decode($this->stripFences($raw), true);
            if (is_array($try) && self::clean($try['tagline'] ?? '', 200) !== '' && SiteContent::serviceDetails($try['services'] ?? []) !== []) {
                $data = $try;
                break;
            }
        }

        if ($data === null) {
            return null;
        }

        $tagline = self::clean($data['tagline'] ?? '', 200);
        $details = SiteContent::serviceDetails($data['services'] ?? []);

        return [
            'tagline' => $tagline,
            'services' => array_column($details, 'name'),
            'about' => self::clean($data['about'] ?? '', 1000),
            'cta_label' => self::clean($data['cta_label'] ?? '', 60) ?: SiteTranslations::ui($lang, 'Contatti'),
            // Testi in più per una pagina ricca: puliti allo stesso modo anche al salvataggio.
            'extras' => SiteContent::extras([
                'service_details' => $details,
                'strengths' => $data['strengths'] ?? [],
                'faq' => $data['faq'] ?? [],
                'closing' => $data['closing'] ?? '',
                'style' => $data['style'] ?? '',
            ]),
        ];
    }

    public static function clean(mixed $value, int $max): string
    {
        return Str::limit(trim(preg_replace('/\s+/', ' ', strip_tags((string) $value)) ?? ''), $max, '');
    }

    private function stripFences(string $raw): string
    {
        $raw = trim($raw);
        $raw = preg_replace('/^```(?:json)?\s*/i', '', $raw) ?? $raw;

        return preg_replace('/\s*```$/', '', $raw) ?? $raw;
    }
}
