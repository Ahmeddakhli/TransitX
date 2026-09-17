<?php

declare(strict_types=1);

namespace Modules\Notifications\Notifications;

use Modules\Notifications\Contracts\HasFcmMessage;
use Modules\Notifications\Enums\NotificationPriority;

/**
 * Something changed on the user's account that they need to know about.
 *
 * The system had no security notifications of any kind. A password could be
 * changed on somebody's account and they would never hear about it — which
 * matters because this notification is often the *only* way a person discovers
 * that someone else has their credentials.
 *
 * Critical, and therefore not mutable: a user must not be able to turn off the
 * alert that tells them they are being compromised.
 *
 * Nothing here contains a password, an OTP, a token or a session identifier.
 * The alert says what changed and when, and sends the user somewhere they can
 * act. A security notification that leaks a secret defeats itself.
 */
class SecurityAlertNotification extends TransitXNotification implements HasFcmMessage
{
    public const EVENT_PASSWORD_CHANGED = 'password_changed';

    public const EVENT_EMAIL_CHANGED = 'email_changed';

    public const EVENT_PHONE_CHANGED = 'phone_changed';

    /**
     * @param  string       $event      One of the EVENT_* constants.
     * @param  string       $occurredAt Human-readable time of the change.
     * @param  string|null  $reference  Stable id for deduplication.
     * @param  string|null  $tenant     Owning tenant UUID, if any.
     */
    public function __construct(
        public string $event,
        public string $occurredAt,
        public ?string $reference = null,
        public ?string $tenant = null,
    ) {
        parent::__construct();
    }

    public function title(mixed $notifiable): string
    {
        return match ($this->event) {
            self::EVENT_PASSWORD_CHANGED => __('Your password was changed'),
            self::EVENT_EMAIL_CHANGED => __('Your email address was changed'),
            self::EVENT_PHONE_CHANGED => __('Your phone number was changed'),
            default => __('Security alert'),
        };
    }

    public function body(mixed $notifiable): string
    {
        // The second sentence is the point of the whole notification: it tells
        // someone who did *not* make this change what to do about it.
        return __('This change was made on :time. If this was not you, secure your account immediately.', [
            'time' => $this->occurredAt,
        ]);
    }

    public function priority(): NotificationPriority
    {
        return NotificationPriority::Critical;
    }

    public function subjectId(): ?string
    {
        return $this->reference ?? ($this->event . ':' . $this->occurredAt);
    }

    public function tenantId(): ?string
    {
        return $this->tenant;
    }

    public function icon(): string
    {
        return 'heroicon-o-shield-exclamation';
    }

    public function actionUrl(mixed $notifiable): ?string
    {
        return route('website.profile', ['locale' => app()->getLocale()]);
    }

    public function actionLabel(mixed $notifiable): ?string
    {
        return __('Review Account Security');
    }

    /**
     * @return array<string, scalar|null>
     */
    public function meta(): array
    {
        return ['event' => $this->event];
    }

    /**
     * @return list<string>
     */
    public function additionalChannels(mixed $notifiable): array
    {
        // Email deliberately included: if an attacker has changed the password
        // they still may not control the mailbox, so email is often the only
        // channel that reaches the real owner.
        return ['mail', 'fcm'];
    }

    /**
     * @return array{title: string, body: string, data?: array<string, string>, image?: string}|null
     */
    public function toFcm(mixed $notifiable): ?array
    {
        return [
            'title' => $this->title($notifiable),
            'body' => $this->body($notifiable),
            'data' => [
                'type' => 'security_alert',
                'event' => $this->event,
            ],
        ];
    }
}
