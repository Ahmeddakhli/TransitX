<?php

declare(strict_types=1);

namespace App\Filament\Company\Pages;

use App\Models\User;
use Filament\Facades\Filament;
use Filament\Pages\Page;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Modules\Booking\Models\BookingSupportCase;
use Modules\Booking\Models\BookingSupportCaseAssignmentLog;
use Modules\Booking\Models\BookingSupportCaseStatusLog;
use Modules\Identity\Enums\RoleName;
use Modules\Organization\Models\Employee;
use Modules\Organization\Models\Tenant;
use Spatie\Permission\PermissionRegistrar;

class SupportCases extends Page
{
    protected string $view = 'filament.company.pages.support-cases';

    protected static string | \BackedEnum | null $navigationIcon = 'heroicon-o-chat-bubble-left-right';

    protected static ?string $slug = 'support-cases';

    protected static ?int $navigationSort = 6;

    public string $statusFilter = 'open';

    public ?string $selectedCaseId = null;

    public string $replyBody = '';

    public string $replyAudience = 'operator';

    public string $nextStatus = '';

    public string $transitionReason = '';

    public ?string $assignedToUserId = null;

    public string $assignmentReason = '';

    public string $notice = '';

    public function getTitle(): string
    {
        return __('Support cases');
    }

    public static function getNavigationLabel(): string
    {
        return __('Support cases');
    }

    public static function canAccess(): bool
    {
        $user = auth()->user();
        $tenant = Filament::getTenant();

        return $user instanceof User
            && $tenant instanceof Tenant
            && $user->canAccessTenant($tenant)
            && $user->hasAnyPanelRole([
                RoleName::CompanyAdmin,
                RoleName::BranchManager,
                RoleName::Dispatcher,
            ]);
    }

    public function mount(): void
    {
        $this->assertOperatorAccess();

        $first = $this->caseQuery()->latest('created_at')->value('id');
        $this->selectedCaseId = $first === null ? null : (string) $first;
        $this->loadSelectedCaseDefaults();
    }

    public function updatedStatusFilter(): void
    {
        $this->selectedCaseId = $this->caseQuery()
            ->when($this->statusFilter !== '', fn (Builder $query): Builder => $query->where('status', $this->statusFilter))
            ->latest('created_at')
            ->value('id');

        $this->selectedCaseId = $this->selectedCaseId === null ? null : (string) $this->selectedCaseId;
        $this->loadSelectedCaseDefaults();
    }

    public function selectCase(string $caseId): void
    {
        $case = $this->caseQuery()->whereKey($caseId)->firstOrFail();
        $this->selectedCaseId = (string) $case->getKey();
        $this->loadSelectedCaseDefaults();
        $this->notice = '';
    }

    public function sendReply(): void
    {
        $validated = $this->validate([
            'replyBody' => ['required', 'string', 'min:1', 'max:5000'],
            'replyAudience' => ['required', 'string', 'in:operator,internal'],
        ]);

        $user = $this->operatorUser();
        [$case, $message] = DB::transaction(function () use ($user, $validated): array {
            $case = $this->selectedCaseForUpdate();

            if ($case->status === 'closed') {
                abort(409, __('Closed support cases must be reopened before adding messages.'));
            }

            $message = $case->messages()->create([
                'tenant_id' => $case->tenant_id,
                'author_user_id' => $user->getKey(),
                'audience' => $validated['replyAudience'],
                'body' => $validated['replyBody'],
            ]);

            return [$case, $message];
        });

        if ($message->audience === 'operator') {
            app(\Modules\Notifications\Services\SupportCaseNotificationService::class)
                ->notifyPassenger($case, (string) $message->getKey(), 'operator_reply');
        }

        $this->replyBody = '';
        $this->notice = __('Support reply sent.');
    }

    public function updateCaseStatus(): void
    {
        $validated = $this->validate([
            'nextStatus' => ['required', 'string', 'in:triaged,awaiting_operator,awaiting_passenger,escalated,resolved,closed,disputed'],
            'transitionReason' => ['required', 'string', 'min:3', 'max:1000'],
        ]);

        $user = $this->operatorUser();
        [$case, $statusLog] = DB::transaction(function () use ($user, $validated): array {
            $case = $this->selectedCaseForUpdate();
            $next = $validated['nextStatus'];
            $current = $case->status;
            $allowed = [
                'open' => ['triaged', 'awaiting_operator', 'awaiting_passenger', 'escalated', 'resolved', 'disputed'],
                'triaged' => ['awaiting_operator', 'awaiting_passenger', 'escalated', 'resolved', 'disputed'],
                'awaiting_operator' => ['awaiting_passenger', 'escalated', 'resolved', 'disputed'],
                'awaiting_passenger' => ['triaged', 'awaiting_operator', 'escalated', 'resolved', 'disputed'],
                'escalated' => ['triaged', 'awaiting_operator', 'awaiting_passenger', 'resolved', 'disputed'],
                'resolved' => ['triaged', 'closed', 'disputed'],
                'disputed' => ['resolved', 'closed'],
                'closed' => ['triaged'],
            ];

            if (! in_array($next, $allowed[$current] ?? [], true)) {
                abort(409, __('This support status transition is not allowed.'));
            }

            $statusLog = BookingSupportCaseStatusLog::query()->create([
                'tenant_id' => $case->tenant_id,
                'support_case_id' => $case->getKey(),
                'actor_user_id' => $user->getKey(),
                'previous_status' => $current,
                'new_status' => $next,
                'reason' => $validated['transitionReason'],
                'created_at' => now(),
            ]);

            $case->status = $next;
            $case->save();

            return [$case, $statusLog];
        });

        app(\Modules\Notifications\Services\SupportCaseNotificationService::class)
            ->notifyPassenger($case, (string) $statusLog->getKey(), 'status');

        $this->transitionReason = '';
        $this->nextStatus = '';
        $this->notice = __('Support case status updated.');
        $this->loadSelectedCaseDefaults();
    }

