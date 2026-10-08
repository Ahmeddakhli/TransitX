{{--
    A surface panel.

    One concept, three shadows and two radii across the public views:
    `bg-surface rounded-lg shadow-md` 22 times, `rounded-xl shadow-lg` 17,
    `rounded-lg shadow-sm` 14. None of them wrong; together they are an
    inconsistency nobody chose.

    The elevation names map to the tokens in design-tokens.css rather than to
    Tailwind's default shadow scale, so a card here and a card in a future
    screen agree by construction.

    @param string elevation  flat | raised | overlay
--}}

@props([
    'elevation' => 'raised',
    'padded' => true,
])

@php
    $elevations = [
        'flat' => 'shadow-none border border-border',
        'raised' => 'shadow-[var(--shadow-card)]',
        'overlay' => 'shadow-[var(--shadow-overlay)]',
    ];

    $classes = 'bg-surface rounded-xl '
        .($elevations[$elevation] ?? $elevations['raised'])
        .($padded ? ' p-6' : '');
@endphp

<div {{ $attributes->class($classes) }}>
    {{ $slot }}
</div>
