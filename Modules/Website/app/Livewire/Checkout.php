<?php

declare(strict_types=1);

namespace Modules\Website\Livewire;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Modules\Booking\Actions\CreateBookingAction;
use Modules\Booking\Actions\CreateHoldAction;
use Modules\Booking\Actions\GroupBookingAction;
use Modules\Booking\Models\Passenger;
use Modules\Booking\Models\SeatHold;
use Modules\Booking\Services\BookingReceiptCapability;
use Modules\Operations\Models\Trip;
use Modules\Operations\Models\TripStop;

#[Layout('website::layouts.public')]
class Checkout extends Component
{
    public string $tripId;

    /** @var array<int, string> */
    public array $seatIds = [];

    /** @var array<string, string> */
    public array $seatGenders = [];

    public string $pickupStopId = '';

    public string $dropoffStopId = '';

    public int $fromSequence = 0;

    public int $toSequence = 0;

    // Passenger info
    public string $firstName = '';

    public string $lastName = '';

    public string $email = '';

    public string $phone = '';

    // Payment
    public string $paymentMethod = 'operator_cash';

    // Fare info
    public int $fareAmount = 0;

    public int $perSeatFare = 0;

    public string $tenantId = '';

    // Coupon
    public string $couponCode = '';

    public bool $couponApplied = false;

    public int $discountAmount = 0;

    /**
     * Tax the booking will add on top of the post-discount fare.
     *
     * Quoted here because CreateBookingAction charges it; showing a total that
     * excludes it would mean the customer is debited more than the page said.
     */
    public int $taxAmount = 0;

    public string $couponMessage = '';

    // ─── Return leg (combined round-trip) ────────────────────────
    public bool $hasReturn = false;

    public string $returnTripId = '';

    /** @var array<int, string> */
    public array $returnSeatIds = [];

    /** @var array<string, string> */
    public array $returnSeatGenders = [];

    public string $returnPickupStopId = '';

    public string $returnDropoffStopId = '';

    public int $returnFromSequence = 0;

    public int $returnToSequence = 0;

    /** @var array<int, array<string, mixed>> */
    public array $returnSeats = [];

    /** @var array<string, mixed> */
    public array $returnTripData = [];

    public int $returnFareAmount = 0;

    public int $roundTripDiscountPercent = 0;

    public int $roundTripDiscount = 0;

    /** @var array<string, mixed> */
    public array $tripData = [];

    /** @var array<int, array<string, mixed>> */
    public array $seats = [];

    /** @var array<string, mixed> */
    public array $pickupStop = [];

    /** @var array<string, mixed> */
    public array $dropoffStop = [];

    public bool $submitted = false;

    public string $errorMessage = '';

    /**
     * IDs of the seat holds placed for this checkout session.
     *
     * The page told passengers their seat was "held until the cutoff" and no
     * hold was ever created — `CreateHoldAction` had no caller anywhere in the
     * application. Two people could fill in this form for the same seat and
     * the second only found out at the end.
     *
     * @var list<string>
     */
    public array $holdIds = [];

    /**
     * When the holds lapse, so the page can show a real countdown rather than
     * a vague reassurance.
     */
    public ?string $holdExpiresAt = null;

    /** @return array<string, list<string>> */
    protected function rules(): array
    {
        return [
            'firstName' => ['required', 'string', 'max:255'],
            'lastName' => ['required', 'string', 'max:255'],
            // Required for a guest: it's the only identity submit() has to
            // find-or-create their account by, and users.email is a unique,
            // non-nullable column — two guests both leaving it blank would
            // collide on that constraint. A signed-in passenger already has
            // an account (submit() uses auth()->user() directly, below), so
            // asking them for it again is unnecessary.
            'email' => auth()->check() ? ['nullable', 'email', 'max:255'] : ['required', 'email', 'max:255'],
            'phone' => ['required', 'string', 'max:20'],
            // Only methods that actually settle. "card" is deliberately absent
            // until online card checkout is routed through PaymentGatewayManager:
            // CreateBookingAction cannot charge a card, so accepting it here
            // produced confirmed bookings that were never paid for.
            'paymentMethod' => ['required', 'in:operator_cash'],
        ];
    }

