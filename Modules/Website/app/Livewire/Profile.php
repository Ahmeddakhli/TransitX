<?php

declare(strict_types=1);

namespace Modules\Website\Livewire;

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\View\View;
use Livewire\Component;
use Modules\Booking\Models\Passenger;

class Profile extends Component
{
    public string $name = '';

    public string $email = '';

    public string $phone = '';

    public string $nationalId = '';

    public string $dateOfBirth = '';

    public string $gender = '';

    public string $currentPassword = '';

    public string $newPassword = '';

    public string $newPasswordConfirmation = '';

    public string $message = '';

    public string $error = '';

    public bool $loading = false;

    /** @var array<string, string> */
    protected array $rules = [
        'name' => 'required|string|max:255',
        'email' => 'required|email|max:255',
        'phone' => 'required|string|max:20',
        'nationalId' => 'nullable|string|max:50',
        'dateOfBirth' => 'nullable|date|before:today',
        'gender' => 'nullable|string|in:male,female',
    ];

    public function mount(): void
    {
        $user = Auth::user();
        if ($user === null) {
            $this->redirect(route('website.login', ['locale' => app()->getLocale()]));

            return;
        }

        $this->name = $user->name;
        $this->email = $user->email;
        $this->phone = $user->phone ?? '';

        $passenger = $user->passenger;
        if ($passenger !== null) {
            $this->nationalId = $passenger->national_id ?? '';
            $this->dateOfBirth = $passenger->date_of_birth?->format('Y-m-d') ?? '';
            $this->gender = $passenger->gender ?? '';
        }
    }

    public function render(): View
    {
        return view('website::livewire.profile')
            ->layout('website::layouts.public', ['title' => __('My Profile')]);
    }

    /**
     * Update profile information.
     */
    public function updateProfile(): void
    {
        $this->validate();
        $this->error = '';
        $this->message = '';
        $this->loading = true;

        try {
            /** @var \App\Models\User $user */
            $user = Auth::user();
            $user->update([
                'name' => $this->name,
                'email' => $this->email,
                'phone' => $this->phone,
            ]);

            $passenger = $user->passenger;
            if ($passenger !== null) {
                $passenger->update([
                    'national_id' => $this->nationalId ?: null,
                    'date_of_birth' => $this->dateOfBirth ?: null,
                    'gender' => $this->gender ?: null,
                ]);
            }

            $this->message = __('Profile updated successfully.');
        } catch (\Throwable $e) {
            $this->error = $e->getMessage();
        } finally {
            $this->loading = false;
        }
    }

    /**
     * Change password.
     */
    public function changePassword(): void
    {
        $this->validate([
            'currentPassword' => 'required|string',
            'newPassword' => 'required|string|min:8|confirmed:newPasswordConfirmation',
            'newPasswordConfirmation' => 'required|string',
        ]);

        $this->error = '';
        $this->message = '';
        $this->loading = true;

        try {
            /** @var \App\Models\User $user */
            $user = Auth::user();

            if (! Hash::check($this->currentPassword, $user->password)) {
                $this->error = __('Current password is incorrect.');

                return;
            }

            $user->update([
                'password' => Hash::make($this->newPassword),
            ]);

            $this->currentPassword = '';
            $this->newPassword = '';
            $this->newPasswordConfirmation = '';
            $this->message = __('Password changed successfully.');
        } catch (\Throwable $e) {
            $this->error = $e->getMessage();
        } finally {
            $this->loading = false;
        }
    }

    /**
     * Get the user's passenger record.
     */
    public function getPassengerProperty(): ?Passenger
    {
        return Auth::user()?->passenger;
    }
}
