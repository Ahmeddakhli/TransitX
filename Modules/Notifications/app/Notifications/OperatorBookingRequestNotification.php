<?php

declare(strict_types=1);

namespace Modules\Notifications\Notifications;

use Modules\Notifications\Enums\NotificationPriority;

class OperatorBookingRequestNotification extends TransitXNotification
{
    public function __construct(
        public string $bookingId,
        public string $referenceNumber,
        public string $route,
        public string $seatLabel,
        public string $dueAt,
        public string $tenant,
    ) {
        parent::__construct();
    }

    public function title(mixed $notifiable): string
    {
        return __('New booking request needs your decision');
    }

    public function body(mixed $notifiable): string
    {
        return __('Booking :ref for :route, seat :seat, is waiting for your response by :deadline.', [
            'ref' => $this->referenceNumber,
            'route' => $this->route,
            'seat' => $this->seatLabel,
            'deadline' => $this->dueAt,
        ]);
    }

    public function priority(): NotificationPriority
    {
        return NotificationPriority::High;
    }

    public function subjectId(): ?string
    {
        return $this->bookingId;
    }

    public function tenantId(): ?string
    {
        return $this->tenant;
    }

    public function icon(): string
    {
        return 'heroicon-o-ticket';
    }

    /**
     * @return array<string, scalar|null>
     */
    public function meta(): array
    {
        return [
            'booking_id' => $this->bookingId,
            'reference' => $this->referenceNumber,
            'route' => $this->route,
            'seat' => $this->seatLabel,
            'response_due_at' => $this->dueAt,
        ];
    }
}