    public function mount(string $trip, Request $request): void
    {
        abort_unless(Str::isUuid($trip), 404);

        $this->tripId = $trip;
        $this->pickupStopId = $request->query('pickup', '');
        $this->dropoffStopId = $request->query('dropoff', '');
        $this->fromSequence = (int) $request->query('from', '0');
        $this->toSequence = (int) $request->query('to', '0');

        // Parse comma-separated seat IDs
        $seatParam = $request->query('seat', '');
        $this->seatIds = array_values(array_filter(
            array_map('trim', explode(',', $seatParam)),
            fn (string $id): bool => Str::isUuid($id),
        ));

        // Parse genders param: seatId:gender,seatId:gender,...
        $gendersParam = $request->query('genders', '');
        if ($gendersParam !== '') {
            foreach (explode(',', $gendersParam) as $genderEntry) {
                $parts = explode(':', $genderEntry);
                if (count($parts) === 2) {
                    $this->seatGenders[trim($parts[0])] = trim($parts[1]);
                }
            }
        }

        $tripModel = Trip::query()->marketplacePublishable()
            ->with(['route', 'vehicle.seats'])
            ->findOrFail($this->tripId);

        $this->tripData = [
            'id' => $tripModel->id,
            'route_name' => $tripModel->route->name ?? '',
            'scheduled_departure' => $tripModel->scheduled_departure->format('Y-m-d H:i'),
            'scheduled_arrival' => $tripModel->scheduled_arrival->format('Y-m-d H:i'),
        ];

        // Query-string stop IDs are untrusted. Reject malformed UUIDs before
        // they reach PostgreSQL's UUID columns, then bind both stops to this trip.
        if (! Str::isUuid($this->pickupStopId)
            || ! Str::isUuid($this->dropoffStopId)
            || $this->fromSequence < 1
            || $this->toSequence <= $this->fromSequence) {
            $this->redirect(route('website.booking.seats', [
                'locale' => app()->getLocale(),
                'trip' => $this->tripId,
            ]));

            return;
        }

        // Require active stations and enforce each stop's boarding role.
        $pickupStopModel = TripStop::query()
            ->where('trip_id', $tripModel->id)
            ->whereKey($this->pickupStopId)
            ->where('sequence_order', $this->fromSequence)
            ->where('pickup_allowed', true)
            ->whereHas('station', fn ($query) => $query->where('is_active', true))
            ->with('station')
            ->first();

        $dropoffStopModel = TripStop::query()
            ->where('trip_id', $tripModel->id)
            ->whereKey($this->dropoffStopId)
            ->where('sequence_order', $this->toSequence)
            ->where('dropoff_allowed', true)
            ->whereHas('station', fn ($query) => $query->where('is_active', true))
            ->with('station')
            ->first();

        if ($pickupStopModel === null
            || $dropoffStopModel === null
            || $this->toSequence <= $this->fromSequence) {
            $this->redirect(route('website.booking.seats', [
                'locale' => app()->getLocale(),
                'trip' => $this->tripId,
            ]));

            return;
        }

        $this->pickupStop = $pickupStopModel->toArray();
        $this->dropoffStop = $dropoffStopModel->toArray();

        // Load all selected seats
        $this->seats = [];
        foreach ($this->seatIds as $sid) {
            $seatModel = $tripModel->vehicle?->seats()->find($sid);
            if ($seatModel !== null) {
                $this->seats[] = $seatModel->toArray();
            }
        }

        // No valid seats selected (e.g. the checkout URL was opened directly
        // without seat params) — send the user back to pick seats instead of
        // rendering a broken checkout with an "Unknown" placeholder seat.
        if (empty($this->seats)) {
            $this->redirect(route('website.booking.seats', [
                'locale' => app()->getLocale(),
                'trip' => $this->tripId,
            ]));

            return;
        }

        // Fare is calculated from route segment data (per seat)
        $originRouteStop = \Modules\Operations\Models\RouteStop::query()
            ->where('route_id', $tripModel->route_id)
            ->where('sequence_order', $this->fromSequence)
            ->first();

        $destinationRouteStop = \Modules\Operations\Models\RouteStop::query()
            ->where('route_id', $tripModel->route_id)
            ->where('sequence_order', $this->toSequence)
            ->first();

        $perSeatFare = ($originRouteStop && $destinationRouteStop)
            ? ($destinationRouteStop->fare_from_origin - $originRouteStop->fare_from_origin)
            : 0;

        $this->perSeatFare = $perSeatFare;
        $this->fareAmount = $perSeatFare * count($this->seats);
        $this->tenantId = (string) $tripModel->tenant_id;
        $this->refreshTax();

        // ── Combined round-trip: load the return leg if provided ────
        $returnTrip = $request->query('r_trip', '');
        if (is_string($returnTrip) && $returnTrip !== '') {
            $this->loadReturnLeg($request, $returnTrip);
        }

        $this->placeHolds();
    }

