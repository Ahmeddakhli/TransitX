<?php

declare(strict_types=1);

namespace Modules\API\Http\Controllers\V1;

use App\Http\Concerns\ApiResponds;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;
use Modules\Booking\Actions\RespondToOperatorRefundAction;

class OperatorRefundDecisionController extends Controller
{
    use ApiResponds;

    public function __construct(
        private readonly RespondToOperatorRefundAction $respondToRefund,
    ) {
    }

    public function store(Request $request, string $id): JsonResponse
    {
        $validated = $request->validate([
            'decision' => 'required|string|in:confirm,dispute',
            'reason' => 'nullable|string|max:500|required_if:decision,dispute',
            'operator_reference' => 'nullable|string|max:128',
            'evidence_note' => 'nullable|string|max:1000',
        ]);

        $actor = $request->user();

        if (! $actor instanceof User) {
            return $this->respondError('Authentication is required.', 401);
        }

        try {
            $refund = $this->respondToRefund->execute(
                bookingId: $id,
                actor: $actor,
                decision: $validated['decision'],
                reason: $validated['reason'] ?? null,
                operatorReference: $validated['operator_reference'] ?? null,
                evidenceNote: $validated['evidence_note'] ?? null,
            );
        } catch (InvalidArgumentException $exception) {
            return $this->respondError($exception->getMessage(), 409);
        }

        return $this->respondSuccess([
            'refund' => [
                'id' => $refund['id'],
                'booking_id' => $refund['booking_id'],
                'requested_amount' => (int) $refund['requested_amount'],
                'currency' => $refund['currency'],
                'status' => $refund['status'],
                'operator_reference' => $refund['operator_reference'],
                'operator_evidence_note' => $refund['operator_evidence_note'],
                'resolved_at' => $refund['resolved_at'],
            ],
        ], 'Operator refund response recorded.');
    }
}
