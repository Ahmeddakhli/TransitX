<?php

declare(strict_types=1);

namespace Modules\AI\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Modules\Booking\Actions\CreateBookingAction;
use Modules\Booking\Models\Passenger;
use Stringable;

/**
 * Tool: create a booking on behalf of the authenticated passenger.
 *
 * SAFETY RULE: This tool must only be called after explicit user confirmation.
 * The agent must show trip details, seat, and price to the passenger
 * and receive a verbal confirmation before calling this tool.
 */
class CreateBookingTool implements Tool
{
    /**
     * The authenticated user ID.
     */
    protected ?string $userId = null;

    public function __construct(
        private readonly CreateBookingAction $createBooking,
    ) {
    }

    /**
     * Set the authenticated user for this tool invocation.
     */
    public function withUser(string $userId): static
    {
        $this->userId = $userId;

        return $this;
    }

    public function description(): Stringable|string
    {
        return 'Create a booking for the passenger. Requires trip_id, seat_id, from_stop_sequence, to_stop_sequence, pickup_stop_id, and dropoff_stop_id. IMPORTANT: Only call this after the passenger has explicitly confirmed the booking.';
    }

    public function handle(Request $request): Stringable|string
    {
        $userId = $this->userId ?? ($request['user_id'] ?? null);

        if ($userId === null) {
            return json_encode(['error' => 'User not authenticated.']) ?: throw new \RuntimeException('JSON encoding failed');
        }

        $passenger = Passenger::query()->where('user_id', $userId)->first();

        if ($passenger === null) {
            return json_encode(['error' => 'Passenger profile not found. Please register as a passenger first.']) ?: throw new \RuntimeException('JSON encoding failed');
        }

        $tripId = (string) ($request['trip_id'] ?? '');
        $seatId = (string) ($request['seat_id'] ?? '');
        $pickupStopId = (string) ($request['pickup_stop_id'] ?? '');
        $dropoffStopId = (string) ($request['dropoff_stop_id'] ?? '');
        $fromStopSequence = (int) ($request['from_stop_sequence'] ?? 0);
        $toStopSequence = (int) ($request['to_stop_sequence'] ?? 0);

        try {
            $booking = $this->createBooking->execute(
                tripId: $tripId,
                passengerId: $passenger->id,
                seatId: $seatId,
                pickupStopId: $pickupStopId,
                dropoffStopId: $dropoffStopId,
                fromStopSequence: $fromStopSequence,
                toStopSequence: $toStopSequence,
                paymentMethod: 'operator_cash',
            );

            return json_encode([
                'success' => true,
                'booking' => [
                    'id' => $booking->id,
                    'reference_number' => $booking->reference_number,
                    'seat_label' => $booking->seat?->label,
                    'status' => $booking->status,
                    'total_amount' => (int) $booking->total_amount,
                    'currency' => $booking->currency,
                ],
                'message' => 'Booking request sent to the operator. It is not confirmed until the operator accepts it. Reference: '.$booking->reference_number,
            ]) ?: throw new \RuntimeException('JSON encoding failed');
        } catch (\Throwable $e) {
            return json_encode([
                'success' => false,
                'error' => $e->getMessage(),
                'message' => 'Failed to create booking: '.$e->getMessage(),
            ]) ?: throw new \RuntimeException('JSON encoding failed');
        }
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'trip_id' => $schema->string()
                ->description('The UUID of the trip.')
                ->required(),
            'seat_id' => $schema->string()
                ->description('The UUID of the seat to book.')
                ->required(),
            'pickup_stop_id' => $schema->string()
                ->description('The UUID of the pickup trip stop.')
                ->required(),
            'dropoff_stop_id' => $schema->string()
                ->description('The UUID of the dropoff trip stop.')
                ->required(),
            'from_stop_sequence' => $schema->integer()
                ->description('The sequence order of the pickup stop.')
                ->required(),
            'to_stop_sequence' => $schema->integer()
                ->description('The sequence order of the dropoff stop.')
                ->required(),
            'user_id' => $schema->string()
                ->description('The authenticated user UUID (injected automatically).')
                ->required(),
        ];
    }
}
