<?php

declare(strict_types=1);

namespace Modules\API\Http\Controllers\V1;

use App\Http\Concerns\ApiResponds;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Modules\Booking\Models\LuggagePolicy;

class LuggagePolicyController extends Controller
{
    use ApiResponds;

    /**
     * Get the active luggage policy for the current tenant.
     */
    public function show(): JsonResponse
    {
        /** @var LuggagePolicy|null $policy */
        $policy = LuggagePolicy::query()
            ->active()
            ->first();

        if ($policy === null) {
            return $this->respondSuccess([
                'luggage_policy' => null,
                'message' => 'No luggage policy configured for this tenant.',
            ]);
        }

        return $this->respondSuccess([
            'luggage_policy' => [
                'free_allowance_kg' => $policy->free_allowance_kg,
                'max_paid_pieces' => $policy->max_paid_pieces,
                'price_per_piece' => $policy->price_per_piece,
                'price_per_piece_formatted' => number_format($policy->price_per_piece / 100, 2),
            ],
        ]);
    }
}
