<?php

namespace App\Support;

use App\Models\ProdottoMagazzino;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * Fase 7 (Max 16/12/2026): nome e foto dei prodotti alimentari dal codice a barre, da Open Food Facts
 * (banca dati libera: foto CC BY-SA, la citiamo sotto la foto). Prima viene sempre la foto del negozio.
 * Si spegne con OPEN_FOOD_FACTS=false (nei test è spento).
 */
class FotoProdotti
{
    public const FONTE = 'Open Food Facts';

    public static function codiceValido(?string $codice): bool
    {
        return $codice !== null && preg_match('/^\d{8,14}$/', $codice) === 1;
    }

    /** I dati del prodotto (nome, marca, formato, foto) o null. */
    public static function cerca(string $codice): ?array
    {
        if (! config('hub.magazzino_live.open_food_facts') || ! self::codiceValido($codice)) {
            return null;
        }
        try {
            $r = Http::timeout(6)->withHeaders(['User-Agent' => 'inm35.it Magazzino/1.0 (+https://inm35.it)'])
                ->get('https://world.openfoodfacts.org/api/v2/product/'.$codice.'.json', ['fields' => 'product_name,product_name_it,brands,quantity,image_front_url']);
            $p = $r->successful() && (int) $r->json('status') === 1 ? (array) $r->json('product') : null;
        } catch (Throwable) {
            return null;
        }
        if (! $p) {
            return null;
        }
        $nome = trim((string) ($p['product_name_it'] ?? '') ?: (string) ($p['product_name'] ?? ''));
        $marca = trim(explode(',', (string) ($p['brands'] ?? ''))[0]);

        return [
            'nome' => $nome !== '' ? Str::limit(trim($nome.($marca !== '' && ! Str::contains(Str::lower($nome), Str::lower($marca)) ? ' '.$marca : '').(! empty($p['quantity']) ? ' '.$p['quantity'] : '')), 250, '') : null,
            'foto' => is_string($p['image_front_url'] ?? null) && str_starts_with($p['image_front_url'], 'https://') ? $p['image_front_url'] : null,
        ];
    }

    /** Mette la foto di Open Food Facts a un prodotto senza foto. true se l'ha trovata. */
    public static function completa(ProdottoMagazzino $p): bool
    {
        if ($p->foto || ! self::codiceValido($p->codice)) {
            return false;
        }
        $dati = self::cerca($p->codice);
        $foto = $dati['foto'] ?? null;
        if (! $foto || ! str_contains((string) parse_url($foto, PHP_URL_HOST), 'openfoodfacts.org')) {
            $p->updateQuietly(['foto_fonte' => '-']);   // provato: non riprovare ogni notte

            return false;
        }
        try {
            $r = Http::timeout(10)->get($foto);
        } catch (Throwable) {
            return false;
        }
        if (! $r->successful() || ! str_starts_with((string) $r->header('Content-Type'), 'image/') || strlen($r->body()) > 3 * 1024 * 1024) {
            return false;
        }
        $percorso = 'magazzino/'.($p->tenant?->slug ?? $p->tenant_id).'/off-'.$p->codice.'.jpg';
        Storage::disk('public')->put($percorso, $r->body());
        $p->updateQuietly(['foto' => $percorso, 'foto_fonte' => self::FONTE]);

        return true;
    }
}
