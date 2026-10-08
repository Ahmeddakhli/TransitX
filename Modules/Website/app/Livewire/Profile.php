<?php

declare(strict_types=1);

namespace Modules\Website\Livewire;

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\View\View;
use Livewire\Component;
use Modules\Booking\Models\Passenger;
use Modules\Notifications\Notifications\SecurityAlertNotification;

class Profile extends Component
{
    public string $name = '';

    public string $email = '';

    public string $phone = '';

    public string $nationalId = '';

    public string $dateOfBirth = '';

    public string $gender = '';

    /** IANA identifier. Empty means "no preference" — see LocalDay. */
    public string $timezone = '';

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
        // `timezone` is a Laravel rule that checks the value against PHP's own
        // IANA database, so a renamed or invented zone is rejected here rather
        // than throwing later inside a dashboard.
        'timezone' => 'nullable|timezone',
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
        $this->timezone = $user->timezone ?? '';

        $passenger = $user->passenger;
        if ($passenger !== null) {
            $this->nationalId = $passenger->national_id ?? '';
            $this->dateOfBirth = $passenger->date_of_birth?->format('Y-m-d') ?? '';
            $this->gender = $passenger->gender ?? '';
        }
    }

    /**
     * Selectable timezones.
     *
     * The full IANA list rather than a curated subset: the product is
     * Arabic-first and Egypt-first, but nothing here should stop an operator's
     * staff in another country from reading their own dashboards correctly.
     *
     * @return list<string>
     */
    public function getTimezoneOptionsProperty(): array
    {
        return app(\App\Support\Time\LocalDay::class)->selectable();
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

            // Captured before the write: these are the two fields an attacker
            // changes to lock the real owner out of their own recovery, so a
            // change to either is a security event, not a profile edit.
            $emailChanged = $this->email !== $user->email;
            $phoneChanged = $this->phone !== $user->phone;

            $user->update([
                'name' => $this->name,
                'email' => $this->email,
                'phone' => $this->phone,
                // Null, not '', so "no preference" is one value rather than
                // two. LocalDay then supplies the configured default.
                'timezone' => $this->timezone !== '' ? $this->timezone : null,
            ]);

            foreach ([
                [$emailChanged, SecurityAlertNotification::EVENT_EMAIL_CHANGED],
                [$phoneChanged, SecurityAlertNotification::EVENT_PHONE_CHANGED],
            ] as [$changed, $event]) {
                if (! $changed) {
                    continue;
                }

                $user->notify(new SecurityAlertNotification(
                    event: $event,
                    occurredAt: now()->translatedFormat('d M Y, H:i'),
                    reference: $event . ':' . $user->id . ':' . now()->timestamp,
                ));
            }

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

            // Tell the account owner their password changed. This is often the
            // only way somebody discovers that another person has their
            // credentials, so it is sent even though they are the one who just
            // did it — the notification is for the case where they are not.
            $user->notify(new SecurityAlertNotification(
                event: SecurityAlertNotification::EVENT_PASSWORD_CHANGED,
                occurredAt: now()->translatedFormat('d M Y, H:i'),
                reference: 'password:' . $user->id . ':' . now()->timestamp,
            ));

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
