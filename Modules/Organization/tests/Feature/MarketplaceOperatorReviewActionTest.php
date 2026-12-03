<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use LogicException;
use Modules\Organization\Actions\ReviewMarketplaceOperatorAction;
use Modules\Organization\Enums\MarketplaceApprovalStatus;

function marketplacePlatformAdmin(): User
{
    $admin = User::query()->create([
        'name' => 'Marketplace Platform Reviewer',
        'email' => 'marketplace-reviewer-'.str()->uuid().'@test.test',
        'password' => bcrypt('password'),
    ]);

    $admin->forceFill(['is_platform_admin' => true])->save();

    return $admin;
}

it('approves a pending operator and records the reviewer decision', function (): void {
    $fixture = tenantBookingFixture('review-approve');
    $fixture['tenant']->update(['marketplace_status' => MarketplaceApprovalStatus::PendingReview]);
    $admin = marketplacePlatformAdmin();
    $this->actingAs($admin);

    $updated = app(ReviewMarketplaceOperatorAction::class)->execute(
        tenantId: $fixture['tenant']->id,
        actor: $admin,
        nextStatus: MarketplaceApprovalStatus::Approved,
    );

    $log = DB::table('marketplace_review_logs')
        ->where('tenant_id', $fixture['tenant']->id)
        ->latest('id')
        ->first();

    expect($updated->marketplace_status)->toBe(MarketplaceApprovalStatus::Approved)
        ->and($updated->isMarketplacePublishable())->toBeTrue()
        ->and($log)->not->toBeNull()
        ->and($log->previous_status)->toBe(MarketplaceApprovalStatus::PendingReview->value)
        ->and($log->new_status)->toBe(MarketplaceApprovalStatus::Approved->value)
        ->and($log->reviewed_by)->toBe($admin->id);
});

it('requires a reason to reject or suspend an operator', function (): void {
    $fixture = tenantBookingFixture('review-reason');
    $admin = marketplacePlatformAdmin();
    $this->actingAs($admin);

    expect(fn () => app(ReviewMarketplaceOperatorAction::class)->execute(
        tenantId: $fixture['tenant']->id,
        actor: $admin,
        nextStatus: MarketplaceApprovalStatus::Rejected,
    ))->toThrow(InvalidArgumentException::class, 'A reason is required');

    expect($fixture['tenant']->fresh()->marketplace_status)
        ->toBe(MarketplaceApprovalStatus::Approved);
});

it('only permits valid marketplace review state transitions', function (): void {
    $fixture = tenantBookingFixture('review-trans');
    $admin = marketplacePlatformAdmin();
    $this->actingAs($admin);

    expect(fn () => app(ReviewMarketplaceOperatorAction::class)->execute(
        tenantId: $fixture['tenant']->id,
        actor: $admin,
        nextStatus: MarketplaceApprovalStatus::Rejected,
        reason: 'The application is incomplete.',
    ))->toThrow(InvalidArgumentException::class, 'cannot transition from approved to rejected');

    $suspended = app(ReviewMarketplaceOperatorAction::class)->execute(
        tenantId: $fixture['tenant']->id,
        actor: $admin,
        nextStatus: MarketplaceApprovalStatus::Suspended,
        reason: 'Verification documents expired.',
    );

    expect($suspended->marketplace_status)->toBe(MarketplaceApprovalStatus::Suspended)
        ->and($suspended->isMarketplacePublishable())->toBeFalse();
});

it('refuses marketplace review decisions from non-platform users', function (): void {
    $fixture = tenantBookingFixture('review-forbidden');
    $ordinaryUser = User::query()->create([
        'name' => 'Ordinary User',
        'email' => 'ordinary-review-user-'.str()->uuid().'@test.test',
        'password' => bcrypt('password'),
    ]);

    expect(fn () => app(ReviewMarketplaceOperatorAction::class)->execute(
        tenantId: $fixture['tenant']->id,
        actor: $ordinaryUser,
        nextStatus: MarketplaceApprovalStatus::Suspended,
        reason: 'Attempted unauthorized suspension.',
    ))->toThrow(AuthorizationException::class);

    expect($fixture['tenant']->fresh()->marketplace_status)
        ->toBe(MarketplaceApprovalStatus::Approved);
});

it('allows a suspended operator to be re-approved after a successful review', function (): void {
    $fixture = tenantBookingFixture('review-resubmit');
    $admin = marketplacePlatformAdmin();
    $this->actingAs($admin);

    app(ReviewMarketplaceOperatorAction::class)->execute(
        tenantId: $fixture['tenant']->id,
        actor: $admin,
        nextStatus: MarketplaceApprovalStatus::Suspended,
        reason: 'Temporary suspension.',
    );

    // A suspended operator may be re-approved after a successful review.
    $approved = app(ReviewMarketplaceOperatorAction::class)->execute(
        tenantId: $fixture['tenant']->id,
        actor: $admin,
        nextStatus: MarketplaceApprovalStatus::Approved,
    );

    expect($approved->isMarketplacePublishable())->toBeTrue();
});


it('returns a rejected operator to pending review without granting public access', function (): void {
    $fixture = tenantBookingFixture('review-retry');
    $fixture['tenant']->update(['marketplace_status' => MarketplaceApprovalStatus::Rejected]);
    $admin = marketplacePlatformAdmin();
    $this->actingAs($admin);

    $pending = app(ReviewMarketplaceOperatorAction::class)->execute(
        tenantId: $fixture['tenant']->id,
        actor: $admin,
        nextStatus: MarketplaceApprovalStatus::PendingReview,
        reason: 'Operator submitted revised documents.',
    );

    expect($pending->marketplace_status)->toBe(MarketplaceApprovalStatus::PendingReview)
        ->and($pending->isMarketplacePublishable())->toBeFalse();
});


it('prevents marketplace review history from being updated or deleted', function (): void {
    $fixture = tenantBookingFixture('review-append');
    $admin = marketplacePlatformAdmin();
    $this->actingAs($admin);

    app(ReviewMarketplaceOperatorAction::class)->execute(
        tenantId: $fixture['tenant']->id,
        actor: $admin,
        nextStatus: MarketplaceApprovalStatus::Suspended,
        reason: 'Verification evidence expired.',
    );

    $log = $fixture['tenant']->fresh()->marketplaceReviewLogs()->firstOrFail();

    expect(fn () => $log->update(['reason' => 'Tampered audit entry.']))
        ->toThrow(LogicException::class, 'append-only')
        ->and(fn () => $log->delete())
        ->toThrow(LogicException::class, 'append-only')
        ->and(DB::table('marketplace_review_logs')->where('id', $log->id)->exists())
        ->toBeTrue();
});
