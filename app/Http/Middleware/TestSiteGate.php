<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Password-protects the internal test site (8 Dec 2026).
 *
 * On only when SITE_GATE_USER and SITE_GATE_PASSWORD are both set in that
 * site's .env; prod leaves them unset and is unaffected. It replaces the
 * planned hand-made .htaccess in the project root, which the deploy's
 * `rsync --delete` removes on every run (only .env, storage and
 * public/uploads survive it), so the test site kept opening to the public.
 *
 * Callers that cannot type a password are let through: the /up health
 * check the deploy runs, and the payment gateway callbacks, which verify
 * their own signatures.
 */
class TestSiteGate
{
    /** Paths reachable without the password. */
    private const OPEN = [
        'up',
        'webhooks/*',
        'billing/billplz/webhook',
        'billing/billplz/return',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $user = (string) config('app.site_gate.user');
        $password = (string) config('app.site_gate.password');

        if ($user === '' || $password === '' || $request->is(...self::OPEN)) {
            return $next($request);
        }

        $givenUser = (string) $request->getUser();
        $givenPassword = (string) $request->getPassword();

        if (hash_equals($user, $givenUser) && hash_equals($password, $givenPassword)) {
            return $next($request);
        }

        return response('This is a private test site. Please sign in.', 401, [
            'WWW-Authenticate' => 'Basic realm="Olympian Scholars test site", charset="UTF-8"',
            'Content-Type' => 'text/plain; charset=UTF-8',
            'X-Robots-Tag' => 'noindex, nofollow',
            'Cache-Control' => 'no-store',
        ]);
    }
}
