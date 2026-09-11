<?php

declare(strict_types=1);

namespace Modules\Website\Livewire;

use Illuminate\View\View;
use Livewire\Component;
use Modules\Identity\Actions\SendOtpAction;

class Login extends Component
{
    public string $phone = '';

    public string $otpCode = '';

    public string $step = 'phone'; // phone | otp

    public string $error = '';

    public bool $loading = false;

    /** @var array<string, mixed> */
    protected array $otpResult = [];

    /** @var array<string, string> */
    protected array $rules = [
        'phone' => 'required|string|max:20',
        'otpCode' => 'required|string|size:6',
    ];

    public function render(): View
    {
        return view('website::livewire.login')
            ->layout('website::layouts.public', ['title' => __('Login')]);
    }

    /**
     * Send OTP to the entered phone number.
     */
    public function sendOtp(SendOtpAction $action): void
    {
        $this->validateOnly('phone');
        $this->error = '';
        $this->loading = true;

        try {
            $result = $action->execute(
                phone: $this->phone,
                purpose: \Modules\Identity\Models\OtpCode::PURPOSE_LOGIN
            );

            if (! $result['success']) {
                $this->error = $result['message'];

                return;
            }

            $this->otpResult = $result;
            $this->step = 'otp';

            // In dev mode, auto-fill the code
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
     * Verify OTP and log in.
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
                purpose: \Modules\Identity\Models\OtpCode::PURPOSE_LOGIN,
                deviceName: 'web'
            );

            // Log the user in via session
            auth()->login($result['user'], true);
            session()->regenerate();

            $this->dispatch('logged-in');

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
     * Go back to phone entry step.
     */
    public function backToPhone(): void
    {
        $this->step = 'phone';
        $this->otpCode = '';
        $this->error = '';
    }
}
