<div class="max-w-3xl mx-auto py-8">
    <h1 class="text-2xl font-bold text-gray-900 mb-6">{{ __('My Profile') }}</h1>

    @if($message)
        <div class="bg-green-50 border border-green-200 text-green-700 px-4 py-3 rounded-lg mb-4 text-sm">
            {{ $message }}
        </div>
    @endif

    @if($error)
        <div class="bg-red-50 border border-red-200 text-red-700 px-4 py-3 rounded-lg mb-4 text-sm">
            {{ $error }}
        </div>
    @endif

    <!-- Profile Information -->
    <div class="bg-white rounded-lg shadow-md p-6 mb-6">
        <h2 class="text-lg font-semibold text-gray-900 mb-4">{{ __('Personal Information') }}</h2>

        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
            <div>
                <label for="name" class="block text-sm font-medium text-gray-700 mb-1">{{ __('Full Name') }}</label>
                <input type="text" id="name" wire:model="name"
                    class="w-full border border-gray-300 rounded-lg px-4 py-2 focus:ring-2 focus:ring-primary-500 focus:border-primary-500">
                @error('name') <p class="text-red-500 text-xs mt-1">{{ $message }}</p> @enderror
            </div>

            <div>
                <label for="email" class="block text-sm font-medium text-gray-700 mb-1">{{ __('Email') }}</label>
                <input type="email" id="email" wire:model="email"
                    class="w-full border border-gray-300 rounded-lg px-4 py-2 focus:ring-2 focus:ring-primary-500 focus:border-primary-500">
                @error('email') <p class="text-red-500 text-xs mt-1">{{ $message }}</p> @enderror
            </div>

            <div>
                <label for="phone" class="block text-sm font-medium text-gray-700 mb-1">{{ __('Phone') }}</label>
                <input type="tel" id="phone" wire:model="phone"
                    class="w-full border border-gray-300 rounded-lg px-4 py-2 focus:ring-2 focus:ring-primary-500 focus:border-primary-500">
                @error('phone') <p class="text-red-500 text-xs mt-1">{{ $message }}</p> @enderror
            </div>

            <div>
                <label for="nationalId" class="block text-sm font-medium text-gray-700 mb-1">{{ __('National ID') }}</label>
                <input type="text" id="nationalId" wire:model="nationalId" maxlength="50"
                    class="w-full border border-gray-300 rounded-lg px-4 py-2 focus:ring-2 focus:ring-primary-500 focus:border-primary-500">
                @error('nationalId') <p class="text-red-500 text-xs mt-1">{{ $message }}</p> @enderror
            </div>

            <div>
                <label for="dateOfBirth" class="block text-sm font-medium text-gray-700 mb-1">{{ __('Date of Birth') }}</label>
                <input type="date" id="dateOfBirth" wire:model="dateOfBirth"
                    class="w-full border border-gray-300 rounded-lg px-4 py-2 focus:ring-2 focus:ring-primary-500 focus:border-primary-500">
                @error('dateOfBirth') <p class="text-red-500 text-xs mt-1">{{ $message }}</p> @enderror
            </div>

            <div>
                <label for="gender" class="block text-sm font-medium text-gray-700 mb-1">{{ __('Gender') }}</label>
                <select id="gender" wire:model="gender"
                    class="w-full border border-gray-300 rounded-lg px-4 py-2 focus:ring-2 focus:ring-primary-500 focus:border-primary-500">
                    <option value="">{{ __('Select Gender') }}</option>
                    <option value="male">{{ __('Male') }}</option>
                    <option value="female">{{ __('Female') }}</option>
                </select>
                @error('gender') <p class="text-red-500 text-xs mt-1">{{ $message }}</p> @enderror
            </div>
        </div>

        <div class="mt-6">
            <button wire:click="updateProfile" wire:loading.attr="disabled"
                class="bg-primary-600 text-white font-medium py-2 px-6 rounded-lg hover:bg-primary-700 disabled:opacity-50 transition-colors">
                <span wire:loading.remove wire:target="updateProfile">{{ __('Save Changes') }}</span>
                <span wire:loading wire:target="updateProfile">{{ __('Saving...') }}</span>
            </button>
        </div>
    </div>

    <!-- Change Password -->
    <div class="bg-white rounded-lg shadow-md p-6 mb-6">
        <h2 class="text-lg font-semibold text-gray-900 mb-4">{{ __('Change Password') }}</h2>

        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
            <div>
                <label for="currentPassword" class="block text-sm font-medium text-gray-700 mb-1">{{ __('Current Password') }}</label>
                <input type="password" id="currentPassword" wire:model="currentPassword"
                    class="w-full border border-gray-300 rounded-lg px-4 py-2 focus:ring-2 focus:ring-primary-500 focus:border-primary-500">
            </div>

            <div>
                <label for="newPassword" class="block text-sm font-medium text-gray-700 mb-1">{{ __('New Password') }}</label>
                <input type="password" id="newPassword" wire:model="newPassword"
                    class="w-full border border-gray-300 rounded-lg px-4 py-2 focus:ring-2 focus:ring-primary-500 focus:border-primary-500">
                @error('newPassword') <p class="text-red-500 text-xs mt-1">{{ $message }}</p> @enderror
            </div>

            <div>
                <label for="newPasswordConfirmation" class="block text-sm font-medium text-gray-700 mb-1">{{ __('Confirm New Password') }}</label>
                <input type="password" id="newPasswordConfirmation" wire:model="newPasswordConfirmation"
                    class="w-full border border-gray-300 rounded-lg px-4 py-2 focus:ring-2 focus:ring-primary-500 focus:border-primary-500">
            </div>
        </div>

        <div class="mt-6">
            <button wire:click="changePassword" wire:loading.attr="disabled"
                class="bg-gray-800 text-white font-medium py-2 px-6 rounded-lg hover:bg-gray-900 disabled:opacity-50 transition-colors">
                <span wire:loading.remove wire:target="changePassword">{{ __('Change Password') }}</span>
                <span wire:loading wire:target="changePassword">{{ __('Updating...') }}</span>
            </button>
        </div>
    </div>

    <!-- Account Links -->
    <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
        <a href="{{ route('website.wallet', ['locale' => app()->getLocale()]) }}" wire:navigate
            class="bg-white rounded-lg shadow-md p-6 hover:shadow-lg transition-shadow text-center">
            <div class="text-3xl mb-2">💰</div>
            <h3 class="font-semibold text-gray-900">{{ __('My Wallet') }}</h3>
            <p class="text-sm text-gray-500">{{ __('View balance & transactions') }}</p>
        </a>

        <a href="{{ route('website.booking.history', ['locale' => app()->getLocale()]) }}" wire:navigate
            class="bg-white rounded-lg shadow-md p-6 hover:shadow-lg transition-shadow text-center">
            <div class="text-3xl mb-2">🎫</div>
            <h3 class="font-semibold text-gray-900">{{ __('Trip History') }}</h3>
            <p class="text-sm text-gray-500">{{ __('View your bookings') }}</p>
        </a>

        <a href="{{ route('website.loyalty', ['locale' => app()->getLocale()]) }}" wire:navigate
            class="bg-white rounded-lg shadow-md p-6 hover:shadow-lg transition-shadow text-center">
            <div class="text-3xl mb-2">⭐</div>
            <h3 class="font-semibold text-gray-900">{{ __('Loyalty Points') }}</h3>
            <p class="text-sm text-gray-500">{{ __('Earn & redeem points') }}</p>
        </a>
    </div>
</div>
