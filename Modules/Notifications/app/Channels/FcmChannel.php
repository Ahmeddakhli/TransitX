<?php

declare(strict_types=1);

namespace Modules\Notifications\Channels;

use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Log;
use Modules\Notifications\Contracts\HasFcmMessage;
use Modules\Notifications\Contracts\HasFcmTokens;
use Modules\Notifications\Support\DeliveryRecorder;
use RuntimeException;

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
    public function __construct(private DeliveryRecorder $recorder)
    {
    }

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
        //
        // Outside testing this is a delivery failure, not a benign skip: the
        // notification had real recipients and silently reached none of them.
        // Install kreait/laravel-firebase and configure the service account,
        // or drop 'fcm' from the notification's via().
        if (! class_exists('Kreait\Firebase\Messaging\CloudMessage')) {
            $context = [
                'notification' => $notification::class,
                'recipients' => is_string($tokens) ? 1 : count($tokens),
            ];

            if (app()->environment('testing')) {
                Log::debug('FCM package not installed — skipping notification', $context);
            } else {
                Log::error(
                    'FCM push dropped: kreait/laravel-firebase is not installed. '
                    . 'Install and configure it, or remove the fcm channel from this notification.',
                    $context,
                );
            }

            return;
        }

        $messaging = app('firebase.messaging');

        $tokens = is_string($tokens) ? [$tokens] : $tokens;
        $failures = [];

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

                $this->recorder->sent($notifiable, $notification, 'fcm', $message['title'] ?? null, [
                    'token' => substr($token, -8),
                ]);
            } catch (\Throwable $e) {
                Log::error('FCM send failed', [
                    'token' => substr($token, -8),
                    'error' => $e->getMessage(),
                ]);

                $this->recorder->failed($notifiable, $notification, 'fcm', $e->getMessage(), $message['title'] ?? null, [
                    'token' => substr($token, -8),
                ]);

                $failures[] = $e->getMessage();
            }
        }

        // A device whose token has been revoked is not a system failure — the
        // user simply uninstalled the app — so one bad token does not fail the
        // job. Every token failing is a real outage and must be retried.
        if ($failures !== [] && count($failures) === count($tokens)) {
            throw new RuntimeException('FCM delivery failed for every token: ' . $failures[0]);
        }
    }
}
