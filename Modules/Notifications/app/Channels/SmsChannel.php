<?php

declare(strict_types=1);

namespace Modules\Notifications\Channels;

use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Log;
use Modules\Notifications\Contracts\HasSmsContent;
use Modules\Notifications\Contracts\HasSmsPhone;
use Modules\Notifications\Services\Sms\SmsProvider;
use Modules\Notifications\Support\DeliveryRecorder;
use RuntimeException;

/**
 * SMS notification channel for Laravel.
 *
 * Notifiable must implement {@see HasSmsPhone}. Notification must
 * implement {@see HasSmsContent}.
 */
class SmsChannel
{
    public function __construct(
        private SmsProvider $provider,
        private DeliveryRecorder $recorder,
    ) {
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

        if ($result['success']) {
            $this->recorder->sent($notifiable, $notification, 'sms', metadata: [
                'provider' => $this->provider->name(),
                'to' => DeliveryRecorder::maskPhone($phone),
            ]);

            return;
        }

        $error = (string) ($result['error'] ?? 'Unknown');

        // The phone number is masked: this used to log the subscriber's full
        // number on every failure, which turns an error log into a list of
        // customer phone numbers.
        Log::error('SMS notification failed', [
            'to' => DeliveryRecorder::maskPhone($phone),
            'error' => $error,
            'provider' => $this->provider->name(),
        ]);

        $this->recorder->failed($notifiable, $notification, 'sms', $error, metadata: [
            'provider' => $this->provider->name(),
            'to' => DeliveryRecorder::maskPhone($phone),
        ]);

        // Throwing is the point. Previously this logged and returned, so the
        // queue job completed successfully, Laravel never retried, and the
        // notification was lost with nothing but a log line to show for it.
        throw new RuntimeException('SMS delivery failed via ' . $this->provider->name() . ': ' . $error);
    }
}
