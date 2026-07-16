<?php

declare(strict_types=1);

use App\Models\User;
use Modules\Geography\Models\City;
use Modules\Geography\Models\Country;
use Modules\Geography\Models\Governorate;
use Modules\Geography\Models\Station;
use Modules\Organization\Actions\ProvisionTenantAction;

beforeEach(function (): void {
    $this->t = (new ProvisionTenantAction())->execute(
        companyName: 'Mobile Support Co',
        adminName: 'Admin',
        adminEmail: 'mobile-support@test.test',
        adminPassword: 'password',
    );

    $this->admin = $this->t['admin'];

    $country = Country::query()->create(['name' => 'Egypt', 'iso2' => 'EG', 'iso3' => 'EGY', 'is_active' => true, 'sort_order' => 1]);
    $governorate = Governorate::query()->create(['country_id' => $country->id, 'name' => 'Cairo', 'is_active' => true, 'sort_order' => 1]);
    $this->city = City::query()->create(['governorate_id' => $governorate->id, 'name' => 'Cairo', 'name_ar' => 'القاهرة', 'is_active' => true, 'sort_order' => 1]);

    Station::query()->create(['city_id' => $this->city->id, 'name' => 'Cairo Terminal', 'name_ar' => 'محطة القاهرة', 'code' => 'CAI-T', 'type' => 'terminal', 'is_active' => true, 'sort_order' => 1]);
    Station::query()->create(['city_id' => $this->city->id, 'name' => 'Alexandria Terminal', 'code' => 'ALX-T', 'type' => 'terminal', 'is_active' => true, 'sort_order' => 2]);
    Station::query()->create(['city_id' => $this->city->id, 'name' => 'Hidden Stop', 'code' => 'HID', 'type' => 'roadside_stop', 'is_active' => false, 'sort_order' => 3]);
});

describe('GET /api/v1/stations', function (): void {
    it('requires authentication', function (): void {
        $this->getJson('/api/v1/stations')->assertUnauthorized();
    });

    it('lists only active stations', function (): void {
        $response = $this->actingAs($this->admin)->getJson('/api/v1/stations');

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonCount(2, 'data.stations')
            ->assertJsonPath('data.stations.0.name', 'Cairo Terminal')
            ->assertJsonPath('data.stations.0.city.name_ar', 'القاهرة');
    });

    it('filters stations by search term across name, arabic name and code', function (): void {
        $byName = $this->actingAs($this->admin)->getJson('/api/v1/stations?q=alex');
        $byName->assertOk()->assertJsonCount(1, 'data.stations')
            ->assertJsonPath('data.stations.0.code', 'ALX-T');

        $byArabic = $this->actingAs($this->admin)->getJson('/api/v1/stations?q=' . urlencode('القاهرة'));
        $byArabic->assertOk()->assertJsonCount(1, 'data.stations')
            ->assertJsonPath('data.stations.0.name', 'Cairo Terminal');
    });

    it('filters stations by city', function (): void {
        $otherCity = City::query()->create(['governorate_id' => $this->city->governorate_id, 'name' => 'Giza', 'is_active' => true, 'sort_order' => 2]);
        Station::query()->create(['city_id' => $otherCity->id, 'name' => 'Giza Stop', 'code' => 'GIZ', 'type' => 'hub', 'is_active' => true, 'sort_order' => 1]);

        $response = $this->actingAs($this->admin)->getJson('/api/v1/stations?city_id=' . $otherCity->id);

        $response->assertOk()
            ->assertJsonCount(1, 'data.stations')
            ->assertJsonPath('data.stations.0.name', 'Giza Stop');
    });
});

describe('device tokens', function (): void {
    it('requires authentication', function (): void {
        $this->postJson('/api/v1/device-tokens', ['token' => 'fcm-token-abcdef'])->assertUnauthorized();
    });

    it('registers a device token idempotently', function (): void {
        /** @var User $user */
        $user = $this->admin;

        $this->actingAs($user)
            ->postJson('/api/v1/device-tokens', ['token' => 'fcm-token-abcdef'])
            ->assertOk()
            ->assertJsonPath('data.registered', true);

        $this->actingAs($user)
            ->postJson('/api/v1/device-tokens', ['token' => 'fcm-token-abcdef'])
            ->assertOk();

        expect($user->fresh()->routeNotificationForFcm())->toBe(['fcm-token-abcdef']);
    });

    it('keeps at most five tokens, evicting the oldest', function (): void {
        /** @var User $user */
        $user = $this->admin;

        foreach (range(1, 6) as $i) {
            $this->actingAs($user)
                ->postJson('/api/v1/device-tokens', ['token' => "fcm-token-number-{$i}"])
                ->assertOk();
        }

        $tokens = $user->fresh()->routeNotificationForFcm();
        expect($tokens)->toHaveCount(5)
            ->and($tokens)->not->toContain('fcm-token-number-1')
            ->and($tokens)->toContain('fcm-token-number-6');
    });

    it('removes a device token on logout', function (): void {
        /** @var User $user */
        $user = $this->admin;
        $user->forceFill(['fcm_tokens' => ['fcm-token-abcdef', 'fcm-token-ghijkl']])->save();

        $this->actingAs($user)
            ->deleteJson('/api/v1/device-tokens', ['token' => 'fcm-token-abcdef'])
            ->assertOk()
            ->assertJsonPath('data.removed', true);

        expect($user->fresh()->routeNotificationForFcm())->toBe(['fcm-token-ghijkl']);
    });

    it('rejects a blank token', function (): void {
        $this->actingAs($this->admin)
            ->postJson('/api/v1/device-tokens', ['token' => ''])
            ->assertUnprocessable();
    });
});
