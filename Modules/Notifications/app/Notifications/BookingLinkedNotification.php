<?php

declare(strict_types=1);

namespace Modules\Notifications\Notifications;

use Modules\Notifications\Enums\NotificationPriority;

abstract class BookingLinkedNotification extends TransitXNotification
{
    public function __construct(
        public string $bookingId,
        public string $referenceNumber,
        public ?string $tenant,
        private string $notificationIcon,
        private string $actionLabelKey,
    ) {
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
        return __($this->actionLabelKey);
    }
}
