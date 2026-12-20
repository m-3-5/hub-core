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

// API per gli operatori (Max Junior, 18/12/2026): chiave Bearer dedicata, solo bozze, Max approva. Docs: docs/API-OPERATORE.md
Route::prefix('operatore/v1')->name('api.operatore.')
    ->middleware(\App\Http\Middleware\Operatore\AutenticaOperatore::class)
    ->controller(\App\Http\Controllers\Api\Operatore\OperatoreApiController::class)->group(function () {
        $s = fn (string $scope) => \App\Http\Middleware\Operatore\ScopeOperatore::class.':'.$scope;
        $idem = \App\Http\Middleware\Operatore\IdempotenzaOperatore::class;

        Route::get('me', 'me')->name('me');
        Route::get('attivita', 'attivita')->middleware($s('attivita:leggi'))->name('attivita');
        Route::get('attivita/{slug}', 'unaAttivita')->middleware($s('attivita:leggi'))->name('attivita.show');
        Route::get('attivita/{slug}/sito', 'sito')->middleware($s('sito:leggi'))->name('sito');
        Route::post('attivita/{slug}/sito/bozza', 'creaBozzaSito')->middleware([$s('sito:bozza'), $idem])->name('sito.bozza');
        Route::patch('attivita/{slug}/sito/bozza', 'modificaBozzaSito')->middleware([$s('sito:bozza'), $idem])->name('sito.bozza.update');
        Route::post('attivita/{slug}/sito/immagini', 'immaginiSito')->middleware([$s('sito:bozza'), $idem])->name('sito.immagini');
        Route::post('attivita/{slug}/sito/proposta', 'proponiSito')->middleware([$s('sito:bozza'), $idem])->name('sito.proposta');
        Route::post('attivita/{slug}/promo/{id}/proposta', 'proponiPromo')->whereNumber('id')->middleware([$s('promo:bozza'), $idem])->name('promo.proposta');
        Route::get('attivita/{slug}/promo', 'promo')->middleware($s('promo:leggi'))->name('promo');
        Route::post('attivita/{slug}/promo', 'creaPromo')->middleware([$s('promo:bozza'), $idem])->name('promo.store');
        Route::post('attivita/{slug}/prodotti/bozza', 'creaBozzaProdotto')->middleware([$s('prodotti:bozza'), $idem])->name('prodotti.bozza');
        Route::patch('attivita/{slug}/promo/{id}', 'modificaPromo')->whereNumber('id')->middleware([$s('promo:bozza'), $idem])->name('promo.update');
        Route::get('ticket', 'ticket')->middleware($s('ticket:leggi'))->name('ticket');
        Route::get('ticket/{id}', 'unTicket')->whereNumber('id')->middleware($s('ticket:leggi'))->name('ticket.show');
        Route::post('ticket/{id}/risposta', 'rispondiTicket')->whereNumber('id')->middleware([$s('ticket:rispondi'), $idem])->name('ticket.risposta');
        Route::post('ticket/{id}/passa-a-max', 'passaAMax')->whereNumber('id')->middleware([$s('ticket:passa'), $idem])->name('ticket.passa');
        Route::get('richieste', 'richieste')->middleware($s('richieste:leggi'))->name('richieste');
        Route::get('richieste/{id}', 'unaRichiesta')->whereNumber('id')->middleware($s('richieste:leggi'))->name('richieste.show');
        Route::patch('richieste/{id}', 'aggiornaRichiesta')->whereNumber('id')->middleware([$s('richieste:aggiorna'), $idem])->name('richieste.update');
        Route::post('approvazioni', 'chiediApprovazione')->middleware([$s('approvazioni:richiedi'), $idem])->name('approvazioni.store');
        Route::get('approvazioni', 'approvazioni')->middleware($s('approvazioni:leggi'))->name('approvazioni');
        Route::get('approvazioni/{id}', 'unaApprovazione')->whereNumber('id')->middleware($s('approvazioni:leggi'))->name('approvazioni.show');
        // Ultima: ogni indirizzo o metodo che non esiste (pubblica, pagamenti, DELETE…) → 404 strutturato con request_id.
        // Route::fallback() vale solo per GET: gli altri metodi darebbero un 405 di Laravel senza error.code.
        Route::any('{resto}', fn () => \App\Support\Operatore\Risposta::errore('non_trovato', 'Indirizzo o metodo inesistente.', 404))
            ->where('resto', '.*')->fallback()->name('non_trovato');
    });
