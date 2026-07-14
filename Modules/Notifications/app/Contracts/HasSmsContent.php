<?php

declare(strict_types=1);

namespace Modules\Notifications\Contracts;

/**
 * Interface for notifications that can be sent via SMS.
 */
interface HasSmsContent
{
    /**
     * Get the SMS content.
     *
     * @return array{content: string, options?: array<string, mixed>}
     */
    public function toSms(mixed $notifiable): array;
}
