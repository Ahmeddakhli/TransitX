<div class="min-h-[70vh] flex items-center justify-center">
    <div class="bg-surface rounded-lg shadow-md p-8 w-full max-w-md">
        <h1 class="text-2xl font-bold text-center text-text mb-6">{{ __('Login') }}</h1>

        <!-- Error Message -->
        @if($error)
            <div class="bg-danger-soft border border-danger-soft text-danger-strong px-4 py-3 rounded-lg mb-4 text-sm">
                {{ $error }}
            </div>
        @endif

        @if($step === 'phone')
            <!-- Phone Number Entry -->
            <div class="space-y-4">
                <div>
                    <label for="phone" class="block text-sm font-medium text-text mb-1">{{ __('Phone Number') }}</label>
                    <input
                        type="tel"
                        id="phone"
                        wire:model="phone"
                        placeholder="{{ __('Enter your phone number') }}"
                        class="w-full border border-border-strong rounded-lg px-4 py-2 focus:ring-2 focus:ring-primary-500 focus:border-primary-500"
                        maxlength="20"
                        autocomplete="tel"
                    >
                    @error('phone') <p class="text-danger text-xs mt-1">{{ $message }}</p> @enderror
                </div>

                <button
                    wire:click="sendOtp"
                    wire:loading.attr="disabled"
                    class="w-full bg-primary-600 text-white font-medium py-2.5 rounded-lg hover:bg-primary-700 disabled:opacity-50 transition-colors"
                >
                    <span wire:loading.remove wire:target="sendOtp">{{ __('Send OTP') }}</span>
                    <span wire:loading wire:target="sendOtp">{{ __('Sending...') }}</span>
                </button>
            </div>

            <p class="text-center text-sm text-text-muted mt-6">
                {{ __("Don't have an account?") }}
                <a href="{{ route('website.register', ['locale' => app()->getLocale()]) }}" class="text-primary-700 hover:underline" wire:navigate>
                    {{ __('Register') }}
                </a>
            </p>
        @else
            <!-- OTP Verification -->
            <div class="space-y-4">
                <div class="text-center text-sm text-text-muted mb-4">
                    {{ __('Enter the 6-digit code sent to') }}
                    <strong dir="ltr" class="block mt-1 text-lg text-text">{{ $phone }}</strong>
                    <button wire:click="backToPhone" class="text-primary-700 hover:underline text-xs mt-1">
                        {{ __('Change phone number') }}
                    </button>
                </div>

                <div>
                    <label for="otpCode" class="block text-sm font-medium text-text mb-1">{{ __('OTP Code') }}</label>
                    <input
                        type="text"
                        id="otpCode"
                        wire:model="otpCode"
                        placeholder="123456"
                        class="w-full text-center text-2xl tracking-widest border border-border-strong rounded-lg px-4 py-3 focus:ring-2 focus:ring-primary-500 focus:border-primary-500"
                        maxlength="6"
                        inputmode="numeric"
                        autocomplete="one-time-code"
                    >
                    @error('otpCode') <p class="text-danger text-xs mt-1">{{ $message }}</p> @enderror
                </div>

                <button
                    wire:click="verifyOtp"
                    wire:loading.attr="disabled"
                    class="w-full bg-primary-600 text-white font-medium py-2.5 rounded-lg hover:bg-primary-700 disabled:opacity-50 transition-colors"
                >
                    <span wire:loading.remove wire:target="verifyOtp">{{ __('Verify & Login') }}</span>
                    <span wire:loading wire:target="verifyOtp">{{ __('Verifying...') }}</span>
                </button>

                <button
                    wire:click="sendOtp"
                    wire:loading.attr="disabled"
                    class="w-full text-primary-700 text-sm font-medium py-2 hover:underline"
                >
                    {{ __('Resend OTP') }}
                </button>
            </div>
        @endif
    </div>
</div>
