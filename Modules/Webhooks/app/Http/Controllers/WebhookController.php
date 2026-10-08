<?php

declare(strict_types=1);

namespace Modules\Webhooks\Http\Controllers;

use App\Http\Concerns\ApiResponds;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Str;
use Modules\Identity\Enums\RoleName;
use Modules\Webhooks\Models\Webhook;
use Modules\Webhooks\Models\WebhookDelivery;

/**
 * Tenant-scoped webhook subscription management. All queries rely on the
 * TenantOwnedScope global scope bound by the `tenant.scope` middleware.
 *
 * Company Admins only: a webhook receives every subscribed event with its
 * passenger data, so anyone who can register one can exfiltrate bookings.
 */
class WebhookController extends Controller
{
    use ApiResponds;

    public function __construct()
    {
        $this->middleware(static function (Request $request, Closure $next): mixed {
            if ($request->user()?->hasRole(RoleName::CompanyAdmin->value) !== true) {
                return response()->json([
                    'success' => false,
                    'data' => null,
                    'message' => 'Only company administrators may manage webhooks.',
                ], 403);
            }

            return $next($request);
        });
    }

    /**
     * List all webhooks for the authenticated tenant.
     */
    public function index(): JsonResponse
    {
        $webhooks = Webhook::query()
            ->orderBy('created_at', 'desc')
            ->get();

        return $this->respondSuccess($webhooks);
    }

    /**
     * Create a new webhook subscription.
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'url' => ['required', 'url', 'max:2048'],
            'events' => ['required', 'array', 'min:1'],
            'events.*' => ['required', 'string', 'in:' . implode(',', $this->validEvents())],
        ]);

        $webhook = Webhook::query()->create([
            'name' => $validated['name'],
            'url' => $validated['url'],
            'secret' => Str::random(32),
            'events' => $validated['events'],
            'is_active' => true,
        ]);

        return $this->respondCreated($webhook, 'Webhook created successfully');
    }

    /**
     * Show a specific webhook.
     */
    public function show(string $id): JsonResponse
    {
        $webhook = Webhook::query()->find($id);

        if ($webhook === null) {
            return $this->respondError('Webhook not found', 404);
        }

        return $this->respondSuccess($webhook);
    }

    /**
     * Update a webhook subscription.
     */
    public function update(Request $request, string $id): JsonResponse
    {
        $webhook = Webhook::query()->find($id);

        if ($webhook === null) {
            return $this->respondError('Webhook not found', 404);
        }

        $validated = $request->validate([
            'name' => ['sometimes', 'string', 'max:255'],
            'url' => ['sometimes', 'url', 'max:2048'],
            'events' => ['sometimes', 'array', 'min:1'],
            'events.*' => ['required', 'string', 'in:' . implode(',', $this->validEvents())],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $webhook->update($validated);

        return $this->respondSuccess($webhook->refresh(), 'Webhook updated successfully');
    }

    /**
     * Delete a webhook subscription.
     */
    public function destroy(string $id): JsonResponse
    {
        $webhook = Webhook::query()->find($id);

        if ($webhook === null) {
            return $this->respondError('Webhook not found', 404);
        }

        $webhook->delete();

        return $this->respondSuccess(message: 'Webhook deleted successfully');
    }

    /**
     * List deliveries for a webhook.
     */
    public function deliveries(string $id): JsonResponse
    {
        $webhook = Webhook::query()->find($id);

        if ($webhook === null) {
            return $this->respondError('Webhook not found', 404);
        }

        $deliveries = WebhookDelivery::query()
            ->where('webhook_id', $webhook->id)
            ->orderBy('created_at', 'desc')
            ->paginate(20);

        return $this->respondSuccess($deliveries);
    }

    /**
     * Rotate the webhook secret.
     */
    public function rotateSecret(string $id): JsonResponse
    {
        $webhook = Webhook::query()->find($id);

        if ($webhook === null) {
            return $this->respondError('Webhook not found', 404);
        }

        $webhook->update([
            'secret' => Str::random(32),
        ]);

        return $this->respondSuccess(['secret' => $webhook->refresh()->secret], 'Webhook secret rotated successfully');
    }

    /**
     * @return string[]
     */
    private function validEvents(): array
    {
        return [
            'booking.created',
            'booking.confirmed',
            'booking.refunded',
            'seat_hold.expired',
            'trip.status_changed',
        ];
    }
}
