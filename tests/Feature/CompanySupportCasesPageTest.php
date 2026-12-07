<?php

declare(strict_types=1);

use App\Filament\Company\Pages\SupportCases as CompanySupportCases;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Modules\Booking\Models\BookingSupportCase;
use Modules\Identity\Enums\RoleName;
use Modules\Organization\Actions\ProvisionTenantAction;

function companySupportStaff(array $fixture): \App\Models\User
{
    $staff = \App\Models\User::query()->create([
        'name' => 'Company Support Dispatcher',
        'email' => 'company-support-'.str()->uuid().'@test.test',
        'password' => bcrypt('password'),
    ]);

    \Modules\Organization\Models\Employee::query()->create([
        'tenant_id' => $fixture['tenant']->id,
        'branch_id' => $fixture['branch']->id,
        'user_id' => $staff->id,
        'title' => 'Dispatcher',
    ]);

    setPermissionsTeamId($fixture['tenant']->id);
    $staff->assignRole(RoleName::Dispatcher->value);

    return $staff;
}

it('provides a tenant-scoped operator support queue with passenger-visible replies and audited actions', function (): void {
    $fixture = tenantBookingFixture('company-support-page');
    $booking = bookFixtureSeat($fixture);
    $case = BookingSupportCase::query()->create([
        'tenant_id' => $fixture['tenant']->id,
        'booking_id' => $booking->id,
        'opened_by_user_id' => $fixture['user']->id,
        'category' => 'refund',
        'subject' => 'Operator support queue entry',
        'status' => 'open',
        'priority' => 'normal',
    ]);
    $case->messages()->create([
        'tenant_id' => $fixture['tenant']->id,
        'author_user_id' => $fixture['user']->id,
        'audience' => 'passenger',
        'body' => 'Please check my refund.',
    ]);

    $staff = companySupportStaff($fixture);
    $this->actingAs($staff);
    Filament::setTenant($fixture['tenant']);

    Livewire::test(CompanySupportCases::class)
        ->assertSee('Operator support queue entry')
        ->assertSee('Please check my refund.')
        ->set('replyBody', 'We are checking the operator records.')
        ->call('sendReply')
        ->assertHasNoErrors()
        ->assertSee('تم إرسال الرد إلى المسافر.')
        ->set('nextStatus', 'triaged')
        ->set('transitionReason', 'The operator team accepted this support case.')
        ->call('updateCaseStatus')
        ->assertHasNoErrors()
        ->assertSee('تم تحديث حالة طلب الدعم.');

    expect($case->messages()->where('audience', 'operator')->count())->toBe(1)
        ->and($case->statusLogs()->where('new_status', 'triaged')->count())->toBe(1)
        ->and(DB::table('notifications')
            ->where('type', \Modules\Notifications\Notifications\SupportCaseActivityNotification::class)
            ->where('notifiable_id', $fixture['user']->getKey())
            ->count())->toBe(2);
});

it('does not allow the operator support page to expose another tenant cases', function (): void {
    $owner = tenantBookingFixture('company-support-owner');
    $booking = bookFixtureSeat($owner);
    BookingSupportCase::query()->create([
        'tenant_id' => $owner['tenant']->id,
        'booking_id' => $booking->id,
        'opened_by_user_id' => $owner['user']->id,
        'category' => 'other',
        'subject' => 'Owner tenant only',
        'status' => 'open',
        'priority' => 'normal',
    ]);

    $foreign = tenantBookingFixture('company-support-foreign');
    $foreignStaff = companySupportStaff($foreign);
    $this->actingAs($foreignStaff);
    Filament::setTenant($foreign['tenant']);

    Livewire::test(CompanySupportCases::class)
        ->assertDontSee('Owner tenant only');
});

it('assigns operator support cases only to staff in the active tenant', function (): void {
    $fixture = tenantBookingFixture('company-support-assignment');
    $booking = bookFixtureSeat($fixture);
    $case = BookingSupportCase::query()->create([
        'tenant_id' => $fixture['tenant']->id,
        'booking_id' => $booking->id,
        'opened_by_user_id' => $fixture['user']->id,
        'category' => 'refund',
        'subject' => 'Support assignment',
        'status' => 'open',
        'priority' => 'normal',
    ]);
    $staff = companySupportStaff($fixture);
    $foreign = (new ProvisionTenantAction())->execute(
        companyName: 'Foreign support tenant',
        adminName: 'Foreign Admin',
        adminEmail: 'foreign-support-'.str()->uuid().'@test.test',
        adminPassword: 'password',
    );
    $foreignStaff = companySupportStaff([
        'tenant' => $foreign['tenant'],
        'branch' => $foreign['branch'],
    ]);

    $this->actingAs($staff);
    Filament::setTenant($fixture['tenant']);

    Livewire::test(CompanySupportCases::class)
        ->set('assignedToUserId', $foreignStaff->id)
        ->set('assignmentReason', 'Cross-tenant assignment must not be allowed.')
        ->call('updateAssignment')
        ->assertStatus(422);

    expect($case->fresh()->assigned_to_user_id)->toBeNull();
});
