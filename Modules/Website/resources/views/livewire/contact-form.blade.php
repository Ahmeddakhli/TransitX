<div class="min-h-screen bg-background">
    <div class="max-w-2xl mx-auto px-4 sm:px-6 lg:px-8 py-8">
        <!-- Header -->
        <div class="text-center mb-8">
            <h1 class="text-3xl font-bold text-text">{{ __('Contact Us') }}</h1>
            <p class="mt-2 text-text-muted">{{ __('Have a question or need help? Send us a message and we\'ll get back to you.') }}</p>
        </div>

        <!-- Success Message -->
        @if($submitted)
            <div class="bg-success-soft border border-success-soft rounded-lg p-6 mb-6 text-center">
                <svg class="mx-auto h-12 w-12 text-success" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/>
                </svg>
                <h2 class="mt-4 text-xl font-semibold text-success-strong">{{ __('Message Sent!') }}</h2>
                <p class="mt-2 text-success-strong">{{ __('Thank you for contacting us. We\'ll respond within 24 hours.') }}</p>
            </div>
        @endif

        <!-- Contact Form -->
        @if(!$submitted)
            <div class="bg-surface rounded-lg shadow-sm p-6">
                <form wire:submit="submit">
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div class="md:col-span-2">
                            <label for="subject" class="block text-sm font-medium text-text">{{ __('Subject') }}</label>
                            <select id="subject" wire:model="subject"
                                    class="mt-1 block w-full rounded-md border-border-strong shadow-sm focus:border-brand focus:ring-brand">
                                <option value="">{{ __('Select a subject') }}</option>
                                <option value="general">{{ __('General Inquiry') }}</option>
                                <option value="booking">{{ __('Booking Support') }}</option>
                                <option value="complaint">{{ __('Complaint') }}</option>
                                <option value="suggestion">{{ __('Suggestion') }}</option>
                                <option value="other">{{ __('Other') }}</option>
                            </select>
                            @error('subject') <p class="mt-1 text-sm text-danger-strong">{{ $message }}</p> @enderror
                        </div>
                        <div>
                            <label for="name" class="block text-sm font-medium text-text">{{ __('Full Name') }}</label>
                            <input id="name" type="text" wire:model="name" placeholder="{{ __('Your name') }}"
                                   class="mt-1 block w-full rounded-md border-border-strong shadow-sm focus:border-brand focus:ring-brand">
                            @error('name') <p class="mt-1 text-sm text-danger-strong">{{ $message }}</p> @enderror
                        </div>
                        <div>
                            <label for="email" class="block text-sm font-medium text-text">{{ __('Email') }}</label>
                            <input id="email" type="email" wire:model="email" placeholder="your@email.com"
                                   class="mt-1 block w-full rounded-md border-border-strong shadow-sm focus:border-brand focus:ring-brand">
                            @error('email') <p class="mt-1 text-sm text-danger-strong">{{ $message }}</p> @enderror
                        </div>
                        <div>
                            <label for="phone" class="block text-sm font-medium text-text">{{ __('Phone (optional)') }}</label>
                            <input id="phone" type="tel" wire:model="phone" placeholder="+20XXXXXXXXX"
                                   class="mt-1 block w-full rounded-md border-border-strong shadow-sm focus:border-brand focus:ring-brand">
                            @error('phone') <p class="mt-1 text-sm text-danger-strong">{{ $message }}</p> @enderror
                        </div>
                        <div class="md:col-span-2">
                            <label for="message" class="block text-sm font-medium text-text">{{ __('Message') }}</label>
                            <textarea id="message" wire:model="message" rows="5" placeholder="{{ __('How can we help you?') }}"
                                      class="mt-1 block w-full rounded-md border-border-strong shadow-sm focus:border-brand focus:ring-brand"></textarea>
                            @error('message') <p class="mt-1 text-sm text-danger-strong">{{ $message }}</p> @enderror
                        </div>
                    </div>

                    <div class="mt-6 flex justify-end">
                        <button type="submit" wire:loading.attr="disabled"
                                class="px-6 py-3 bg-brand text-white rounded-lg font-semibold hover:bg-brand-hover shadow-md transition-all duration-150 disabled:opacity-50">
                            <span wire:loading.remove>{{ __('Send Message') }}</span>
                            <span wire:loading>{{ __('Sending...') }}</span>
                        </button>
                    </div>
                </form>
            </div>
        @endif
    </div>
</div>
