<?php

declare(strict_types=1);

namespace Modules\Sales\Http\Controllers;

use App\Http\Concerns\ApiResponds;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Modules\Identity\Enums\RoleName;
use Modules\Sales\Actions\CreateCounterSaleAction;

/**
 * Counter sales endpoints for branch staff (FR-045). Gated to staff roles —
 * passengers and drivers get 403.
 */
class CounterSaleController extends Controller
{
    use ApiResponds;

    private const array STAFF_ROLES = [
        RoleName::CompanyAdmin,
        RoleName::BranchManager,
        RoleName::Dispatcher,
    ];

    public function __construct(
        private readonly CreateCounterSaleAction $createCounterSale,
    ) {
    }

    /**
     * POST /api/v1/counter/bookings — walk-in or agent sale.
     */
    public function store(Request $request): JsonResponse
    {
        $user = $request->user();

        if ($user === null || ! $this->isCounterStaff($user)) {
            return $this->respondError('Only branch staff may create counter sales.', 403);
        }

        $validated = $request->validate([
            'trip_id' => ['required', 'uuid'],
            'seat_id' => ['required', 'uuid'],
            'pickup_stop_id' => ['required', 'uuid'],
            'dropoff_stop_id' => ['required', 'uuid'],
            'from_stop_sequence' => ['required', 'integer', 'min:0'],
            'to_stop_sequence' => ['required', 'integer', 'gt:from_stop_sequence'],
            'payment_method' => ['required', 'in:cash,card,wallet'],
            'passenger_name' => ['required', 'string', 'max:255'],
            'passenger_phone' => ['required', 'string', 'max:20'],
            'passenger_id' => ['sometimes', 'nullable', 'uuid'],
            'sales_agent_id' => ['sometimes', 'nullable', 'uuid'],
            'coupon_code' => ['sometimes', 'nullable', 'string'],
        ]);

        try {
            $booking = $this->createCounterSale->execute(
                bookedBy: $user->id,
                tripId: $validated['trip_id'],
                seatId: $validated['seat_id'],
                pickupStopId: $validated['pickup_stop_id'],
                dropoffStopId: $validated['dropoff_stop_id'],
                fromStopSequence: (int) $validated['from_stop_sequence'],
                toStopSequence: (int) $validated['to_stop_sequence'],
                paymentMethod: $validated['payment_method'],
                passengerName: $validated['passenger_name'],
                passengerPhone: $validated['passenger_phone'],
                passengerId: $validated['passenger_id'] ?? null,
                salesAgentId: $validated['sales_agent_id'] ?? null,
                couponCode: $validated['coupon_code'] ?? null,
            );
        } catch (InvalidArgumentException $exception) {
            return $this->respondError($exception->getMessage(), 422);
        }

        return $this->respondCreated([
            'booking' => $booking,
            'qr_code' => $booking->qr_code,
        ], 'Counter sale completed');
    }

    /**
     * GET /api/v1/counter/daily-report — sales for a date grouped by seller
     * (employee or agent) with cash totals (Acceptance 5).
     */
    public function dailyReport(Request $request): JsonResponse
    {
        $user = $request->user();

        if ($user === null || (! $this->isCounterStaff($user) && ! $user->hasRole(RoleName::Accountant->value))) {
            return $this->respondError('Only branch staff may view counter reports.', 403);
        }

        $validated = $request->validate([
            'date' => ['sometimes', 'date_format:Y-m-d'],
        ]);

        $date = $validated['date'] ?? now()->toDateString();

        // Raw query builder bypasses model global scopes — constrain to the
        // bound tenant explicitly.
        $tenantId = app('currentTenant')->getKey();

        $rows = DB::table('bookings')
            ->join('users', 'users.id', '=', 'bookings.booked_by')
            ->leftJoin('sales_agents', 'sales_agents.id', '=', 'bookings.sales_agent_id')
            ->where('bookings.tenant_id', $tenantId)
            ->whereNotNull('bookings.booked_by')
            ->whereDate('bookings.created_at', $date)
            ->whereNotIn('bookings.status', ['cancelled', 'refunded'])
            ->groupBy('users.id', 'users.name', 'sales_agents.id', 'sales_agents.name')
            ->orderBy('users.name')
            ->select([
                'users.id as seller_id',
                'users.name as seller_name',
                'sales_agents.id as sales_agent_id',
                'sales_agents.name as sales_agent_name',
                DB::raw('COUNT(*) as bookings_count'),
                DB::raw("SUM(CASE WHEN bookings.payment_method = 'cash' THEN bookings.paid_amount ELSE 0 END) as cash_total"),
                DB::raw("SUM(CASE WHEN bookings.payment_method = 'card' THEN bookings.paid_amount ELSE 0 END) as card_total"),
                DB::raw("SUM(CASE WHEN bookings.payment_method = 'wallet' THEN bookings.paid_amount ELSE 0 END) as wallet_total"),
                DB::raw('SUM(bookings.paid_amount) as total'),
            ])
            ->get();

        return $this->respondSuccess([
            'date' => $date,
            'sellers' => $rows,
            'grand_total' => (int) $rows->sum('total'),
        ]);
    }

    private function isCounterStaff(User $user): bool
    {
        foreach (self::STAFF_ROLES as $role) {
            if ($user->hasRole($role->value)) {
                return true;
            }
        }

        return false;
    }
}
