<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class EntetesSecurite
{
    public function handle(Request $request, Closure $next)
    {
        $reponse = $next($request);
        $reponse->headers->set('X-Frame-Options', 'DENY');
        $reponse->headers->set('X-Content-Type-Options', 'nosniff');
        $reponse->headers->set('Referrer-Policy', 'same-origin');
        $reponse->headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=()');
        if (! app()->environment('local')) {
            // Tout est servi en local ; aucun script en ligne.
            $reponse->headers->set('Content-Security-Policy', "default-src 'self'; style-src 'self' 'unsafe-inline'; img-src 'self' data:; font-src 'self' data:; script-src 'self'; frame-ancestors 'none'; form-action 'self'; base-uri 'self'");
        }
        if ($request->user()) {
            $reponse->headers->set('Cache-Control', 'no-store, private');
        }

        return $reponse;
    }
}
