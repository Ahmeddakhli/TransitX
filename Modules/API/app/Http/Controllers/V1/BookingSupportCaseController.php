<?php

declare(strict_types=1);

namespace Modules\API\Http\Controllers\V1;

use App\Http\Concerns\ApiResponds;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Modules\Booking\Models\Booking;
use Modules\Booking\Models\BookingSupportCase;
use Modules\Booking\Models\BookingSupportCaseMessage;
use Modules\Booking\Models\BookingSupportCaseStatusLog;
use Modules\Identity\Enums\RoleName;
use Spatie\Permission\PermissionRegistrar;

class BookingSupportCaseController extends Controller
{
    use ApiResponds;

    private const CATEGORIES = [
        'trip_cancellation',
        'operator_no_show',
        'overbooking',
        'ticket_qr',
        'payment',
        'refund',
        'accessibility',
        'safety',
        'other',
    ];

    /**
     * List support cases attached to a booking for its passenger or operator staff.
     */
    public function forBooking(Request $request, string $bookingId): JsonResponse
    {
        $user = $this->authenticatedUser($request);
        $booking = Booking::query()->findOrFail($bookingId);

        if (! $this->isPassengerOwner($booking, $user) && ! $this->isOperatorStaff($user, $booking->tenant_id)) {
            abort(404);
        }

        $cases = BookingSupportCase::query()
            ->where('booking_id', $booking->getKey())
            ->with(['messages', 'statusLogs', 'assignmentLogs', 'assignedTo:id,name'])
            ->latest('created_at')
            ->get()
            ->map(fn (BookingSupportCase $case): array => $this->presentCase(
                $case,
                $this->isOperatorStaff($user, $case->tenant_id),
            ));

        return $this->respondSuccess(['cases' => $cases]);
    }

    /**
     * Passenger creates a booking-linked support case.
     */
    public function store(Request $request, string $bookingId): JsonResponse
    {
        $user = $this->authenticatedUser($request);
        $booking = Booking::query()->findOrFail($bookingId);

        if (! $this->isPassengerOwner($booking, $user)) {
            abort(404);
        }

        $validated = $request->validate([
            'category' => ['required', 'string', 'in:'.implode(',', self::CATEGORIES)],
            'subject' => ['required', 'string', 'max:180'],
            'description' => ['required', 'string', 'min:5', 'max:5000'],
        ]);

        /** @var BookingSupportCase $case */
        $case = DB::transaction(function () use ($booking, $user, $validated): BookingSupportCase {
            $case = BookingSupportCase::query()->create([
                'tenant_id' => $booking->tenant_id,
                'booking_id' => $booking->getKey(),
                'opened_by_user_id' => $user->getKey(),
                'category' => $validated['category'],
                'subject' => $validated['subject'],
                'status' => 'open',
                'priority' => 'normal',
            ]);

            $case->messages()->create([
                'tenant_id' => $booking->tenant_id,
                'author_user_id' => $user->getKey(),
                'audience' => 'passenger',
                'body' => $validated['description'],
            ]);

            $case->statusLogs()->create([
                'tenant_id' => $booking->tenant_id,
                'actor_user_id' => $user->getKey(),
                'previous_status' => null,
                'new_status' => 'open',
                'reason' => 'Passenger opened the support case.',
            ]);

            return $case;
        });

        app(\Modules\Notifications\Services\SupportCaseNotificationService::class)
            ->notifyOperatorStaff($case, (string) $case->getKey(), 'opened');

        return $this->respondCreated([
            'case' => $this->presentCase($case, false),
        ], 'Support case opened.');
    }

