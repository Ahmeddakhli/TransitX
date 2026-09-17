<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Modules\Booking\Models\Passenger;
use Modules\Organization\Actions\ProvisionTenantAction;
use Modules\Website\Livewire\Profile;

/**
 * Security notifications.
 *
 * The system had none. A password could be changed on somebody's account and
 * they would never hear about it — and that alert is often the only way a
 * person discovers someone else has their credentials.
 */
function securityAlerts(User $user): \Illuminate\Support\Collection
{
    return DB::table('notifications')
        ->where('notifiable_id', $user->id)
        ->get()
        ->map(fn (object $r): array => json_decode($r->data, true) + ['_priority' => $r->priority])
        ->filter(fn (array $d): bool => ($d['type'] ?? '') === 'SecurityAlert')
        ->values();
}

beforeEach(function (): void {
    $t = (new ProvisionTenantAction())->execute(
        companyName: 'Security Co',
        adminName: 'Sec Admin',
        adminEmail: 'security@test.test',
        adminPassword: 'password',
    );

    $this->tenant = $t['tenant'];

    $this->user = User::factory()->create([
        'locale' => 'en',
        'email' => 'owner@test.test',
        'phone' => '+201009990000',
        'password' => Hash::make('old-password'),
    ]);

    Passenger::query()->create([
        'tenant_id' => $this->tenant->id,
        'user_id' => $this->user->id,
        'national_id' => '27777777777701',
    ]);

    $this->actingAs($this->user);
});

it('alerts the account owner when their password changes', function (): void {
    Livewire::test(Profile::class)
        ->set('currentPassword', 'old-password')
        ->set('newPassword', 'a-much-better-password')
        ->set('newPasswordConfirmation', 'a-much-better-password')
        ->call('changePassword');

    $alerts = securityAlerts($this->user);

    expect($alerts)->toHaveCount(1)
        ->and($alerts[0]['title'])->toBe('Your password was changed')
        // Critical, so a user cannot mute the alert that tells them they are
        // being compromised.
        ->and($alerts[0]['_priority'])->toBe('critical')
        ->and($alerts[0]['body'])->toContain('If this was not you')
        ->and($alerts[0]['action_url'])->not->toBeNull();
});

it('never puts a password or token in the security alert', function (): void {
    Livewire::test(Profile::class)
        ->set('currentPassword', 'old-password')
        ->set('newPassword', 'a-much-better-password')
        ->set('newPasswordConfirmation', 'a-much-better-password')
        ->call('changePassword');

    $serialised = json_encode(securityAlerts($this->user));

    expect($serialised)->not->toContain('a-much-better-password')
        ->and($serialised)->not->toContain('old-password')
        ->and($serialised)->not->toContain('$2y$');
});

it('does not alert when the password change is rejected', function (): void {
    Livewire::test(Profile::class)
        ->set('currentPassword', 'wrong-password')
        ->set('newPassword', 'whatever-new')
        ->set('newPasswordConfirmation', 'whatever-new')
        ->call('changePassword');

    expect(securityAlerts($this->user))->toHaveCount(0);
});

it('alerts when the email address changes', function (): void {
    // Email and phone are what an attacker changes to lock the real owner out
    // of recovery, so both are security events rather than profile edits.
    Livewire::test(Profile::class)
        ->set('name', 'Owner')
        ->set('email', 'attacker@evil.test')
        ->set('phone', '+201009990000')
        ->call('updateProfile');

    $alerts = securityAlerts($this->user);

    expect($alerts)->toHaveCount(1)
        ->and($alerts[0]['title'])->toBe('Your email address was changed');
});

it('alerts when the phone number changes', function (): void {
    Livewire::test(Profile::class)
        ->set('name', 'Owner')
        ->set('email', 'owner@test.test')
        ->set('phone', '+201555555555')
        ->call('updateProfile');

    $alerts = securityAlerts($this->user);

    expect($alerts)->toHaveCount(1)
        ->and($alerts[0]['title'])->toBe('Your phone number was changed');
});

it('says nothing when a profile edit changes neither email nor phone', function (): void {
    Livewire::test(Profile::class)
        ->set('name', 'A Different Display Name')
        ->set('email', 'owner@test.test')
        ->set('phone', '+201009990000')
        ->call('updateProfile');

    expect(securityAlerts($this->user))->toHaveCount(0);
});
