<?php

use App\Http\Controllers\Admin\ActivityLogController;
use App\Http\Controllers\Admin\AppController;
use App\Http\Controllers\Admin\AuthController;
use App\Http\Controllers\Admin\MaxController;
use App\Http\Controllers\Admin\ProfileController;
use App\Http\Controllers\Admin\BillingController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\ModuleBillingController;
use App\Http\Controllers\Admin\PromoController;
use App\Http\Controllers\Admin\PromoPreviewController;
use App\Http\Controllers\Admin\ClassifiedAdController;
use App\Http\Controllers\Admin\CustomerTicketController;
use App\Http\Controllers\ClassifiedPublicController;
use App\Http\Controllers\MagicLoginController;
use App\Http\Controllers\Admin\SiteLeadController;
use App\Http\Controllers\Admin\TicketController;
use App\Http\Controllers\Admin\WizardController;
use App\Http\Controllers\Auth\WordPressBridgeController;
use App\Http\Controllers\ClientSiteController;
use App\Http\Controllers\EmbedController;
use App\Http\Controllers\FeedbackController;
use App\Http\Controllers\GuestController;
use App\Http\Controllers\HubPromoArchiveController;
use App\Http\Controllers\PricingController;
use App\Http\Controllers\PromoArchiveController;
use App\Http\Controllers\PromoPublicController;
use App\Http\Controllers\RegistrationController;
use App\Http\Controllers\LandingController;
use App\Http\Controllers\LlmsController;
use App\Http\Controllers\SitemapController;
use App\Http\Controllers\WelcomeController;
use App\Models\Tenant;
use Illuminate\Support\Facades\Route;

Route::get('/', WelcomeController::class)->name('welcome');

Route::get('/prezzi', [PricingController::class, 'show'])->name('pricing.show');

// Agenda di M 3.5: il cliente chiede un appuntamento, Max conferma o rifiuta; .ics per il calendario di Max.
Route::controller(\App\Http\Controllers\AppuntamentoController::class)->group(function () {
    Route::get('/appuntamento', 'show')->name('appuntamento.show');
    Route::post('/appuntamento', 'store')->middleware('throttle:6,10')->name('appuntamento.store');
    Route::get('/appuntamento/inviato', 'inviato')->name('appuntamento.inviato');
    Route::get('/appuntamento/{appuntamento}/gestisci', 'gestisci')->whereNumber('appuntamento')->name('appuntamento.gestisci');
    Route::post('/appuntamento/{appuntamento}/rispondi', 'rispondi')->whereNumber('appuntamento')->middleware('throttle:30,1')->name('appuntamento.rispondi');
    Route::get('/agenda/{token}.ics', 'ics')->where('token', '[A-Za-z0-9_-]{16,80}')->middleware('throttle:60,1')->name('agenda.ics');
});

// Landing «Siti web e app a Corigliano-Rossano» + elenco pagine per Google.
Route::get('/siti-web-corigliano-rossano', [LandingController::class, 'show'])->name('landing.web');
Route::post('/siti-web-corigliano-rossano/richiesta', [LandingController::class, 'store'])
    ->middleware('throttle:6,10')
    ->name('landing.web.lead');
Route::post('/siti-web-corigliano-rossano/parti', [LandingController::class, 'start'])
    ->middleware('throttle:6,10')
    ->name('landing.web.start');
// «Continua con Google»: accesso e registrazione (attivo solo con GOOGLE_CLIENT_ID/SECRET nel .env).
Route::middleware('throttle:20,1')->group(function () {
    Route::get('/accedi/google', [\App\Http\Controllers\GoogleLoginController::class, 'redirect'])->name('google.login');
    Route::get('/accedi/google/ritorno', [\App\Http\Controllers\GoogleLoginController::class, 'callback'])->name('google.callback');
    Route::get('/registrati/google', [\App\Http\Controllers\GoogleLoginController::class, 'signup'])->name('google.signup');
    Route::post('/registrati/google', [\App\Http\Controllers\GoogleLoginController::class, 'store'])->name('google.signup.store');
});

// «Crea il tuo sito con l'IA»: ingresso pubblico (anche da piramide35.com con ?ref=piramide35).
Route::get('/crea-sito', [\App\Http\Controllers\SiteStartController::class, 'show'])->name('site.start');
// Percorso veloce dal QR dei manifesti (?ref=locandina-… / volantino-…): cosa fai → anteprima → Google o codice → online.
Route::post('/sito-veloce', [\App\Http\Controllers\QuickSiteController::class, 'create'])->middleware('throttle:6,10')->name('quick-site.create');
Route::middleware('auth')->group(function () {
    Route::get('/sito-veloce/anteprima', [\App\Http\Controllers\QuickSiteController::class, 'preview'])->name('quick-site.preview');
    Route::post('/sito-veloce/codice', [\App\Http\Controllers\QuickSiteController::class, 'sendCode'])->middleware('throttle:5,10')->name('quick-site.code');
    Route::post('/sito-veloce/conferma', [\App\Http\Controllers\QuickSiteController::class, 'confirm'])->middleware('throttle:10,10')->name('quick-site.confirm');
    Route::get('/sito-veloce/fatto', [\App\Http\Controllers\QuickSiteController::class, 'done'])->name('quick-site.done');
});
Route::get('/sitemap.xml', SitemapController::class)->name('sitemap');
Route::get('/cerca', [\App\Http\Controllers\SearchController::class, 'index'])->name('search');
Route::get('/opensearch.xml', [\App\Http\Controllers\SearchController::class, 'openSearch'])->name('opensearch');
Route::get('/llms.txt', LlmsController::class)->name('llms');
Route::get('/indexnow-key.txt', fn () => response(\App\Console\Commands\IndexNowSubmit::key(), 200, ['Content-Type' => 'text/plain; charset=UTF-8']))->name('indexnow.key');

// Stesso webhook di fatturazione di /api/stripe/webhook: la Dashboard Stripe lo ha registrato a questo indirizzo.
Route::post('/stripe/billing/webhook', [\App\Http\Controllers\StripeBillingWebhookController::class, 'handle'])->name('stripe.webhook.billing');

