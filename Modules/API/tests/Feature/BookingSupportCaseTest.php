<?php

declare(strict_types=1);

function bookingSupportCounterStaff(array $fixture): \App\Models\User
{
    $staff = \App\Models\User::query()->create([
        'name' => 'Support Dispatcher',
        'email' => 'support-dispatcher-'.str()->uuid().'@test.test',
        'password' => bcrypt('password'),
    ]);

    \Modules\Organization\Models\Employee::query()->create([
        'tenant_id' => $fixture['tenant']->id,
        'branch_id' => $fixture['branch']->id,
        'user_id' => $staff->id,
        'title' => 'Dispatcher',
    ]);

    setPermissionsTeamId($fixture['tenant']->id);
    $staff->assignRole(\Modules\Identity\Enums\RoleName::Dispatcher->value);

    return $staff;
}

function openBookingSupportCase(array $fixture, \Modules\Booking\Models\Booking $booking): string
{
    \Laravel\Sanctum\Sanctum::actingAs($fixture['user']);

    $response = test()->postJson("/api/v1/bookings/{$booking->id}/support-cases", [
        'category' => 'refund',
        'subject' => 'Refund status needs clarification',
        'description' => 'Please explain the status of the operator refund.',
    ])->assertCreated()
        ->assertJsonPath('data.case.status', 'open');

    return (string) $response->json('data.case.id');
}

it('opens and lists a tenant-scoped support case for the booking passenger', function (): void {
    $fixture = tenantBookingFixture('support-open');
    $booking = bookFixtureSeat($fixture);
    $caseId = openBookingSupportCase($fixture, $booking);

    $this->getJson("/api/v1/bookings/{$booking->id}/support-cases")
        ->assertOk()
        ->assertJsonPath('data.cases.0.id', $caseId)
        ->assertJsonPath('data.cases.0.messages.0.body', 'Please explain the status of the operator refund.');

    $this->getJson("/api/v1/support-cases/{$caseId}")
        ->assertOk()
        ->assertJsonPath('data.case.id', $caseId);
});

it('does not expose another tenant support case by guessing its UUID', function (): void {
    $owner = tenantBookingFixture('support-owner');
    $booking = bookFixtureSeat($owner);
    $caseId = openBookingSupportCase($owner, $booking);

    $foreign = tenantBookingFixture('support-foreign');
    \Laravel\Sanctum\Sanctum::actingAs($foreign['user']);

    $this->getJson("/api/v1/support-cases/{$caseId}")
        ->assertNotFound();

    $this->getJson("/api/v1/bookings/{$booking->id}/support-cases")
        ->assertNotFound();
});

it('allows authorized operator staff to reply while hiding internal notes from passengers', function (): void {
    $fixture = tenantBookingFixture('support-messages');
    $booking = bookFixtureSeat($fixture);
    $caseId = openBookingSupportCase($fixture, $booking);
    $staff = bookingSupportCounterStaff($fixture);

    \Laravel\Sanctum\Sanctum::actingAs($staff);

    $this->getJson('/api/v1/support-cases')
        ->assertOk()
        ->assertJsonPath('data.cases.0.id', $caseId);

    $this->postJson("/api/v1/support-cases/{$caseId}/messages", [
        'body' => 'We are checking the operator records.',
        'audience' => 'operator',
    ])->assertCreated();

    $this->postJson("/api/v1/support-cases/{$caseId}/messages", [
        'body' => 'Internal note: verify the external cash reference before replying.',
        'audience' => 'internal',
    ])->assertCreated();

    \Laravel\Sanctum\Sanctum::actingAs($fixture['user']);

    $this->getJson("/api/v1/support-cases/{$caseId}")
        ->assertOk()
        ->assertJsonMissing(['body' => 'Internal note: verify the external cash reference before replying.'])
        ->assertJsonFragment(['body' => 'We are checking the operator records.']);

    \Laravel\Sanctum\Sanctum::actingAs($staff);

    $this->getJson("/api/v1/support-cases/{$caseId}")
        ->assertOk()
        ->assertJsonFragment(['body' => 'Internal note: verify the external cash reference before replying.']);
});

it('prevents passengers from creating internal notes and enforces reasoned support status transitions', function (): void {
    $fixture = tenantBookingFixture('support-status');
    $booking = bookFixtureSeat($fixture);
    $caseId = openBookingSupportCase($fixture, $booking);

    \Laravel\Sanctum\Sanctum::actingAs($fixture['user']);

    $this->postJson("/api/v1/support-cases/{$caseId}/messages", [
        'body' => 'Attempt to create an internal note.',
        'audience' => 'internal',
    ])->assertForbidden();

    $this->postJson("/api/v1/support-cases/{$caseId}/status", [
        'status' => 'resolved',
        'reason' => 'Passenger attempt.',
    ])->assertForbidden();

    $staff = bookingSupportCounterStaff($fixture);
    \Laravel\Sanctum\Sanctum::actingAs($staff);

    $this->postJson("/api/v1/support-cases/{$caseId}/status", [
        'status' => 'triaged',
    ])->assertUnprocessable();

    $this->postJson("/api/v1/support-cases/{$caseId}/status", [
        'status' => 'triaged',
        'reason' => 'The operator support team accepted the case for review.',
    ])->assertOk()
        ->assertJsonPath('data.case.status', 'triaged');

    $this->postJson("/api/v1/support-cases/{$caseId}/status", [
        'status' => 'closed',
        'reason' => 'Attempt to bypass the resolution step.',
    ])->assertStatus(409);

    expect(\Modules\Booking\Models\BookingSupportCaseStatusLog::query()
        ->where('support_case_id', $caseId)->count())->toBe(2);
});
