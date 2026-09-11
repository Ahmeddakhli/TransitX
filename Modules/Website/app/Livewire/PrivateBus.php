<?php

declare(strict_types=1);

namespace Modules\Website\Livewire;

use Illuminate\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Modules\Fleet\Models\VehicleType;
use Modules\Geography\Models\Station;
use Modules\Organization\Models\Tenant;
use Modules\Website\Models\CharterRequest;

#[Layout('website::layouts.public')]
#[Title('Bus365 - Private Bus')]
class PrivateBus extends Component
{
    public string $name = '';

    public string $phone = '';

    public string $vehicleTypeId = '';

    public string $passengerCount = '';

    public string $originStationId = '';

    public string $destinationStationId = '';

    public string $travelDate = '';

    public string $notes = '';

    public bool $submitted = false;

    /** @return array<string, list<string>> */
    protected function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'phone' => ['required', 'string', 'max:20'],
            'vehicleTypeId' => ['nullable', 'string', 'uuid'],
            'passengerCount' => ['required', 'integer', 'min:1', 'max:200'],
            'originStationId' => ['required', 'string', 'uuid'],
            'destinationStationId' => ['required', 'string', 'uuid', 'different:originStationId'],
            'travelDate' => ['required', 'date', 'after_or_equal:today'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }

    public function submit(): void
    {
        $this->validate();

        CharterRequest::create([
            'tenant_id' => $this->resolveTenantId(),
            'name' => $this->name,
            'phone' => $this->phone,
            'vehicle_type_id' => $this->vehicleTypeId ?: null,
            'passenger_count' => (int) $this->passengerCount,
            'origin_station_id' => $this->originStationId,
            'destination_station_id' => $this->destinationStationId,
            'travel_date' => $this->travelDate,
            'notes' => $this->notes ?: null,
            'status' => CharterRequest::STATUS_PENDING,
        ]);

        $this->submitted = true;
        $this->reset(['name', 'phone', 'vehicleTypeId', 'passengerCount', 'originStationId', 'destinationStationId', 'travelDate', 'notes']);
    }

    private function resolveTenantId(): string
    {
        if (app()->bound('currentTenant')) {
            return app('currentTenant')->getKey();
        }

        /** @var Tenant|null $tenant */
        $tenant = Tenant::query()->first();

        return $tenant?->getKey() ?? throw new \RuntimeException('No tenant configured for the public website.');
    }

    public function render(): View
    {
        return view('website::livewire.private-bus', [
            'vehicleTypes' => VehicleType::query()->where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'stations' => Station::query()->orderBy('name')->get(['id', 'name']),
        ]);
    }
}
