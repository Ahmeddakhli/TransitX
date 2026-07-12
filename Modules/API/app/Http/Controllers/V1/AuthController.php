<?php

declare(strict_types=1);

namespace Modules\API\Http\Controllers\V1;

use App\Http\Concerns\ApiResponds;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Modules\API\Http\Requests\V1\LoginRequest;
use Modules\Identity\Actions\AttemptLoginAction;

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
}