// Guide su come ricevere i soldi delle vendite + condizioni economiche (pagine pubbliche).
Route::get('/guide/pagamenti', [\App\Http\Controllers\GuideController::class, 'index'])->name('guides.index');
Route::get('/guide/pagamenti/{slug}', [\App\Http\Controllers\GuideController::class, 'show'])->name('guides.show');
Route::get('/condizioni-economiche', [\App\Http\Controllers\GuideController::class, 'economicTerms'])->name('terms.economic');
Route::get('/condizioni-acquisto', [\App\Http\Controllers\GuideController::class, 'buyerTerms'])->name('terms.buyer');
Route::view('/privacy', 'guides.privacy')->name('privacy');
Route::view('/elimina-account', 'guides.elimina-account')->name('account.delete.info'); // pagina pubblica per Google Play (collaudo 19/12/2026)
Route::view('/guida/facebook', 'guides.facebook')->name('guides.facebook');
// «Cosa puoi fare con inm35.it» (solo le cose già attive) e la guida passo passo dell'app. Promemoria per chi lavora sul codice: docs/FUNZIONI-INM35.md
Route::view('/cosa-puoi-fare', 'guides.features')->name('guides.features');
// Fase 2 (Max 16/12/2026): «Quanto ti cercano?» del paese e dell'attività non iscritta (link firmato mandato da Max)
// Fase 4: il link privato della bozza del sito preparata da Max (scade dopo 30 giorni)
Route::get('/bozza/{tenant}', [\App\Http\Controllers\BozzaSitoController::class, 'apri'])->middleware(['signed', 'throttle:20,1'])->name('bozza-sito.apri');
// Schede pubbliche delle attività trovate (Max 19/12/2026): elenco del paese, scheda, «Prendila» e «Toglila».
Route::controller(\App\Http\Controllers\SchedePubblicheController::class)->prefix('attivita')->name('schede.')->group(function () {
    Route::get('/{comune}', 'comune')->where('comune', '[a-z0-9-]+')->middleware('throttle:120,1')->name('comune');
    Route::get('/{comune}/{scheda}', 'show')->where(['comune' => '[a-z0-9-]+', 'scheda' => '[0-9]+(-[a-z0-9-]*)?'])->middleware('throttle:120,1')->name('show');
    Route::post('/scheda/{id}/prendi', 'prendi')->whereNumber('id')->middleware('throttle:10,10')->name('prendi');
    Route::get('/scheda/{id}/richiesta', 'richiesta')->whereNumber('id')->name('richiesta');
    Route::get('/scheda/{id}/crea-sito', 'continua')->whereNumber('id')->name('continua');
    Route::post('/scheda/{id}/togli', 'togli')->whereNumber('id')->middleware('throttle:5,10')->name('togli');
    // Strada C (Max 29/12/2026): «Non è la sua attività», per una scheda già presa
    Route::get('/scheda/{id}/segnala-titolare', 'segnalaTitolare')->whereNumber('id')->name('segnala-titolare');
    Route::post('/scheda/{id}/segnala-titolare', 'inviaSegnalazione')->whereNumber('id')->middleware('throttle:5,10')->name('segnala-titolare.invia');
});
// «Sei il titolare?»: il codice WhatsApp arrivato al numero della scheda (Max 27/12/2026)
Route::middleware('auth')->prefix('titolare')->name('titolare.')->group(function () {
    Route::post('/{richiesta}/codice', [\App\Http\Controllers\TitolareController::class, 'codice'])->middleware('throttle:10,10')->name('codice');
    Route::post('/{richiesta}/nuovo-codice', [\App\Http\Controllers\TitolareController::class, 'nuovoCodice'])->middleware('throttle:3,10')->name('nuovo-codice');
});
Route::get('/quanto-ti-cercano/a/{attivita}', [\App\Http\Controllers\QuantoTiCercanoController::class, 'show'])->middleware(['signed', 'throttle:60,1'])->whereNumber('attivita')->name('quanto-ti-cercano.show');
Route::get('/quanto-ti-cercano/{paese}', [\App\Http\Controllers\QuantoTiCercanoController::class, 'paese'])->where('paese', '[a-z0-9-]+')->name('quanto-ti-cercano.paese');
Route::view('/guida/app', 'guides.app')->name('guides.app');
// Ritorno dal collegamento Facebook (l'attività viaggia cifrata nello «state»).
Route::get('/facebook/ritorno', [\App\Http\Controllers\FacebookController::class, 'callback'])->middleware(['auth', 'throttle:20,1'])->name('facebook.callback');

// Link «Non mandatemele più» delle email promozionali: firmato, senza accesso.
Route::get('/email/idee/{tenant}', [\App\Http\Controllers\EmailUnsubscribeController::class, 'show'])->middleware('signed')->name('email.unsubscribe');
Route::post('/email/idee/{tenant}', [\App\Http\Controllers\EmailUnsubscribeController::class, 'update'])->middleware(['signed', 'throttle:20,1'])->name('email.unsubscribe.update');

Route::post('/max/chat', [\App\Http\Controllers\MaxChatController::class, 'ask'])
    ->middleware('throttle:20,1')
    ->name('max.chat');

Route::get('/registrati', [RegistrationController::class, 'create'])->name('registration.create');
Route::post('/registrati', [RegistrationController::class, 'store'])
    ->middleware('throttle:5,10')
    ->name('registration.store');

Route::get('/registrati/conferma/{token}', [RegistrationController::class, 'confirm'])
    ->name('registration.confirm');

Route::post('/ospite/inizia', [GuestController::class, 'start'])
    ->middleware('throttle:5,10')
    ->name('guest.start');

// «Ultimo passo»: chi ha iniziato da ospite si registra una volta sola, quando pubblica.
Route::middleware('auth')->group(function () {
    Route::get('/pubblica/registrati', [\App\Http\Controllers\GuestClaimController::class, 'show'])->name('guest.claim');
    Route::post('/pubblica/registrati', [\App\Http\Controllers\GuestClaimController::class, 'store'])
        ->middleware('throttle:10,10')
        ->name('guest.claim.store');
});

