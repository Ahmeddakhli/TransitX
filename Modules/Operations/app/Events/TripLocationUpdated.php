<?php

declare(strict_types=1);

namespace Modules\Operations\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Broadcast when a driver's GPS location updates.
 *
 * Channel: private-trips.{tripId}
 * Event name: trip-location-updated
 */
class TripLocationUpdated implements ShouldBroadcast
{
    use Dispatchable;
    use InteractsWithSockets;

    /**
     * @param string      $tripId
     * @param string      $status   Trip status machine value (e.g. "in_progress")
     * @param float       $latitude
     * @param float       $longitude
     * @param string|null $estimatedArrivalAtNextStop ISO-8601 datetime string
     */
    public function __construct(
        public string $tripId,
        public string $status,
        public float $latitude,
        public float $longitude,
        public ?string $estimatedArrivalAtNextStop = null,
    ) {
    }

    /**
     * @return array<int, PrivateChannel>
     */
    public function broadcastOn(): array
    {
        return [
            new PrivateChannel('trips.'.$this->tripId),
        ];
    }

    /**
     * The event name broadcast to the channel.
     */
    public function broadcastAs(): string
    {
        return 'trip-location-updated';
    }

    /**
     * @return array<string, mixed>
     */
    public function broadcastWith(): array
    {
        return [
            'trip_id' => $this->tripId,
            'status' => $this->status,
            'location' => [
                'latitude' => $this->latitude,
                'longitude' => $this->longitude,
            ],
            'estimated_arrival_at_next_stop' => $this->estimatedArrivalAtNextStop,
        ];
    }
}
