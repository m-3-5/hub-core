<?php

namespace App\Http\Middleware;

use App\Support\AndroidApp;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * Ricorda che la pagina è aperta dall'app Android (?app=android → cookie di sessione)
 * e lì ferma i pagamenti digitali con la carta. Un piccolo script toglie il cookie
 * se la stessa persona apre il sito nel Chrome normale (il cookie è condiviso).
 */
class RicordaAppAndroid
{
    public function handle(Request $request, Closure $next): Response
    {
        $active = AndroidApp::active($request);
        View::share('androidApp', $active);

        if ($request->query('app') === AndroidApp::VALUE) {
            // cookie di sessione, leggibile dallo script qui sotto per poterlo togliere
            Cookie::queue(Cookie::make(AndroidApp::COOKIE, AndroidApp::VALUE, 0, '/', null, null, false, false, 'lax'));
        }

        $response = $next($request);

        if (! $active) {
            return $response;
        }

        if ($response instanceof RedirectResponse
            && AndroidApp::isPaymentRedirect($response->getTargetUrl())
            && ! in_array($request->route()?->getName(), AndroidApp::ALLOWED_PAYMENT_ROUTES, true)) {
            return response()->view('android-app.non-disponibile', [], 200);
        }

        $type = (string) $response->headers->get('Content-Type', '');
        $html = str_contains($type, 'text/html') ? (string) $response->getContent() : '';
        if ($html !== '' && ($pos = strripos($html, '</body>')) !== false) {
            $script = "<script>(function(){try{var q=/[?&]app=android(&|$)/.test(location.search);if(q)sessionStorage.setItem('inm35_app','1');"
                ."var app=q||sessionStorage.getItem('inm35_app')==='1'||matchMedia('(display-mode: standalone)').matches;"
                ."if(!app){document.cookie='".AndroidApp::COOKIE."=; Max-Age=0; path=/';location.reload();}}catch(e){}})();</script>\n";
            $response->setContent(substr($html, 0, $pos).$script.substr($html, $pos));
        }

        return $response;
    }
}
