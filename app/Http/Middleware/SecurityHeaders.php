<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Adds browser security headers to every response.
 */
class SecurityHeaders
{
    /**
     * Attach the security headers after the page has been built.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        // Block content-type guessing, framing (clickjacking), referrer leaks and camera/microphone/location access.
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('X-Frame-Options', 'DENY');
        $response->headers->set('Referrer-Policy', 'no-referrer');
        $response->headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=()');
        $response->headers->set('Content-Security-Policy', "frame-ancestors 'none'; base-uri 'self'; object-src 'none'");
        // Do not let browsers cache pages that show private data or the login forms.
        if ($request->user() || $request->is('/', 'login', 'register')) {
            $response->headers->set('Cache-Control', 'no-store, private');
            $response->headers->set('Pragma', 'no-cache');
        }
        // In production over HTTPS, tell browsers to always use HTTPS for this site.
        if (app()->isProduction() && $request->isSecure()) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000');
        }

        return $response;
    }
}
