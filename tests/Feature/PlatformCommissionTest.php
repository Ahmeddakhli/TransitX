<?php

declare(strict_types=1);

use App\Filament\Pages\PlatformCommission;
use App\Models\User;
use Carbon\CarbonImmutable;
use Livewire\Livewire;
use Modules\Booking\Models\Booking;
use Modules\Organization\Models\Tenant;
use Modules\Reports\Services\PlatformCommissionReport;

it('computes a percentage fee in basis points, rounded half up', function (): void {
    $tenant = new Tenant(['platform_fee_type' => Tenant::FEE_PERCENT, 'platform_fee_value' => 250]);

    expect($tenant->platformFeeFor(10_000))->toBe(250)   // 2.5% of 100.00
        ->and($tenant->platformFeeFor(30))->toBe(1)      // 0.75 → 1
        ->and($tenant->platformFeeFor(0))->toBe(0);
});

it('charges a fixed fee per passenger but never more than the ticket', function (): void {
    $tenant = new Tenant(['platform_fee_type' => Tenant::FEE_FIXED, 'platform_fee_value' => 500]);

    expect($tenant->platformFeeFor(10_000))->toBe(500)
        ->and($tenant->platformFeeFor(300))->toBe(300);
});

it('freezes the fee on the booking at the rate in force when it was sold', function (): void {
    $fixture = tenantBookingFixture('fee');
    $fixture['tenant']->update(['platform_fee_type' => Tenant::FEE_FIXED, 'platform_fee_value' => 700]);

    $booking = bookFixtureSeat($fixture);

    // A later rate change must not rewrite what was already owed.
    $fixture['tenant']->update(['platform_fee_value' => 9_900]);

    expect($booking->fresh()->platform_fee)->toBe(700);
});

it('reports only paid or travelled tickets, per company', function (): void {
    $alpha = tenantBookingFixture('alpha');
    $alpha['tenant']->update(['platform_fee_type' => Tenant::FEE_FIXED, 'platform_fee_value' => 500]);
    $beta = tenantBookingFixture('beta');

    $paid = bookFixtureSeat($alpha);
    Booking::query()->withoutGlobalScopes()->whereKey($paid->id)->update(['status' => 'confirmed']);

    $cancelled = bookFixtureSeat($alpha, $alpha['trip']->vehicle->seats()->where('id', '!=', $paid->seat_id)->value('id'));
    Booking::query()->withoutGlobalScopes()->whereKey($cancelled->id)->update(['status' => 'cancelled']);

    $rows = collect(app(PlatformCommissionReport::class)->rows(
        CarbonImmutable::now()->subDay(),
        CarbonImmutable::now()->addDay(),
    ))->keyBy('tenant_id');

    expect($rows[$alpha['tenant']->id]['passengers'])->toBe(1)
        ->and($rows[$alpha['tenant']->id]['platform_fee'])->toBe(500)
        ->and($rows[$alpha['tenant']->id]['gross'])->toBe($paid->total_amount)
        ->and($rows[$beta['tenant']->id]['passengers'])->toBe(0);
});

it('is reachable by a platform admin and renders the companies', function (): void {
    $fixture = tenantBookingFixture('page');
    $admin = User::query()->create([
        'name' => 'Root', 'email' => 'root@test.test', 'password' => bcrypt('password'),
    ]);
    $admin->forceFill(['is_platform_admin' => true])->save();

    $this->actingAs($admin)->get('/admin/platform-commission')->assertOk();

    Livewire::actingAs($admin)->test(PlatformCommission::class)
        ->assertSee($fixture['tenant']->name);
});

it('is refused to tenant staff', function (): void {
    $fixture = tenantBookingFixture('staff');

    $this->actingAs($fixture['user'])->get('/admin/platform-commission')->assertForbidden();
});
