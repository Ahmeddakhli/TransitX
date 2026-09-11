<?php

declare(strict_types=1);

namespace Modules\API\Http\Controllers\V1;

use App\Http\Concerns\ApiResponds;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Modules\API\Http\Requests\V1\LoginRequest;
use Modules\API\Http\Requests\V1\RegisterRequest;
use Modules\API\Http\Requests\V1\SendOtpRequest;
use Modules\API\Http\Requests\V1\VerifyOtpRequest;
use Modules\Identity\Actions\AttemptLoginAction;
use Modules\Identity\Actions\RegisterAction;
use Modules\Identity\Actions\SendOtpAction;
use Modules\Identity\Actions\VerifyOtpAction;

class AuthController extends Controller
{
    use ApiResponds;

    public function login(LoginRequest $request, AttemptLoginAction $action): JsonResponse
    {
        $result = $action->execute(
            email: $request->validated('email'),
            password: $request->validated('password'),
            deviceName: $request->validated('device_name'),
        );

        $user = $result['user'];

        return $this->respondSuccess([
            'token' => $result['token'],
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'phone' => $user->phone,
                'type' => $user->actorType(),
                'locale' => $user->locale,
            ],
        ], 'Authenticated successfully');
    }

    public function register(RegisterRequest $request, RegisterAction $action): JsonResponse
    {
        $result = $action->execute(
            name: $request->validated('name'),
            email: $request->validated('email'),
            phone: $request->validated('phone'),
            password: $request->validated('password'),
            deviceName: $request->validated('device_name'),
            nationalId: $request->validated('national_id'),
            dateOfBirth: $request->validated('date_of_birth'),
            gender: $request->validated('gender'),
        );

        $user = $result['user'];

        return $this->respondSuccess([
            'token' => $result['token'],
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'phone' => $user->phone,
                'type' => $user->actorType(),
                'locale' => $user->locale,
            ],
        ], 'Registration successful');
    }

    /**
     * Send OTP code to phone number.
     */
    public function sendOtp(SendOtpRequest $request, SendOtpAction $action): JsonResponse
    {
        $result = $action->execute(
            phone: $request->validated('phone'),
            email: $request->validated('email'),
            purpose: $request->validated('purpose', 'login'),
        );

        if (! $result['success']) {
            return $this->respondError($result['message'], 429);
        }

        return $this->respondSuccess([
            'expires_at' => $result['expires_at'],
            'code' => $result['code'] ?? null,
        ], $result['message']);
    }

    /**
     * Verify OTP code and authenticate user.
     */
    public function verifyOtp(VerifyOtpRequest $request, VerifyOtpAction $action): JsonResponse
    {
        $result = $action->execute(
            phone: $request->validated('phone'),
            code: $request->validated('code'),
            purpose: $request->validated('purpose', 'login'),
            deviceName: $request->validated('device_name', 'mobile'),
        );

        $user = $result['user'];

        return $this->respondSuccess([
            'token' => $result['token'],
            'is_new' => $result['is_new'],
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'phone' => $user->phone,
                'type' => $user->actorType(),
                'locale' => $user->locale,
            ],
        ], $result['is_new'] ? 'Registration successful' : 'Authenticated successfully');
    }

    /**
     * Logout (revoke current Sanctum token).
     */
    public function logout(): JsonResponse
    {
        /** @var \App\Models\User|null $user */
        $user = auth()->user();

        if ($user !== null) {
            $user->currentAccessToken()->delete();
        }

        return $this->respondSuccess(null, 'Logged out successfully');
    }
}
