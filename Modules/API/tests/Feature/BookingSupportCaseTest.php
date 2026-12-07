<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;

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

function createBookingSupportCaseFixture(
    array $fixture,
    \Modules\Booking\Models\Booking $booking,
): \Modules\Booking\Models\BookingSupportCase {
    $case = \Modules\Booking\Models\BookingSupportCase::query()->create([
        'tenant_id' => $fixture['tenant']->id,
        'booking_id' => $booking->id,
        'opened_by_user_id' => $fixture['user']->id,
        'category' => 'refund',
        'subject' => 'Refund status needs clarification',
        'status' => 'open',
        'priority' => 'normal',
    ]);

    $case->messages()->create([
        'tenant_id' => $fixture['tenant']->id,
        'author_user_id' => $fixture['user']->id,
        'audience' => 'passenger',
        'body' => 'Please explain the status of the operator refund.',
    ]);

    $case->statusLogs()->create([
        'tenant_id' => $fixture['tenant']->id,
        'actor_user_id' => $fixture['user']->id,
        'previous_status' => null,
        'new_status' => 'open',
        'reason' => 'Passenger opened the support case.',
        'created_at' => now(),
    ]);

    return $case;
}

it('opens and lists a tenant-scoped support case for the booking passenger', function (): void {
    $fixture = tenantBookingFixture('support-open');
    $booking = bookFixtureSeat($fixture);

    \Laravel\Sanctum\Sanctum::actingAs($fixture['user']);

    $response = $this->postJson("/api/v1/bookings/{$booking->id}/support-cases", [
        'category' => 'refund',
        'subject' => 'Refund status needs clarification',
        'description' => 'Please explain the status of the operator refund.',
    ])->assertCreated()
        ->assertJsonPath('data.case.status', 'open');

    $caseId = (string) $response->json('data.case.id');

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
    $case = createBookingSupportCaseFixture($owner, $booking);
    $caseId = (string) $case->getKey();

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
    $case = createBookingSupportCaseFixture($fixture, $booking);
    $caseId = (string) $case->getKey();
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

    expect(DB::table('notifications')
        ->where('type', \Modules\Notifications\Notifications\SupportCaseActivityNotification::class)
        ->where('notifiable_id', $fixture['user']->getKey())
        ->count())->toBe(1);

    \Laravel\Sanctum\Sanctum::actingAs($staff);

    $this->getJson("/api/v1/support-cases/{$caseId}")
        ->assertOk()
        ->assertJsonFragment(['body' => 'Internal note: verify the external cash reference before replying.']);
});

