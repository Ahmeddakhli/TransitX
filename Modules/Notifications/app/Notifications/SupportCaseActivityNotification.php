<?php

declare(strict_types=1);

namespace Modules\Notifications\Notifications;

use Modules\Notifications\Enums\NotificationPriority;
use Modules\Organization\Models\Tenant;

class SupportCaseActivityNotification extends TransitXNotification
{
    public function __construct(
        public string $bookingId,
        public string $referenceNumber,
        public string $supportCaseId,
        public string $eventId,
        public string $eventType,
        public string $recipientKind,
        public string $tenant,
    ) {
        parent::__construct();
    }

    public function title(mixed $notifiable): string
    {
        return match ([$this->recipientKind, $this->eventType]) {
            ['operator', 'opened'] => __('A passenger opened a support request'),
            ['operator', 'passenger_reply'] => __('A passenger replied to a support request'),
            ['passenger', 'operator_reply'] => __('The transport operator replied to your support request'),
            ['passenger', 'status'] => __('Your support request status changed'),
            default => __('Your support request was updated'),
        };
    }

    public function body(mixed $notifiable): string
    {
        return match ([$this->recipientKind, $this->eventType]) {
            ['operator', 'opened'] => __('A new support case for booking :ref needs review.', [
                'ref' => $this->referenceNumber,
            ]),
            ['operator', 'passenger_reply'] => __('A passenger added a message to the support case for booking :ref.', [
                'ref' => $this->referenceNumber,
            ]),
            ['passenger', 'operator_reply'] => __('There is a new reply on your support request for booking :ref. Open your request to read it.', [
                'ref' => $this->referenceNumber,
            ]),
            ['passenger', 'status'] => __('The support request for booking :ref has a status update. Open your request to see the latest status.', [
                'ref' => $this->referenceNumber,
            ]),
            default => __('There is a new update to the support request for booking :ref.', [
                'ref' => $this->referenceNumber,
            ]),
        };
    }

    public function priority(): NotificationPriority
    {
        return $this->eventType === 'opened'
            ? NotificationPriority::High
            : NotificationPriority::Normal;
    }

    public function subjectId(): ?string
    {
        return implode(':', [$this->supportCaseId, $this->eventId]);
    }

    public function tenantId(): ?string
    {
        return $this->tenant;
    }

    public function icon(): string
    {
        return 'heroicon-o-chat-bubble-left-right';
    }

    public function actionUrl(mixed $notifiable): ?string
    {
        if ($this->recipientKind === 'operator') {
            $tenant = Tenant::withoutGlobalScopes()
                ->whereKey($this->tenant)
                ->first();

            if ($tenant?->slug === null) {
                return null;
            }

            return route('filament.company.pages.support-cases', [
                'tenant' => $tenant->slug,
            ]);
        }

        return route('website.booking.support', [
            'locale' => is_object($notifiable) && isset($notifiable->locale)
                ? $notifiable->locale
                : app()->getLocale(),
            'bookingId' => $this->bookingId,
        ]);
    }

    public function actionLabel(mixed $notifiable): ?string
    {
        return $this->recipientKind === 'operator'
            ? __('Review support cases')
            : __('View support request');
    }

    public function meta(): array
    {
        return [
            'booking_id' => $this->bookingId,
            'reference' => $this->referenceNumber,
            'support_case_id' => $this->supportCaseId,
            'event_id' => $this->eventId,
            'event_type' => $this->eventType,
            'recipient_kind' => $this->recipientKind,
        ];
    }
}
