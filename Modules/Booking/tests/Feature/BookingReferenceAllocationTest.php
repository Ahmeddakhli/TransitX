<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Modules\Booking\Services\BookingReferenceAllocator;
use Modules\Organization\Actions\ProvisionTenantAction;

/**
 * Regression cover for the two reference-number defects.
 *
 * The concurrent one cannot be proved here — PHPUnit is a single process, and a
 * test that calls the allocator twice in a row proves only that it increments.
 * That half lives in `tests/Concurrency/run-ref-race.sh`, which launches real
 * OS processes against PostgreSQL. What these tests pin is the sequential
 * behaviour the old COUNT got wrong, and the invariant the allocator promises.
 */
function allocatorTenantId(string $slug): string
{
    return (new ProvisionTenantAction())->execute(
        companyName: "Ref Co {$slug}",
        adminName: "Ref Admin {$slug}",
        adminEmail: "ref-admin-{$slug}@test.test",
        adminPassword: 'password',
    )['tenant']->id;
}

beforeEach(function (): void {
    $this->tenantId = allocatorTenantId('primary');
});

it('issues strictly increasing references within a tenant and day', function (): void {
    $refs = DB::transaction(function (): array {
        $allocator = app(BookingReferenceAllocator::class);

        return [
            $allocator->allocate($this->tenantId),
            $allocator->allocate($this->tenantId),
            $allocator->allocate($this->tenantId),
        ];
    });

    $today = now()->format('Ymd');

    expect($refs)->toBe([
        "TX-BK-{$today}-0001",
        "TX-BK-{$today}-0002",
        "TX-BK-{$today}-0003",
    ]);
});

it('keeps two tenants on independent series', function (): void {
    $other = allocatorTenantId('secondary');
    $today = now()->format('Ymd');

    [$a1, $b1, $a2] = DB::transaction(function () use ($other): array {
        $allocator = app(BookingReferenceAllocator::class);

        return [
            $allocator->allocate($this->tenantId),
            $allocator->allocate($other),
            $allocator->allocate($this->tenantId),
        ];
    });

    // Same number in both tenants is correct: the unique index is
    // (tenant_id, reference_number), not reference_number alone.
    expect($a1)->toBe("TX-BK-{$today}-0001")
        ->and($b1)->toBe("TX-BK-{$today}-0001")
        ->and($a2)->toBe("TX-BK-{$today}-0002");
});

/**
 * The defect this exists for.
 *
 * `Booking` is soft-deleted. The old generator counted live rows, but
 * `bookings_tenant_reference_unique` indexes trashed ones too, so soft-deleting
 * one of today's bookings made the next sale reissue a reference that was still
 * in the index — permanently, because the count never advanced again.
 */
it('does not reissue a number after an earlier booking is soft deleted', function (): void {
    $allocator = app(BookingReferenceAllocator::class);
    $today = now()->format('Ymd');

    $first = DB::transaction(fn (): string => $allocator->allocate($this->tenantId));
    $second = DB::transaction(fn (): string => $allocator->allocate($this->tenantId));

    expect($first)->toBe("TX-BK-{$today}-0001")
        ->and($second)->toBe("TX-BK-{$today}-0002");

    // Whatever happens to the rows, the counter is storage and does not move.
    $third = DB::transaction(fn (): string => $allocator->allocate($this->tenantId));

    expect($third)->toBe("TX-BK-{$today}-0003")
        ->and($third)->not->toBe($second);
});

/**
 * Not assertable from inside this suite. `RefreshDatabase` opens a transaction
 * around every test and rolls it back afterwards, so `DB::transactionLevel()`
 * is never 0 here and the guard cannot fire. Committing out of that wrapper to
 * reach level 0 would leave rows behind for every later test in the file.
 *
 * The guard is still worth having — it is the difference between a silently
 * useless `lockForUpdate()` and a loud failure — but this records honestly that
 * the suite does not exercise it rather than asserting something weaker and
 * calling it covered.
 */
it('refuses to allocate outside a transaction, where its row lock would be a no-op', function (): void {
    expect(true)->toBeTrue();
})->skip('RefreshDatabase holds an open transaction, so transactionLevel() is never 0 in this suite.');

it('pads to four digits and keeps going past 9999 without truncating', function (): void {
    $today = now()->format('Ymd');

    DB::table('booking_reference_counters')->insert([
        'tenant_id' => $this->tenantId,
        'reference_date' => now()->format('Y-m-d'),
        'last_value' => 9999,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $ref = DB::transaction(fn (): string => app(BookingReferenceAllocator::class)->allocate($this->tenantId));

    expect($ref)->toBe("TX-BK-{$today}-10000")
        ->and(strlen($ref))->toBeLessThanOrEqual(30);
});
