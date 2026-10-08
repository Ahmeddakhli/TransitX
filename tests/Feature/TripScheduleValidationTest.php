<?php

declare(strict_types=1);

use App\Filament\Company\Resources\Trips\Pages\CreateTrip;
use Filament\Facades\Filament;
use Livewire\Livewire;
use Modules\Operations\Enums\TripStatus;
use Modules\Operations\Models\Trip;
use Modules\Organization\Actions\ProvisionTenantAction;

/**
 * The trip form accepted any three dates: an arrival before its own departure,
 * and a departure_date on a different day from scheduled_departure — even
 * though every programmatic creation path derives one from the other and keys
 * the reference number off departure_date.
 */

beforeEach(function (): void {
    $provisioned = (new ProvisionTenantAction())->execute(
        companyName: 'Schedule Co',
        adminName: 'Schedule Admin',
        adminEmail: 'schedule@test.test',
        adminPassword: 'password',
    );

    $this->tenant = $provisioned['tenant'];
    $this->admin = $provisioned['admin'];

    // Gives us a real route / vehicle / driver graph to point the form at.
    $this->branch = $provisioned['branch'];
    $this->existingTrip = holdFixture($this->tenant->id, $this->branch->id)['trip'];

    Filament::setCurrentPanel('company');
    Filament::setTenant($this->tenant, isQuiet: true);
    app()->instance('currentTenant', $this->tenant);
    setPermissionsTeamId($this->tenant->id);
});

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function tripFormData(Trip $trip, array $overrides = []): array
{
    return [
        'branch_id' => $trip->branch_id,
        'route_id' => $trip->route_id,
        'vehicle_id' => $trip->vehicle_id,
        'driver_id' => $trip->driver_id,
        'reference_number' => 'TRX-20260725-999',
        'departure_date' => '2026-07-25',
        'scheduled_departure' => '2026-07-25 09:00:00',
        'scheduled_arrival' => '2026-07-25 12:00:00',
        'status' => TripStatus::Scheduled->value,
        ...$overrides,
    ];
}

it('rejects an arrival that is earlier than the departure', function (): void {
    Livewire::actingAs($this->admin)
        ->test(CreateTrip::class)
        ->fillForm(tripFormData($this->existingTrip, [
            'scheduled_arrival' => '2026-07-25 08:00:00',
        ]))
        ->call('create')
        ->assertHasFormErrors(['scheduled_arrival']);
});

it('rejects an arrival equal to the departure', function (): void {
    Livewire::actingAs($this->admin)
        ->test(CreateTrip::class)
        ->fillForm(tripFormData($this->existingTrip, [
            'scheduled_arrival' => '2026-07-25 09:00:00',
        ]))
        ->call('create')
        ->assertHasFormErrors(['scheduled_arrival']);
});

it('rejects a departure time on a different day from the departure date', function (): void {
    Livewire::actingAs($this->admin)
        ->test(CreateTrip::class)
        ->fillForm(tripFormData($this->existingTrip, [
            'departure_date' => '2026-07-25',
            'scheduled_departure' => '2026-09-20 09:00:00',
            'scheduled_arrival' => '2026-09-20 12:00:00',
        ]))
        ->call('create')
        ->assertHasFormErrors(['scheduled_departure']);
});

it('accepts a consistent schedule', function (): void {
    Livewire::actingAs($this->admin)
        ->test(CreateTrip::class)
        ->fillForm(tripFormData($this->existingTrip))
        ->call('create')
        ->assertHasNoFormErrors();

    expect(Trip::query()->where('reference_number', 'TRX-20260725-999')->exists())->toBeTrue();
});
