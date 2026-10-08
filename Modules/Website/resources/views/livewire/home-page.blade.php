<div>
    {{-- ======================================================================== --}}
    {{-- HERO SECTION with integrated search form --}}
    {{-- ======================================================================== --}}
    <section class="relative bg-gradient-to-br from-primary-700 via-primary-600 to-primary-800 overflow-hidden">
        {{-- Background pattern --}}
        <div class="absolute inset-0 opacity-10">
            <div class="absolute top-0 left-0 w-96 h-96 bg-surface rounded-full blur-3xl -translate-x-1/2 -translate-y-1/2"></div>
            <div class="absolute bottom-0 right-0 w-80 h-80 bg-surface rounded-full blur-3xl translate-x-1/3 translate-y-1/3"></div>
        </div>

        <div class="relative max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-12 sm:py-16 lg:py-20">
            <div class="text-center">
                <h1 class="text-3xl sm:text-4xl lg:text-5xl font-bold text-white leading-tight">
                    {{ __('Book Your Bus Trip Across Egypt') }}
                </h1>
                <p class="mt-4 text-lg sm:text-xl text-primary-100 max-w-2xl mx-auto">
                    {{ __('Enjoy Comfort, Safety, and Convenience While Traveling to Egypt\'s Top Destinations.') }}
                </p>
            </div>

            {{-- Search Form --}}
            <div class="mt-10 max-w-4xl mx-auto bg-surface rounded-2xl shadow-2xl p-4 sm:p-6 lg:p-8">
                <form wire:submit.prevent="searchTrips" class="space-y-4">
                    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
                        {{-- From --}}
                        <div>
                            <label for="fromStation" class="block text-sm font-medium text-text mb-1">{{ __('From') }}</label>
                            <div class="relative">
                                <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none text-text-muted">
                                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                                </div>
                                <select wire:model="fromStation" id="fromStation"
                                    class="block w-full pl-10 pr-3 py-3 border border-border-strong rounded-lg focus:ring-2 focus:ring-primary-500 focus:border-primary-500 text-text bg-surface appearance-none">
                                    <option value="">{{ __('Choose departure station') }}</option>
                                    @foreach($stations as $station)
                                        <option value="{{ $station->id }}">{{ app()->getLocale() === 'ar' && $station->name_ar ? $station->name_ar : $station->display_name }}</option>
                                    @endforeach
                                </select>
                            </div>
                        </div>

                        {{-- To --}}
                        <div>
                            <label for="toStation" class="block text-sm font-medium text-text mb-1">{{ __('To') }}</label>
                            <div class="relative">
                                <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none text-text-muted">
                                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                                </div>
                                <select wire:model="toStation" id="toStation"
                                    class="block w-full pl-10 pr-3 py-3 border border-border-strong rounded-lg focus:ring-2 focus:ring-primary-500 focus:border-primary-500 text-text bg-surface appearance-none">
                                    <option value="">{{ __('Choose destination station') }}</option>
                                    @foreach($stations as $station)
                                        <option value="{{ $station->id }}">{{ app()->getLocale() === 'ar' && $station->name_ar ? $station->name_ar : $station->display_name }}</option>
                                    @endforeach
                                </select>
                            </div>
                        </div>

                        {{-- Date --}}
                        <div>
                            <label for="tripDate" class="block text-sm font-medium text-text mb-1">{{ __('Departure Date') }}</label>
                            <div class="relative">
                                <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none text-text-muted">
                                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
                                </div>
                                <input type="date" wire:model="tripDate" id="tripDate" min="{{ date('Y-m-d') }}"
                                    class="block w-full pl-10 pr-3 py-3 border border-border-strong rounded-lg focus:ring-2 focus:ring-primary-500 focus:border-primary-500 text-text">
                            </div>
                        </div>

                        {{-- Search button --}}
                        <div class="flex items-end">
                            <button type="submit"
                                class="w-full bg-brand hover:bg-brand text-white font-semibold py-3 px-6 rounded-lg shadow-md transition-all duration-150 flex items-center justify-center gap-2">
                                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
                                {{ __('Search') }}
                            </button>
                        </div>
                    </div>

                    {{-- Round Trip toggle --}}
                    <div class="flex items-center gap-2 text-sm text-text-muted">
                        <input type="checkbox" wire:model="roundTrip" id="roundTrip"
                            class="rounded border-border-strong text-primary-700 focus:ring-primary-500">
                        <label for="roundTrip">{{ __('Round Trip') }}</label>
                    </div>
                </form>
            </div>
        </div>
    </section>

    {{-- ======================================================================== --}}
    {{-- FEATURES SECTION --}}
    {{-- ======================================================================== --}}
    <section class="py-16 sm:py-20 bg-surface">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="text-center mb-12">
                <h2 class="text-3xl sm:text-4xl font-bold text-text">{{ __('Why Travel With') }} {{ config('app.name') }}?</h2>
                <p class="mt-4 text-lg text-text-muted max-w-2xl mx-auto">{{ __('Experience the best in intercity bus travel with comfort, safety, and convenience.') }}</p>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-8">
                {{-- Comfort --}}
                <div class="group bg-surface rounded-xl p-8 shadow-md hover:shadow-xl transition-all duration-300 border border-border hover:border-primary-100">
                    <div class="w-14 h-14 bg-primary-100 rounded-xl flex items-center justify-center mb-5 group-hover:bg-primary-200 transition-colors">
                        <svg class="w-7 h-7 text-primary-700" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4"/></svg>
                    </div>
                    <h3 class="text-xl font-bold text-text mb-2">{{ __('Get Real Comfort') }}</h3>
                    <p class="text-text-muted leading-relaxed">{{ __('Extra legroom, full of entertaining features on board.') }}</p>
                </div>

                {{-- Safety --}}
                <div class="group bg-surface rounded-xl p-8 shadow-md hover:shadow-xl transition-all duration-300 border border-border hover:border-primary-100">
                    <div class="w-14 h-14 bg-success-soft rounded-xl flex items-center justify-center mb-5 group-hover:bg-success-soft transition-colors">
                        <svg class="w-7 h-7 text-success-strong" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"/></svg>
                    </div>
                    <h3 class="text-xl font-bold text-text mb-2">{{ __('Safe & Reliable') }}</h3>
                    <p class="text-text-muted leading-relaxed">{{ __('Your road trip is more safe, peaceful and well served.') }}</p>
                </div>

                {{-- Trip Tracking --}}
                <div class="group bg-surface rounded-xl p-8 shadow-md hover:shadow-xl transition-all duration-300 border border-border hover:border-primary-100">
                    <div class="w-14 h-14 bg-brand-soft rounded-xl flex items-center justify-center mb-5 group-hover:bg-brand-soft transition-colors">
                        <svg class="w-7 h-7 text-brand-text" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 20l-5.447-2.724A1 1 0 013 16.382V5.618a1 1 0 011.447-.894L9 7m0 13l6-3m-6 3V7m6 10l4.553 2.276A1 1 0 0021 18.382V7.618a1 1 0 00-.553-.894L15 4m0 13V4m0 0L9 7"/></svg>
                    </div>
                    <h3 class="text-xl font-bold text-text mb-2">{{ __('Track Your Trip') }}</h3>
                    <p class="text-text-muted leading-relaxed">{{ __('Online bus tracking for real-time updates.') }}</p>
                </div>

                {{-- Payment Methods --}}
                <div class="group bg-surface rounded-xl p-8 shadow-md hover:shadow-xl transition-all duration-300 border border-border hover:border-primary-100">
                    <div class="w-14 h-14 bg-brand-soft rounded-xl flex items-center justify-center mb-5 group-hover:bg-brand-soft transition-colors">
                        <svg class="w-7 h-7 text-brand-text" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 10h18M7 15h1m4 0h1m-7 4h12a3 3 0 003-3V8a3 3 0 00-3-3H6a3 3 0 00-3 3v8a3 3 0 003 3z"/></svg>
                    </div>
                    <h3 class="text-xl font-bold text-text mb-2">{{ __('Multiple Secure Payments') }}</h3>
                    <p class="text-text-muted leading-relaxed">{{ __('Choose from various convenient payment methods.') }}</p>
                </div>

                {{-- Friendly Staff --}}
                <div class="group bg-surface rounded-xl p-8 shadow-md hover:shadow-xl transition-all duration-300 border border-border hover:border-primary-100">
                    <div class="w-14 h-14 bg-warning-soft rounded-xl flex items-center justify-center mb-5 group-hover:bg-warning-soft transition-colors">
                        <svg class="w-7 h-7 text-warning-strong" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M14.828 14.828a4 4 0 01-5.656 0M9 10h.01M15 10h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                    </div>
                    <h3 class="text-xl font-bold text-text mb-2">{{ __('Friendly & Professional') }}</h3>
                    <p class="text-text-muted leading-relaxed">{{ __('Friendly and professional staff on board.') }}</p>
                </div>

                {{-- Entertainment --}}
                <div class="group bg-surface rounded-xl p-8 shadow-md hover:shadow-xl transition-all duration-300 border border-border hover:border-primary-100">
                    <div class="w-14 h-14 bg-pink-100 rounded-xl flex items-center justify-center mb-5 group-hover:bg-pink-200 transition-colors">
                        <svg class="w-7 h-7 text-pink-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.536 8.464a5 5 0 010 7.072m2.828-9.9a9 9 0 010 12.728M5.586 15H4a1 1 0 01-1-1v-4a1 1 0 011-1h1.586l4.707-4.707C10.923 3.663 12 4.109 12 5v14c0 .891-1.077 1.337-1.707.707L5.586 15z"/></svg>
                    </div>
                    <h3 class="text-xl font-bold text-text mb-2">{{ __('Entertainment Onboard') }}</h3>
                    <p class="text-text-muted leading-relaxed">{{ __('Entertainment options on board for a pleasant journey.') }}</p>
                </div>
            </div>
        </div>
    </section>

    {{-- ======================================================================== --}}
    {{-- ABOUT / STATS SECTION --}}
    {{-- ======================================================================== --}}
    <section class="py-16 sm:py-20 bg-background">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="grid grid-cols-1 lg:grid-cols-2 gap-12 items-center">
                {{--- About text ---}}
                <div>
                    <h2 class="text-3xl sm:text-4xl font-bold text-text mb-6">{{ __('About') }} {{ config('app.name') }}</h2>
                    <p class="text-text-muted leading-relaxed text-lg mb-4">
                        {{ __('Book Your Bus Ticket Online Now! Fast, Easy, and Secure Booking. Explore Egypt\'s Top Destinations with comfort and reliability.') }}
                    </p>
                    <p class="text-text-muted leading-relaxed mb-6">
                        {{ __('We are a premier bus service in Egypt connecting major cities with modern, comfortable buses. Our commitment to safety, punctuality, and customer satisfaction makes us the preferred choice for intercity travel.') }}
                    </p>
                    <div class="flex flex-wrap gap-4">
                        <a href="{{ route('website.cms.page', ['slug' => 'about', 'locale' => app()->getLocale()]) }}"
                            class="inline-flex items-center gap-2 px-6 py-3 bg-primary-600 text-white rounded-lg font-semibold hover:bg-primary-700 transition-all shadow-md">
                            {{ __('Learn More') }}
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 7l5 5m0 0l-5 5m5-5H6"/></svg>
                        </a>
                        <a href="{{ route('website.contact', ['locale' => app()->getLocale()]) }}"
                            class="inline-flex items-center gap-2 px-6 py-3 bg-surface text-primary-700 border-2 border-primary-600 rounded-lg font-semibold hover:bg-primary-50 transition-all">
                            {{ __('Contact Us') }}
                        </a>
                    </div>
                </div>

                {{--- Stats grid ---}}
                <div class="grid grid-cols-2 gap-6">
                    <div class="bg-surface rounded-2xl p-8 shadow-lg text-center hover:shadow-xl transition-shadow">
                        <div class="text-4xl font-bold text-primary-700 mb-2">{{ number_format($totalBookings + 1000000) }}+</div>
                        <div class="text-text-muted font-medium">{{ __('Happy Travelers') }}</div>
                    </div>
                    <div class="bg-surface rounded-2xl p-8 shadow-lg text-center hover:shadow-xl transition-shadow">
                        <div class="text-4xl font-bold text-brand-text mb-2">{{ $totalStations }}+</div>
                        <div class="text-text-muted font-medium">{{ __('Cities Covered') }}</div>
                    </div>
                    <div class="bg-surface rounded-2xl p-8 shadow-lg text-center hover:shadow-xl transition-shadow">
                        <div class="text-4xl font-bold text-success mb-2">{{ $totalTrips }}+</div>
                        <div class="text-text-muted font-medium">{{ __('Daily Trips') }}</div>
                    </div>
                    <div class="bg-surface rounded-2xl p-8 shadow-lg text-center hover:shadow-xl transition-shadow">
                        <div class="text-4xl font-bold text-brand mb-2">{{ $totalStations }}+</div>
                        <div class="text-text-muted font-medium">{{ __('Stations Nationwide') }}</div>
                    </div>
                </div>
            </div>

            {{-- Trusted by thousands banner --}}
            <div class="mt-12 bg-primary-600 rounded-2xl p-8 sm:p-12 text-center text-white">
                <h3 class="text-2xl sm:text-3xl font-bold mb-4">{{ __('Join our growing community of satisfied customers') }}</h3>
                <p class="text-white text-lg mb-6 max-w-2xl mx-auto">{{ __('Trusted by thousands of travelers across Egypt for safe, comfortable, and reliable intercity bus travel.') }}</p>
                <a href="{{ route('website.booking', ['locale' => app()->getLocale()]) }}"
                    class="inline-flex items-center gap-2 px-8 py-4 bg-surface text-primary-700 rounded-xl font-bold text-lg hover:bg-primary-50 transition-all shadow-lg">
                    {{ __('Book Now') }}
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 7l5 5m0 0l-5 5m5-5H6"/></svg>
                </a>
            </div>
        </div>
    </section>

    {{-- ======================================================================== --}}
    {{-- HOW TO BOOK SECTION --}}
    {{-- ======================================================================== --}}
    <section class="py-16 sm:py-20 bg-surface">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="text-center mb-12">
                <h2 class="text-3xl sm:text-4xl font-bold text-text">{{ __('How to Book Your Trip') }}</h2>
                <p class="mt-4 text-lg text-text-muted max-w-2xl mx-auto">{{ __('Book your ticket in four simple steps.') }}</p>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-8">
                {{-- Step 1 --}}
                <div class="text-center group">
                    <div class="w-20 h-20 bg-primary-100 rounded-full flex items-center justify-center mx-auto mb-4 group-hover:bg-primary-200 transition-colors">
                        <span class="text-3xl font-bold text-primary-700">1</span>
                    </div>
                    <h3 class="text-lg font-bold text-text mb-2">{{ __('Choose Your Route') }}</h3>
                    <p class="text-text-muted text-sm">{{ __('Select your departure city, destination, and travel date.') }}</p>
                </div>

                {{-- Step 2 --}}
                <div class="text-center group">
                    <div class="w-20 h-20 bg-brand-soft rounded-full flex items-center justify-center mx-auto mb-4 group-hover:bg-orange-200 transition-colors">
                        <span class="text-3xl font-bold text-brand-text">2</span>
                    </div>
                    <h3 class="text-lg font-bold text-text mb-2">{{ __('Select Your Seat') }}</h3>
                    <p class="text-text-muted text-sm">{{ __('Pick your preferred bus and choose your seat.') }}</p>
                </div>

                {{-- Step 3 --}}
                <div class="text-center group">
                    <div class="w-20 h-20 bg-success-soft rounded-full flex items-center justify-center mx-auto mb-4 group-hover:bg-success-soft transition-colors">
                        <span class="text-3xl font-bold text-success-strong">3</span>
                    </div>
                    <h3 class="text-lg font-bold text-text mb-2">{{ __('Pay Online') }}</h3>
                    <p class="text-text-muted text-sm">{{ __('Pay securely online or at one of our stations.') }}</p>
                </div>

                {{-- Step 4 --}}
                <div class="text-center group">
                    <div class="w-20 h-20 bg-brand-soft rounded-full flex items-center justify-center mx-auto mb-4 group-hover:bg-brand-soft transition-colors">
                        <span class="text-3xl font-bold text-brand-text">4</span>
                    </div>
                    <h3 class="text-lg font-bold text-text mb-2">{{ __('Track & Enjoy') }}</h3>
                    <p class="text-text-muted text-sm">{{ __('Track your trip in real-time and enjoy the ride.') }}</p>
                </div>
            </div>
        </div>
    </section>

    {{-- ======================================================================== --}}
    {{-- PAYMENT METHODS SECTION --}}
    {{-- ======================================================================== --}}
    <section class="py-16 sm:py-20 bg-background">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="text-center mb-12">
                <h2 class="text-3xl sm:text-4xl font-bold text-text">{{ __('Secure and Convenient Payment Methods') }}</h2>
                <p class="mt-4 text-lg text-text-muted max-w-2xl mx-auto">{{ __('You can pay using these secure methods.') }}</p>
            </div>

            <div class="grid grid-cols-1 lg:grid-cols-2 gap-8 items-center">
                {{-- Online Payment --}}
                <div class="bg-surface rounded-2xl p-8 shadow-lg">
                    <h3 class="text-xl font-bold text-text mb-6 flex items-center gap-2">
                        <svg class="w-6 h-6 text-success" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 10h18M7 15h1m4 0h1m-7 4h12a3 3 0 003-3V8a3 3 0 00-3-3H6a3 3 0 00-3 3v8a3 3 0 003 3z"/></svg>
                        {{ __('Online Payment') }}
                    </h3>
                    <div class="grid grid-cols-3 sm:grid-cols-4 gap-4">
                        {{-- Visa/MC --}}
                        <div class="bg-background rounded-xl p-4 text-center hover:bg-surface-muted transition-colors">
                            <svg class="w-10 h-10 mx-auto mb-2 text-brand-text" viewBox="0 0 24 24" fill="currentColor"><path d="M17.178 8.682c-.113.247-.287.496-.563.737-.843.736-1.693.921-2.071.921-.837 0-1.557-.502-1.557-1.275 0-.773.72-1.275 1.557-1.275.378 0 1.228.185 2.071.921.276.241.45.49.563.738zM7.23 13.03c.303 0 1.032-.16 1.743-.63l-1.473-1.053c-.643.49-1.11 1.003-1.11 1.437 0 .481.526.86 1.177.86zM11.352 7.574c.707-.484 1.475-.74 2.215-.74 1.869 0 3.006 1.292 3.006 2.442 0 .376-.132.73-.35 1.028-.253.352-.634.584-1.057.605v.01c-.433.022-.862-.192-1.196-.522-.33-.327-.53-.777-.53-1.24 0-.463.2-.913.53-1.24.334-.33.763-.544 1.196-.522.423.021.804.253 1.057.605.218.298.35.652.35 1.028 0 .978-.834 1.885-2.065 2.17v1.404c.746.247 1.568.683 2.31 1.313.787.667 1.352 1.516 1.352 2.515 0 1.97-1.604 3.479-3.617 3.479-1.13 0-2.154-.489-2.875-1.29-.695-.773-1.085-1.803-1.085-2.861 0-2.156 1.572-3.431 3.283-3.431.437 0 .863.096 1.255.29v-1.02c0-.811-.618-1.32-1.404-1.32-.592 0-1.178.235-1.738.672l-.002.001-.058.048c-.641.53-1.203.792-1.678.792-.639 0-1.264-.345-1.264-1.03 0-.684.625-1.03 1.264-1.03.167 0 .393.036.664.112zM12 2C6.48 2 2 6.48 2 12s4.48 10 10 10 10-4.48 10-10S17.52 2 12 2z"/></svg>
                            <span class="text-xs font-medium text-text-muted">Visa/MC</span>
                        </div>
                        {{-- Fawry --}}
                        <div class="bg-background rounded-xl p-4 text-center hover:bg-surface-muted transition-colors">
                            <svg class="w-10 h-10 mx-auto mb-2 text-success-strong" fill="currentColor" viewBox="0 0 24 24"><path d="M12 2C6.48 2 2 6.48 2 12s4.48 10 10 10 10-4.48 10-10S17.52 2 12 2zm-2 15l-5-5 1.41-1.41L10 14.17l7.59-7.59L19 8l-9 9z"/></svg>
                            <span class="text-xs font-medium text-text-muted">{{ __('Fawry') }}</span>
                        </div>
                        {{-- Aman --}}
                        <div class="bg-background rounded-xl p-4 text-center hover:bg-surface-muted transition-colors">
                            <svg class="w-10 h-10 mx-auto mb-2 text-danger-strong" fill="currentColor" viewBox="0 0 24 24"><path d="M12 1L3 5v6c0 5.55 3.84 10.74 9 12 5.16-1.26 9-6.45 9-12V5l-9-4zm0 10.99h7c-.53 4.12-3.28 7.79-7 8.94V12H5V6.3l7-3.11v8.8z"/></svg>
                            <span class="text-xs font-medium text-text-muted">{{ __('Aman') }}</span>
                        </div>
                        {{-- Momken --}}
                        <div class="bg-background rounded-xl p-4 text-center hover:bg-surface-muted transition-colors">
                            <svg class="w-10 h-10 mx-auto mb-2 text-success-strong" fill="currentColor" viewBox="0 0 24 24"><path d="M12 2C6.48 2 2 6.48 2 12s4.48 10 10 10 10-4.48 10-10S17.52 2 12 2zm-2 15l-5-5 1.41-1.41L10 14.17l7.59-7.59L19 8l-9 9z"/></svg>
                            <span class="text-xs font-medium text-text-muted">{{ __('Momken') }}</span>
                        </div>
                        {{-- Khales --}}
                        <div class="bg-background rounded-xl p-4 text-center hover:bg-surface-muted transition-colors">
                            <svg class="w-10 h-10 mx-auto mb-2 text-info-strong" fill="currentColor" viewBox="0 0 24 24"><path d="M12 2C6.48 2 2 6.48 2 12s4.48 10 10 10 10-4.48 10-10S17.52 2 12 2zm1 15h-2v-2h2v2zm0-4h-2V7h2v6z"/></svg>
                            <span class="text-xs font-medium text-text-muted">{{ __('Khales') }}</span>
                        </div>
                        {{-- Sahl --}}
                        <div class="bg-background rounded-xl p-4 text-center hover:bg-surface-muted transition-colors">
                            <svg class="w-10 h-10 mx-auto mb-2 text-brand-text" fill="currentColor" viewBox="0 0 24 24"><path d="M12 2C6.48 2 2 6.48 2 12s4.48 10 10 10 10-4.48 10-10S17.52 2 12 2z"/></svg>
                            <span class="text-xs font-medium text-text-muted">{{ __('Sahl') }}</span>
                        </div>
                        {{-- Wallet --}}
                        <div class="bg-background rounded-xl p-4 text-center hover:bg-surface-muted transition-colors">
                            <svg class="w-10 h-10 mx-auto mb-2 text-warning-strong" fill="currentColor" viewBox="0 0 24 24"><path d="M21 18v1c0 1.1-.9 2-2 2H5c-1.11 0-2-.9-2-2V5c0-1.1.89-2 2-2h14c1.1 0 2 .9 2 2v1h-9c-1.11 0-2 .9-2 2v8c0 1.1.89 2 2 2h9zm-9-2h10V8H12v8zm4-2.5c-.83 0-1.5-.67-1.5-1.5s.67-1.5 1.5-1.5 1.5.67 1.5 1.5-.67 1.5-1.5 1.5z"/></svg>
                            <span class="text-xs font-medium text-text-muted">{{ __('Wallet') }}</span>
                        </div>
                    </div>
                </div>

                {{-- Book at Station --}}
                <div class="bg-surface rounded-2xl p-8 shadow-lg">
                    <h3 class="text-xl font-bold text-text mb-4 flex items-center gap-2">
                        <svg class="w-6 h-6 text-brand-text" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                        {{ __('Reserve at One of Our Stations') }}
                    </h3>
                    <p class="text-text-muted mb-6">{{ __('Prefer to book in person? Visit any of our stations across Egypt and our friendly staff will help you book your trip.') }}</p>
                    <a href="{{ route('website.cms.page', ['slug' => 'stations', 'locale' => app()->getLocale()]) }}"
                        class="inline-flex items-center gap-2 px-6 py-3 bg-brand text-white rounded-lg font-semibold hover:bg-brand transition-all shadow-md">
                        {{ __('Find Us') }}
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 8l4 4m0 0l-4 4m4-4H3"/></svg>
                    </a>
                </div>
            </div>
        </div>
    </section>

    {{-- ======================================================================== --}}
    {{-- POPULAR ROUTES SECTION --}}
    {{-- ======================================================================== --}}
    <section class="py-16 sm:py-20 bg-surface">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="text-center mb-12">
                <h2 class="text-3xl sm:text-4xl font-bold text-text">{{ __('Popular Routes') }}</h2>
                <p class="mt-4 text-lg text-text-muted max-w-2xl mx-auto">{{ __('Explore our most popular bus routes across Egypt.') }}</p>
            </div>

            @if(count($popularRoutes) > 0)
                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-6">
                    @foreach($popularRoutes as $route)
                        <a href="{{ route('website.booking', ['locale' => app()->getLocale(), 'from' => $route->origin_station_id, 'to' => $route->destination_station_id]) }}"
                            class="group bg-background rounded-xl p-6 hover:bg-primary-50 hover:shadow-lg transition-all duration-200 border border-border hover:border-primary-200">
                            <div class="flex items-center justify-between mb-4">
                                <div class="flex items-center gap-2 text-sm font-semibold text-text group-hover:text-primary-700 transition-colors">
                                    <svg class="w-4 h-4 text-success" fill="currentColor" viewBox="0 0 20 20"><circle cx="10" cy="10" r="3"/></svg>
                                    <span>{{ app()->getLocale() === 'ar' && $route->originStation?->name_ar ? $route->originStation->name_ar : $route->originStation?->display_name }}</span>
                                </div>
                                <svg class="w-5 h-5 text-text-muted group-hover:text-primary-700 transition-colors" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M14 5l7 7m0 0l-7 7m7-7H3"/></svg>
                                <div class="flex items-center gap-2 text-sm font-semibold text-text group-hover:text-primary-700 transition-colors">
                                    <span>{{ app()->getLocale() === 'ar' && $route->destinationStation?->name_ar ? $route->destinationStation->name_ar : $route->destinationStation?->display_name }}</span>
                                    <svg class="w-4 h-4 text-danger" fill="currentColor" viewBox="0 0 20 20"><circle cx="10" cy="10" r="3"/></svg>
                                </div>
                            </div>
                            @if($route->estimated_duration_minutes)
                                <div class="text-xs text-text-muted flex items-center gap-1">
                                    <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                                    {{ __('Approx.') }} {{ gmdate('H:i', $route->estimated_duration_minutes * 60) }}
                                </div>
                            @endif
                        </a>
                    @endforeach
                </div>
            @else
                <div class="text-center text-text-muted py-12">
                    <svg class="w-16 h-16 mx-auto mb-4 text-gray-300" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7h12m0 0l-4-4m4 4l-4 4m0 6H4m0 0l4 4m-4-4l4-4"/></svg>
                    <p class="text-lg">{{ __('No routes available yet. Check back soon!') }}</p>
                </div>
            @endif

            <div class="text-center mt-8">
                <a href="{{ route('website.booking', ['locale' => app()->getLocale()]) }}"
                    class="inline-flex items-center gap-2 text-primary-700 font-semibold hover:text-primary-700 transition-colors">
                    {{ __('View All Routes') }}
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 7l5 5m0 0l-5 5m5-5H6"/></svg>
                </a>
            </div>
        </div>
    </section>

    {{-- ======================================================================== --}}
    {{-- MOBILE APP SECTION --}}
    {{-- ======================================================================== --}}
    <section class="py-16 sm:py-20 bg-gradient-to-br from-primary-700 via-primary-600 to-primary-800">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="grid grid-cols-1 lg:grid-cols-2 gap-12 items-center">
                <div class="text-white">
                    <h2 class="text-3xl sm:text-4xl font-bold mb-4">{{ __('Download Our Mobile App') }}</h2>
                    <p class="text-white text-lg mb-6">{{ __('Search for') }} {{ config('app.name') }} {{ __('app in the store. Download for free and book your next trip easily!') }}</p>
                    <div class="flex flex-wrap gap-4">
                        <a href="#" target="_blank" rel="noopener noreferrer"
                            class="inline-flex items-center gap-3 bg-black text-white px-6 py-3 rounded-xl font-semibold hover:bg-gray-900 transition-all shadow-lg">
                            <svg class="w-7 h-7" viewBox="0 0 24 24" fill="currentColor"><path d="M17.05 20.28c-.98.95-2.05.8-3.08.35-1.09-.46-2.09-.48-3.24 0-1.44.62-2.2.44-3.06-.35C2.79 15.25 3.51 7.59 9.05 7.31c1.35.07 2.29.74 3.08.8 1.18-.24 2.31-.93 3.57-.84 1.51.12 2.65.72 3.4 1.8-3.12 1.87-2.38 5.98.48 7.13-.57 1.5-1.31 2.99-2.54 4.09zM12.03 7.25c-.15-2.23 1.66-4.07 3.74-4.25.29 2.58-2.34 4.5-3.74 4.25z"/></svg>
                            <div>
                                <div class="text-xs">{{ __('Download on the') }}</div>
                                <div class="text-base font-bold">App Store</div>
                            </div>
                        </a>
                        <a href="#" target="_blank" rel="noopener noreferrer"
                            class="inline-flex items-center gap-3 bg-black text-white px-6 py-3 rounded-xl font-semibold hover:bg-gray-900 transition-all shadow-lg">
                            <svg class="w-7 h-7" viewBox="0 0 24 24" fill="currentColor"><path d="M3.609 1.814L13.792 12 3.61 22.186a.996.996 0 01-.61-.92V2.734a1 1 0 01.609-.92zm10.89 10.893l2.302 2.302-10.937 6.333 8.635-8.635zm3.199-3.199l2.807 1.626a1 1 0 010 1.732l-2.807 1.626L15.206 12l2.492-2.492zM5.864 2.658L16.8 8.99l-2.302 2.302-8.634-8.634z"/></svg>
                            <div>
                                <div class="text-xs">{{ __('Get it on') }}</div>
                                <div class="text-base font-bold">Google Play</div>
                            </div>
                        </a>
                    </div>
                </div>
                <div class="flex justify-center">
                    <div class="relative">
                        {{-- Phone mockup --}}
                        <div class="w-48 h-96 sm:w-56 sm:h-[28rem] bg-gray-900 rounded-[2.5rem] border-4 border-gray-700 shadow-2xl overflow-hidden relative">
                            <div class="absolute top-0 left-1/2 -translate-x-1/2 w-24 h-6 bg-gray-700 rounded-b-xl"></div>
                            <div class="mt-8 px-4 py-6">
                                <div class="text-white text-center">
                                    <div class="text-3xl mb-2">🚌</div>
                                    <div class="text-lg font-bold mb-1">{{ config('app.name') }}</div>
                                    <div class="text-xs text-text-inverse-muted">{{ __('Book your trip') }}</div>
                                </div>
                                <div class="mt-6 space-y-3">
                                    <div class="h-12 bg-gray-800 rounded-lg animate-pulse"></div>
                                    <div class="h-12 bg-gray-800 rounded-lg animate-pulse"></div>
                                    <div class="h-12 bg-primary-600 rounded-lg flex items-center justify-center text-white text-sm font-semibold">
                                        {{ __('Search') }}
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>

    {{-- ======================================================================== --}}
    {{-- BLOG PREVIEW SECTION --}}
    {{-- ======================================================================== --}}
    @if(count($featuredBlogs) > 0)
    <section class="py-16 sm:py-20 bg-background">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="flex items-end justify-between mb-12">
                <div>
                    <h2 class="text-3xl sm:text-4xl font-bold text-text">{{ __('Latest Blog Posts') }}</h2>
                    <p class="mt-2 text-lg text-text-muted">{{ __('Tips, guides, and news about bus travel.') }}</p>
                </div>
                <a href="{{ route('website.blog.index', ['locale' => app()->getLocale()]) }}"
                    class="hidden sm:inline-flex items-center gap-2 text-primary-700 font-semibold hover:text-primary-700 transition-colors">
                    {{ __('View All Posts') }}
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 7l5 5m0 0l-5 5m5-5H6"/></svg>
                </a>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-8">
                @foreach($featuredBlogs as $post)
                    <article class="bg-surface rounded-2xl overflow-hidden shadow-md hover:shadow-xl transition-all duration-300 group">
                        @if($post->cover_path)
                            <div class="aspect-video bg-gray-200 overflow-hidden">
                                <img src="{{ asset($post->cover_path) }}" alt="{{ app()->getLocale() === 'ar' && $post->title_ar ? $post->title_ar : $post->title }}"
                                    class="w-full h-48 object-cover group-hover:scale-105 transition-transform duration-300">
                            </div>
                        @else
                            <div class="h-48 bg-gradient-to-br from-primary-100 to-primary-50 flex items-center justify-center">
                                <svg class="w-16 h-16 text-primary-300" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M19 20H5a2 2 0 01-2-2V6a2 2 0 012-2h10a2 2 0 012 2v1m2 13a2 2 0 01-2-2V7m2 13a2 2 0 002-2V9a2 2 0 00-2-2h-2m-4-3H9M7 16h6M7 8h6v4H7V8z"/></svg>
                            </div>
                        @endif
                        <div class="p-6">
                            @if($post->published_at)
                                <div class="text-xs text-text-muted mb-2">{{ $post->published_at->translatedFormat('d M Y') }}</div>
                            @endif
                            <h3 class="text-lg font-bold text-text mb-2 group-hover:text-primary-700 transition-colors line-clamp-2">
                                {{ app()->getLocale() === 'ar' && $post->title_ar ? $post->title_ar : $post->title }}
                            </h3>
                            @if($post->excerpt)
                                <p class="text-text-muted text-sm leading-relaxed line-clamp-3">{{ $post->excerpt }}</p>
                            @endif
                            <a href="{{ route('website.blog.show', ['slug' => $post->slug, 'locale' => app()->getLocale()]) }}" wire:navigate
                                class="mt-4 inline-flex items-center gap-1 text-primary-700 font-semibold text-sm hover:text-primary-700 transition-colors">
                                {{ __('Read More') }}
                                <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/></svg>
                            </a>
                        </div>
                    </article>
                @endforeach
            </div>

            {{-- Mobile "View All" link --}}
            <div class="text-center mt-8 sm:hidden">
                <a href="{{ route('website.blog.index', ['locale' => app()->getLocale()]) }}"
                    class="inline-flex items-center gap-2 text-primary-700 font-semibold hover:text-primary-700 transition-colors">
                    {{ __('View All Posts') }}
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 7l5 5m0 0l-5 5m5-5H6"/></svg>
                </a>
            </div>
        </div>
    </section>
    @endif

    {{-- ======================================================================== --}}
    {{-- AUTH ACTION CARDS (Login/Register or Welcome Back) --}}
    {{-- ======================================================================== --}}
    <section class="py-16 sm:py-20 bg-surface">
        <div class="max-w-4xl mx-auto px-4 sm:px-6 lg:px-8">
            @auth
                <div class="bg-gradient-to-r from-primary-50 to-primary-100 rounded-2xl p-8 sm:p-12 text-center shadow-lg">
                    <div class="text-6xl mb-4">👋</div>
                    <h2 class="text-2xl sm:text-3xl font-bold text-text mb-2">{{ __('Welcome back, :name!', ['name' => Auth::user()->name]) }}</h2>
                    <p class="text-text mb-8 text-lg">{{ __('Manage your account, view your trips, and earn loyalty points.') }}</p>
                    <div class="flex flex-wrap justify-center gap-4">
                        <a href="{{ route('website.profile', ['locale' => app()->getLocale()]) }}" wire:navigate
                            class="inline-flex items-center gap-2 px-6 py-3 bg-primary-600 text-white rounded-xl font-semibold hover:bg-primary-700 shadow-md transition-all duration-150">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/></svg>
                            {{ __('My Profile') }}
                        </a>
                        <a href="{{ route('website.booking.history', ['locale' => app()->getLocale()]) }}" wire:navigate
                            class="inline-flex items-center gap-2 px-6 py-3 bg-surface text-primary-700 border-2 border-primary-600 rounded-xl font-semibold hover:bg-primary-50 shadow-md transition-all duration-150">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"/></svg>
                            {{ __('My Trips') }}
                        </a>
                        <a href="{{ route('website.loyalty', ['locale' => app()->getLocale()]) }}" wire:navigate
                            class="inline-flex items-center gap-2 px-6 py-3 bg-warning text-navy rounded-xl font-semibold hover:bg-warning shadow-md transition-all duration-150">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11.049 2.927c.3-.921 1.603-.921 1.902 0l1.519 4.674a1 1 0 00.95.69h4.915c.969 0 1.371 1.24.588 1.81l-3.976 2.888a1 1 0 00-.363 1.118l1.518 4.674c.3.922-.755 1.688-1.538 1.118l-3.976-2.888a1 1 0 00-1.176 0l-3.976 2.888c-.783.57-1.838-.197-1.538-1.118l1.518-4.674a1 1 0 00-.363-1.118l-3.976-2.888c-.784-.57-.38-1.81.588-1.81h4.914a1 1 0 00.951-.69l1.519-4.674z"/></svg>
                            {{ __('Loyalty Points') }}
                        </a>
                        <a href="{{ route('website.wallet', ['locale' => app()->getLocale()]) }}" wire:navigate
                            class="inline-flex items-center gap-2 px-6 py-3 bg-success-strong text-white rounded-xl font-semibold hover:bg-success-strong shadow-md transition-all duration-150">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 10h18M7 15h1m4 0h1m-7 4h12a3 3 0 003-3V8a3 3 0 00-3-3H6a3 3 0 00-3 3v8a3 3 0 003 3z"/></svg>
                            {{ __('My Wallet') }}
                        </a>
                    </div>
                </div>
            @else
                <div class="text-center mb-8">
                    <h2 class="text-3xl sm:text-4xl font-bold text-text">{{ __('Get Started') }}</h2>
                    <p class="mt-4 text-lg text-text-muted max-w-2xl mx-auto">{{ __('Create an account to earn loyalty points, manage your wallet, and track your trip history.') }}</p>
                </div>
                <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                    {{-- Login Card --}}
                    <a href="{{ route('website.login', ['locale' => app()->getLocale()]) }}" wire:navigate
                        class="group bg-surface rounded-2xl shadow-lg p-8 text-center hover:shadow-xl transition-all duration-200 border-2 border-transparent hover:border-primary-200">
                        <div class="w-16 h-16 bg-primary-100 rounded-full flex items-center justify-center mx-auto mb-4 group-hover:bg-primary-200 transition-colors">
                            <svg class="w-8 h-8 text-primary-700" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 16l-4-4m0 0l4-4m-4 4h14m-5 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h7a3 3 0 013 3v1"/>
                            </svg>
                        </div>
                        <h3 class="text-xl font-bold text-text mb-2">{{ __('Login') }}</h3>
                        <p class="text-text-muted text-sm">{{ __('Sign in to your account to manage bookings, view your wallet, and more.') }}</p>
                        <div class="mt-4 text-primary-700 font-semibold group-hover:underline">
                            {{ __('Sign In') }} →
                        </div>
                    </a>

                    {{-- Register Card --}}
                    <a href="{{ route('website.register', ['locale' => app()->getLocale()]) }}" wire:navigate
                        class="group bg-surface rounded-2xl shadow-lg p-8 text-center hover:shadow-xl transition-all duration-200 border-2 border-transparent hover:border-orange-200">
                        <div class="w-16 h-16 bg-brand-soft rounded-full flex items-center justify-center mx-auto mb-4 group-hover:bg-orange-200 transition-colors">
                            <svg class="w-8 h-8 text-brand-text" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M18 9v3m0 0v3m0-3h3m-3 0h-3m-2-5a4 4 0 11-8 0 4 4 0 018 0zM3 20a6 6 0 0112 0v1H3v-1z"/>
                            </svg>
                        </div>
                        <h3 class="text-xl font-bold text-text mb-2">{{ __('Create Account') }}</h3>
                        <p class="text-text-muted text-sm">{{ __('Register to earn loyalty points, manage your wallet, and track your trip history.') }}</p>
                        <div class="mt-4 text-brand-text font-semibold group-hover:underline">
                            {{ __('Get Started') }} →
                        </div>
                    </a>
                </div>

                {{-- Benefits Section --}}
                <div class="mt-10 grid grid-cols-1 md:grid-cols-3 gap-4 text-center">
                    <div class="bg-background rounded-xl p-6 shadow-sm">
                        <div class="text-3xl mb-2">⭐</div>
                        <h3 class="font-semibold text-text">{{ __('Earn Loyalty Points') }}</h3>
                        <p class="text-sm text-text-muted">{{ __('Get points on every booking') }}</p>
                    </div>
                    <div class="bg-background rounded-xl p-6 shadow-sm">
                        <div class="text-3xl mb-2">💰</div>
                        <h3 class="font-semibold text-text">{{ __('Manage Wallet') }}</h3>
                        <p class="text-sm text-text-muted">{{ __('Top up & pay with ease') }}</p>
                    </div>
                    <div class="bg-background rounded-xl p-6 shadow-sm">
                        <div class="text-3xl mb-2">🎫</div>
                        <h3 class="font-semibold text-text">{{ __('Trip History') }}</h3>
                        <p class="text-sm text-text-muted">{{ __('View & rate your trips') }}</p>
                    </div>
                </div>
            @endauth
        </div>
    </section>

    {{-- ======================================================================== --}}
    {{-- CTA SECTION --}}
    {{-- ======================================================================== --}}
    <section class="py-16 bg-gray-900 text-white">
        <div class="max-w-4xl mx-auto px-4 sm:px-6 lg:px-8 text-center">
            <h2 class="text-3xl sm:text-4xl font-bold mb-4">{{ __('Ready to Start Your Journey?') }}</h2>
            <p class="text-text-inverse-muted text-lg mb-8 max-w-2xl mx-auto">{{ __('Book your bus ticket now and enjoy a comfortable, safe, and affordable travel experience across Egypt.') }}</p>
            <a href="{{ route('website.booking', ['locale' => app()->getLocale()]) }}"
                class="inline-flex items-center gap-2 px-8 py-4 bg-brand hover:bg-brand text-white rounded-xl font-bold text-lg transition-all shadow-lg">
                {{ __('Book a Trip Now') }}
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 7l5 5m0 0l-5 5m5-5H6"/></svg>
            </a>
        </div>
    </section>
</div>
