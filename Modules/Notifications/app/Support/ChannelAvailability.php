<?php

declare(strict_types=1);

namespace Modules\Notifications\Support;

use Modules\Notifications\Contracts\HasFcmTokens;
use Modules\Notifications\Contracts\HasSmsPhone;
use Modules\Notifications\Services\ChannelConfigService;

/**
 * Whether a channel can actually deliver right now.
 *
 * This exists because the difference between "configured" and "working" was
 * invisible, and that invisibility was the entire defect. Three notifications
 * declared `fcm` or `sms` in `via()`; the Firebase SDK was not installed and
 * no model implemented `HasSmsPhone`, so both channels returned at their first
 * guard. Every send succeeded. Every test passed. Nobody was ever notified.
 *
 * Asking here turns that silence into a fact a test can assert and a report
 * can print. A channel that cannot deliver is dropped *before* it is listed,
 * so `via()` describes what will really happen rather than what was intended.
 */
class ChannelAvailability
{
    /**
     * Is push delivery possible at all?
     *
     * The `fcm` channel needs the Firebase SDK. It is not currently a
     * dependency of this project, so this is false in every environment until
     * `kreait/laravel-firebase` is installed and a service account configured.
     */
    public function fcm(): bool
    {
        return class_exists('Kreait\Firebase\Messaging\CloudMessage')
            && app()->bound('firebase.messaging');
    }

    /**
     * Is SMS delivery possible at all?
     *
     * Needs a provider with credentials. Without them the provider constructs
     * fine and fails on every send, which is worse than not trying.
     */
    public function sms(): bool
    {
        $driver = (string) config('services.sms.default', 'vonage');

        return match ($driver) {
            'twilio' => filled(config('services.twilio.account_sid')) && filled(config('services.twilio.auth_token')),
            'vonage' => filled(config('services.vonage.api_key')) && filled(config('services.vonage.api_secret')),
            default => false,
        };
    }

    /**
     * Mail is always available: even the `log` mailer records the message, so
     * nothing is silently lost.
     */
    public function mail(): bool
    {
        return true;
    }

    /**
     * Filter a requested channel list down to the ones that can deliver to
     * *this* recipient.
     *
     * Both halves matter. A channel can be globally available and still be
     * unusable for one person — a passenger with no phone number cannot be
     * sent an SMS — and listing it anyway is how a notification silently
     * reaches nobody.
     *
     * @param  list<string>  $channels
     * @return list<string>
     */
    public function filter(array $channels, mixed $notifiable, ?string $tenantId = null): array
    {
        return array_values(array_filter(
            $channels,
            fn (string $channel): bool => $this->canDeliver($channel, $notifiable, $tenantId),
        ));
    }

    public function canDeliver(string $channel, mixed $notifiable, ?string $tenantId = null): bool
    {
        // Database is the durable fallback and must never be disabled by a
        // tenant's external-channel preferences.
        if ($channel === 'database') {
            return true;
        }

        if ($tenantId !== null
            && ! app(ChannelConfigService::class)->isEnabled($tenantId, $channel)) {
            return false;
        }

        return match ($channel) {
            'fcm' => $this->fcm()
                && $notifiable instanceof HasFcmTokens
                && $notifiable->routeNotificationForFcm() !== [],
            'sms' => $this->sms()
                && $notifiable instanceof HasSmsPhone
                && $notifiable->routeNotificationForSms() !== null,
            'mail' => $this->mail()
                && is_object($notifiable)
                && filled($notifiable->email ?? null),
            default => false,
        };
    }

    /**
     * Why a channel is unavailable, for the audit report. Returns null when
     * the channel is fine.
     */
    public function unavailableReason(string $channel): ?string
    {
        return match (true) {
            $channel === 'fcm' && ! $this->fcm() => 'kreait/laravel-firebase is not installed',
            $channel === 'sms' && ! $this->sms() => 'no SMS provider credentials configured',
            default => null,
        };
    }
}