    /**
     * Reserve every selected seat for the duration of checkout.
     *
     * Without this the funnel had no reservation step at all: the seat map
     * showed a seat free, the passenger spent two minutes entering details,
     * and `CreateBookingAction` rejected the booking at the very end because
     * somebody else had finished first. Correctness was never at risk — the
     * row lock guarantees exactly one winner, proven at 100 concurrent
     * processes — but the loser found out at the worst possible moment, and
     * the page had already promised them the seat was held.
     *
     * A hold that cannot be placed means somebody else is mid-checkout for
     * that seat. Saying so now, on the seat map where another seat can be
     * picked, is the whole point.
     */
    private function placeHolds(): void
    {
        $createHold = app(CreateHoldAction::class);
        $heldBy = $this->holdOwner();
        $placed = [];
        $expiresAt = null;

        $legs = [[$this->tripId, $this->seatIds, $this->fromSequence, $this->toSequence]];

        if ($this->returnTripId !== '') {
            $legs[] = [$this->returnTripId, $this->returnSeatIds, $this->returnFromSequence, $this->returnToSequence];
        }

        try {
            foreach ($legs as [$tripId, $seatIds, $from, $to]) {
                foreach ($seatIds as $seatId) {
                    $hold = $createHold->execute(
                        tripId: $tripId,
                        seatId: $seatId,
                        fromStopSequence: $from,
                        toStopSequence: $to,
                        heldBy: $heldBy,
                    );

                    $placed[] = (string) $hold->id;

                    if ($expiresAt === null || $hold->expires_at->lt($expiresAt)) {
                        $expiresAt = $hold->expires_at;
                    }
                }
            }
        } catch (\Throwable $e) {
            // Roll back the partial reservation: holding two seats of a
            // three-seat selection helps nobody and blocks them for ten
            // minutes.
            $this->releaseHolds($placed);

            $this->redirect(route('website.booking.seats', [
                'locale' => app()->getLocale(),
                'trip' => $this->tripId,
                'taken' => 1,
            ]));

            return;
        }

        $this->holdIds = $placed;
        $this->holdExpiresAt = $expiresAt?->toIso8601String();
    }

    /**
     * Who the hold belongs to.
     *
     * The session id rather than the user id, because most passengers reach
     * checkout without signing in and a hold has to be attributable either
     * way.
     */
    private function holdOwner(): string
    {
        return 'session:' . session()->getId();
    }

    /**
     * Release the holds this checkout placed.
     *
     * Called once a booking commits, because the booking row blocks the seat
     * from then on and leaving the hold would double-block it for the rest of
     * the TTL.
     *
     * @param list<string>|null $ids
     */
    private function releaseHolds(?array $ids = null): void
    {
        $ids ??= $this->holdIds;

        if ($ids === []) {
            return;
        }

        SeatHold::query()->whereIn('id', $ids)->delete();

        if ($ids === $this->holdIds) {
            $this->holdIds = [];
        }
    }

