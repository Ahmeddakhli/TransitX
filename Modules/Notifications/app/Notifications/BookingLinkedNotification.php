<?php

declare(strict_types=1);

namespace Modules\Notifications\Notifications;

use Modules\Notifications\Enums\NotificationPriority;

abstract class BookingLinkedNotification extends TransitXNotification
{
    private string $notificationIcon = 'heroicon-o-ticket';

    private string $actionLabelKey = 'Find Ticket';

    public function __construct(
        public string $bookingId,
        public string $referenceNumber,
        public ?string $tenant,
        string $notificationIcon,
        string $actionLabelKey,
    ) {
        $this->notificationIcon = $notificationIcon;
        $this->actionLabelKey = $actionLabelKey;

        parent::__construct();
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
        return $this->notificationIcon;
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
        return match ($this->actionLabelKey) {
            'Find Ticket' => __('Find Ticket'),
            'Track refund' => __('Track refund'),
            default => __($this->actionLabelKey),
        };
    }
}
