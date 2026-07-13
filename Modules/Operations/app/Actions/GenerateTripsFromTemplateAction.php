<?php

declare(strict_types=1);

namespace Modules\Operations\Actions;

use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Modules\Operations\Enums\TripStatus;
use Modules\Operations\Models\Route;
use Modules\Operations\Models\Trip;
use Modules\Operations\Models\TripStop;
use Modules\Operations\Models\TripTemplate;

class GenerateTripsFromTemplateAction
{
    /**
     * Materialises Trip records for all matching dates within a date range
     * based on a recurring TripTemplate (FR-019).
     *
     * For each date where the day-of-week matches the template's
     * `days_of_week`, a Trip is created with RouteStops materialised as
     * TripStops using time offsets. Generated trips reference the template
     * via `trip_template_id`.
     *
     * @param string $tenantId   The owning tenant.
     * @param string $branchId   The branch scope.
     * @param string $templateId The TripTemplate to generate from.
     * @param string $dateFrom   Start date (inclusive), Y-m-d format.
     * @param string $dateTo     End date (inclusive), Y-m-d format.
     *
     * @return Collection<int, Trip> The newly created trips.
     *
     * @throws InvalidArgumentException When the template is not found,
     *         inactive, or has no route stops.
     */
    public function execute(
        string $tenantId,
        string $branchId,
        string $templateId,
        string $dateFrom,
        string $dateTo,
    ): Collection {
        return DB::transaction(function () use (
            $tenantId,
            $branchId,
            $templateId,
            $dateFrom,
            $dateTo,
        ): Collection {
            // ── Load template ────────────────────────────────────────
            $template = TripTemplate::query()
                ->where('tenant_id', $tenantId)
                ->where('id', $templateId)
                ->firstOrFail();

            if (! $template->is_active) {
                throw new InvalidArgumentException(
                    'Trip template is inactive and cannot generate trips.',
                );
            }

            // ── Load route stops ─────────────────────────────────────
            $route = Route::query()
                ->where('tenant_id', $tenantId)
                ->where('id', $template->route_id)
                ->firstOrFail();

            $routeStops = $route->routeStops()->get();

            if ($routeStops->isEmpty()) {
                throw new InvalidArgumentException(
                    'Route has no stops; trips cannot be generated from this template.',
                );
            }

            // ── Iterate over date range ──────────────────────────────
            $start = Carbon::parse($dateFrom);
            $end = Carbon::parse($dateTo);
            $created = [];

            for ($date = $start->copy(); $date->lte($end); $date->addDay()) {
                $dayOfWeek = (int) $date->format('w'); // 0=Sunday, 6=Saturday

                if (! in_array($dayOfWeek, $template->days_of_week, true)) {
                    continue;
                }

                // ── Build departure / arrival timestamps ─────────────
                $departureTime = Carbon::parse($template->departure_time);
                $scheduledDeparture = $date->copy()->setTime(
                    (int) $departureTime->format('H'),
                    (int) $departureTime->format('i'),
                    (int) $departureTime->format('s'),
                );

                $lastOffset = $routeStops->last()->time_offset_minutes;
                $scheduledArrival = $scheduledDeparture->copy()->addMinutes($lastOffset);

                // ── Generate reference number ────────────────────────
                $datePart = $date->format('Ymd');
                $seq = (int) Trip::query()
                    ->where('tenant_id', $tenantId)
                    ->whereDate('departure_date', $date->format('Y-m-d'))
                    ->count();
                $referenceNumber = sprintf('TRX-%s-%03d', $datePart, $seq + 1);

                // ── Create trip ──────────────────────────────────────
                $trip = Trip::query()->create([
                    'tenant_id' => $tenantId,
                    'branch_id' => $branchId,
                    'route_id' => $template->route_id,
                    'vehicle_id' => $template->vehicle_id,
                    'driver_id' => $template->driver_id,
                    'reference_number' => $referenceNumber,
                    'departure_date' => $date->format('Y-m-d'),
                    'scheduled_departure' => $scheduledDeparture,
                    'scheduled_arrival' => $scheduledArrival,
                    'status' => TripStatus::Scheduled,
                    'trip_template_id' => $template->id,
                ]);

                // ── Materialise TripStops from RouteStops ────────────
                foreach ($routeStops as $routeStop) {
                    $stopDeparture = $scheduledDeparture->copy()
                        ->addMinutes($routeStop->time_offset_minutes);

                    $nextStop = $routeStops->first(
                        fn ($rs): bool => $rs->sequence_order > $routeStop->sequence_order,
                    );

                    if ($nextStop !== null) {
                        $stopArrival = $scheduledDeparture->copy()
                            ->addMinutes($nextStop->time_offset_minutes);
                    } else {
                        $stopArrival = $stopDeparture;
                    }

                    TripStop::query()->create([
                        'trip_id' => $trip->id,
                        'station_id' => $routeStop->station_id,
                        'sequence_order' => $routeStop->sequence_order,
                        'scheduled_arrival' => $stopArrival,
                        'scheduled_departure' => $stopDeparture,
                        'pickup_allowed' => $routeStop->pickup_allowed,
                        'dropoff_allowed' => $routeStop->dropoff_allowed,
                    ]);
                }

                $created[] = $trip;
            }

            // Eager-load tripStops for all created trips
            if ($created !== []) {
                $tripIds = array_map(fn (Trip $t): string => $t->id, $created);
                Trip::query()->whereIn('id', $tripIds)->get()->load('tripStops');
            }

            return collect($created);
        });
    }
}
