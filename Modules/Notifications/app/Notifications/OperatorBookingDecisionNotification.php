<?php

declare(strict_types=1);

namespace Modules\Notifications\Notifications;

use Modules\Notifications\Enums\NotificationPriority;

class OperatorBookingDecisionNotification extends TransitXNotification
{
    public function __construct(
        public string $bookingId,
        public string $referenceNumber,
        public string $decision,
        public ?string $reason,
        public string $tenant,
    ) {
        parent::__construct();
    }

    public function title(mixed $notifiable): string
    {
        return match ($this->decision) {
            'rejected' => __('The operator could not accept your booking'),
            'expired' => __('Your booking request expired'),
            default => __('Your booking request was updated'),
        };
    }

    public function body(mixed $notifiable): string
    {
        $message = match ($this->decision) {
            'rejected' => __('The operator rejected booking :ref.', ['ref' => $this->referenceNumber]),
            'expired' => __('The operator did not respond in time to booking :ref.', ['ref' => $this->referenceNumber]),
            default => __('The status of booking :ref has changed.', ['ref' => $this->referenceNumber]),
        };

        if ($this->reason !== null && trim($this->reason) !== '') {
            $message .= ' ' . __('Reason: :reason', ['reason' => $this->reason]);
        }

        return $message;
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

    public function actionUrl(mixed $notifiable): ?string
    {
        return route('website.ticket.lookup', [
            'locale' => app()->getLocale(),
            'reference' => $this->referenceNumber,
        ]);
    }

    public function actionLabel(mixed $notifiable): ?string
    {
        return __('Find Ticket');
    }

    /**
     * @return array<string, scalar|null>
     */
    public function meta(): array
    {
        return [
            'booking_id' => $this->bookingId,
            'reference' => $this->referenceNumber,
            'decision' => $this->decision,
        ];
    }
}
