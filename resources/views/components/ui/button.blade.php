{{--
    The primary action control.

    ## Why this exists

    The public site had one custom Blade component in total, so twenty-three
    Livewire views hand-rolled every control from utilities. The measurable
    result for this one: the string

        w-full bg-primary-600 text-white font-medium py-2.5 rounded-lg
        hover:bg-primary-700 disabled:opacity-50 transition-colors

    appeared verbatim four times, and twelve further `bg-primary-600` variants
    differed only in padding and radius. Nothing was wrong with any of them
    individually; the problem is that a change to the focus treatment, the
    disabled state or the brand ramp has to be made sixteen times and will be
    made in twelve.

    ## What it does not do

    It does not redesign anything. `variant="primary" block` reproduces the
    appearance of the four buttons above: same brand fill, same hover, same
    radius, same vertical padding, same disabled opacity. It is not
    class-for-class identical — it adds `inline-flex`/`justify-center` so a
    button containing an icon aligns properly, horizontal padding that a
    full-width button does not notice, and `disabled:cursor-not-allowed`. On
    screen the migrated buttons look the same; the markup is not a literal
    copy, and claiming it was would be the kind of detail that turns out to
    matter later.

    Colours come from `design-tokens.css` — the token layer was already good
    and is not being replaced, only given somewhere to live.

    @param string variant  primary | secondary | danger | ghost
    @param bool   block    full width
--}}

@props([
    'variant' => 'primary',
    'block' => false,
    'type' => 'button',
])

@php
    $base = 'inline-flex items-center justify-center gap-2 font-medium rounded-lg '
        .'px-4 py-2.5 transition-colors disabled:opacity-50 disabled:cursor-not-allowed';

    /*
     * No focus:outline-none anywhere in here. The :focus-visible rule in
     * design-tokens.css is written with :where(), which has zero specificity,
     * so any such utility silently beats it — that is how three controls in
     * the shared layout ended up with no visible focus ring at all. Leaving
     * the outline alone is what keeps the token rule working.
     */
    $variants = [
        'primary' => 'bg-primary-600 text-white hover:bg-primary-700',
        // border-strong, not border: the softer tone measures 1.18:1 against
        // the page, which is below the 3:1 WCAG 1.4.11 asks of a boundary
        // that is the only thing marking a control.
        'secondary' => 'bg-surface text-text border border-border-strong hover:bg-surface-muted',
        'danger' => 'bg-danger text-white hover:bg-danger-strong',
        'ghost' => 'text-brand-text hover:bg-primary-50',
    ];

    $classes = trim($base.' '.($variants[$variant] ?? $variants['primary']).($block ? ' w-full' : ''));
@endphp

<button type="{{ $type }}" {{ $attributes->class($classes) }}>
    {{ $slot }}
</button>
