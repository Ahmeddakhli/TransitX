<?php

declare(strict_types=1);

namespace Modules\Website\Livewire;

use Illuminate\View\View;
use Livewire\Component;
use Modules\Identity\Actions\SendOtpAction;
use Modules\Identity\Models\OtpCode;

class Register extends Component
{
    public string $name = '';

    public string $phone = '';

    public string $email = '';

    public string $otpCode = '';

    public string $step = 'form'; // form | otp

    public string $error = '';

    public bool $loading = false;

    /** @var array<string, mixed> */
    protected array $otpResult = [];

    /** @var array<string, string> */
    protected array $rules = [
        'name' => 'required|string|max:255',
        'phone' => 'required|string|max:20',
        'email' => 'required|email|max:255|unique:users,email',
        'otpCode' => 'required|string|size:6',
    ];

    /** @var array<string, string> */
    protected array $validationAttributes = [
        'name' => 'full name',
        'phone' => 'phone number',
        'email' => 'email address',
        'otpCode' => 'OTP code',
    ];

    public function render(): View
    {
        return view('website::livewire.register')
            ->layout('website::layouts.public', ['title' => __('Register')]);
    }

    /**
     * Validate the form and send OTP.
     */
    public function submitForm(SendOtpAction $action): void
    {
        $this->validateOnly('name');
        $this->validateOnly('phone');
        $this->validateOnly('email');
        $this->error = '';
        $this->loading = true;

        try {
            $result = $action->execute(
                phone: $this->phone,
                email: $this->email,
                purpose: OtpCode::PURPOSE_REGISTER
            );

            if (! $result['success']) {
                $this->error = $result['message'];

                return;
            }

            $this->otpResult = $result;
            $this->step = 'otp';

            if (isset($result['code'])) {
                $this->otpCode = $result['code'];
            }
        } catch (\Throwable $e) {
            $this->error = $e->getMessage();
        } finally {
            $this->loading = false;
        }
    }

    /**
     * Verify OTP and complete registration.
     */
    public function verifyOtp(): void
    {
        $this->validateOnly('otpCode');
        $this->error = '';
        $this->loading = true;

        try {
            /** @var \Modules\Identity\Actions\VerifyOtpAction $action */
            $action = app(\Modules\Identity\Actions\VerifyOtpAction::class);
            $result = $action->execute(
                phone: $this->phone,
                code: $this->otpCode,
                purpose: OtpCode::PURPOSE_REGISTER,
                deviceName: 'web'
            );

            // Log the user in
            auth()->login($result['user'], true);
            session()->regenerate();

            // Update user name and email if this was a new registration
            if ($result['is_new']) {
                $user = $result['user'];
                $user->update([
                    'name' => $this->name,
                    'email' => $this->email,
                ]);
            }

            $this->dispatch('registered');

            $this->redirect(
                route('website.profile', ['locale' => app()->getLocale()]),
                navigate: true
            );
        } catch (\Modules\Identity\Exceptions\InvalidOtpException | \Modules\Identity\Exceptions\OtpExpiredException $e) {
            $this->error = $e->getMessage();
        } catch (\Throwable $e) {
            $this->error = __('An error occurred. Please try again.');
        } finally {
            $this->loading = false;
        }
    }

    /**
     * Go back to registration form.
     */
    public function backToForm(): void
    {
        $this->step = 'form';
        $this->otpCode = '';
        $this->error = '';
    }
}
