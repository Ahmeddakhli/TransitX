<?php

declare(strict_types=1);

namespace Modules\Notifications\Notifications;

use App\Support\Money;
use Modules\Notifications\Contracts\HasFcmMessage;
use Modules\Notifications\Enums\NotificationPriority;

/**
 * Something happened that a company's own staff have to act on.
 *
 * One class for the operational alerts rather than one class each, because
 * they share everything that matters: the audience is staff, the content is a
 * fact plus the work it creates, and the action is always "go and deal with
 * it". Splitting them would duplicate five methods to vary one sentence.
 *
 * Staff alerts are worded as work, not as news. "Trip cancelled" is news;
 * "trip cancelled — passengers need rebooking, driver and vehicle are free"
 * is the thing a dispatcher can act on before anyone rings to complain.
 */
class OperationsAlertNotification extends TransitXNotification implements HasFcmMessage
{
    public const TRIP_CANCELLED = 'trip_cancelled';

    public const REFUND_REQUESTED = 'refund_requested';

    /**
     * @param  string       $event      One of the class constants.
     * @param  string       $subject    The entity id this alert is about.
     * @param  string       $label      Human-readable subject (route name, reference).
     * @param  int|null     $amount     Money involved, in piastres, where relevant.
     * @param  string       $currency   ISO currency code.
     * @param  string|null  $detail     Extra context — date, time, passenger count.
     * @param  string|null  $tenant     Owning tenant UUID.
     */
    public function __construct(
        public string $event,
        public string $subject,
        public string $label,
        public ?int $amount = null,
        public string $currency = 'EGP',
        public ?string $detail = null,
        public ?string $tenant = null,
    ) {
        parent::__construct();
    }

    public function title(mixed $notifiable): string
    {
        return (string) match ($this->event) {
            self::TRIP_CANCELLED => __('Trip cancelled — passengers need rebooking'),
            self::REFUND_REQUESTED => __('Refund requested'),
            default => __('Operations alert'),
        };
    }

    public function body(mixed $notifiable): string
    {
        return (string) match ($this->event) {
            self::TRIP_CANCELLED => __(':label :detail has been cancelled. Its driver and vehicle are now free.', [
                'label' => $this->label,
                'detail' => $this->detail ?? '',
            ]),

            self::REFUND_REQUESTED => __('A refund of :amount has been requested against :label.', [
                'amount' => Money::fromPiastres($this->amount ?? 0, $this->currency)->format(),
                'label' => $this->label,
            ]),

            default => $this->label,
        };
    }

    public function priority(): NotificationPriority
    {
        return match ($this->event) {
            // A cancelled trip has passengers who will ring within the hour.
            self::TRIP_CANCELLED => NotificationPriority::High,
            default => NotificationPriority::Normal,
        };
    }

    public function subjectId(): ?string
    {
        return $this->subject . ':' . $this->event;
    }

    public function tenantId(): ?string
    {
        return $this->tenant;
    }

    public function icon(): string
    {
        return match ($this->event) {
            self::TRIP_CANCELLED => 'heroicon-o-x-circle',
            self::REFUND_REQUESTED => 'heroicon-o-receipt-refund',
            default => 'heroicon-o-bell-alert',
        };
    }

    public function actionUrl(mixed $notifiable): ?string
    {
        // Staff alerts land in the panel, and the panel is tenant-routed, so
        // no URL is built here: the notification centre links to the record.
        return null;
    }

    public function actionLabel(mixed $notifiable): ?string
    {
        return null;
    }

    /**
     * @return array<string, scalar|null>
     */
    public function meta(): array
    {
        return [
            'event' => $this->event,
            'subject' => $this->subject,
            'amount' => $this->amount,
        ];
    }

    /**
     * @return list<string>
     */
    public function additionalChannels(mixed $notifiable): array
    {
        return ['fcm'];
    }

    /**
     * @return array{title: string, body: string, data?: array<string, string>, image?: string}|null
     */
    public function toFcm(mixed $notifiable): ?array
    {
        return [
            'title' => $this->title($notifiable),
            'body' => $this->body($notifiable),
            'data' => ['type' => 'operations_alert', 'event' => $this->event],
        ];
    }
}
