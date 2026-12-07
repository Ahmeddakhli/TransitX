<?php

declare(strict_types=1);

namespace Modules\Notifications\Services;

use Modules\Notifications\Models\ChannelConfig;

/**
 * Service for determining which notification channels are enabled per tenant.
 */
class ChannelConfigService
{
    /**
     * Check if a channel is enabled for a given tenant.
     */
    public function isEnabled(string $tenantId, string $channel): bool
    {
        $config = ChannelConfig::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('channel', $channel)
            ->first();

        if ($config === null) {
            // Default: all channels enabled unless explicitly disabled
            return true;
        }

        return $config->enabled;
    }

    /**
     * Get the config payload for a tenant channel.
     *
     * @return array<string, mixed>|null
     */
    public function getConfig(string $tenantId, string $channel): ?array
    {
        $config = ChannelConfig::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('channel', $channel)
            ->first();

        return $config?->config;
    }

    /**
     * Enable or disable a channel for a tenant, creating the config if needed.
     *
     * @param  array<string, mixed>|null  $config
     */
    public function setEnabled(string $tenantId, string $channel, bool $enabled, ?array $config = null): ChannelConfig
    {
        return ChannelConfig::withoutGlobalScopes()->updateOrCreate(
            [
                'tenant_id' => $tenantId,
                'channel' => $channel,
            ],
            [
                'enabled' => $enabled,
                'config' => $config ?? ChannelConfig::withoutGlobalScopes()
                    ->where('tenant_id', $tenantId)
                    ->where('channel', $channel)
                    ->value('config'),
            ],
        );
    }
}