    public function updateAssignment(): void
    {
        $validated = $this->validate([
            'assignedToUserId' => ['nullable', 'uuid'],
            'assignmentReason' => ['required', 'string', 'min:3', 'max:1000'],
        ]);

        $user = $this->operatorUser();
        $tenantId = $this->operatorTenantId();
        $assigneeId = $validated['assignedToUserId'] ?: null;

        if ($assigneeId !== null && ! $this->isCounterStaff(User::query()->whereKey($assigneeId)->firstOrFail(), $tenantId)) {
            abort(422, __('The assignee must be authorized staff of this operator.'));
        }

        DB::transaction(function () use ($user, $assigneeId, $validated): void {
            $case = $this->selectedCaseForUpdate();
            $previous = $case->assigned_to_user_id;

            if ($previous === $assigneeId) {
                return;
            }

            BookingSupportCaseAssignmentLog::query()->create([
                'tenant_id' => $case->tenant_id,
                'support_case_id' => $case->getKey(),
                'previous_assignee_user_id' => $previous,
                'assigned_to_user_id' => $assigneeId,
                'assigned_by_user_id' => $user->getKey(),
                'reason' => $validated['assignmentReason'],
                'created_at' => now(),
            ]);

            $case->assigned_to_user_id = $assigneeId;
            $case->save();
        });

        $this->assignmentReason = '';
        $this->notice = __('Support case assignment updated.');
        $this->loadSelectedCaseDefaults();
    }


    public function categoryLabel(string $category): string
    {
        return match ($category) {
            'trip_cancellation' => __('Trip cancellation'),
            'operator_no_show' => __('Operator no show'),
            'overbooking' => __('Overbooking'),
            'ticket_qr' => __('Ticket QR'),
            'payment' => __('Payment'),
            'refund' => __('Refund'),
            'accessibility' => __('Accessibility'),
            'safety' => __('Safety'),
            'other' => __('Other'),
            default => $category,
        };
    }

    public function statusLabel(string $status): string
    {
        return match ($status) {
            'open' => __('Open'),
            'triaged' => __('Triaged'),
            'awaiting_operator' => __('Awaiting Operator'),
            'awaiting_passenger' => __('Awaiting Passenger'),
            'escalated' => __('Escalated'),
            'resolved' => __('Resolved'),
            'closed' => __('Closed'),
            'disputed' => __('Disputed'),
            default => $status,
        };
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        $tenantId = $this->operatorTenantId();
        $cases = $this->caseQuery()
            ->with(['booking:id,reference_number', 'openedBy:id,name', 'assignedTo:id,name'])
            ->when($this->statusFilter !== '', fn (Builder $query): Builder => $query->where('status', $this->statusFilter))
            ->latest('created_at')
            ->limit(100)
            ->get();

        $selected = $this->selectedCaseId === null
            ? null
            : $this->caseQuery()->with([
                'booking:id,reference_number',
                'openedBy:id,name',
                'assignedTo:id,name',
                'messages.author:id,name',
                'statusLogs.actor:id,name',
                'assignmentLogs.previousAssignee:id,name',
                'assignmentLogs.assignedTo:id,name',
                'assignmentLogs.assignedBy:id,name',
            ])->whereKey($this->selectedCaseId)->first();

        $employeeIds = Employee::query()
            ->withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->pluck('user_id');

        $staffOptions = User::query()
            ->whereIn('id', $employeeIds)
            ->orderBy('name')
            ->get(['id', 'name'])
            ->filter(fn (User $staff): bool => $this->isCounterStaff($staff, $tenantId))
            ->mapWithKeys(fn (User $staff): array => [$staff->getKey() => $staff->name])
            ->all();

        return [
            'cases' => $cases,
            'selectedCase' => $selected,
            'staffOptions' => $staffOptions,
        ];
    }

    private function loadSelectedCaseDefaults(): void
    {
        $selected = $this->selectedCaseId === null
            ? null
            : $this->caseQuery()->whereKey($this->selectedCaseId)->first();

        $this->assignedToUserId = $selected?->assigned_to_user_id;
    }

    private function selectedCaseForUpdate(): BookingSupportCase
    {
        abort_if($this->selectedCaseId === null, 404);

        return $this->caseQuery()->whereKey($this->selectedCaseId)->lockForUpdate()->firstOrFail();
    }

    /**
     * @return Builder<BookingSupportCase>
     */
    private function caseQuery(): Builder
    {
        return BookingSupportCase::query()->where('tenant_id', $this->operatorTenantId());
    }

    private function operatorUser(): User
    {
        $user = auth()->user();
        abort_unless($user instanceof User && $this->isCounterStaff($user, $this->operatorTenantId()), 403);

        return $user;
    }

    private function operatorTenantId(): string
    {
        $tenant = Filament::getTenant();
        abort_unless($tenant instanceof Tenant, 404);

        return (string) $tenant->getKey();
    }

    private function assertOperatorAccess(): void
    {
        $this->operatorUser();
    }

    private function isCounterStaff(User $user, string $tenantId): bool
    {
        $employee = $user->employee()->withoutGlobalScopes()->where('tenant_id', $tenantId)->exists();
        if (! $employee) {
            return false;
        }

        $registrar = app(PermissionRegistrar::class);
        $previous = $registrar->getPermissionsTeamId();

        try {
            $registrar->setPermissionsTeamId($tenantId);

            return RoleName::isCounterStaff($user);
        } finally {
            $registrar->setPermissionsTeamId($previous);
        }
    }
}