it('prevents passengers from creating internal notes and enforces reasoned support status transitions', function (): void {
    $fixture = tenantBookingFixture('support-status');
    $booking = bookFixtureSeat($fixture);
    $case = createBookingSupportCaseFixture($fixture, $booking);
    $caseId = (string) $case->getKey();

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

it('keeps booking support access available after the operator is suspended', function (): void {
    $fixture = tenantBookingFixture('support-suspended');
    $booking = bookFixtureSeat($fixture);
    $fixture['tenant']->update([
        'status' => \Modules\Organization\Enums\TenantStatus::Suspended,
    ]);

    \Laravel\Sanctum\Sanctum::actingAs($fixture['user']);

    $response = $this->postJson("/api/v1/bookings/{$booking->id}/support-cases", [
        'category' => 'trip_cancellation',
        'subject' => 'Need help with a cancelled trip',
        'description' => 'Please confirm the support path for this existing booking.',
    ])->assertCreated();

    $caseId = (string) $response->json('data.case.id');

    $this->getJson("/api/v1/support-cases/{$caseId}")
        ->assertOk()
        ->assertJsonPath('data.case.status', 'open');

    $staff = bookingSupportCounterStaff($fixture);
    \Laravel\Sanctum\Sanctum::actingAs($staff);

    $this->getJson('/api/v1/support-cases')
        ->assertOk()
        ->assertJsonPath('data.cases.0.id', $caseId);
});

it('keeps support case status history append-only', function (): void {
    $fixture = tenantBookingFixture('support-append-only');
    $booking = bookFixtureSeat($fixture);
    $case = createBookingSupportCaseFixture($fixture, $booking);
    $log = $case->statusLogs()->firstOrFail();

    expect(fn () => $log->update(['reason' => 'Tampered history.']))
        ->toThrow(\LogicException::class, 'append-only');

    expect(fn () => $log->delete())
        ->toThrow(\LogicException::class, 'append-only');
});

it('requires operator reopening before a closed case can receive new messages', function (): void {
    $fixture = tenantBookingFixture('support-reopen');
    $booking = bookFixtureSeat($fixture);
    $case = createBookingSupportCaseFixture($fixture, $booking);
    $staff = bookingSupportCounterStaff($fixture);

    \Laravel\Sanctum\Sanctum::actingAs($staff);

    $this->postJson("/api/v1/support-cases/{$case->id}/status", [
        'status' => 'resolved',
        'reason' => 'The operator provided the agreed resolution.',
    ])->assertOk();

    $this->postJson("/api/v1/support-cases/{$case->id}/status", [
        'status' => 'closed',
        'reason' => 'The passenger accepted the resolution.',
    ])->assertOk()
        ->assertJsonPath('data.case.status', 'closed');

    \Laravel\Sanctum\Sanctum::actingAs($fixture['user']);

    $this->postJson("/api/v1/support-cases/{$case->id}/messages", [
        'body' => 'I need to add another detail after closure.',
    ])->assertStatus(409);

    expect($case->messages()->count())->toBe(1)
        ->and(DB::table('notifications')
            ->where('type', \Modules\Notifications\Notifications\SupportCaseActivityNotification::class)
            ->where('notifiable_id', $fixture['user']->getKey())
            ->count())->toBe(2);

    \Laravel\Sanctum\Sanctum::actingAs($staff);

    $this->postJson("/api/v1/support-cases/{$case->id}/status", [
        'status' => 'triaged',
        'reason' => 'Passenger provided new information and requested reopening.',
    ])->assertOk()
        ->assertJsonPath('data.case.status', 'triaged');

    expect($case->statusLogs()->count())->toBe(4);
});

it('rejects database writes that attach a support case to another tenant booking', function (): void {
    $owner = tenantBookingFixture('support-db-owner');
    $booking = bookFixtureSeat($owner);
    $foreign = tenantBookingFixture('support-db-foreign');

    expect(fn () => DB::transaction(fn () => DB::table('booking_support_cases')->insert([
        'id' => (string) str()->uuid(),
        'tenant_id' => $foreign['tenant']->id,
        'booking_id' => $booking->id,
        'opened_by_user_id' => $foreign['user']->id,
        'category' => 'refund',
        'subject' => 'Cross-tenant reference must fail',
        'status' => 'open',
        'priority' => 'normal',
        'created_at' => now(),
        'updated_at' => now(),
    ])))->toThrow(\Illuminate\Database\QueryException::class);
});

it('rejects messages and status history whose tenant does not own the support case', function (): void {
    $owner = tenantBookingFixture('support-child-owner');
    $booking = bookFixtureSeat($owner);
    $case = createBookingSupportCaseFixture($owner, $booking);
    $foreign = tenantBookingFixture('support-child-foreign');

    expect(fn () => DB::transaction(fn () => DB::table('booking_support_case_messages')->insert([
        'id' => (string) str()->uuid(),
        'tenant_id' => $foreign['tenant']->id,
        'support_case_id' => $case->id,
        'author_user_id' => $foreign['user']->id,
        'audience' => 'internal',
        'body' => 'Cross-tenant message must fail.',
        'created_at' => now(),
        'updated_at' => now(),
    ])))->toThrow(\Illuminate\Database\QueryException::class);

    expect(fn () => DB::transaction(fn () => DB::table('booking_support_case_status_logs')->insert([
        'id' => (string) str()->uuid(),
        'tenant_id' => $foreign['tenant']->id,
        'support_case_id' => $case->id,
        'actor_user_id' => $foreign['user']->id,
        'previous_status' => 'open',
        'new_status' => 'triaged',
        'reason' => 'Cross-tenant status log must fail.',
        'created_at' => now(),
    ])))->toThrow(\Illuminate\Database\QueryException::class);
});

it('keeps support conversation messages append-only', function (): void {
    $fixture = tenantBookingFixture('support-message-append-only');
    $booking = bookFixtureSeat($fixture);
    $case = createBookingSupportCaseFixture($fixture, $booking);
    $message = $case->messages()->firstOrFail();

    expect(fn () => $message->update(['body' => 'Tampered conversation history.']))
        ->toThrow(\LogicException::class, 'append-only');

    expect(fn () => $message->delete())
        ->toThrow(\LogicException::class, 'append-only');
});

it('assigns support cases only to authorized staff of the same operator and audits changes', function (): void {
    $fixture = tenantBookingFixture('support-assignment');
    $booking = bookFixtureSeat($fixture);
    $case = createBookingSupportCaseFixture($fixture, $booking);
    $dispatcher = bookingSupportCounterStaff($fixture);
    $assignee = bookingSupportCounterStaff($fixture);

    \Laravel\Sanctum\Sanctum::actingAs($dispatcher);

    $this->postJson("/api/v1/support-cases/{$case->id}/assignment", [
        'assigned_to_user_id' => $assignee->id,
        'reason' => 'Assigning the refund case to the operator support owner.',
    ])->assertOk()
        ->assertJsonPath('data.case.assigned_to_user_id', $assignee->id)
        ->assertJsonPath('data.case.assigned_to.name', $assignee->name)
        ->assertJsonCount(1, 'data.case.assignment_history');

    $foreignProvisioned = (new \Modules\Organization\Actions\ProvisionTenantAction())->execute(
        companyName: 'Fixture Co support-assignment-foreign',
        adminName: 'Admin support-assignment-foreign',
        adminEmail: 'fixture-admin-support-assignment-foreign@test.test',
        adminPassword: 'password',
    );
    $foreign = [
        'tenant' => $foreignProvisioned['tenant'],
        'branch' => $foreignProvisioned['branch'],
    ];
    $foreignStaff = bookingSupportCounterStaff($foreign);
    app()->instance('currentTenant', $fixture['tenant']);

    \Laravel\Sanctum\Sanctum::actingAs($assignee);

    $this->getJson('/api/v1/support-cases?assigned_to_me=1')
        ->assertOk()
        ->assertJsonPath('data.cases.0.id', $case->id);

    \Laravel\Sanctum\Sanctum::actingAs($dispatcher);

    $this->postJson("/api/v1/support-cases/{$case->id}/assignment", [
        'assigned_to_user_id' => $foreignStaff->id,
        'reason' => 'Attempt to assign the case across operator boundaries.',
    ])->assertUnprocessable();

    $this->postJson("/api/v1/support-cases/{$case->id}/assignment", [
        'assigned_to_user_id' => null,
        'reason' => 'Case returned to the unassigned queue.',
    ])->assertOk()
        ->assertJsonPath('data.case.assigned_to_user_id', null)
        ->assertJsonCount(2, 'data.case.assignment_history');

    $this->getJson('/api/v1/support-cases?assigned_to_me=1')
        ->assertOk()
        ->assertJsonCount(0, 'data.cases');

    expect(\Illuminate\Support\Facades\DB::table('booking_support_case_assignment_logs')
        ->where('support_case_id', $case->id)->count())->toBe(2);

    $assignmentLog = \Modules\Booking\Models\BookingSupportCaseAssignmentLog::query()
        ->where('support_case_id', $case->id)
        ->firstOrFail();

    expect(fn () => $assignmentLog->update(['reason' => 'Tampered assignment history.']))
        ->toThrow(\LogicException::class, 'append-only');

    expect(fn () => $assignmentLog->delete())
        ->toThrow(\LogicException::class, 'append-only');
});
