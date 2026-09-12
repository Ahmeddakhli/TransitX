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

// ---------------------------------------------------------------------------
//  Arithmetic, comparison and formatting
//
//  Money is the type every fare, tax, refund and commission passes through, so
//  its edge cases are worth pinning explicitly rather than exercising by
//  accident through booking tests.
// ---------------------------------------------------------------------------

it('adds and subtracts without floating point', function (): void {
    $a = Money::fromPiastres(15_075);
    $b = Money::fromPiastres(2_925);

    expect($a->add($b)->amount)->toBe(18_000)
        ->and($a->subtract($b)->amount)->toBe(12_150);
});

it('refuses to subtract into a negative balance', function (): void {
    // A negative Money would mean the ledger owes the passenger through a
    // fare, which is not a state this type is allowed to represent.
    expect(fn () => Money::fromPiastres(100)->subtract(Money::fromPiastres(500)))
        ->toThrow(InvalidArgumentException::class);
});

it('refuses to construct a negative amount', function (): void {
    expect(fn () => Money::fromPiastres(-1))->toThrow(InvalidArgumentException::class);
});

it('refuses a currency code that is not three letters', function (): void {
    expect(fn () => Money::fromPiastres(100, 'EGYP'))->toThrow(InvalidArgumentException::class)
        ->and(fn () => Money::fromPiastres(100, 'EG'))->toThrow(InvalidArgumentException::class);
});

it('normalises the currency code to upper case', function (): void {
    expect(Money::fromPiastres(100, 'egp')->currency)->toBe('EGP');
});

it('refuses arithmetic across currencies', function (): void {
    // Mixing currencies silently is how a 500 EGP fare becomes 500 USD.
    expect(fn () => Money::fromPiastres(100, 'EGP')->add(Money::fromPiastres(100, 'USD')))
        ->toThrow(InvalidArgumentException::class);
});

it('multiplies by a whole number of seats', function (): void {
    expect(Money::fromPiastres(5_500)->multiply(4)->amount)->toBe(22_000);
});

it('refuses a negative multiplier', function (): void {
    expect(fn () => Money::fromPiastres(100)->multiply(-1))->toThrow(InvalidArgumentException::class);
});

it('rounds a percentage down, in the passenger favour', function (): void {
    // 33% of 1000 piastres is 330 exactly; 33% of 1001 is 330.33, and the
    // passenger keeps the third of a piastre.
    expect(Money::fromPiastres(1_000)->percentage(33)->amount)->toBe(330)
        ->and(Money::fromPiastres(1_001)->percentage(33)->amount)->toBe(330);
});

it('rejects a percentage outside zero to one hundred', function (): void {
    expect(fn () => Money::fromPiastres(100)->percentage(-1))->toThrow(InvalidArgumentException::class)
        ->and(fn () => Money::fromPiastres(100)->percentage(101))->toThrow(InvalidArgumentException::class);
});

it('compares amounts only within the same currency', function (): void {
    $small = Money::fromPiastres(100);
    $large = Money::fromPiastres(500);

    expect($large->greaterThan($small))->toBeTrue()
        ->and($small->lessThan($large))->toBeTrue()
        ->and($small->equals(Money::fromPiastres(100)))->toBeTrue()
        ->and($small->equals(Money::fromPiastres(100, 'USD')))->toBeFalse();
});

it('refuses to compare across currencies', function (): void {
    expect(fn () => Money::fromPiastres(100, 'EGP')->greaterThan(Money::fromPiastres(100, 'USD')))
        ->toThrow(InvalidArgumentException::class);
});

it('reports zero', function (): void {
    expect(Money::zero()->isZero())->toBeTrue()
        ->and(Money::fromPiastres(1)->isZero())->toBeFalse();
});

it('formats piastres as a decimal string with thousands separators', function (): void {
    expect(Money::fromPiastres(123_456_789)->format())->toBe('1,234,567.89 EGP')
        ->and(Money::fromPiastres(5)->format())->toBe('0.05 EGP')
        ->and(Money::fromPiastres(100)->format())->toBe('1.00 EGP')
        ->and(Money::zero()->format())->toBe('0.00 EGP');
});

it('stringifies to its formatted value', function (): void {
    expect((string) Money::fromPiastres(55_000))->toBe('550.00 EGP');
});

it('serialises the integer amount alongside the formatted string', function (): void {
    $json = Money::fromPiastres(55_000)->jsonSerialize();

    // The integer is the value of record; the formatted string is for display
    // only and must never be parsed back.
    expect($json['amount'])->toBe(55_000)
        ->and($json['currency'])->toBe('EGP')
        ->and($json['formatted'])->toBe('550.00 EGP');
});
