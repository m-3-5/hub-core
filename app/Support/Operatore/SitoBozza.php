<?php

namespace App\Support\Operatore;

use App\Models\Tenant;
use Illuminate\Support\Facades\Storage;
use M35\HubSitebuilder\Services\SiteArtLibrary;
use M35\HubSitebuilder\Services\SiteContent;
use M35\HubSitebuilder\Services\SiteCopyWriter;
use M35\HubSitebuilder\Services\SiteGuard;

/**
 * La bozza del sito scritta dall'IA per un operatore (Max Junior): stessi passi del sito veloce
 * (testi nella lingua chiesta, controllo «solo siti seri», figura in alto), ma senza foto e sempre in anteprima.
 * Non va mai online da qui: la pubblica Max approvando.
 */
class SitoBozza
{
    public function __construct(private readonly SiteCopyWriter $writer, private readonly SiteGuard $guard) {}

    /** @return array{ok: bool, code?: string, message?: string, status?: int} */
    public function crea(Tenant $tenant, string $descrizione, string $lingua, ?string $citta): array
    {
        if (SiteGuard::locked($tenant)) {
            return ['ok' => false, 'code' => 'troppi_rifiuti', 'message' => 'Per oggi questa attività ha avuto troppe bozze rifiutate dal controllo: passa a Max.', 'status' => 429];
        }

        $copy = $this->writer->write($tenant, $descrizione, $citta ?? $tenant->comune, $lingua);
        if (! $copy) {
            return ['ok' => false, 'code' => 'ia_non_disponibile', 'message' => 'L\'IA non risponde in questo momento: riprova tra un minuto.', 'status' => 503];
        }

        $old = $tenant->generatedSite?->answers ?? [];
        $answers = [
            'tagline' => $copy['tagline'],
            'services' => $copy['services'],
            'cta_label' => $copy['cta_label'],
            'extra' => $copy['about'] ?: null,
            'extras' => $copy['extras'],
            'lingua' => $lingua,
            'info' => $old['info'] ?? [],
            'media' => $old['media'] ?? [],
        ];

        $check = $this->guard->check($tenant, $answers);
        if (! $check['ok']) {
            if (! $check['unavailable']) {
                SiteGuard::refused($tenant, $check['reason']);
            }

            return $check['unavailable']
                ? ['ok' => false, 'code' => 'controllo_non_disponibile', 'message' => 'Il controllo dei contenuti non risponde: riprova tra un minuto.', 'status' => 503]
                : ['ok' => false, 'code' => 'contenuto_rifiutato', 'message' => 'Il controllo non accetta questo sito: '.$check['reason'], 'status' => 422];
        }

        if (empty($answers['extras']['style'])) {
            $answers['extras']['style'] = SiteArtLibrary::style(SiteArtLibrary::sector($tenant, $answers));
        }

        $hero = null;
        $oldArt = $tenant->generatedSite?->hero_svg_path;
        if (! $oldArt) {
            $art = SiteArtLibrary::make($tenant, $answers, SiteContent::heroDir($tenant));
            $hero = $art ? ['svg_path' => $art, 'video_path' => null] : null;
        }

        SiteContent::save($tenant, $answers, $hero, draft: true);
        if ($hero && $oldArt && $oldArt !== $hero['svg_path']) {
            Storage::disk('public')->delete($oldArt);
        }

        return ['ok' => true];
    }
}
