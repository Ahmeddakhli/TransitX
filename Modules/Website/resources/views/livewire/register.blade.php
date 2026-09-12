<div class="min-h-[70vh] flex items-center justify-center">
    <div class="bg-surface rounded-lg shadow-md p-8 w-full max-w-md">
        <h1 class="text-2xl font-bold text-center text-text mb-6">{{ __('Create Account') }}</h1>

        <!-- Error Message -->
        @if($error)
            <div class="bg-danger-soft border border-danger-soft text-danger-strong px-4 py-3 rounded-lg mb-4 text-sm">
                {{ $error }}
            </div>
        @endif

        @if($step === 'form')
            <!-- Registration Form -->
            <div class="space-y-4">
                <div>
                    <label for="name" class="block text-sm font-medium text-text mb-1">{{ __('Full Name') }}</label>
                    <input
                        type="text"
                        id="name"
                        wire:model="name"
                        placeholder="{{ __('Your full name') }}"
                        class="w-full border border-border-strong rounded-lg px-4 py-2 focus:ring-2 focus:ring-primary-500 focus:border-primary-500"
                        maxlength="255"
                        autocomplete="name"
                    >
                    @error('name') <p class="text-danger text-xs mt-1">{{ $message }}</p> @enderror
                </div>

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

                <div>
                    <label for="email" class="block text-sm font-medium text-text mb-1">{{ __('Email Address') }}</label>
                    <input
                        type="email"
                        id="email"
                        wire:model="email"
                        placeholder="{{ __('Your email address') }}"
                        class="w-full border border-border-strong rounded-lg px-4 py-2 focus:ring-2 focus:ring-primary-500 focus:border-primary-500"
                        maxlength="255"
                        autocomplete="email"
                    >
                    @error('email') <p class="text-danger text-xs mt-1">{{ $message }}</p> @enderror
                </div>

                <button
                    wire:click="submitForm"
                    wire:loading.attr="disabled"
                    class="w-full bg-primary-600 text-white font-medium py-2.5 rounded-lg hover:bg-primary-700 disabled:opacity-50 transition-colors"
                >
                    <span wire:loading.remove wire:target="submitForm">{{ __('Create Account') }}</span>
                    <span wire:loading wire:target="submitForm">{{ __('Please wait...') }}</span>
                </button>
            </div>

            <p class="text-center text-sm text-text-muted mt-6">
                {{ __('Already have an account?') }}
                <a href="{{ route('website.login', ['locale' => app()->getLocale()]) }}" class="text-primary-700 hover:underline" wire:navigate>
                    {{ __('Login') }}
                </a>
            </p>
        @else
            <!-- OTP Verification -->
            <div class="space-y-4">
                <div class="text-center text-sm text-text-muted mb-4">
                    {{ __('Enter the 6-digit code sent to') }}
                    <strong dir="ltr" class="block mt-1 text-lg text-text">{{ $phone }}</strong>
                    <button wire:click="backToForm" class="text-primary-700 hover:underline text-xs mt-1">
                        {{ __('Change information') }}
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
                    <span wire:loading.remove wire:target="verifyOtp">{{ __('Verify & Create Account') }}</span>
                    <span wire:loading wire:target="verifyOtp">{{ __('Verifying...') }}</span>
                </button>
            </div>
        @endif
    </div>
</div>
