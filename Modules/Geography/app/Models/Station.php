<?php

declare(strict_types=1);

namespace Modules\Geography\Models;

use App\Models\BaseModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;
use Laravel\Scout\Searchable;

/**
 * @property string $id
 * @property string $city_id
 * @property string $name
 * @property string|null $name_ar
 * @property-read string $display_name
 * @property string $code
 * @property string $type
 * @property string|null $latitude
 * @property string|null $longitude
 * @property string|null $address
 * @property bool $is_active
 * @property int $sort_order
 */
class Station extends BaseModel
{
    use Searchable;
    public const TYPE_TERMINAL = 'terminal';
    public const TYPE_HUB = 'hub';
    public const TYPE_ROADSIDE_STOP = 'roadside_stop';

    protected $fillable = [
        'city_id',
        'name',
        'name_ar',
        'code',
        'type',
        'latitude',
        'longitude',
        'address',
        'is_active',
        'sort_order',
    ];

    /**
     * Keep the spatial column in step with the editable coordinates.
     *
     * `location` is derived from `latitude`/`longitude`, which are what the
     * Filament form and the seeders write. Without this the column is correct
     * exactly once — at backfill — and silently stale from the first time
     * somebody corrects a station's position, which is the worst kind of wrong:
     * the map shows the new pin and proximity search uses the old one.
     *
     * A model event rather than a database trigger, so it applies identically
     * to seeders, Filament, tinker and tests, and lives somewhere a PHP
     * developer will find it.
     */
    protected static function booted(): void
    {
        // Reject impossible coordinates BEFORE the row is written. PostGIS does
        // not reject them: `ST_MakePoint(31, 500)::geography` normalises the
        // point onto the sphere, so a station saved at latitude 500 kept 500 in
        // its `latitude` column and landed at latitude 40 in `location`. The
        // map reads the columns and proximity search reads the point, so the
        // two answered different questions about the same station, silently and
        // for good — the exact divergence syncLocation() exists to prevent.
        //
        // Guarded here rather than in the Filament form alone because seeders,
        // imports, tinker and any future endpoint all bypass the form. The form
        // bounds are still there, to fail politely instead of throwing.
        static::saving(function (self $station): void {
            $station->assertCoordinateIsOnEarth();
        });

        static::saved(function (self $station): void {
            $station->syncLocation();
        });
    }

    /**
     * @throws \InvalidArgumentException when the position is not a real place.
     */
    public function assertCoordinateIsOnEarth(): void
    {
        $latitude = $this->latitude;
        $longitude = $this->longitude;

        // A station with no position yet is ordinary, and stays allowed.
        if ($latitude !== null && ((float) $latitude < -90.0 || (float) $latitude > 90.0)) {
            throw new \InvalidArgumentException(
                "Latitude {$latitude} is outside the range -90 to 90.",
            );
        }

        if ($longitude !== null && ((float) $longitude < -180.0 || (float) $longitude > 180.0)) {
            throw new \InvalidArgumentException(
                "Longitude {$longitude} is outside the range -180 to 180.",
            );
        }
    }

    /**
     * Write `location` from the current latitude/longitude.
     *
     * A no-op when the connection has no PostGIS, so SQLite tests and a
     * Postgres without the extension both save stations normally.
     */
    public function syncLocation(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        if (! $this->wasChanged(['latitude', 'longitude']) && $this->wasRecentlyCreated === false) {
            return;
        }

        try {
            if ($this->latitude === null || $this->longitude === null) {
                DB::table('stations')->where('id', $this->getKey())->update(['location' => null]);

                return;
            }

            DB::statement(
                'UPDATE stations SET location = ST_SetSRID(ST_MakePoint(?, ?), 4326)::geography WHERE id = ?',
                // (longitude, latitude) — ST_MakePoint is (x, y).
                [(float) $this->longitude, (float) $this->latitude, $this->getKey()],
            );
        } catch (\Throwable) {
            // The column does not exist unless the spatial migration ran, and a
            // station must still be savable without it.
        }
    }

    /**
     * The name to show a visitor: Arabic on the Arabic site when there is one.
     * Read-only on purpose — forms and imports keep editing `name` itself.
     *
     * @return \Illuminate\Database\Eloquent\Casts\Attribute<string, never>
     */
    protected function displayName(): \Illuminate\Database\Eloquent\Casts\Attribute
    {
        return \Illuminate\Database\Eloquent\Casts\Attribute::get(
            fn (): string => app()->getLocale() === 'ar' && ($this->name_ar ?? '') !== ''
                ? (string) $this->name_ar
                : (string) $this->name,
        );
    }

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<City, $this>
     */
    public function city(): BelongsTo
    {
        return $this->belongsTo(City::class);
    }

    /**
     * @return array<string, mixed>
     */
    public function toSearchableArray(): array
    {
        $array = $this->toArray();

        $array['city_name'] = $this->city?->name;
        $array['city_name_ar'] = $this->city?->name_ar;

        return $array;
    }
}
