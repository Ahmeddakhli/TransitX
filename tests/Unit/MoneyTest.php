<?php

declare(strict_types=1);

use App\Support\Money;

test('stores integer piastres exactly', function (): void {
    $money = Money::fromPiastres(15000);

    expect($money->amount)->toBe(15000)
        ->and($money->currency)->toBe('EGP')
        ->and($money->format())->toBe('150.00 EGP');
});

test('adds and subtracts to the last piastre', function (): void {
    $fare = Money::fromPiastres(15000);
    $discount = Money::fromPiastres(1501);

    $total = $fare->subtract($discount);

    expect($total->amount)->toBe(13499)
        ->and($total->format())->toBe('134.99 EGP')
        ->and($total->add($discount)->amount)->toBe(15000);
});

test('percentage discount uses integer arithmetic', function (): void {
    expect(Money::fromPiastres(15000)->percentage(10)->amount)->toBe(1500)
        ->and(Money::fromPiastres(999)->percentage(10)->amount)->toBe(99);
});

test('rejects negative construction', function (): void {
    Money::fromPiastres(-1);
})->throws(InvalidArgumentException::class);

test('rejects subtraction below zero', function (): void {
    Money::fromPiastres(100)->subtract(Money::fromPiastres(101));
})->throws(InvalidArgumentException::class);

test('rejects cross-currency arithmetic', function (): void {
    Money::fromPiastres(100, 'EGP')->add(Money::fromPiastres(100, 'USD'));
})->throws(InvalidArgumentException::class);