    /**
     * Load the return leg for a combined round-trip checkout and compute
     * its fare and the return-leg round-trip discount.
     */
    private function loadReturnLeg(Request $request, string $returnTripId): void
    {
        abort_unless(Str::isUuid($returnTripId), 404);

        $this->returnTripId = $returnTripId;
        $this->returnPickupStopId = (string) $request->query('r_pickup', '');
        $this->returnDropoffStopId = (string) $request->query('r_dropoff', '');
        $this->returnFromSequence = (int) $request->query('r_from', '0');
        $this->returnToSequence = (int) $request->query('r_to', '0');

        $seatParam = (string) $request->query('r_seat', '');
        $this->returnSeatIds = array_values(array_filter(
            array_map('trim', explode(',', $seatParam)),
            fn (string $id): bool => Str::isUuid($id),
        ));

        $gendersParam = (string) $request->query('r_genders', '');
        if ($gendersParam !== '') {
            foreach (explode(',', $gendersParam) as $genderEntry) {
                $parts = explode(':', $genderEntry);
                if (count($parts) === 2) {
                    $this->returnSeatGenders[trim($parts[0])] = trim($parts[1]);
                }
            }
        }

        $returnTripModel = Trip::query()->marketplacePublishable()
            ->with(['route', 'vehicle.seats', 'tripStops.station'])
            ->find($returnTripId);

        if ($returnTripModel === null || empty($this->returnSeatIds)) {
            return;
        }

        $returnPickup = $returnTripModel->tripStops->firstWhere('id', $this->returnPickupStopId);
        $returnDropoff = $returnTripModel->tripStops->firstWhere('id', $this->returnDropoffStopId);

        abort_unless(
            $returnPickup !== null
                && $returnDropoff !== null
                && $returnPickup->sequence_order === $this->returnFromSequence
                && $returnDropoff->sequence_order === $this->returnToSequence
                && $this->returnToSequence > $this->returnFromSequence
                && $returnPickup->pickup_allowed
                && $returnDropoff->dropoff_allowed
                && $returnPickup->station?->is_active
                && $returnDropoff->station?->is_active,
            404,
        );

        $this->returnTripData = [
            'id' => $returnTripModel->id,
            'route_name' => $returnTripModel->route->name ?? '',
            'scheduled_departure' => $returnTripModel->scheduled_departure->format('Y-m-d H:i'),
            'scheduled_arrival' => $returnTripModel->scheduled_arrival->format('Y-m-d H:i'),
        ];

        $vehicle = $returnTripModel->vehicle;
        foreach ($this->returnSeatIds as $sid) {
            $seatModel = $vehicle !== null ? $vehicle->seats()->find($sid) : null;
            if ($seatModel !== null) {
                $this->returnSeats[] = $seatModel->toArray();
            }
        }

        $origin = \Modules\Operations\Models\RouteStop::query()
            ->where('route_id', $returnTripModel->route_id)
            ->where('sequence_order', $this->returnFromSequence)
            ->first();
        $destination = \Modules\Operations\Models\RouteStop::query()
            ->where('route_id', $returnTripModel->route_id)
            ->where('sequence_order', $this->returnToSequence)
            ->first();

        $returnPerSeat = ($origin && $destination)
            ? ($destination->fare_from_origin - $origin->fare_from_origin)
            : 0;

        $this->returnFareAmount = $returnPerSeat * count($this->returnSeats);
        $this->roundTripDiscountPercent = (int) ($returnTripModel->route->round_trip_discount_percent ?? 0);
        $this->roundTripDiscount = (int) round($this->returnFareAmount * $this->roundTripDiscountPercent / 100);
        $this->refreshTax();
        $this->hasReturn = count($this->returnSeats) > 0;
    }

