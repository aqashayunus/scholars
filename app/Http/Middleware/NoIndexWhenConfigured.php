<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * On the internal test site (APP_NOINDEX=true) tell search engines not to
 * index or follow anything, so it never shows up in Google next to prod.
 * Prod leaves APP_NOINDEX unset and is unaffected. Access itself is blocked
 * by TestSiteGate (SITE_GATE_USER / SITE_GATE_PASSWORD); this is the second layer.
 */
class NoIndexWhenConfigured
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if (config('app.noindex')) {
            $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
        }

        return $response;
    }
}
