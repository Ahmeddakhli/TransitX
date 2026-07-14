<?php

declare(strict_types=1);

namespace Modules\Notifications\Contracts;

/**
 * Interface for notifications that can be sent via FCM.
 */
interface HasFcmMessage
{
    /**
     * Get the FCM notification payload.
     *
     * @return array{title?: string, body?: string, data?: array<string, mixed>, image?: string}|null
     */
    public function toFcm(mixed $notifiable): ?array;
}