    /**
     * Validate the entered coupon and preview the discount without redeeming it.
     * The actual redemption happens atomically at booking time.
     */
    public function applyCoupon(): void
    {
        $this->couponApplied = false;
        $this->discountAmount = 0;
        $this->refreshTax();
        $this->couponMessage = '';

        $code = trim($this->couponCode);

        if ($code === '') {
            $this->couponMessage = __('Please enter a coupon code.');

            return;
        }

        /** @var \Modules\Finance\Models\Coupon|null $coupon */
        $coupon = \Modules\Finance\Models\Coupon::query()
            ->where('tenant_id', $this->tenantId)
            ->where('code', $code)
            ->valid()
            ->first();

        if ($coupon === null) {
            $this->couponMessage = __('This coupon is invalid, expired, or no longer available.');

            return;
        }

        // The coupon is redeemed once against a single seat's fare (see submit()).
        $basis = $this->perSeatFare;

        if ($coupon->min_order_amount > 0 && $basis < $coupon->min_order_amount) {
            $this->couponMessage = __('This coupon requires a higher fare to apply.');

            return;
        }

        $discount = $coupon->type === \Modules\Finance\Enums\CouponType::Fixed
            ? $coupon->value
            : (int) round($basis * $coupon->value / 10000);

        if ($coupon->max_discount > 0 && $discount > $coupon->max_discount) {
            $discount = $coupon->max_discount;
        }

        $discount = min($discount, $basis);

        $this->discountAmount = $discount;
        $this->refreshTax();
        $this->couponApplied = true;
        $this->couponMessage = __('Coupon applied.');
    }

    public function removeCoupon(): void
    {
        $this->couponCode = '';
        $this->couponApplied = false;
        $this->discountAmount = 0;
        $this->refreshTax();
        $this->couponMessage = '';
    }