Route::get('/ospite/conferma/{token}', [GuestController::class, 'confirmPublish'])
    ->name('guest.confirm-publish');

Route::get('/auth/wp-bridge', WordPressBridgeController::class)->name('auth.wp-bridge');

Route::middleware('signed')->group(function () {
    Route::get('/feedback/{tenant}', [FeedbackController::class, 'show'])->name('feedback.show');
    Route::post('/feedback/{tenant}', [FeedbackController::class, 'store'])
        ->middleware('throttle:10,10')
        ->name('feedback.store');
});

Route::get('/promo', HubPromoArchiveController::class)->name('promo.hub-archive');

Route::get('/p/{tenant}', PromoArchiveController::class)->name('promo.archive');

Route::get('/p/{tenant}/{promo}', [PromoPublicController::class, 'show'])
    ->name('promo.show')
    ->scopeBindings();

Route::post('/p/{tenant}/{promo}/contatto', [PromoPublicController::class, 'contact'])
    ->name('promo.contact')
    ->middleware('throttle:5,10')
    ->scopeBindings();

Route::get('/accesso/{user}/{tenant}', [MagicLoginController::class, 'login'])
    ->middleware(['signed', 'throttle:20,1'])
    ->name('magic.login');

Route::get('/annunci',[ClassifiedPublicController::class, 'board'])->name('classifieds.board');

// Chat in app tra chi compra e chi vende (tutte le vendite): il cliente rientra con il link segreto dell'email.
Route::get('/chat/nuova/{tenant}', [\App\Http\Controllers\ChatController::class, 'create'])->name('chat.create');
Route::post('/chat/nuova/{tenant}', [\App\Http\Controllers\ChatController::class, 'store'])->middleware('throttle:10,10')->name('chat.store');
Route::get('/chat/{token}', [\App\Http\Controllers\ChatController::class, 'show'])->middleware('throttle:60,1')->name('chat.show');
Route::post('/chat/{token}', [\App\Http\Controllers\ChatController::class, 'write'])->middleware('throttle:20,1')->name('chat.write');
Route::post('/chat/{token}/segnala', [\App\Http\Controllers\ChatController::class, 'report'])->middleware('throttle:5,10')->name('chat.report');
Route::post('/chat/{token}/blocca', [\App\Http\Controllers\ChatController::class, 'block'])->middleware('throttle:10,10')->name('chat.block');

// «🚩 Segnala» su annunci, promo e siti (contenuti degli utenti): arriva a Max.
Route::get('/segnala', [\App\Http\Controllers\ContentReportController::class, 'create'])->name('content-report.create');
Route::post('/segnala', [\App\Http\Controllers\ContentReportController::class, 'store'])->middleware('throttle:5,10')->name('content-report.store');

// Fase 8: un solo accesso con piramide35.com (biglietto firmato di 2 minuti, una volta sola).
Route::get('/da-piramide', [\App\Http\Controllers\PontePiramideController::class, 'daPiramide'])->middleware('throttle:20,1')->name('ponte.da-piramide');
Route::get('/vai-a-piramide', [\App\Http\Controllers\PontePiramideController::class, 'versoPiramide'])->middleware('throttle:30,1')->name('ponte.verso-piramide');

// Entra con un link via email, senza password (privati: annunci, buoni dei giochi).
Route::get('/entra', [\App\Http\Controllers\EmailLoginController::class, 'show'])->name('email-login.show');
Route::post('/entra', [\App\Http\Controllers\EmailLoginController::class, 'send'])->middleware('throttle:5,10')->name('email-login.send');
Route::get('/entra/link', [\App\Http\Controllers\EmailLoginController::class, 'go'])->middleware(['signed', 'throttle:20,1'])->name('email-login.go');

// Annunci dei privati (Vendo / Cerco / Lavoro): link precompilato anche da piramide35.com.
Route::get('/annunci/nuovo', [\App\Http\Controllers\PrivateAdController::class, 'create'])->name('classifieds.private.create');
Route::post('/annunci/nuovo', [\App\Http\Controllers\PrivateAdController::class, 'store'])->middleware('throttle:10,10')->name('classifieds.private.store');
// Scheda dell'azienda per la ricerca nel comune: link personale firmato (60 giorni), senza password.
Route::middleware('signed')->controller(\App\Http\Controllers\SchedaAziendaController::class)->prefix('scheda/{tenant}')->name('scheda.')->group(function () {
    Route::get('/', 'mostra')->name('mostra');
    Route::post('/', 'salva')->middleware('throttle:20,10')->name('salva');
    Route::post('/mestiere', 'mestiereNuovo')->middleware('throttle:5,10')->name('mestiere');
    Route::post('/prodotti', 'prodotti')->middleware('throttle:10,10')->name('prodotti');
    Route::post('/prodotti/conferma', 'confermaProdotti')->middleware('throttle:10,10')->name('prodotti.conferma');
    Route::post('/prodotti/togli', 'togliProdotti')->middleware('throttle:10,10')->name('prodotti.togli');
});
// Tasti «Sì / No» dell'email «un cliente del tuo paese cerca…» (link firmato, non serve entrare).
Route::get('/ricerca/risposta/{domanda}/{risposta}', [\App\Http\Controllers\RicercaRispostaController::class, 'risposta'])
    ->whereIn('risposta', ['si', 'no'])->middleware(['signed', 'throttle:20,1'])->name('ricerca.risposta');
