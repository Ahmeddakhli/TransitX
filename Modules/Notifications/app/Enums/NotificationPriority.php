<?php

declare(strict_types=1);

namespace Modules\Notifications\Enums;

/**
 * How much attention a notification is entitled to demand.
 *
 * Priority is not decoration. It decides ordering in the notification centre,
 * whether the badge is coloured, and — for Critical — whether the notification
 * is allowed to bypass a user's muted preferences.
 *
 * The rule that keeps this honest: if everything is Critical, nothing is. A
 * notification earns Critical only when ignoring it costs the user money, a
 * journey, or their account's security.
 */
enum NotificationPriority: string
{
    /** Informational. Safe to miss entirely. */
    case Low = 'low';

    /** The default. Worth reading, not worth interrupting for. */
    case Normal = 'normal';

    /** Something needs the user's attention soon: a payment failed, a trip moved. */
    case High = 'high';

    /** Ignoring this costs money, a journey, or account security. */
    case Critical = 'critical';

    /**
     * Sort weight, highest first.
     */
    public function weight(): int
    {
        return match ($this) {
            self::Critical => 4,
            self::High => 3,
            self::Normal => 2,
            self::Low => 1,
        };
    }

    /**
     * Whether a user is allowed to switch this off.
     *
     * A passenger may reasonably mute trip reminders. They may not mute "your
     * trip was cancelled" or "someone signed into your account" — muting those
     * would make the product complicit in the harm.
     */
    public function isMutable(): bool
    {
        return match ($this) {
            self::Critical, self::High => false,
            self::Normal, self::Low => true,
        };
    }

    /**
     * Design-system token for this priority. Never a raw colour, and
     * deliberately not red for everything — see docs/ui-ux.md §2.
     */
    public function tone(): string
    {
        return match ($this) {
            self::Critical => 'danger',
            self::High => 'warning',
            self::Normal => 'brand',
            self::Low => 'muted',
        };
    }

    /**
     * Translated human label.
     */
    public function label(): string
    {
        return match ($this) {
            self::Critical => __('Critical'),
            self::High => __('Important'),
            self::Normal => __('Normal'),
            self::Low => __('Informational'),
        };
    }
}
