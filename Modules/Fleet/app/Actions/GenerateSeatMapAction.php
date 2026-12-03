<?php

declare(strict_types=1);

namespace Modules\Fleet\Actions;

use Illuminate\Support\Collection;
use Modules\Fleet\Models\Seat;
use Modules\Fleet\Models\Vehicle;

/**
 * Materializes Seat rows from a vehicle's seat-layout grid (A-006, FR-053).
 *
 * Reads the grid's cells, filters for `element === 'seat'`, and creates
 * (or replaces) Seat records on the vehicle. Each seat is assigned a label
 * and a position (window / aisle / middle) derived from its column index.
 *
 * @see specs/001-transitx-platform-specification/data-model.md — SeatLayout grid
 */
class GenerateSeatMapAction
{
    /**
     * @param  array<int, array{deck: int, row: int, col: int, element: string, label?: string}>  $grid
     * @return Collection<int, Seat>
     */
    public function execute(Vehicle $vehicle, array $grid): Collection
    {
        // Delete existing seats for this vehicle (regeneration).
        $vehicle->seats()->delete();

        // Filter to seat cells only.
        $seatCells = array_filter(
            $grid,
            static fn (array $cell): bool => $cell['element'] === 'seat',
        );

        // Determine max column per (deck, row) for position computation.
        $maxColPerRow = [];
        foreach ($seatCells as $cell) {
            $key = $cell['deck'] . '-' . $cell['row'];
            if (! isset($maxColPerRow[$key]) || $cell['col'] > $maxColPerRow[$key]) {
                $maxColPerRow[$key] = $cell['col'];
            }
        }

        $seats = collect();

        foreach ($seatCells as $cell) {
            $rowKey = $cell['deck'] . '-' . $cell['row'];
            $maxCol = $maxColPerRow[$rowKey] ?? 0;

            $seats->push(
                $vehicle->seats()->create([
                    'label' => $cell['label'] ?? $this->generateLabel($cell),
                    'row_number' => $cell['row'],
                    'position' => $this->determinePosition($cell['col'], $maxCol),
                    'is_active' => true,
                ]),
            );
        }

        return $seats;
    }

    /**
     * Derive seat position from its column index within the row.
     *
     *  - Column 0 or maxCol       → window
     *  - Column 1 or maxCol − 1   → aisle
     *  - Anything in between       → middle
     */
    private function determinePosition(int $col, int $maxCol): string
    {
        if ($col === 0) {
            return Seat::POSITION_WINDOW;
        }

        if ($maxCol >= 3 && $col === $maxCol) {
            return Seat::POSITION_WINDOW;
        }

        if ($maxCol >= 3 && ($col === 1 || $col === $maxCol - 1)) {
            return Seat::POSITION_AISLE;
        }

        // Single-column or two-column layout: remaining seats are aisle.
        if ($maxCol < 3) {
            return Seat::POSITION_AISLE;
        }

        return Seat::POSITION_MIDDLE;
    }

    /**
     * Auto-generate a label when the grid cell does not carry one.
     * Format: "{row}{column-letter}" e.g. row 3, col 1 → "3B".
     *
     * @param  array{deck: int, row: int, col: int, element: string, label?: string}  $cell
     */
    private function generateLabel(array $cell): string
    {
        return (string) ($cell['row'] + 1) . chr(ord('A') + $cell['col']);
    }
}