    /**
     * Operator's tenant-scoped case queue. Existing cases remain accessible while suspended.
     */
    public function index(Request $request): JsonResponse
    {
        $user = $this->authenticatedUser($request);
        /** @var \Modules\Organization\Models\Tenant $tenant */
        $tenant = app('currentTenant');

        abort_unless($this->isOperatorStaff($user, (string) $tenant->getKey()), 403);

        $filters = $request->validate([
            'status' => ['sometimes', 'string', 'in:open,triaged,awaiting_operator,awaiting_passenger,escalated,resolved,closed,disputed'],
            'category' => ['sometimes', 'string', 'in:'.implode(',', self::CATEGORIES)],
            'assigned_to_me' => ['sometimes', 'boolean'],
        ]);

        $cases = BookingSupportCase::query()
            ->with(['booking:id,reference_number,status', 'messages', 'statusLogs', 'assignmentLogs', 'assignedTo:id,name'])
            ->when($filters['status'] ?? null, fn (\Illuminate\Database\Eloquent\Builder $query, string $status): \Illuminate\Database\Eloquent\Builder => $query->where('status', $status))
            ->when($filters['category'] ?? null, fn (\Illuminate\Database\Eloquent\Builder $query, string $category): \Illuminate\Database\Eloquent\Builder => $query->where('category', $category))
            ->when(filter_var($filters['assigned_to_me'] ?? false, FILTER_VALIDATE_BOOLEAN), fn (\Illuminate\Database\Eloquent\Builder $query): \Illuminate\Database\Eloquent\Builder => $query->where('assigned_to_user_id', $user->getKey()))
            ->latest('created_at')
            ->paginate(20);

        return $this->respondSuccess([
            'cases' => collect($cases->items())
                ->map(fn (BookingSupportCase $case): array => $this->presentCase($case, true))
                ->values(),
            'meta' => [
                'current_page' => $cases->currentPage(),
                'last_page' => $cases->lastPage(),
                'per_page' => $cases->perPage(),
                'total' => $cases->total(),
            ],
        ]);
    }

    /**
     * View a case. Passengers never receive internal operator notes.
     */
    public function show(Request $request, string $id): JsonResponse
    {
        $case = BookingSupportCase::query()->findOrFail($id);
        $user = $this->authenticatedUser($request);
        $operator = $this->isOperatorStaff($user, $case->tenant_id);

        $this->assertCaseParticipant($case, $user, $operator);

        return $this->respondSuccess([
            'case' => $this->presentCase($case, $operator),
        ]);
    }

    /**
     * Append a passenger-visible message, operator reply, or operator-only internal note.
     */
    public function addMessage(Request $request, string $id): JsonResponse
    {
        $case = BookingSupportCase::query()->findOrFail($id);
        $user = $this->authenticatedUser($request);
        $operator = $this->isOperatorStaff($user, $case->tenant_id);

        $this->assertCaseParticipant($case, $user, $operator);

        $validated = $request->validate([
            'body' => ['required', 'string', 'min:1', 'max:5000'],
            'audience' => ['nullable', 'string', 'in:operator,internal'],
        ]);

        if (! $operator && $request->filled('audience')) {
            abort(403, 'Passengers cannot create operator-only messages.');
        }

        $result = DB::transaction(function () use ($case, $user, $validated): array {
            $locked = BookingSupportCase::query()
                ->where('tenant_id', $case->tenant_id)
                ->whereKey($case->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->status === 'closed') {
                abort(409, 'Closed support cases must be reopened by operator staff before adding messages.');
            }

            $operator = $this->isOperatorStaff($user, $locked->tenant_id);
            $this->assertCaseParticipant($locked, $user, $operator);

            $message = $locked->messages()->create([
                'tenant_id' => $locked->tenant_id,
                'author_user_id' => $user->getKey(),
                'audience' => $operator ? ($validated['audience'] ?? 'operator') : 'passenger',
                'body' => $validated['body'],
            ]);

            return ['message' => $message, 'operator' => $operator];
        });

        /** @var BookingSupportCaseMessage $message */
        $message = $result['message'];
        $notifications = app(\Modules\Notifications\Services\SupportCaseNotificationService::class);

        if ($result['operator']) {
            if ($message->audience === 'operator') {
                $notifications->notifyPassenger($case, (string) $message->getKey(), 'operator_reply');
            }
        } else {
            $notifications->notifyOperatorStaff($case, (string) $message->getKey(), 'passenger_reply');
        }

        return $this->respondCreated([
            'message' => [
                'id' => $message->getKey(),
                'audience' => $message->audience,
                'body' => $message->body,
                'created_at' => $message->created_at,
            ],
        ], 'Message added.');
    }

