<?php

declare(strict_types=1);

namespace Modules\Organization\Services;

use Illuminate\Support\Facades\Cache;
use Modules\Organization\Models\TenantSetting;

/**
 * Reads and writes per-tenant settings.
 *
 * Settings are read on nearly every public page render (site name, contact
 * details, social links), so the whole set for a tenant is cached as one array
 * and invalidated on write. That keeps it to a single query on a cold cache
 * and none on a warm one, rather than a query per key.
 */
class SettingsRepository
{
    /**
     * Defaults applied when a tenant has never saved a value.
     *
     * Every key the product reads appears here, so a caller never has to guard
     * against a missing setting.
     *
     * @var array<string, mixed>
     */
    public const DEFAULTS = [
        // Identity
        'site_name' => 'TransitX',
        'tagline' => '',
        'logo_path' => null,
        'favicon_path' => null,
        // Contact
        'contact_email' => '',
        'contact_phone' => '',
        'contact_address' => '',
        // Social
        'social_facebook' => '',
        'social_instagram' => '',
        'social_x' => '',
        'social_youtube' => '',
        'social_whatsapp' => '',
        // Localisation
        'timezone' => 'Africa/Cairo',
        'currency' => 'EGP',
        'default_locale' => 'en',
        // Outbound email identity (transport credentials stay in env)
        'mail_from_name' => '',
        'mail_from_address' => '',
    ];

    private const CACHE_TTL_MINUTES = 30;

    /**
     * Every setting for a tenant, defaults merged in.
     *
     * @return array<string, mixed>
     */
    public function all(string $tenantId): array
    {
        /** @var array<string, mixed> $stored */
        $stored = Cache::remember(
            $this->cacheKey($tenantId),
            now()->addMinutes(self::CACHE_TTL_MINUTES),
            fn (): array => TenantSetting::query()
                ->withoutGlobalScopes()
                ->where('tenant_id', $tenantId)
                ->pluck('value', 'key')
                ->all(),
        );

        return array_merge(self::DEFAULTS, $stored);
    }

    public function get(string $tenantId, string $key, mixed $default = null): mixed
    {
        return $this->all($tenantId)[$key] ?? $default ?? self::DEFAULTS[$key] ?? null;
    }

    /**
     * Persist a batch of settings and drop the tenant's cached copy.
     *
     * Unknown keys are ignored rather than stored: the settings table is a
     * known surface, not a dumping ground, and silently accepting arbitrary
     * keys from a form is how mass-assignment bugs start.
     *
     * @param array<string, mixed> $values
     */
    public function put(string $tenantId, array $values): void
    {
        foreach ($values as $key => $value) {
            if (! array_key_exists($key, self::DEFAULTS)) {
                continue;
            }

            TenantSetting::query()->withoutGlobalScopes()->updateOrCreate(
                ['tenant_id' => $tenantId, 'key' => $key],
                ['value' => $value],
            );
        }

        $this->forget($tenantId);
    }

    public function forget(string $tenantId): void
    {
        Cache::forget($this->cacheKey($tenantId));
    }

    private function cacheKey(string $tenantId): string
    {
        return "tenant.settings.{$tenantId}";
    }
}
