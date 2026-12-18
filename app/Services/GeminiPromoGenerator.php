<?php

namespace App\Services;

use App\Exceptions\GeminiApiException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class GeminiPromoGenerator
{
    public function __construct(
        private GeminiModelResolver $models,
    ) {}

    /**
     * @param  string  $kind  promo | product | service
     * @param  string|null  $lang  lingua dei testi (it, en, fr, es, de): di solito LinguaContenuti::perAttivita($tenant)
     */
    public function generateFromImage(string $imagePath, string $mimeType, ?string $hint = null, string $kind = 'promo', ?string $lang = null): array
    {
        $lingua = \App\Support\LinguaContenuti::nome($lang ?? app()->getLocale());
        $apiKey = config('services.gemini.api_key');

        if (! $apiKey) {
            throw new RuntimeException('GEMINI_API_KEY non configurata nel file .env');
        }

        if (function_exists('set_time_limit')) {
            set_time_limit(150);
        }

        $this->models->ensureDiscovered();
        $imageData = base64_encode(file_get_contents($imagePath));

        $prompt = <<<PROMPT
Analizza questa immagine promozionale (volantino/banner) e rispondi SOLO con un JSON valido, senza markdown, con questa struttura esatta:
{
  "title": "titolo principale della promo, in {$lingua}",
  "description": "descrizione breve 2-3 frasi in {$lingua}",
  "offers": [
    {"name": "nome offerta", "price": "prezzo se presente", "detail": "dettaglio breve"}
  ],
  "cta_label": "testo bottone call to action in {$lingua}",
  "seo_title": "titolo SEO max 60 caratteri, in {$lingua}",
  "seo_description": "meta description SEO max 155 caratteri in {$lingua}",
  "suggested_slug": "slug-url-breve-in-inglese-minuscolo"
}
Estrai tutti i testi visibili (prezzi, servizi, indirizzo, telefono). Scrivi in {$lingua} tutti i contenuti visibili all'utente, anche se il volantino è in un'altra lingua (traducili); nomi, marchi e prezzi restano come sono.
PROMPT;

        if ($kind !== 'promo') {
            $what = $kind === 'service' ? 'un servizio (trattamento, prestazione)' : 'un prodotto in vendita';
            $prompt = <<<PROMPT
Guarda questa foto: l'attività la userà per presentare {$what}. Rispondi SOLO con un JSON valido, senza markdown, con questa struttura esatta:
{
  "title": "nome breve e chiaro, massimo 60 caratteri, in {$lingua}",
  "description": "descrizione invitante di 2-3 frasi brevi in {$lingua}, senza inventare prezzi",
  "price": "prezzo in euro solo se è scritto chiaramente nella foto, altrimenti stringa vuota"
}
PROMPT;
        }

        if ($hint) {
            $prompt .= "\n\nContesto fornito dal cliente su cosa vuole promuovere: \"{$hint}\". Tienine conto nel titolo e nella descrizione.";
        }

        $models = $this->models->textModels();
        $lastError = null;
        $quotaHits = 0;

        foreach ($models as $model) {
            $response = $this->callGemini($apiKey, $model, $prompt, $mimeType, $imageData);

            if ($response->status() === 429) {
                $quotaHits++;
                $lastError = data_get($response->json(), 'error.message', 'Quota esaurita per '.$model);

                continue;
            }

            if ($response->status() === 404) {
                $lastError = data_get($response->json(), 'error.message', "Modello {$model} non trovato.");

                continue;
            }

            if ($response->failed()) {
                $message = data_get($response->json(), 'error.message', 'Errore API Gemini.');

                throw new GeminiApiException('Gemini: '.$message, $response->status());
            }

            $text = data_get($response->json(), 'candidates.0.content.parts.0.text');

            if (! $text) {
                throw new RuntimeException('Gemini non ha restituito contenuto valido.');
            }

            $decoded = json_decode(trim($text), true);

            if (! is_array($decoded)) {
                throw new RuntimeException('Risposta Gemini non è JSON valido.');
            }

            $decoded['_gemini_model'] = $model;

            return $decoded;
        }

        if ($quotaHits > 0 && $quotaHits === count($models)) {
            throw new GeminiApiException(
                'Quota Gemini esaurita su tutti i modelli testo. Esegui: php artisan gemini:discover-models --force',
                429,
                true,
            );
        }

        throw new GeminiApiException(
            'Gemini: '.($lastError ?? 'Nessun modello disponibile. Esegui: php artisan gemini:discover-models --force'),
            404,
        );
    }

    /** Testi di riserva (senza IA), nella lingua dell'attività. */
    public static function fallbackData(string $tenantName, ?string $lang = null): array
    {
        $lang ??= app()->getLocale();

        return [
            'title' => __('Promozioni :nome', ['nome' => $tenantName], $lang),
            'description' => __('Scopri le nostre offerte speciali. Visita il centro o contattaci per informazioni.', [], $lang),
            'offers' => [],
            'cta_label' => __('Scopri l\'offerta', [], $lang),
            'seo_title' => __('Promozioni :nome', ['nome' => $tenantName], $lang),
            'seo_description' => __('Offerte e promozioni da :nome.', ['nome' => $tenantName], $lang),
            'suggested_slug' => 'promozioni',
            'generated_without_ai' => true,
        ];
    }

    private function callGemini(
        string $apiKey,
        string $model,
        string $prompt,
        string $mimeType,
        string $imageData,
    ): Response {
        return Http::timeout(120)
            ->post(
                rtrim((string) config('services.gemini.base_url'), '/')."/v1beta/models/{$model}:generateContent?key={$apiKey}",
                [
                    'contents' => [
                        [
                            'parts' => [
                                ['text' => $prompt],
                                [
                                    'inline_data' => [
                                        'mime_type' => $mimeType,
                                        'data' => $imageData,
                                    ],
                                ],
                            ],
                        ],
                    ],
                    'generationConfig' => [
                        'temperature' => 0.3,
                        'responseMimeType' => 'application/json',
                    ],
                ]
            );
    }
}