    /**
     * Assign or unassign a case to staff belonging to the same operator.
     * Every change is recorded in an append-only assignment history.
     */
    public function assign(Request $request, string $id): JsonResponse
    {
        $case = BookingSupportCase::query()->findOrFail($id);
        $actor = $this->authenticatedUser($request);

        abort_unless($this->isOperatorStaff($actor, $case->tenant_id), 403);

        $validated = $request->validate([
            'assigned_to_user_id' => ['present', 'nullable', 'uuid', 'exists:users,id'],
            'reason' => ['required', 'string', 'min:3', 'max:1000'],
        ]);

        $assigneeId = $validated['assigned_to_user_id'];
        $assignee = $assigneeId === null ? null : User::query()->whereKey($assigneeId)->firstOrFail();

        if ($assignee !== null && ! $this->isOperatorStaff($assignee, $case->tenant_id)) {
            abort(422, 'The assignee must be authorized staff of this operator.');
        }

        $updated = DB::transaction(function () use ($case, $actor, $assigneeId, $validated): BookingSupportCase {
            $locked = BookingSupportCase::query()->whereKey($case->getKey())->lockForUpdate()->firstOrFail();
            $previousAssigneeId = $locked->assigned_to_user_id;

            if ($previousAssigneeId === $assigneeId) {
                return $locked;
            }

            \Modules\Booking\Models\BookingSupportCaseAssignmentLog::query()->create([
                'tenant_id' => $locked->tenant_id,
                'support_case_id' => $locked->getKey(),
                'previous_assignee_user_id' => $previousAssigneeId,
                'assigned_to_user_id' => $assigneeId,
                'assigned_by_user_id' => $actor->getKey(),
                'reason' => $validated['reason'] ?? null,
                'created_at' => now(),
            ]);

            $locked->assigned_to_user_id = $assigneeId;
            $locked->save();

            return $locked->refresh();
        });

        return $this->respondSuccess([
            'case' => $this->presentCase($updated, true),
        ], 'Support case assignment updated.');
    }

    /**
     * Operator staff move a case through the manually managed support lifecycle.
     * No response deadline or automatic escalation is inferred by this endpoint.
     */
    public function updateStatus(Request $request, string $id): JsonResponse
    {
        $case = BookingSupportCase::query()->findOrFail($id);
        $user = $this->authenticatedUser($request);

        abort_unless($this->isOperatorStaff($user, $case->tenant_id), 403);

        $validated = $request->validate([
            'status' => ['required', 'string', 'in:triaged,awaiting_operator,awaiting_passenger,escalated,resolved,closed,disputed'],
            'reason' => ['required', 'string', 'min:3', 'max:1000'],
        ]);

        /** @var array{0: BookingSupportCase, 1: string|null} $transactionResult */
        $transactionResult = DB::transaction(function () use ($case, $user, $validated): array {
            $locked = BookingSupportCase::query()
                ->where('tenant_id', $case->tenant_id)
                ->whereKey($case->getKey())
                ->lockForUpdate()
                ->firstOrFail();
            $next = $validated['status'];
            $current = $locked->status;

            if ($next === $current) {
                return [$locked, null];
            }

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
                abort(409, "Support case cannot transition from {$current} to {$next}.");
            }

            $statusLog = BookingSupportCaseStatusLog::query()->create([
                'tenant_id' => $locked->tenant_id,
                'support_case_id' => $locked->getKey(),
                'actor_user_id' => $user->getKey(),
                'previous_status' => $current,
                'new_status' => $next,
                'reason' => $validated['reason'],
                'created_at' => now(),
            ]);

            $locked->status = $next;
            $locked->save();
            $locked->refresh();

            return [$locked, (string) $statusLog->getKey()];
        });

