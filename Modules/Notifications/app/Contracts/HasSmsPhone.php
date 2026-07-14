<?php

declare(strict_types=1);

namespace Modules\Notifications\Contracts;

/**
 * Interface for notifiables that can receive SMS notifications.
 */
interface HasSmsPhone
{
    /**
     * Get the phone number for SMS delivery.
     */
    public function routeNotificationForSms(mixed $notification = null): ?string;
}
