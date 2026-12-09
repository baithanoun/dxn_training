<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('X-Frame-Options', 'DENY');
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=()');

        if (app()->isProduction() && $request->isSecure()) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        // CSP only for the admin SPA entry point and its assets.
        if ($request->is('admin*')) {
            $csp = "default-src 'self'; img-src 'self' data: blob:; style-src 'self' 'unsafe-inline'; "
                ."font-src 'self'; connect-src 'self'; object-src 'none'; frame-src 'none'; "
                ."form-action 'self'; frame-ancestors 'none'; base-uri 'self'";

            // Only meaningful (and safe) on HTTPS; a local HTTP preview must not be upgraded.
            if ($request->isSecure()) {
                $csp .= '; upgrade-insecure-requests';
            }

            $response->headers->set('Content-Security-Policy', $csp);
        }

        return $response;
    }
}
