<?php

namespace M35\HubSitebuilder;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use M35\HubSitebuilder\Http\Controllers\Admin\SiteArchiveController;
use M35\HubSitebuilder\Http\Controllers\Admin\SiteBuilderController;
use M35\HubSitebuilder\Http\Controllers\Admin\SiteReviewController;
use M35\HubSitebuilder\Http\Controllers\Public\SiteController;
use M35\HubSitebuilder\Http\Controllers\Public\SiteEditController;
use M35\HubSitebuilder\Http\Controllers\SiteCompleteController;

class HubSitebuilderServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'hub-sitebuilder');

        $this->registerRoutes();
    }

    private function registerRoutes(): void
    {
        Route::middleware(['web', 'auth', 'tenant.access'])
            ->prefix('admin/tenants/{tenant}')
            ->name('admin.')
            ->group(function () {
                Route::get('/sitebuilder', [SiteBuilderController::class, 'show'])->name('sitebuilder.show');
                Route::post('/sitebuilder', [SiteBuilderController::class, 'generate'])->middleware('throttle:10,1')->name('sitebuilder.generate');
                Route::post('/sitebuilder/pubblica', [SiteReviewController::class, 'publish'])->middleware('throttle:10,1')->name('sitebuilder.publish');
                Route::post('/sitebuilder/chiedi-a-max', [SiteReviewController::class, 'ask'])->middleware('throttle:5,10')->name('sitebuilder.ask-max');
                Route::post('/sitebuilder/annulla-richiesta', [SiteReviewController::class, 'cancel'])->middleware('throttle:10,1')->name('sitebuilder.cancel-max');
                Route::post('/sitebuilder/max-ha-finito', [SiteReviewController::class, 'done'])->name('sitebuilder.max-done');
                Route::post('/sitebuilder/scrivi', [SiteBuilderController::class, 'suggest'])->middleware('throttle:8,1')->name('sitebuilder.suggest');
                Route::post('/sitebuilder/opzione/{name}', [SiteBuilderController::class, 'addon'])->where('name', 'seo|ai|index')->middleware('throttle:6,1')->name('sitebuilder.addon');
                Route::post('/sitebuilder/visibilita', [SiteBuilderController::class, 'visibility'])->middleware('throttle:10,1')->name('sitebuilder.visibility');
                Route::post('/sitebuilder/disegno', [SiteBuilderController::class, 'art'])->middleware('throttle:20,1')->name('sitebuilder.art');
                Route::get('/sitebuilder/figure/{sector}/{file}', [SiteBuilderController::class, 'figure'])->name('sitebuilder.figure');
                Route::post('/sitebuilder/lingue', [SiteBuilderController::class, 'languages'])->middleware('throttle:6,1')->name('sitebuilder.languages');
                Route::post('/sitebuilder/link', [SiteBuilderController::class, 'editLink'])->middleware('throttle:5,10')->name('sitebuilder.edit-link');
                // «Completa il tuo sito» dopo la pubblicazione: foto, orari e indirizzo, marchi, vendite, Chiedi a Max.
                Route::get('/sito/completa', [SiteCompleteController::class, 'index'])->name('site-complete.index');
                Route::get('/sito/completa/{part}', [SiteCompleteController::class, 'show'])->where('part', '[a-z]+')->name('site-complete.show');
                Route::post('/sito/completa/{part}', [SiteCompleteController::class, 'save'])->where('part', '[a-z]+')->middleware('throttle:15,1')->name('site-complete.save');
            });

        // Archivio dei siti rimossi (solo amministratore, controllato nel controller).
        Route::middleware(['web', 'auth'])
            ->prefix('admin')
            ->name('admin.')
            ->group(function () {
                Route::get('/site-archive', [SiteArchiveController::class, 'index'])->name('site-archive.index');
                Route::delete('/site-archive/{archivedSite}', [SiteArchiveController::class, 'destroy'])->name('site-archive.destroy');
            });

        Route::middleware('web')
            ->get('/site/{tenant}', [SiteController::class, 'show'])
            ->name('site.public.show');
        Route::middleware('web')
            ->get('/site/{tenant}/llms.txt', [SiteController::class, 'llms'])
            ->name('site.public.llms');
        Route::middleware('web')
            ->get('/site/{tenant}/privacy', [SiteController::class, 'privacy'])
            ->name('site.public.privacy');
        Route::middleware('web')
            ->get('/site/{tenant}/{lang}', [SiteController::class, 'show'])
            ->where('lang', implode('|', array_keys(\M35\HubSitebuilder\Services\SiteTranslations::LANGS)))
            ->name('site.public.lang');

        // Modifica con il link segreto arrivato per email (nessun account).
        Route::middleware(['web', 'throttle:60,1'])->group(function () {
            Route::get('/sito/modifica/{token}', [SiteEditController::class, 'show'])->name('site.edit.show');
            Route::post('/sito/modifica/{token}', [SiteEditController::class, 'update'])->middleware('throttle:15,1')->name('site.edit.update');
            Route::get('/sito/modifica/{token}/completa/{part}', [SiteCompleteController::class, 'showByToken'])->where('part', '[a-z]+')->name('site.edit.complete');
            Route::post('/sito/modifica/{token}/completa/{part}', [SiteCompleteController::class, 'saveByToken'])->where('part', '[a-z]+')->middleware('throttle:15,1')->name('site.edit.complete.save');
        });
    }
}
