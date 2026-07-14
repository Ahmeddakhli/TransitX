<?php

declare(strict_types=1);

namespace Modules\Notifications\Channels;

use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Log;
use Modules\Notifications\Contracts\HasFcmMessage;
use Modules\Notifications\Contracts\HasFcmTokens;

/**
 * Firebase Cloud Messaging (FCM) notification channel for Laravel.
 *
 * Notifiable must implement {@see HasFcmTokens}. Notification must
 * implement {@see HasFcmMessage}.
 *
 * Requires: kreait/laravel-firebase (or kreait/firebase-php).
 * If the package is not installed, the channel silently skips sending.
 */
class FcmChannel
{
    /**
     * Send the given notification via FCM.
     */
    public function send(mixed $notifiable, Notification $notification): void
    {
        if (! $notifiable instanceof HasFcmTokens) {
            return;
        }

        if (! $notification instanceof HasFcmMessage) {
            return;
        }

        /** @var string|string[]|null $tokens */
        $tokens = $notifiable->routeNotificationForFcm($notification);

        if ($tokens === null || $tokens === []) {
            return;
        }

        $message = $notification->toFcm($notifiable);

        if ($message === null) {
            return;
        }

        // Resolve Firebase Messaging on-the-fly so the channel doesn't
        // crash when the package is not installed (e.g. in tests).
        if (! class_exists('Kreait\Firebase\Messaging\CloudMessage')) {
            Log::warning('FCM package not installed — skipping notification');

            return;
        }

        $messaging = app('firebase.messaging');

        $tokens = is_string($tokens) ? [$tokens] : $tokens;

        foreach ($tokens as $token) {
            try {
                $fcmMessage = \Kreait\Firebase\Messaging\CloudMessage::fromArray([
                    'token' => $token,
                    'notification' => [
                        'title' => $message['title'] ?? '',
                        'body' => $message['body'] ?? '',
                    ],
                    'data' => $message['data'] ?? [],
                ]);

                if (isset($message['image'])) {
                    $fcmMessage = $fcmMessage->withImage($message['image']);
                }

                $messaging->send($fcmMessage);

                Log::info('FCM notification sent', ['token' => substr($token, -8)]);
            } catch (\Throwable $e) {
                Log::error('FCM send failed', [
                    'token' => substr($token, -8),
                    'error' => $e->getMessage(),
                ]);
            }
        }
    }
}