// Tasto «Rinnova per 3 mesi» dell'email di avviso: link firmato, non serve entrare.
// Magazzino 35: prodotti dal telefono (account dell'attività, Max, o chi ha aperto la scheda dal link personale)
Route::controller(\App\Http\Controllers\MagazzinoController::class)->prefix('magazzino/{tenant}')->name('magazzino.')->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('/nuovo', 'nuovo')->name('nuovo');
    Route::post('/', 'salva')->middleware('throttle:60,1')->name('salva');
    Route::get('/scansiona', 'scansiona')->name('scansiona');
    Route::get('/prenotazioni', [\App\Http\Controllers\PrenotazioneController::class, 'elenco'])->name('prenotazioni');
    Route::get('/codice', 'codice')->name('codice');
    Route::get('/esporta/{formato}', 'esporta')->whereIn('formato', ['csv', 'xlsx'])->name('esporta');
    Route::get('/modello/{settore}', 'modello')->where('settore', '[a-z]+')->name('modello');
    Route::post('/importa', 'importa')->middleware('throttle:10,10')->name('importa');
    Route::post('/importa/conferma', 'confermaImporta')->middleware('throttle:10,10')->name('importa.conferma');
    Route::post('/vetrina', 'attivaVetrina')->middleware('auth')->name('vetrina');
    Route::post('/accendi', 'accendi')->middleware('throttle:10,1')->name('accendi');
    Route::post('/posti', 'posti')->middleware('throttle:10,1')->name('posti');
    Route::post('/conferma', 'conferma')->middleware('throttle:120,1')->name('conferma');          // fase 7: «Hai ancora questi?»
    Route::post('/file', 'collegaFile')->middleware('throttle:10,10')->name('file');               // fase 7: file sempre aggiornato
    Route::delete('/file', 'scollegaFile')->name('file.togli');
    Route::post('/ponte', 'chiavePonte')->middleware('throttle:10,10')->name('ponte');             // fase 8: chiave per il gestionale
    Route::delete('/ponte', 'spegniPonte')->name('ponte.togli');
    Route::post('/vetrina/compra', 'compraVetrina')->middleware('throttle:10,1')->name('vetrina.compra');
    Route::post('/vetrina/tutti/{azione}', 'vetrinaTutti')->whereIn('azione', ['metti', 'togli'])->middleware('throttle:20,1')->name('vetrina.tutti');
    Route::get('/{prodotto}', 'modifica')->whereNumber('prodotto')->name('modifica');
    Route::put('/{prodotto}', 'aggiorna')->whereNumber('prodotto')->middleware('throttle:60,1')->name('aggiorna');
    Route::post('/{prodotto}/muovi', 'muovi')->whereNumber('prodotto')->middleware('throttle:120,1')->name('muovi');
    Route::post('/{prodotto}/interruttore/{quale}', 'interruttore')->whereNumber('prodotto')->whereIn('quale', ['trovabile', 'in_vetrina'])->name('interruttore');
    Route::delete('/{prodotto}', 'togli')->whereNumber('prodotto')->name('togli');
});
Route::get('/magazzino-guida', [\App\Http\Controllers\MagazzinoController::class, 'guida'])->name('magazzino.guida');
Route::controller(\App\Http\Controllers\PrenotazioneController::class)->prefix('prenotazione/{prenotazione}')->name('prenotazione.')->group(function () {
    Route::get('/', 'mostra')->name('mostra');
    Route::post('/rispondi', 'rispondi')->middleware('throttle:30,1')->name('rispondi');
    Route::post('/scrivi', 'scrivi')->middleware('throttle:30,1')->name('scrivi');
});
Route::get('/vetrina/{tenant}', [\App\Http\Controllers\VetrinaController::class, 'show'])->name('vetrina.show');

Route::get('/annunci/{classifiedAd}/rinnova-subito', [\App\Http\Controllers\PrivateAdController::class, 'renewFromLink'])->middleware(['signed', 'throttle:20,1'])->name('classifieds.renew-link');
Route::middleware('auth')->group(function () {
    Route::get('/annunci/miei', [\App\Http\Controllers\PrivateAdController::class, 'mine'])->name('classifieds.private.mine');
    Route::get('/annunci/conferma/{classifiedAd}', [\App\Http\Controllers\PrivateAdController::class, 'confirm'])->name('classifieds.private.confirm');
    Route::post('/annunci/{classifiedAd}/rinnova', [\App\Http\Controllers\PrivateAdController::class, 'renew'])->name('classifieds.private.renew');
    Route::post('/annunci/{classifiedAd}/togli', [\App\Http\Controllers\PrivateAdController::class, 'remove'])->name('classifieds.private.remove');
});

// Buoni credito vinti ai giochi di piramide35.com.
Route::get('/buono', [\App\Http\Controllers\GameVoucherController::class, 'show'])->name('voucher.show');
Route::post('/buono', [\App\Http\Controllers\GameVoucherController::class, 'redeem'])->middleware(['auth', 'throttle:10,1'])->name('voucher.redeem');

Route::get('/a/{tenant}', [ClassifiedPublicController::class, 'board'])->name('classifieds.tenant-board');
Route::get('/a/{tenant}/{classifiedAd}', [ClassifiedPublicController::class, 'show'])
    ->name('classifieds.show')
    ->scopeBindings();
Route::post('/a/{tenant}/{classifiedAd}/acquista', [ClassifiedPublicController::class, 'buy'])
    ->middleware('throttle:20,1')
    ->name('classifieds.buy');
Route::post('/a/{tenant}/{classifiedAd}/contatto', [ClassifiedPublicController::class, 'contact'])
    ->name('classifieds.contact')
    ->middleware('throttle:5,10')
    ->scopeBindings();

Route::get('/embed/{tenantSlug}', [EmbedController::class, 'script'])->name('embed.script');
Route::get('/embed/{tenantSlug}.js', [EmbedController::class, 'script']);

Route::get('/client/{tenant}/{promo}/embed', [ClientSiteController::class, 'embedPage'])
    ->name('client.promo.embed')
    ->scopeBindings();
Route::get('/client/{tenant}/{promo}/iframe-snippet', [ClientSiteController::class, 'iframeSnippet'])
    ->name('client.promo.iframe')
    ->scopeBindings();

