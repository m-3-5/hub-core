<?php

namespace App\Console\Commands;

use App\Models\ClassifiedAd;
use App\Models\ProdottoMagazzino;
use App\Models\Promo;
use App\Models\Tenant;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use M35\HubPayments\Models\PayableService;

/**
 * Nasconde un'attività (es. un account di prova) da tutto ciò che è pubblico, senza cancellare niente:
 * promo e annunci in bozza, servizi e prodotti archiviati, magazzino non trovabile, sito offline, fuori dalla ricerca del paese.
 * Quello che era online resta annotato in settings.nascosta: con --annulla torna tutto com'era.
 */
class NascondiAttivita extends Command
{
    protected $signature = 'hub:nascondi-attivita {slug} {--annulla : rimette online quello che era online}';

    protected $description = 'Nasconde un\'attività da tutto ciò che è pubblico (si può annullare)';

    public function handle(): int
    {
        $tenant = Tenant::where('slug', $this->argument('slug'))->first();
        if (! $tenant) {
            $this->error('Attività non trovata.');

            return self::FAILURE;
        }

        return $this->option('annulla') ? $this->mostra($tenant) : $this->nascondi($tenant);
    }

    private function nascondi(Tenant $tenant): int
    {
        if (! empty($tenant->settings['nascosta'])) {
            $this->warn('È già nascosta.');

            return self::SUCCESS;
        }

        $s = DB::transaction(function () use ($tenant) {
            $s = [
                'promos' => Promo::where('tenant_id', $tenant->id)->where('status', 'published')->pluck('id')->all(),
                'ads' => ClassifiedAd::where('tenant_id', $tenant->id)->where('status', 'published')->pluck('id')->all(),
                'services' => PayableService::where('tenant_id', $tenant->id)->where('status', 'active')->pluck('id')->all(),
                'trovabili' => ProdottoMagazzino::where('tenant_id', $tenant->id)->where('trovabile', true)->pluck('id')->all(),
                'vetrina' => ProdottoMagazzino::where('tenant_id', $tenant->id)->where('in_vetrina', true)->pluck('id')->all(),
                'comune' => $tenant->comune,
                'site_offline' => false,
                'at' => now()->toIso8601String(),
            ];

            Promo::whereIn('id', $s['promos'])->update(['status' => 'draft']);
            ClassifiedAd::whereIn('id', $s['ads'])->update(['status' => 'draft']);
            PayableService::whereIn('id', $s['services'])->update(['status' => 'archived']);
            ProdottoMagazzino::whereIn('id', $s['trovabili'])->update(['trovabile' => false]);
            ProdottoMagazzino::whereIn('id', $s['vetrina'])->update(['in_vetrina' => false]);

            $site = $tenant->generatedSite;
            if ($site && empty($site->answers['offline_at'])) {
                $answers = $site->answers ?? [];
                $answers['offline_at'] = now()->toIso8601String();
                $site->forceFill(['answers' => $answers])->save();
                $s['site_offline'] = true;
            }

            $settings = $tenant->settings ?? [];
            $settings['nascosta'] = $s;
            // Senza comune non esce più nella ricerca del paese
            $tenant->forceFill(['settings' => $settings, 'comune' => null])->save();

            return $s;
        });

        $this->info(sprintf('Nascosta: %d promo, %d annunci, %d servizi/prodotti, %d prodotti del magazzino%s.',
            count($s['promos']), count($s['ads']), count($s['services']), count($s['trovabili']), $s['site_offline'] ? ', sito offline' : ''));

        return self::SUCCESS;
    }

    private function mostra(Tenant $tenant): int
    {
        $s = $tenant->settings['nascosta'] ?? null;
        if (! $s) {
            $this->warn('Non era nascosta.');

            return self::SUCCESS;
        }

        DB::transaction(function () use ($tenant, $s) {
            Promo::where('tenant_id', $tenant->id)->whereIn('id', $s['promos'] ?? [])->where('status', 'draft')->update(['status' => 'published']);
            ClassifiedAd::where('tenant_id', $tenant->id)->whereIn('id', $s['ads'] ?? [])->where('status', 'draft')->update(['status' => 'published']);
            PayableService::where('tenant_id', $tenant->id)->whereIn('id', $s['services'] ?? [])->where('status', 'archived')->update(['status' => 'active']);
            ProdottoMagazzino::where('tenant_id', $tenant->id)->whereIn('id', $s['trovabili'] ?? [])->update(['trovabile' => true]);
            ProdottoMagazzino::where('tenant_id', $tenant->id)->whereIn('id', $s['vetrina'] ?? [])->update(['in_vetrina' => true]);

            $site = $tenant->generatedSite;
            if ($site && ($s['site_offline'] ?? false)) {
                $answers = $site->answers ?? [];
                unset($answers['offline_at']);
                $site->forceFill(['answers' => $answers])->save();
            }

            $settings = $tenant->settings ?? [];
            unset($settings['nascosta']);
            $tenant->forceFill(['settings' => $settings, 'comune' => $tenant->comune ?? ($s['comune'] ?? null)])->save();
        });

        $this->info('Rimessa online com\'era.');

        return self::SUCCESS;
    }
}
