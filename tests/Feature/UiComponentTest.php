<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Blade;

/**
 * The shared UI primitives.
 *
 * Small tests, but they cover the two ways a Blade component silently goes
 * wrong: it stops rendering its slot, or it stops forwarding the attributes
 * the call site depends on. On these buttons those attributes are
 * `wire:click` and `wire:loading.attr` — lose them and the login form still
 * *looks* right and no longer submits.
 */

it('renders the primary button with the brand fill', function (): void {
    $html = Blade::render('<x-ui.button variant="primary">Go</x-ui.button>');

    expect($html)
        ->toContain('bg-primary-600')
        ->toContain('hover:bg-primary-700')
        ->toContain('Go')
        ->toContain('type="button"');
});

it('forwards Livewire attributes to the underlying button', function (): void {
    /*
     * The failure this guards against: $attributes->class() merging happily
     * while wire:click is dropped, which turns every migrated button into a
     * no-op that still renders perfectly.
     */
    $html = Blade::render(
        '<x-ui.button wire:click="sendOtp" wire:loading.attr="disabled">Send</x-ui.button>'
    );

    expect($html)
        ->toContain('wire:click="sendOtp"')
        ->toContain('wire:loading.attr="disabled"');
});

it('never removes the focus outline', function (): void {
    // The defect the component exists partly to prevent recurring: a
    // focus:outline-none utility beats the zero-specificity :where()
    // :focus-visible rule in design-tokens.css.
    foreach (['primary', 'secondary', 'danger', 'ghost'] as $variant) {
        expect(Blade::render('<x-ui.button variant="'.$variant.'">x</x-ui.button>'))
            ->not->toContain('focus:outline-none');
    }
});

it('falls back to the primary variant for an unknown name', function (): void {
    // A typo should render a usable button, not an unstyled one.
    expect(Blade::render('<x-ui.button variant="wat">x</x-ui.button>'))
        ->toContain('bg-primary-600');
});

it('renders a card that carries the design-token elevation', function (): void {
    expect(Blade::render('<x-ui.card>body</x-ui.card>'))
        ->toContain('bg-surface')
        ->toContain('var(--shadow-card)')
        ->toContain('body');
});

it('still renders the migrated login and register pages', function (): void {
    /*
     * The four buttons replaced by <x-ui.button> are the only way to sign in
     * or register. A broken component here locks everybody out, so assert the
     * pages render and the controls are present rather than trusting that the
     * component tests above imply it.
     */
    $login = $this->get('/en/login')->assertOk()->getContent();

    expect($login)
        ->toContain('wire:click="sendOtp"')
        ->toContain('bg-primary-600');

    $register = $this->get('/en/register')->assertOk()->getContent();

    expect($register)
        ->toContain('wire:click="submitForm"')
        ->toContain('bg-primary-600');
});
