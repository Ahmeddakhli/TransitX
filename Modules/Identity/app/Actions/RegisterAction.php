<?php

declare(strict_types=1);

namespace Modules\Identity\Actions;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Modules\Booking\Models\Passenger;

class RegisterAction
{
    /**
     * Register a new passenger user.
     *
     * @return array{token: string, user: User, passenger: Passenger}
     */
    public function execute(string $name, string $email, string $phone, string $password, string $deviceName, ?string $nationalId = null, ?string $dateOfBirth = null, ?string $gender = null): array
    {
        return DB::transaction(function () use ($name, $email, $phone, $password, $deviceName, $nationalId, $dateOfBirth, $gender): array {
            /** @var User $user */
            $user = User::query()->create([
                'name' => $name,
                'email' => $email,
                'phone' => $phone,
                'password' => Hash::make($password),
            ]);

            // A submitted email is not proof of mailbox ownership. Verification
            // must be completed through the explicit signed-email verification flow.

            /** @var Passenger $passenger */
            $passenger = Passenger::query()->create([
                'user_id' => $user->id,
                'national_id' => $nationalId,
                'date_of_birth' => $dateOfBirth,
                'gender' => $gender,
            ]);

            return [
                'token' => $user->createToken($deviceName)->plainTextToken,
                'user' => $user,
                'passenger' => $passenger,
            ];
        });
    }
}
