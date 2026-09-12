<?php

declare(strict_types=1);

namespace Modules\API\Http\Controllers\V1;

use App\Http\Concerns\ApiResponds;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Geography\Models\Station;

/**
 * Station directory for the mobile origin/destination pickers.
 */
class StationController extends Controller
{
    use ApiResponds;

    /**
     * List active stations, optionally filtered by a search term or city.
     *
     * GET /api/v1/stations?q=cairo&city_id=...
     */
    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'q' => 'nullable|string|max:100',
            'city_id' => 'nullable|string|uuid',
        ]);

        $query = Station::query()
            ->with('city:id,name,name_ar')
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('name');

        if (! empty($validated['city_id'])) {
            $query->where('city_id', $validated['city_id']);
        }

        if (! empty($validated['q'])) {
            $term = '%' . str_replace(['%', '_'], ['\\%', '\\_'], $validated['q']) . '%';
            // whereLike(caseSensitive: false) resolves to ILIKE on PostgreSQL.
            // A plain 'like' is case-insensitive on SQLite but case-sensitive on
            // PostgreSQL, so searching "alex" stopped matching "Alexandria" the
            // moment this ran on the real database.
            $query->where(function ($q) use ($term): void {
                $q->whereLike('name', $term, caseSensitive: false)
                    ->orWhereLike('name_ar', $term, caseSensitive: false)
                    ->orWhereLike('code', $term, caseSensitive: false);
            });
        }

        $stations = $query->limit(50)->get()->map(fn (Station $station): array => [
            'id' => $station->id,
            'name' => $station->name,
            'name_ar' => $station->name_ar,
            'code' => $station->code,
            'type' => $station->type,
            'city' => $station->city !== null
                ? [
                    'id' => $station->city->id,
                    'name' => $station->city->name,
                    'name_ar' => $station->city->name_ar,
                ]
                : null,
        ]);

        return $this->respondSuccess(['stations' => $stations]);
    }
}