    public function submit(CreateBookingAction $createBooking, GroupBookingAction $groupBooking): void
    {
        $this->validate();

        $this->errorMessage = '';
        $this->submitted = false;

        try {
            DB::beginTransaction();

            $tripModel = Trip::query()->marketplacePublishable()
                ->with(['route', 'vehicle'])
                ->findOrFail($this->tripId);

            // A signed-in passenger already has an account — use it directly,
            // rather than matching/creating one by the (now optional) email,
            // which would otherwise silently fork their booking onto a second,
            // disconnected account.
            $user = auth()->user() ?? User::firstOrCreate(
                ['email' => $this->email],
                [
                    'name' => "{$this->firstName} {$this->lastName}",
                    'password' => bcrypt(str()->random(32)),
                ]
            );

            // Find or create passenger (need tenant_id from the trip)
            $passenger = Passenger::firstOrCreate(
                ['user_id' => $user->id],
                [
                    'tenant_id' => $tripModel->tenant_id,
                    'national_id' => null,
                    'date_of_birth' => null,
                    'gender' => null,
                ]
            );

            // ── Combined round-trip: book both legs under one shared
            //    group reference in a single transaction; the return leg
            //    carries the round-trip discount. ─────────────────────
            if ($this->hasReturn) {
                $groupRef = sprintf(
                    'RT-%s-%s',
                    now()->format('Ymd'),
                    strtoupper(substr(bin2hex(random_bytes(3)), 0, 4)),
                );
                $couponCode = $this->couponApplied && $this->couponCode !== '' ? $this->couponCode : null;

                $firstBooking = null;
                foreach ($this->seatIds as $i => $sid) {
                    $b = $createBooking->execute(
                        tripId: $this->tripId,
                        passengerId: $passenger->id,
                        seatId: $sid,
                        pickupStopId: $this->pickupStopId,
                        dropoffStopId: $this->dropoffStopId,
                        fromStopSequence: $this->fromSequence,
                        toStopSequence: $this->toSequence,
                        paymentMethod: $this->paymentMethod,
                        currency: 'EGP',
                        groupReference: $groupRef,
                        couponCode: $i === 0 ? $couponCode : null,
                    );
                    $firstBooking ??= $b;
                }

                foreach ($this->returnSeatIds as $sid) {
                    $createBooking->execute(
                        tripId: $this->returnTripId,
                        passengerId: $passenger->id,
                        seatId: $sid,
                        pickupStopId: $this->returnPickupStopId,
                        dropoffStopId: $this->returnDropoffStopId,
                        fromStopSequence: $this->returnFromSequence,
                        toStopSequence: $this->returnToSequence,
                        paymentMethod: $this->paymentMethod,
                        currency: 'EGP',
                        groupReference: $groupRef,
                        roundTripDiscountPercent: $this->roundTripDiscountPercent,
                    );
                }

                DB::commit();

                // The booking row blocks the seat from here on.
                $this->releaseHolds();

                if ($firstBooking !== null) {
                    $receiptToken = app(BookingReceiptCapability::class)->issue($firstBooking);

                    $this->redirect(route('website.booking.confirmation', [
                        'locale' => app()->getLocale(),
                        'bookingId' => $firstBooking->id,
                        'token' => $receiptToken,
                    ]), navigate: true);
                }

                return;
            }

            // Handle multiple seats via GroupBookingAction
            if (count($this->seatIds) > 1) {
                $seatsData = [];
                foreach ($this->seatIds as $sid) {
                    $seatsData[] = [
                        'passenger_id' => $passenger->id,
                        'seat_id' => $sid,
                        'pickup_stop_id' => $this->pickupStopId,
                        'dropoff_stop_id' => $this->dropoffStopId,
                        'from_stop_sequence' => $this->fromSequence,
                        'to_stop_sequence' => $this->toSequence,
                        'payment_method' => $this->paymentMethod,
                        'currency' => 'EGP',
                    ];
                }

                $bookings = $groupBooking->execute(
                    tripId: $this->tripId,
                    seats: $seatsData,
                    couponCode: $this->couponApplied && $this->couponCode !== '' ? $this->couponCode : null,
                );

                DB::commit();

                // The booking row blocks the seat from here on.
                $this->releaseHolds();

                // Redirect to first booking's confirmation
                $firstBooking = $bookings[0] ?? null;
                if ($firstBooking) {
                    $receiptToken = app(BookingReceiptCapability::class)->issue($firstBooking);

                    $this->redirect(route('website.booking.confirmation', [
                        'locale' => app()->getLocale(),
                        'bookingId' => $firstBooking->id,
                        'token' => $receiptToken,
                    ]), navigate: true);
                }
            } else {
                $seatId = $this->seatIds[0] ?? '';

                if (empty($seatId)) {
                    throw new \InvalidArgumentException('No seat selected.');
                }

                // Create single booking
                $booking = $createBooking->execute(
                    tripId: $this->tripId,
                    passengerId: $passenger->id,
                    seatId: $seatId,
                    pickupStopId: $this->pickupStopId,
                    dropoffStopId: $this->dropoffStopId,
                    fromStopSequence: $this->fromSequence,
                    toStopSequence: $this->toSequence,
                    paymentMethod: $this->paymentMethod,
                    currency: 'EGP',
                    couponCode: $this->couponApplied && $this->couponCode !== '' ? $this->couponCode : null,
                );

                DB::commit();

                // The booking row blocks the seat from here on.
                $this->releaseHolds();

                $receiptToken = app(BookingReceiptCapability::class)->issue($booking);

                $this->redirect(route('website.booking.confirmation', [
                    'locale' => app()->getLocale(),
                    'bookingId' => $booking->id,
                    'token' => $receiptToken,
                ]), navigate: true);
            }

        } catch (\InvalidArgumentException $e) {
            // Validation-style failures (e.g. pickup == dropoff, zero fare,
            // seat no longer available) carry a user-actionable message.
            DB::rollBack();
            $this->errorMessage = $e->getMessage();
            report($e);
        } catch (\Exception $e) {
            DB::rollBack();
            $this->errorMessage = 'An error occurred while processing your booking. Please try again.';
            report($e);
        }
    }

    /**
     * Fare for both legs, less every discount, before tax.
     */
    public function netBeforeTax(): int
    {
        return max(0, $this->fareAmount + $this->returnFareAmount - $this->discountAmount - $this->roundTripDiscount);
    }

    /**
     * Recomputed whenever a discount changes, so the quote stays in step.
     */
    public function refreshTax(): void
    {
        $this->taxAmount = $this->tenantId === ''
            ? 0
            : app(\Modules\Finance\Services\TaxCalculator::class)->taxFor($this->netBeforeTax(), $this->tenantId);
    }

    public function grandTotal(): int
    {
        return $this->netBeforeTax() + $this->taxAmount;
    }

    public function render(): View
    {
        return view('website::livewire.checkout')
            ->title(__('Checkout'));
    }
}