Route::prefix('admin')->name('admin.')->group(function () {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->name('login.submit');

    Route::get('/password/dimenticata', [AuthController::class, 'showForgotPassword'])->name('password.request');
    Route::post('/password/email', [AuthController::class, 'sendResetLink'])->name('password.email');
    Route::get('/password/reimposta/{token}', [AuthController::class, 'showResetPassword'])->name('password.reset');
    Route::post('/password/reimposta', [AuthController::class, 'resetPassword'])->name('password.update');

    Route::middleware(['auth', 'tenant.access'])->group(function () {
        Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
        // La campanella: ricevute e avvisi del credito nell'app (Max 21/12/2026)
        Route::get('/avvisi', [\App\Http\Controllers\Admin\NotificheController::class, 'index'])->name('notifiche');
        // Vista cliente: l'amministratore vede l'app di un'attività come il titolare (App\Support\VistaCliente)
        Route::post('/vista-cliente/{tenant?}', [\App\Http\Controllers\Admin\VistaClienteController::class, 'entra'])->name('vista-cliente.entra');
        Route::get('/', [DashboardController::class, 'index'])->name('dashboard');
        Route::get('/tenants/{tenant}', [DashboardController::class, 'show'])->name('tenants.show');
        Route::delete('/tenants/{tenant}', [DashboardController::class, 'destroy'])->name('tenants.destroy');
        Route::post('/tenants/{tenant}/directory', [DashboardController::class, 'directory'])->name('tenants.directory');

        // Creazione guidata a schermo intero (promo, prodotti, servizi).
        Route::get('/tenants/{tenant}/new/{kind}', [WizardController::class, 'show'])->whereIn('kind', ['promo', 'product', 'service'])->name('wizard.show');
        Route::post('/tenants/{tenant}/wizard/suggest', [WizardController::class, 'suggest'])->middleware('throttle:20,1')->name('wizard.suggest');

        Route::get('/tenants/{tenant}/promos', [PromoController::class, 'index'])->name('promos.index');
        Route::get('/tenants/{tenant}/promos/create', [PromoController::class, 'create'])->name('promos.create');
        Route::post('/tenants/{tenant}/promos', [PromoController::class, 'store'])->name('promos.store');
        Route::get('/tenants/{tenant}/promos/{promo}', [PromoController::class, 'show'])->name('promos.show');
        Route::get('/tenants/{tenant}/promos/{promo}/preview', [PromoPreviewController::class, 'show'])->name('promos.preview');
        Route::get('/tenants/{tenant}/promos/{promo}/edit', [PromoController::class, 'edit'])->name('promos.edit');
        Route::put('/tenants/{tenant}/promos/{promo}', [PromoController::class, 'update'])->name('promos.update');
        Route::post('/tenants/{tenant}/promos/{promo}/publish', [PromoController::class, 'publish'])->name('promos.publish');
        Route::post('/tenants/{tenant}/promos/{promo}/video', [PromoController::class, 'generateVideo'])->name('promos.generate-video');
        Route::post('/tenants/{tenant}/promos/{promo}/image-pack', [PromoController::class, 'generateImagePack'])->name('promos.generate-image-pack');
        Route::delete('/tenants/{tenant}/promos/{promo}', [PromoController::class, 'destroy'])->name('promos.destroy');

        // Pubblica da Facebook: i post con #promo diventano promo (e vanno nel sito)
        Route::get('/tenants/{tenant}/facebook', [\App\Http\Controllers\FacebookController::class, 'show'])->name('facebook.show');
        Route::post('/tenants/{tenant}/facebook/collega', [\App\Http\Controllers\FacebookController::class, 'connect'])->name('facebook.connect')->middleware('throttle:10,1');
        Route::post('/tenants/{tenant}/facebook/pagina', [\App\Http\Controllers\FacebookController::class, 'choose'])->name('facebook.choose');
        Route::post('/tenants/{tenant}/facebook/hashtag', [\App\Http\Controllers\FacebookController::class, 'hashtags'])->name('facebook.hashtags');
        Route::post('/tenants/{tenant}/facebook/scollega', [\App\Http\Controllers\FacebookController::class, 'disconnect'])->name('facebook.disconnect');

        // Carta: paghi quello che pubblichi, addebito dopo un mese
        Route::get('/tenants/{tenant}/carta', [\App\Http\Controllers\Admin\CreditController::class, 'show'])->name('credit.show');
        // «Traduci» promo, servizi/prodotti e articoli (Max 16/12/2026)
        Route::get('/tenants/{tenant}/traduzioni', [\App\Http\Controllers\Admin\TraduzioniController::class, 'index'])->name('traduzioni.index');
        Route::post('/tenants/{tenant}/traduzioni/traduci', [\App\Http\Controllers\Admin\TraduzioniController::class, 'traduci'])->middleware('throttle:20,1')->name('traduzioni.traduci');
        Route::post('/tenants/{tenant}/traduzioni/chiedi', [\App\Http\Controllers\Admin\TraduzioniController::class, 'chiedi'])->middleware('throttle:20,10')->name('traduzioni.chiedi');
        Route::post('/tenants/{tenant}/traduzioni/evadi', [\App\Http\Controllers\Admin\TraduzioniController::class, 'evadi'])->name('traduzioni.evadi');
        Route::post('/tenants/{tenant}/carta/aggiungi', [\App\Http\Controllers\Admin\CreditController::class, 'checkout'])->name('credit.checkout')->middleware('throttle:10,1');
        Route::get('/tenants/{tenant}/carta/fatto', [\App\Http\Controllers\Admin\CreditController::class, 'return'])->name('credit.return');
        Route::post('/tenants/{tenant}/carta/pubblica', [\App\Http\Controllers\Admin\CreditController::class, 'publishPending'])->name('credit.publish');
        Route::post('/tenants/{tenant}/credito/ricarica', [\App\Http\Controllers\Admin\CreditController::class, 'topUp'])->name('credit.topup')->middleware('throttle:10,1');
        Route::get('/tenants/{tenant}/credito/ricarica/fatto', [\App\Http\Controllers\Admin\CreditController::class, 'topUpReturn'])->name('credit.topup.return');
        Route::post('/tenants/{tenant}/credito/manuale', [\App\Http\Controllers\Admin\CreditController::class, 'manualTopUp'])->name('credit.manual');
        Route::post('/tenants/{tenant}/premium', [\App\Http\Controllers\Admin\CreditController::class, 'premium'])->name('credit.premium')->middleware('throttle:10,1');
        Route::post('/tenants/{tenant}/premium/rinnovo', [\App\Http\Controllers\Admin\CreditController::class, 'premiumRenewal'])->name('credit.premium.renewal');

        // Sito fatto da noi: 50 € + IVA, poi 50 € + IVA ogni anno (Max 14/12/2026)
        Route::get('/tenants/{tenant}/sito-fatto-da-noi', [\App\Http\Controllers\Admin\SitoFattoDaNoiController::class, 'show'])->name('sito-noi.show');
        Route::post('/tenants/{tenant}/sito-fatto-da-noi', [\App\Http\Controllers\Admin\SitoFattoDaNoiController::class, 'checkout'])->name('sito-noi.checkout')->middleware('throttle:10,1');
        Route::get('/tenants/{tenant}/sito-fatto-da-noi/fatto', [\App\Http\Controllers\Admin\SitoFattoDaNoiController::class, 'return'])->name('sito-noi.return');
        Route::post('/tenants/{tenant}/sito-fatto-da-noi/manuale', [\App\Http\Controllers\Admin\SitoFattoDaNoiController::class, 'manual'])->name('sito-noi.manual');

        Route::get('/tenants/{tenant}/billing', [BillingController::class, 'show'])->name('billing.show');
        Route::post('/tenants/{tenant}/billing/checkout', [BillingController::class, 'checkout'])->name('billing.checkout');
        Route::post('/tenants/{tenant}/billing/launch', [BillingController::class, 'launchCheckout'])->name('billing.launch');
        Route::post('/tenants/{tenant}/billing/modules/{module}/toggle', [BillingController::class, 'toggleModule'])->name('billing.modules.toggle');

        Route::get('/tenants/{tenant}/module-billing', [ModuleBillingController::class, 'show'])->name('module-billing.show');
        Route::post('/tenants/{tenant}/module-billing', [ModuleBillingController::class, 'store'])->name('module-billing.store');
        Route::post('/tenants/{tenant}/module-billing/{charge}/toggle-paid', [ModuleBillingController::class, 'togglePaid'])->name('module-billing.toggle-paid');
        Route::delete('/tenants/{tenant}/module-billing/{charge}', [ModuleBillingController::class, 'destroy'])->name('module-billing.destroy');

        Route::post('/tenants/{tenant}/tickets', [TicketController::class, 'store'])->name('tickets.store');
        Route::get('/tickets', [TicketController::class, 'index'])->name('tickets.index');
        Route::post('/tickets/{ticket}/respond', [TicketController::class, 'respond'])->name('tickets.respond');

        Route::get('/tenants/{tenant}/classifieds', [ClassifiedAdController::class, 'index'])->name('classifieds.index');
        Route::get('/tenants/{tenant}/classifieds/create', [ClassifiedAdController::class, 'create'])->name('classifieds.create');
        Route::post('/tenants/{tenant}/classifieds', [ClassifiedAdController::class, 'store'])->name('classifieds.store');
        Route::get('/tenants/{tenant}/classifieds/{classifiedAd}/edit', [ClassifiedAdController::class, 'edit'])->name('classifieds.edit');
        Route::put('/tenants/{tenant}/classifieds/{classifiedAd}', [ClassifiedAdController::class, 'update'])->name('classifieds.update');
        Route::post('/tenants/{tenant}/classifieds/{classifiedAd}/publish', [ClassifiedAdController::class, 'publish'])->name('classifieds.publish');
        Route::post('/tenants/{tenant}/classifieds/{classifiedAd}/unpublish', [ClassifiedAdController::class, 'unpublish'])->name('classifieds.unpublish');
        Route::delete('/tenants/{tenant}/classifieds/{classifiedAd}', [ClassifiedAdController::class, 'destroy'])->name('classifieds.destroy');

        // Annunci dei privati da controllare (solo Max)
        // Schede per la ricerca nel comune (solo Max): comune/settore di tutti e schede «solo ricerca» senza account
        // Attività trovate dalla ricerca (mappa e web): offline, non pubbliche, verificate da Max
        Route::get('/attivita-trovate', [\App\Http\Controllers\Admin\AttivitaTrovateController::class, 'index'])->name('attivita-trovate.index');
        // Richieste «Sei il titolare?» (Max 27/12/2026): il link arriva su WhatsApp e per email
        Route::get('/titolari', [\App\Http\Controllers\Admin\RichiesteTitolareController::class, 'index'])->name('titolari.index');
        Route::get('/titolari/{richiesta}', [\App\Http\Controllers\Admin\RichiesteTitolareController::class, 'show'])->name('titolari.show');
        Route::post('/titolari/{richiesta}/approva', [\App\Http\Controllers\Admin\RichiesteTitolareController::class, 'approva'])->name('titolari.approva');
        Route::post('/titolari/{richiesta}/rifiuta', [\App\Http\Controllers\Admin\RichiesteTitolareController::class, 'rifiuta'])->name('titolari.rifiuta');
        Route::get('/attivita-trovate/excel', [\App\Http\Controllers\Admin\AttivitaTrovateController::class, 'csv'])->name('attivita-trovate.csv');
        Route::post('/attivita-trovate/{attivita}/prodotto', [\App\Http\Controllers\Admin\AttivitaTrovateController::class, 'prodotto'])->name('attivita-trovate.prodotto');
        Route::post('/attivita-trovate/{attivita}/stato', [\App\Http\Controllers\Admin\AttivitaTrovateController::class, 'stato'])->name('attivita-trovate.stato');
        Route::post('/attivita-trovate/{attivita}/bozza', [\App\Http\Controllers\BozzaSitoController::class, 'prepara'])->middleware('throttle:10,1')->name('attivita-trovate.bozza');
        Route::get('/classifica-ricerche', \App\Http\Controllers\Admin\ClassificaRicercheController::class)->name('classifica-ricerche.index');
        Route::get('/campagne', \App\Http\Controllers\Admin\CampagneController::class)->name('campagne.index');
        Route::get('/modifiche', [\App\Http\Controllers\Admin\ModificheTitolareController::class, 'index'])->name('modifiche.index');
        Route::get('/modifiche/{modifica}', [\App\Http\Controllers\Admin\ModificheTitolareController::class, 'show'])->name('modifiche.show');
        Route::post('/modifiche/{modifica}/{azione}', [\App\Http\Controllers\Admin\ModificheTitolareController::class, 'decidi'])->whereIn('azione', ['approva', 'rifiuta', 'annulla'])->name('modifiche.decidi');
        Route::post('/segnalazioni-titolare/{segnalazione}/{azione}', [\App\Http\Controllers\Admin\ModificheTitolareController::class, 'segnalazione'])->whereIn('azione', ['vera', 'falsa'])->name('modifiche.segnalazione');
        Route::get('/schede-ricerca', [\App\Http\Controllers\Admin\SchedeRicercaController::class, 'index'])->name('schede-ricerca.index');
        Route::post('/schede-ricerca', [\App\Http\Controllers\Admin\SchedeRicercaController::class, 'store'])->name('schede-ricerca.store');
        Route::post('/schede-ricerca/mestieri/{chiave}/{azione}', [\App\Http\Controllers\Admin\SchedeRicercaController::class, 'mestiere'])->whereIn('azione', ['approva', 'scarta'])->name('schede-ricerca.mestiere');
        Route::post('/schede-ricerca/domande', [\App\Http\Controllers\Admin\SchedeRicercaController::class, 'domande'])->name('schede-ricerca.domande');
        Route::put('/schede-ricerca/{tenant}', [\App\Http\Controllers\Admin\SchedeRicercaController::class, 'update'])->name('schede-ricerca.update');
        Route::get('/prenotazioni', [\App\Http\Controllers\PrenotazioneController::class, 'admin'])->name('prenotazioni.index');
        Route::post('/prenotazioni/email-negozi', [\App\Http\Controllers\PrenotazioneController::class, 'interruttore'])->name('prenotazioni.email');
        Route::get('/annunci-da-controllare', [\App\Http\Controllers\Admin\ClassifiedReviewController::class, 'index'])->name('classified-review.index');
        Route::post('/annunci-da-controllare/{classifiedAd}/approva', [\App\Http\Controllers\Admin\ClassifiedReviewController::class, 'approve'])->name('classified-review.approve');
        Route::post('/annunci-da-controllare/{classifiedAd}/rifiuta', [\App\Http\Controllers\Admin\ClassifiedReviewController::class, 'reject'])->name('classified-review.reject');

        Route::get('/tenants/{tenant}/customer-tickets', [CustomerTicketController::class, 'index'])->name('customer-tickets.index');
        Route::post('/tenants/{tenant}/customer-tickets/{customerTicket}/toggle-status', [CustomerTicketController::class, 'toggleStatus'])->name('customer-tickets.toggle-status');
        Route::get('/tenants/{tenant}/customer-tickets/{customerTicket}', [CustomerTicketController::class, 'show'])->name('customer-tickets.show');
        Route::post('/tenants/{tenant}/customer-tickets/{customerTicket}/scrivi', [CustomerTicketController::class, 'write'])->middleware('throttle:30,1')->name('customer-tickets.write');
        Route::post('/tenants/{tenant}/customer-tickets/{customerTicket}/segnala', [CustomerTicketController::class, 'report'])->middleware('throttle:5,10')->name('customer-tickets.report');
        Route::post('/tenants/{tenant}/customer-tickets/{customerTicket}/blocca', [CustomerTicketController::class, 'block'])->middleware('throttle:10,10')->name('customer-tickets.block');

        // Chat segnalate o sospette (solo Max)
        Route::get('/segnalazioni', [\App\Http\Controllers\Admin\ChatReportController::class, 'index'])->name('segnalazioni.index');
        Route::get('/segnalazioni/{customerTicket}', [\App\Http\Controllers\Admin\ChatReportController::class, 'show'])->name('segnalazioni.show');
        Route::post('/segnalazioni/{customerTicket}/scrivi', [\App\Http\Controllers\Admin\ChatReportController::class, 'write'])->middleware('throttle:30,1')->name('segnalazioni.write');
        Route::post('/segnalazioni/{customerTicket}/chiudi', [\App\Http\Controllers\Admin\ChatReportController::class, 'close'])->name('segnalazioni.close');
        Route::post('/segnalazioni/contenuti/{contentReport}/chiudi', [\App\Http\Controllers\Admin\ChatReportController::class, 'closeContent'])->name('segnalazioni.content-close');

        Route::get('/leads', [SiteLeadController::class, 'index'])->name('leads.index');
        Route::post('/leads/{lead}/toggle', [SiteLeadController::class, 'toggle'])->name('leads.toggle');

        Route::get('/activity', [ActivityLogController::class, 'index'])->name('activity.index');

        // Operatori e bot (Max Junior): chiavi dedicate e approvazioni di Max. Docs: docs/API-OPERATORE.md
        Route::prefix('operatori')->name('operatori.')->controller(\App\Http\Controllers\Admin\OperatoriController::class)->group(function () {
            Route::get('/', 'index')->name('index');
            Route::post('/', 'creaOperatore')->name('store');
            Route::post('/interruttore', 'interruttore')->name('interruttore');
            Route::post('/{operatore}/attiva', 'attivaDisattiva')->whereNumber('operatore')->name('attiva');
            Route::post('/{operatore}/chiave', 'creaToken')->whereNumber('operatore')->middleware('throttle:10,1')->name('token');
            Route::post('/chiavi/{token}/revoca', 'revocaToken')->whereNumber('token')->name('revoca');
            Route::post('/chiavi/{token}/segui-consensi', 'segueConsensi')->whereNumber('token')->name('segui');
            Route::get('/approvazioni', 'approvazioni')->name('approvazioni');
            Route::post('/approvazioni/{approvazione}/approva', 'approva')->whereNumber('approvazione')->middleware('throttle:30,1')->name('approva');
            Route::post('/approvazioni/{approvazione}/rifiuta', 'rifiuta')->whereNumber('approvazione')->middleware('throttle:30,1')->name('rifiuta');
            Route::post('/approvazioni/{approvazione}/torna-a-prima', 'ripristina')->whereNumber('approvazione')->middleware('throttle:20,1')->name('ripristina');
        });

        Route::get('/feedback', [\App\Http\Controllers\Admin\FeedbackAdminController::class, 'index'])->name('feedback.index');

        Route::post('/tenants/{tenant}/max/query', [MaxController::class, 'query'])->name('max.query');

        // Consenso del titolare all'assistente IA Max Junior, con la spunta (19/12/2026)
        Route::get('/tenants/{tenant}/assistente-ia', [\App\Http\Controllers\Admin\AssistenteIaController::class, 'show'])->name('assistente-ia.show');
        Route::post('/tenants/{tenant}/assistente-ia/accetta', [\App\Http\Controllers\Admin\AssistenteIaController::class, 'accetta'])->middleware('throttle:10,1')->name('assistente-ia.accetta');
        Route::post('/tenants/{tenant}/assistente-ia/revoca', [\App\Http\Controllers\Admin\AssistenteIaController::class, 'revoca'])->middleware('throttle:10,1')->name('assistente-ia.revoca');

        // «Aiuto e assistenza» e «Crea con Max Junior» (Max 19/12/2026)
        Route::prefix('/tenants/{tenant}/aiuto')->name('aiuto.')->controller(\App\Http\Controllers\Admin\AiutoController::class)->group(function () {
            Route::get('/', 'show')->name('show');
            Route::post('/max-junior', 'richiesta')->middleware('throttle:10,1')->name('richiesta');
            Route::post('/bozze/{approvazione}/approva', 'approva')->whereNumber('approvazione')->middleware('throttle:30,1')->name('approva');
            Route::post('/bozze/{approvazione}/rifiuta', 'rifiuta')->whereNumber('approvazione')->middleware('throttle:30,1')->name('rifiuta');
            Route::post('/bozze/{approvazione}/torna-a-prima', 'ripristina')->whereNumber('approvazione')->middleware('throttle:20,1')->name('ripristina');
            // Anteprima grande di una bozza di Junior, aperta dalla scheda in chat (Max 21/12/2026)
            Route::get('/bozze/{approvazione}', 'bozza')->whereNumber('approvazione')->name('bozza');
            Route::get('/bozze/{approvazione}/sito', 'bozzaSito')->whereNumber('approvazione')->name('bozza.sito');
            Route::post('/bozze/{approvazione}/modifica', 'modifica')->whereNumber('approvazione')->middleware('throttle:10,1')->name('modifica');
        });

        // Chat di Junior nell'app: Gemini risponde subito, Muse per i lavori grossi, Max automatico se i token finiscono (Max 19/12/2026)
        Route::prefix('/tenants/{tenant}/chat-junior')->name('chat-junior.')->controller(\App\Http\Controllers\Admin\ChatJuniorController::class)->group(function () {
            Route::get('/', 'index')->middleware('throttle:60,1')->name('index');
            Route::post('/', 'scrivi')->middleware('throttle:20,1')->name('scrivi');
            Route::post('/muse', 'muse')->middleware('throttle:10,1')->name('muse');
            Route::post('/max', 'max')->middleware('throttle:10,1')->name('max');
        });

        // Profilo attività > Collegamenti: «Collega il tuo assistente IA», per esperti (pezzo 5, 19/12/2026)
        Route::prefix('/tenants/{tenant}/collegamenti')->name('collegamenti.')->controller(\App\Http\Controllers\Admin\CollegamentiController::class)->group(function () {
            Route::get('/', 'show')->name('show');
            Route::post('/chiave', 'crea')->middleware('throttle:10,1')->name('crea');
            Route::post('/chiavi/{token}/revoca', 'revoca')->whereNumber('token')->middleware('throttle:20,1')->name('revoca');
            Route::post('/bozze/{approvazione}/approva', 'approva')->whereNumber('approvazione')->middleware('throttle:30,1')->name('approva');
            Route::post('/bozze/{approvazione}/rifiuta', 'rifiuta')->whereNumber('approvazione')->middleware('throttle:30,1')->name('rifiuta');
            Route::post('/bozze/{approvazione}/torna-a-prima', 'ripristina')->whereNumber('approvazione')->middleware('throttle:20,1')->name('ripristina');
        });

        Route::get('/tenants/{tenant}/account', [\App\Http\Controllers\Admin\AccountController::class, 'show'])->name('account.show');
        Route::post('/tenants/{tenant}/account/elimina', [\App\Http\Controllers\Admin\AccountController::class, 'close'])->middleware('throttle:5,1')->name('account.close');
        Route::post('/tenants/{tenant}/account/annulla', [\App\Http\Controllers\Admin\AccountController::class, 'cancel'])->middleware('throttle:5,1')->name('account.cancel');
        // Email di accesso: si cambia con un codice mandato alla nuova email (20/12/2026)
        Route::post('/tenants/{tenant}/account/email', [\App\Http\Controllers\Admin\AccountController::class, 'emailCodice'])->middleware('throttle:5,10')->name('account.email');
        Route::post('/tenants/{tenant}/account/email/conferma', [\App\Http\Controllers\Admin\AccountController::class, 'emailConferma'])->middleware('throttle:10,10')->name('account.email.conferma');

        Route::get('/tenants/{tenant}/profile', [ProfileController::class, 'edit'])->name('profile.edit');
        Route::put('/tenants/{tenant}/profile', [ProfileController::class, 'update'])->name('profile.update');
    });
});

Route::post('/vista-cliente/esci', [\App\Http\Controllers\Admin\VistaClienteController::class, 'esci'])->middleware('auth')->name('vista-cliente.esci');

// /app è aperta anche senza account: chi non è entrato vede tutti i servizi e prova da ospite.
Route::get('/app', [AppController::class, 'index'])->name('app.index');

Route::middleware(['auth', 'tenant.access'])->prefix('app')->name('app.')->group(function () {
    Route::get('/{tenant}', [AppController::class, 'home'])->name('home');
});

Route::bind('tenant', fn (string $value) => Tenant::where('slug', $value)->firstOrFail());
