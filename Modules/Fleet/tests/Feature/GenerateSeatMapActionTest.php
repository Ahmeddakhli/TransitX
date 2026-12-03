<?php

declare(strict_types=1);

it('regenerates only seat cells with stable labels and correct multi-column positions', function (): void {
    $fixture = tenantBookingFixture('seat-map-regeneration');
    $vehicle = $fixture['trip']->vehicle;

    $oldSeat = \Modules\Fleet\Models\Seat::query()->create([
        'vehicle_id' => $vehicle->getKey(),
        'label' => 'OLD-1',
        'row_number' => 99,
        'position' => \Modules\Fleet\Models\Seat::POSITION_WINDOW,
        'is_active' => true,
    ]);

    $otherFixture = tenantBookingFixture('seat-map-other-vehicle');
    $otherVehicleSeat = \Modules\Fleet\Models\Seat::query()->create([
        'vehicle_id' => $otherFixture['trip']->vehicle_id,
        'label' => 'KEEP-1',
        'row_number' => 1,
        'position' => \Modules\Fleet\Models\Seat::POSITION_WINDOW,
        'is_active' => true,
    ]);

    $grid = [
        ['deck' => 1, 'row' => 0, 'col' => 0, 'element' => 'seat'],
        ['deck' => 1, 'row' => 0, 'col' => 1, 'element' => 'seat'],
        ['deck' => 1, 'row' => 0, 'col' => 2, 'element' => 'seat'],
        ['deck' => 1, 'row' => 0, 'col' => 3, 'element' => 'aisle'],
        ['deck' => 1, 'row' => 0, 'col' => 4, 'element' => 'seat', 'label' => 'CUSTOM'],
        ['deck' => 1, 'row' => 1, 'col' => 0, 'element' => 'seat'],
        ['deck' => 1, 'row' => 1, 'col' => 1, 'element' => 'seat'],
    ];

    $created = app(\Modules\Fleet\Actions\GenerateSeatMapAction::class)->execute($vehicle, $grid);

    expect($created)->toHaveCount(6)
        ->and($created->pluck('label')->all())->toBe(['1A', '1B', '1C', 'CUSTOM', '2A', '2B'])
        ->and($created->pluck('position')->all())->toBe([
            'window',
            'aisle',
            'middle',
            'window',
            'window',
            'aisle',
        ]);

    expect(\Modules\Fleet\Models\Seat::query()->find($oldSeat->getKey()))->toBeNull()
        ->and(\Modules\Fleet\Models\Seat::query()->find($otherVehicleSeat->getKey()))->not->toBeNull()
        ->and(\Modules\Fleet\Models\Seat::query()->where('vehicle_id', $vehicle->getKey())->count())->toBe(6);
});

it('classifies one-seat, two-seat and three-column layouts without false window assignments', function (): void {
    $fixture = tenantBookingFixture('seat-map-compact-layouts');
    $vehicle = $fixture['trip']->vehicle;
    $action = app(\Modules\Fleet\Actions\GenerateSeatMapAction::class);

    $twoColumn = $action->execute($vehicle, [
        ['deck' => 1, 'row' => 0, 'col' => 0, 'element' => 'seat'],
        ['deck' => 1, 'row' => 0, 'col' => 1, 'element' => 'seat'],
    ]);

    expect($twoColumn->pluck('position')->all())->toBe(['window', 'aisle']);

    $threeColumn = $action->execute($vehicle, [
        ['deck' => 1, 'row' => 0, 'col' => 0, 'element' => 'seat'],
        ['deck' => 1, 'row' => 0, 'col' => 1, 'element' => 'seat'],
        ['deck' => 1, 'row' => 0, 'col' => 2, 'element' => 'seat'],
    ]);

    expect($threeColumn->pluck('position')->all())->toBe(['window', 'aisle', 'aisle']);

    $singleColumn = $action->execute($vehicle, [
        ['deck' => 1, 'row' => 0, 'col' => 0, 'element' => 'seat'],
    ]);

    expect($singleColumn->pluck('position')->all())->toBe(['window'])
        ->and($vehicle->seats()->count())->toBe(1);
});
