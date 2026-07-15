<?php

declare(strict_types=1);

namespace Modules\Webhooks\Listeners;

use Modules\Booking\Events\BookingConfirmed;
use Modules\Booking\Events\BookingCreated;
use Modules\Booking\Events\BookingRefunded;
use Modules\Booking\Events\SeatHoldExpired;
use Modules\Operations\Events\TripStatusChanged;
use Modules\Webhooks\Jobs\DeliverWebhookJob;
use Modules\Webhooks\Models\Webhook;

class WebhookDispatcher
{
    /**
     * Handle the event and dispatch webhooks to subscribed endpoints.
     */
    public function handle(object $event): void
    {
        $eventType = $this->resolveEventType($event);

        if ($eventType === null) {
            return;
        }

        $payload = $this->buildPayload($eventType, $event);

        // Listeners run on queues with no bound tenant, where TenantOwnedScope is a
        // no-op — scope explicitly to the event's tenant to prevent cross-tenant fan-out.
        $webhooks = Webhook::query()
            ->withoutGlobalScopes()
            ->where('tenant_id', $this->resolveTenantId($event))
            ->where('is_active', true);

        /** @var Webhook $webhook */
        foreach ($webhooks->cursor() as $webhook) {
            if (! in_array($eventType, $webhook->events, true)) {
                continue;
            }

            DeliverWebhookJob::dispatch(
                webhookId: $webhook->id,
                eventType: $eventType,
                payload: $payload,
            );
        }
    }

    /**
     * Resolve the owning tenant from a supported event.
     */
    private function resolveTenantId(object $event): string
    {
        return match (true) {
            $event instanceof BookingCreated,
            $event instanceof BookingConfirmed,
            $event instanceof BookingRefunded,
            $event instanceof SeatHoldExpired,
            $event instanceof TripStatusChanged => $event->tenantId,
            default => throw new \InvalidArgumentException('Unsupported webhook event: '.$event::class),
        };
    }

    /**
     * Resolve the event type string from the event object.
     */
    private function resolveEventType(object $event): ?string
    {
        return match ($event::class) {
            BookingCreated::class => 'booking.created',
            BookingConfirmed::class => 'booking.confirmed',
            BookingRefunded::class => 'booking.refunded',
            SeatHoldExpired::class => 'seat_hold.expired',
            TripStatusChanged::class => 'trip.status_changed',
            default => null,
        };
    }

    /**
     * Build a standardized payload from the event.
     *
     * @return array<string, mixed>
     */
    private function buildPayload(string $eventType, object $event): array
    {
        $eventData = match (true) {
            $event instanceof BookingCreated => [
                'booking_id' => $event->bookingId,
                'tenant_id' => $event->tenantId,
                'trip_id' => $event->tripId,
                'passenger_id' => $event->passengerId,
                'seat_id' => $event->seatId,
                'reference_number' => $event->referenceNumber,
            ],
            $event instanceof BookingConfirmed => [
                'booking_id' => $event->bookingId,
                'tenant_id' => $event->tenantId,
                'reference_number' => $event->referenceNumber,
            ],
            $event instanceof BookingRefunded => [
                'booking_id' => $event->bookingId,
                'tenant_id' => $event->tenantId,
                'reference_number' => $event->referenceNumber,
            ],
            $event instanceof SeatHoldExpired => [
                'hold_id' => $event->holdId,
                'tenant_id' => $event->tenantId,
            ],
            $event instanceof TripStatusChanged => [
                'trip_id' => $event->tripId,
                'tenant_id' => $event->tenantId,
                'new_status' => $event->newStatus,
                'old_status' => $event->oldStatus,
            ],
            default => [],
        };

        return [
            'event' => $eventType,
            'timestamp' => now()->toIso8601String(),
            'data' => $eventData,
        ];
    }
}
