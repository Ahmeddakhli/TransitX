<?php

declare(strict_types=1);

/**
 * Structural accessibility of the public layout.
 *
 * These assert markup, not rendered behaviour — a request-level test cannot
 * tell you whether a focus ring is visible, only whether the class that
 * removed it is gone. That is still worth pinning: the defects here were
 * introduced by a utility class in a shared layout, and a utility class in a
 * shared layout is exactly what a grep-level test catches and a code review
 * does not.
 *
 * Visual confirmation is a browser job. tests/a11y/ holds contrast, layout and
 * touch-target scripts for that; see docs/frontend/ for their status.
 */

it('does not strip focus rings anywhere in the public layout', function (): void {
    /*
     * WCAG 2.2 2.4.7. Three controls in this layout carried
     * `focus:outline-none` with no replacement ring, and the :focus-visible
     * rule in design-tokens.css could not save them: it is written with
     * :where(), which has zero specificity, so a utility class always won.
     *
     * Asserted against the template source rather than the response, because
     * a class that only appears for authenticated users would otherwise slip
     * through an anonymous request.
     */
    $layout = file_get_contents(
        base_path('Modules/Website/resources/views/layouts/public.blade.php'),
    );

    // Strip Blade comments first: the explanation of the fix names the class.
    $markup = preg_replace('/\{\{--.*?--\}\}/s', '', $layout);

    expect($markup)->not->toContain('focus:outline-none');
});

it('keeps the skip link and the main landmark it points at', function (): void {
    // The one piece of keyboard affordance the layout already had; a
    // regression here is silent for everybody who does not use a keyboard.
    $html = $this->get('/en')->assertOk()->getContent();

    expect($html)
        ->toContain('href="#main-content"')
        ->toContain('id="main-content"');
});

it('gives the mobile menu button a name and a disclosure state', function (): void {
    /*
     * It previously had neither: the content was a bare hamburger SVG, and
     * the open/closed state lived only in a CSS class toggled by an inline
     * onclick, so assistive technology had no way to know the menu had
     * opened.
     */
    $html = $this->get('/en')->assertOk()->getContent();

    expect($html)
        ->toContain('id="mobile-menu-btn"')
        ->toContain('aria-controls="mobile-menu"')
        // Alpine binds the value, so the attribute is present as x-bind.
        ->toContain('aria-expanded');
});

it('labels the account menu trigger for a signed-in user', function (): void {
    // Its whole content was the first letter of the user's name inside a
    // decorative avatar, which is not an accessible name.
    $fixture = tenantBookingFixture('a11y');

    $html = $this->actingAs($fixture['user'])->get('/en')->assertOk()->getContent();

    expect($html)
        ->toContain('aria-controls="account-menu"')
        ->toContain('id="account-menu"');
});
