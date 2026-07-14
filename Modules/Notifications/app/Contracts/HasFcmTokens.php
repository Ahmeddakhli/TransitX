<?php

declare(strict_types=1);

namespace Modules\Notifications\Contracts;

/**
 * Interface for notifiables that can receive FCM push notifications.
 */
interface HasFcmTokens
{
    /**
     * Get the FCM token(s) for the notifiable.
     *
     * @return string|string[]|null
     */
    public function routeNotificationForFcm(mixed $notification = null): string|array|null;
}
