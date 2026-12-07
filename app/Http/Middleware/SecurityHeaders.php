<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Response security headers, including a Content-Security-Policy.
 *
 * ## What this does and does not claim
 *
 * It does **not** stop cross-site scripting. Read that first, because a CSP
 * header is easy to mistake for one that does.
 *
 * Blocking injected script requires `script-src` without `'unsafe-inline'`.
 * This application cannot serve that today, for two independent reasons found
 * by reading the code rather than by assuming:
 *
 *   1. Roughly a dozen `onclick=` attributes across `booking-search`,
 *      `trip-tracking` and `counter-sales`. An inline event handler is an
 *      inline script; `'unsafe-inline'` is required for any of them to run.
 *   2. Alpine — which arrives with Livewire 4 and which Filament depends on —
 *      evaluates directive expressions through `new Function()`, so it needs
 *      `'unsafe-eval'`. Neither Livewire nor Filament exposes a nonce API in
 *      the installed versions, so the usual nonce escape hatch is not
 *      available either.
 *
 * `script-src 'self' 'unsafe-inline' 'unsafe-eval'` permits exactly what an
 * injected `<script>` needs. Shipping it would add a header that reads like
 * protection and provides none, and would invite the conclusion that the XSS
 * problem is handled twice when it is handled once. So `script-src` is
 * deliberately absent, and no `default-src` is set either — a `default-src`
 * would silently become the missing `script-src` and break every page.
 *
 * **The control that actually stops stored XSS is {@see \App\Support\RichTextSanitizer},**
 * applied at the model boundary. This middleware covers the vectors a
 * sanitiser cannot.
 *
 * ## What it does cover
 *
 * Each directive here is enforceable today and was checked against the
 * codebase before being set:
 *
 *   - `base-uri 'self'` — an injected `<base href>` silently repoints every
 *     relative URL on the page, including form actions and script sources.
 *   - `object-src 'none'` — no `<object>`, `<embed>` or `<applet>` anywhere in
 *     the views, and each is a legacy script-execution vector.
 *   - `frame-ancestors 'self'` — clickjacking. The booking funnel takes
 *     payment instructions and the driver console starts and completes trips;
 *     neither should be frameable by another origin. `X-Frame-Options` is sent
 *     alongside for browsers predating `frame-ancestors`.
 *   - `form-action 'self'` — every `<form action>` in the codebase is
 *     same-origin (verified: no absolute external action exists), so this
 *     costs nothing and stops an injected form posting a session or a card
 *     number to somebody else's endpoint.
 *
 * `img-src`, `connect-src` and `font-src` are intentionally left out. Map
 * tiles come from a configurable provider, Reverb's WebSocket origin is
 * environment-dependent, and Media Library serves from a configurable disk —
 * so each would be a policy whose correctness depends on deployment config
 * rather than on code, and the failure mode is a blank map or a dead socket in
 * production. They are worth adding once those origins are pinned; that is a
 * deployment task, noted in docs/frontend/.
 *
 * ## Permissions-Policy
 *
 * `geolocation=(self)` rather than `()`: the driver console and the passenger
 * tracking page both call `navigator.geolocation`, and disabling it would
 * break live tracking outright. Camera, microphone and payment are disabled
 * because nothing uses them.
 */
class SecurityHeaders
{
    /**
     * Directives that hold for every response this application serves.
     *
     * @var list<string>
     */
    private const CSP = [
        "base-uri 'self'",
        "object-src 'none'",
        "frame-ancestors 'self'",
        "form-action 'self'",
    ];

    public function handle(Request $request, Closure $next): Response
    {
        /** @var Response $response */
        $response = $next($request);

        /*
         * Streamed and downloaded responses (PDF invoices, report exports) are
         * left alone: they are not documents a browser executes, and touching
         * their headers risks breaking content negotiation for no gain.
         */
        if ($response instanceof \Symfony\Component\HttpFoundation\BinaryFileResponse
            || $response instanceof \Symfony\Component\HttpFoundation\StreamedResponse) {
            return $response;
        }

        $headers = $response->headers;

        // Do not overwrite a policy something upstream set deliberately.
        if (! $headers->has('Content-Security-Policy')) {
            $headers->set('Content-Security-Policy', implode('; ', self::CSP));
        }

        $headers->set('X-Content-Type-Options', 'nosniff');
        $headers->set('X-Frame-Options', 'SAMEORIGIN');
        $headers->set(
            'Referrer-Policy',
            ($request->is('booking/confirmation/*') || $request->is('*/booking/confirmation/*'))
                ? 'no-referrer'
                : 'strict-origin-when-cross-origin',
        );
        $headers->set(
            'Permissions-Policy',
            'geolocation=(self), camera=(), microphone=(), payment=()',
        );

        return $response;
    }
}
