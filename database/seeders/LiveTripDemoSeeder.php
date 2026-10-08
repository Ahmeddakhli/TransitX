<?php

declare(strict_types=1);

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Modules\Booking\Actions\CreateBookingAction;
use Modules\Booking\Services\TripLocationService;
use Modules\Operations\Actions\ScheduleTripAction;
use Modules\Operations\Enums\TripStatus;
use Modules\Operations\Models\Trip;
use Modules\Sales\Actions\CreateCounterSaleAction;

/**
 * Bulk test data for manual review: extra bookings on every Demo Transport Co
 * trip, plus a few trips forced to in_progress with a live driver position
 * cached, so /tracking/{trip} shows a moving bus immediately.
 *
 * Tagged with 'LIVE-DEMO-' trip reference prefix so it's trivial to undo —
 * see the delete command printed at the end of run().
 */
class LiveTripDemoSeeder extends Seeder
{
    private const REF_PREFIX = 'LIVE-DEMO-';

    public function run(): void
    {
        if (! app()->environment('local', 'testing')) {
            $this->command?->error('LiveTripDemoSeeder is local-only. Refusing to run in '.app()->environment().'.');

            return;
        }

        $tenant = DB::table('tenants')->where('slug', 'demo-transport-co')->first();
        if (! $tenant) {
            $this->command?->error('Demo Transport Co not found — run the main seeders first.');
            return;
        }

        $branch = DB::table('branches')->where('tenant_id', $tenant->id)->first();
        // Counter sales are recorded against the staff member who made them.
        $counterUserId = (string) DB::table('employees')->where('tenant_id', $tenant->id)->value('user_id');
        $routes = DB::table('routes')->where('tenant_id', $tenant->id)->get();
        $vehicles = DB::table('vehicles')->where('tenant_id', $tenant->id)->get();
        $drivers = DB::table('drivers')->where('tenant_id', $tenant->id)->get();
        $passengerIds = DB::table('passengers')->where('tenant_id', $tenant->id)->pluck('id')->all();

        if ($routes->isEmpty() || $vehicles->isEmpty() || $drivers->isEmpty() || $passengerIds === []) {
            $this->command?->error('Demo Transport Co is missing routes/vehicles/drivers/passengers.');
            return;
        }

        // ── A few trips forced in_progress, each with a cached live position ──
        $liveTrips = [];
        foreach ($vehicles as $i => $vehicle) {
            $route = $routes[$i % $routes->count()];
            $driver = $drivers[$i % $drivers->count()];

            $trip = (new ScheduleTripAction())->execute(
                tenantId: $tenant->id,
                branchId: $branch->id,
                routeId: $route->id,
                vehicleId: $vehicle->id,
                driverId: $driver->id,
                departureDate: now()->toDateString(),
                scheduledDeparture: now()->subMinutes(30)->toDateTimeString(),
            );

            Trip::withoutGlobalScopes()->whereKey($trip->id)->update([
                'reference_number' => self::REF_PREFIX.($i + 1),
                'status' => TripStatus::InProgress->value,
                'actual_departure' => now()->subMinutes(30),
            ]);

            // Driver position: ~40% of the way from origin to destination.
            $origin = DB::table('stations')->find($route->origin_station_id);
            $dest = DB::table('stations')->find($route->destination_station_id);
            $t = 0.4;
            $lat = $origin->latitude + ($dest->latitude - $origin->latitude) * $t;
            $lng = $origin->longitude + ($dest->longitude - $origin->longitude) * $t;

            app(TripLocationService::class)->storeDriverLocation(
                tripId: $trip->id,
                latitude: (float) $lat,
                longitude: (float) $lng,
                driverName: $driver->name,
            );

            $liveTrips[] = $trip->id;
            $this->command?->info('Live trip '.($i + 1).": /tracking/{$trip->id} (driver at {$lat},{$lng})");
        }

        // ── Bulk bookings: fill half the seats on each live trip only, so
        //    the undo command below removes everything this seeder added. ──
        $booked = 0;

        foreach (Trip::withoutGlobalScopes()->whereIn('id', $liveTrips)->get() as $trip) {
            $takenSeatIds = DB::table('bookings')
                ->where('trip_id', $trip->id)
                ->whereNotIn('status', ['cancelled', 'refunded'])
                ->pluck('seat_id')->all();

            $freeSeats = DB::table('seats')
                ->where('vehicle_id', $trip->vehicle_id)
                ->whereNotIn('id', $takenSeatIds ?: ['-'])
                ->inRandomOrder()
                ->limit((int) ceil(DB::table('seats')->where('vehicle_id', $trip->vehicle_id)->count() / 2))
                ->get();

            $stops = DB::table('trip_stops')->where('trip_id', $trip->id)->orderBy('sequence_order')->get();
            if ($stops->count() < 2) {
                continue;
            }
            $first = $stops->first();
            $last = $stops->last();

            foreach ($freeSeats as $n => $seat) {
                $passengerId = $passengerIds[array_rand($passengerIds)];
                $stopArgs = [
                    'tripId' => $trip->id,
                    'seatId' => $seat->id,
                    'pickupStopId' => $first->id,
                    'dropoffStopId' => $last->id,
                    'fromStopSequence' => (int) $first->sequence_order,
                    'toStopSequence' => (int) $last->sequence_order,
                ];

                // Real payment paths only, so every figure the driver and the
                // reports show is one the application could actually produce:
                // three in four paid in cash at the counter (confirmed), one in
                // four left as pay-on-boarding (pending) for the driver to
                // collect when scanning.
                if ($n % 4 === 3) {
                    app(CreateBookingAction::class)->execute(...$stopArgs, passengerId: $passengerId, paymentMethod: 'pay_later');
                } else {
                    $user = DB::table('passengers')->join('users', 'users.id', '=', 'passengers.user_id')
                        ->where('passengers.id', $passengerId)->first(['users.name', 'users.phone']);

                    app(CreateCounterSaleAction::class)->execute(
                        ...$stopArgs,
                        bookedBy: $counterUserId,
                        paymentMethod: 'cash',
                        passengerName: (string) ($user->name ?? 'Passenger'),
                        passengerPhone: (string) ($user->phone ?? '+201000000000'),
                        passengerId: $passengerId,
                    );
                }
                $booked++;
            }
        }

        $this->command?->info("Added {$booked} bookings across ".count($liveTrips)." live trips.");
        $this->command?->info('To undo, run: php artisan db:seed --class="Database\\Seeders\\UndoLiveTripDemoSeeder"');
    }
}
