<?php

declare(strict_types=1);

namespace Modules\API\Http\Controllers\V1;

use App\Http\Concerns\ApiResponds;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * FCM device-token registry for the mobile apps.
 *
 * The Flutter client registers its token on login / token refresh and
 * removes it on logout so pushes stop reaching signed-out devices.
 */
class DeviceTokenController extends Controller
{
    use ApiResponds;

    /**
     * A user keeps at most this many device tokens (oldest evicted first).
     */
    private const MAX_TOKENS = 5;

    /**
     * Register the calling device's FCM token.
     *
     * POST /api/v1/device-tokens
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'token' => 'required|string|min:10|max:4096',
        ]);

        /** @var User $user */
        $user = $request->user();

        $tokens = $user->routeNotificationForFcm();
        $tokens = array_values(array_filter($tokens, fn (string $t): bool => $t !== $validated['token']));
        $tokens[] = $validated['token'];
        $tokens = array_slice($tokens, -self::MAX_TOKENS);

        $user->forceFill(['fcm_tokens' => $tokens])->save();

        return $this->respondSuccess(
            ['registered' => true],
            'Device token registered successfully',
        );
    }

    /**
     * Remove the calling device's FCM token (logout).
     *
     * DELETE /api/v1/device-tokens
     */
    public function destroy(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'token' => 'required|string|min:10|max:4096',
        ]);

        /** @var User $user */
        $user = $request->user();

        $tokens = array_values(array_filter(
            $user->routeNotificationForFcm(),
            fn (string $t): bool => $t !== $validated['token'],
        ));

        $user->forceFill(['fcm_tokens' => $tokens])->save();

        return $this->respondSuccess(
            ['removed' => true],
            'Device token removed successfully',
        );
    }
}