        [$updated, $statusLogId] = $transactionResult;

        if ($statusLogId !== null) {
            app(\\Modules\\Notifications\\Services\\SupportCaseNotificationService::class)
                ->notifyPassenger($updated, $statusLogId, 'status');
        }

        return $this->respondSuccess([
            'case' => $this->presentCase($updated, true),
        ], 'Support case status updated.');
    }

    /**
     * @return array<string, mixed>
     */
    private function presentCase(BookingSupportCase $case, bool $operator): array
    {
        $case->loadMissing(['booking:id,reference_number,status', 'messages', 'statusLogs', 'assignmentLogs', 'assignedTo:id,name']);

        $messages = $case->messages
            ->filter(fn (BookingSupportCaseMessage $message): bool => $operator || $message->audience !== 'internal')
            ->map(fn (BookingSupportCaseMessage $message): array => [
                'id' => $message->getKey(),
                'audience' => $message->audience,
                'body' => $message->body,
                'created_at' => $message->created_at,
            ])
            ->values();

        $result = [
            'id' => $case->getKey(),
            'booking_id' => $case->booking_id,
            'booking_reference' => $case->booking?->reference_number,
            'category' => $case->category,
            'subject' => $case->subject,
            'status' => $case->status,
            'priority' => $case->priority,
            'assigned_to_user_id' => $operator ? $case->assigned_to_user_id : null,
            'assigned_to' => $operator && $case->assignedTo !== null ? [
                'id' => $case->assignedTo->getKey(),
                'name' => $case->assignedTo->name,
            ] : null,
            'messages' => $messages,
            'created_at' => $case->created_at,
            'updated_at' => $case->updated_at,
        ];

        if ($operator) {
            $result['assignment_history'] = $case->assignmentLogs
                ->map(fn ($log): array => [
                    'previous_assignee_user_id' => $log->previous_assignee_user_id,
                    'assigned_to_user_id' => $log->assigned_to_user_id,
                    'assigned_by_user_id' => $log->assigned_by_user_id,
                    'reason' => $log->reason,
                    'created_at' => $log->created_at,
                ])
                ->values();

            $result['status_history'] = $case->statusLogs->map(fn (BookingSupportCaseStatusLog $log): array => [
                'previous_status' => $log->previous_status,
                'new_status' => $log->new_status,
                'reason' => $log->reason,
                'created_at' => $log->created_at,
            ])->values();
        }

        return $result;
    }

    private function assertCaseParticipant(BookingSupportCase $case, User $user, bool $operator): void
    {
        if ($operator) {
            return;
        }

        if ($case->opened_by_user_id !== $user->getKey()
            || ! $this->isPassengerOwner($case->booking()->withTrashed()->firstOrFail(), $user)) {
            abort(404);
        }
    }

    private function authenticatedUser(Request $request): User
    {
        $user = $request->user();

        abort_unless($user instanceof User, 403);

        return $user;
    }

    private function isPassengerOwner(Booking $booking, User $user): bool
    {
        return $booking->passenger()
            ->withoutGlobalScopes()
            ->where('user_id', $user->getKey())
            ->exists();
    }

    private function isOperatorStaff(User $user, string $tenantId): bool
    {
        $isEmployee = $user->employee()
            ->withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->exists();

        $registrar = app(PermissionRegistrar::class);
        $previousTeamId = $registrar->getPermissionsTeamId();

        try {
            $registrar->setPermissionsTeamId($tenantId);

            return $isEmployee && RoleName::isCounterStaff($user);
        } finally {
            $registrar->setPermissionsTeamId($previousTeamId);
        }
    }
}
