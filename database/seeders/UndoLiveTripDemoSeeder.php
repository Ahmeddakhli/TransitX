<?php

declare(strict_types=1);

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Modules\Operations\Models\Trip;

/**
 * Removes everything LiveTripDemoSeeder added: bookings on its trips, then
 * the trips themselves (force-deleted — Trip is soft-deleted, and a plain
 * delete() would leave the reference_number reserved).
 */
class UndoLiveTripDemoSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment('local', 'testing')) {
            $this->command?->error('UndoLiveTripDemoSeeder is local-only. Refusing to run in '.app()->environment().'.');

            return;
        }

        $trips = Trip::withoutGlobalScopes()->where('reference_number', 'like', 'LIVE-DEMO-%')->get();

        foreach ($trips as $trip) {
            DB::table('bookings')->where('trip_id', $trip->id)->delete();
        }

        $count = $trips->count();
        Trip::withoutGlobalScopes()->where('reference_number', 'like', 'LIVE-DEMO-%')->forceDelete();

        $this->command?->info("Removed {$count} live demo trips and their bookings.");
    }
}
