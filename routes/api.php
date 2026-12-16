<?php

use App\Http\Controllers\Api\FeedApiController;
use App\Http\Controllers\Api\PromoApiController;
use App\Http\Controllers\Api\PromoDraftApiController;
use App\Http\Controllers\StripeBillingWebhookController;
use Illuminate\Support\Facades\Route;
use M35\HubPayments\Http\Middleware\VerifyHubSignature;

Route::prefix('v1')->name('api.')->group(function () {
    Route::get('{tenantSlug}/promos', [PromoApiController::class, 'index'])->name('promos.index');
    Route::get('{tenantSlug}/promos/{promoSlug}', [PromoApiController::class, 'show'])->name('promos.show');

    // Novità (eventi, blog) e lavori da Facebook, per i siti dei clienti (anche esterni all'hub).
    Route::get('{tenantSlug}/news', [FeedApiController::class, 'news'])->middleware('throttle:120,1')->name('news.index');
    Route::get('{tenantSlug}/works', [FeedApiController::class, 'works'])->middleware('throttle:120,1')->name('works.index');

    // Bozze create da un post esterno (Facebook…): chiamata firmata con la chiave del tenant (TenantBridge), come checkout e preventivi.
    Route::post('{tenantSlug}/promos/drafts', [PromoDraftApiController::class, 'store'])
        ->middleware([VerifyHubSignature::class, 'throttle:60,1'])
        ->name('promos.drafts.store');
});

// Annunci online per paese, letti da piramide35.com (cache 5 minuti, CORS per piramide35.com).
// Fase 8 (16/12/2026): il ponte con il gestionale del negozio (chiave personale, formato in docs/PONTE-MAGAZZINO.md)
Route::post('v1/{tenantSlug}/magazzino/ponte', [\App\Http\Controllers\Api\MagazzinoPonteController::class, 'ricevi'])->middleware('throttle:30,60')->name('api.magazzino.ponte');
Route::get('annunci', [\App\Http\Controllers\Api\ClassifiedFeedController::class, 'index'])->middleware('throttle:120,1')->name('api.classifieds.feed');
Route::get('annunci/{id}', [\App\Http\Controllers\Api\ClassifiedFeedController::class, 'show'])->whereNumber('id')->middleware('throttle:120,1')->name('api.classifieds.show');

// Annunci condivisi: piramide35.com pubblica, elenca, rinnova, toglie e contatta con la sua grafica (chiamate firmate).
Route::prefix('annunci-condivisi')->name('api.shared-ads.')
    ->middleware([\App\Http\Middleware\VerifySharedAdsSignature::class, 'throttle:120,1'])
    ->controller(\App\Http\Controllers\Api\SharedAdsController::class)->group(function () {
        Route::post('nuovo', 'store')->name('store');
        Route::post('miei', 'mineIndex')->name('mine');
        Route::post('rinnova', 'renew')->name('renew');
        Route::post('togli', 'remove')->name('remove');
        Route::post('contatto', 'contact')->name('contact');
        Route::post('azienda', [\App\Http\Controllers\Api\RicercaLocaleController::class, 'azienda'])->name('company');
        Route::post('cerca', [\App\Http\Controllers\Api\RicercaLocaleController::class, 'cerca'])->name('search');
        Route::post('cruscotto', [\App\Http\Controllers\Api\RicercaLocaleController::class, 'cruscotto'])->name('dashboard');
        Route::post('feedback', [\App\Http\Controllers\Api\RicercaLocaleController::class, 'feedback'])->name('search.feedback');
        Route::post('avvisami', [\App\Http\Controllers\Api\RicercaLocaleController::class, 'avvisami'])->name('search.notify');
        // Prenotazioni dalla ricerca nel paese (proposta d'acquisto + chat)
        Route::post('prenota', [\App\Http\Controllers\Api\PrenotazioniApiController::class, 'prenota'])->name('booking.store');
        Route::post('prenotazioni', [\App\Http\Controllers\Api\PrenotazioniApiController::class, 'mie'])->name('booking.mine');
        Route::post('prenotazione', [\App\Http\Controllers\Api\PrenotazioniApiController::class, 'una'])->name('booking.show');
        Route::post('prenotazione/scrivi', [\App\Http\Controllers\Api\PrenotazioniApiController::class, 'scrivi'])->name('booking.write');
        Route::post('prenotazione/annulla', [\App\Http\Controllers\Api\PrenotazioniApiController::class, 'annulla'])->name('booking.cancel');
    });

// Avvisi di Meta sui nuovi post delle pagine collegate (verifica + post firmati).
Route::get('facebook/webhook', [\App\Http\Controllers\FacebookController::class, 'verify'])->name('facebook.webhook.verify');
Route::post('facebook/webhook', [\App\Http\Controllers\FacebookController::class, 'webhook'])->middleware('throttle:300,1')->name('facebook.webhook');

Route::post('stripe/webhook', [StripeBillingWebhookController::class, 'handle'])->name('stripe.webhook');
