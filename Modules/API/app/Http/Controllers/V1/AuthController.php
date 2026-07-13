<?php

declare(strict_types=1);

namespace Modules\API\Http\Controllers\V1;

use App\Http\Concerns\ApiResponds;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Modules\API\Http\Requests\V1\LoginRequest;
use Modules\API\Http\Requests\V1\RegisterRequest;
use Modules\Identity\Actions\AttemptLoginAction;
use Modules\Identity\Actions\RegisterAction;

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
}
