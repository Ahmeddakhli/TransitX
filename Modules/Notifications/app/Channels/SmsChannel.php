<?php

declare(strict_types=1);

namespace Modules\Notifications\Channels;

use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Log;
use Modules\Notifications\Contracts\HasSmsContent;
use Modules\Notifications\Contracts\HasSmsPhone;
use Modules\Notifications\Services\Sms\SmsProvider;

/**
 * SMS notification channel for Laravel.
 *
 * Notifiable must implement {@see HasSmsPhone}. Notification must
 * implement {@see HasSmsContent}.
 */
class SmsChannel
{
    private SmsProvider $provider;

    public function __construct(SmsProvider $provider)
    {
        $this->provider = $provider;
    }

    /**
     * Send the given notification via SMS.
     */
    public function send(mixed $notifiable, Notification $notification): void
    {
        if (! $notifiable instanceof HasSmsPhone) {
            return;
        }

        if (! $notification instanceof HasSmsContent) {
            return;
        }

        $phone = $notifiable->routeNotificationForSms($notification);

        if ($phone === null || $phone === '') {
            return;
        }

        $message = $notification->toSms($notifiable);

        if ($message['content'] === '') {
            return;
        }

        $options = $message['options'] ?? [];

        $result = $this->provider->send(
            to: $phone,
            message: $message['content'],
            options: $options,
        );

        if (! $result['success']) {
            Log::error('SMS notification failed', [
                'to' => $phone,
                'error' => $result['error'] ?? 'Unknown',
                'provider' => $this->provider->name(),
            ]);
        }
    }
}
