<?php

declare(strict_types=1);

/**
 * Response security headers.
 *
 * The policy is deliberately narrow — see {@see \App\Http\Middleware\SecurityHeaders}
 * for why `script-src` is absent and why adding it today would be theatre
 * rather than protection. These tests pin what is actually claimed, including
 * the absence, so that a later "hardening" change that quietly adds
 * `script-src 'unsafe-inline'` has to argue with a failing test first.
 */

it('sends the policy on a public page', function (): void {
    $response = $this->get('/en');

    $response->assertOk();

    $csp = $response->headers->get('Content-Security-Policy');

    expect($csp)
        ->toContain("base-uri 'self'")
        ->toContain("object-src 'none'")
        ->toContain("frame-ancestors 'self'")
        ->toContain("form-action 'self'");
});

it('sends the companion headers', function (): void {
    $response = $this->get('/en');

    expect($response->headers->get('X-Content-Type-Options'))->toBe('nosniff');
    expect($response->headers->get('X-Frame-Options'))->toBe('SAMEORIGIN');
    expect($response->headers->get('Referrer-Policy'))->toBe('strict-origin-when-cross-origin');
});

it('does not claim a script-src it cannot enforce', function (): void {
    /*
     * The point of this test. `script-src 'self' 'unsafe-inline'` permits
     * exactly what injected script needs, so a policy carrying it would be
     * worse than none: it reads as protection and provides none, and invites
     * the belief that XSS is covered twice when it is covered once, by the
     * sanitiser.
     *
     * If somebody removes the inline onclick handlers and moves Alpine to a
     * CSP build, this test should be replaced by one asserting a real
     * script-src — not deleted.
     */
    $csp = $this->get('/en')->headers->get('Content-Security-Policy');

    expect($csp)
        ->not->toContain('unsafe-inline')
        ->not->toContain('unsafe-eval')
        // No default-src either: it would become the missing script-src by
        // fallback and break every page in the application.
        ->not->toContain('default-src');
});

it('still allows geolocation, which live tracking depends on', function (): void {
    // `geolocation=()` would be the tidier-looking policy and would break the
    // driver console and the passenger tracking page outright.
    $policy = $this->get('/en')->headers->get('Permissions-Policy');

    expect($policy)
        ->toContain('geolocation=(self)')
        ->toContain('camera=()');
});

it('does not break the pages it applies to', function (): void {
    /*
     * A CSP is only safe if the application still works under it. These are
     * the public pages that carry inline scripts, a map, or both — the ones a
     * mistaken directive would break first.
     */
    foreach (['/en', '/en/booking', '/en/ticket/lookup', '/en/contact', '/en/faqs'] as $url) {
        $this->get($url)->assertOk();
    }
});

it('applies to the admin panel login too', function (): void {
    // Filament builds its own middleware stack; the header is registered
    // globally so that it still lands there.
    $response = $this->get('/admin/login');

    $response->assertOk();
    expect($response->headers->get('Content-Security-Policy'))->toContain("frame-ancestors 'self'");
});
