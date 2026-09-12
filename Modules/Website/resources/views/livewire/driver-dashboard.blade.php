<div class="max-w-4xl mx-auto py-8">
    <div class="flex items-center justify-between mb-6">
        <div>
            <h1 class="text-2xl font-bold text-gray-900">{{ __('Driver Dashboard') }}</h1>
            <p class="text-sm text-gray-500">{{ __('Your assigned trips') }}</p>
        </div>
        <div class="w-10 h-10 rounded-full bg-primary-600 text-white flex items-center justify-center font-semibold">
            {{ substr(Auth::user()->name ?? 'D', 0, 1) }}
        </div>
    </div>

    @unless($isDriver)
        <div class="bg-white rounded-lg shadow-md p-10 text-center">
            <div class="mx-auto w-12 h-12 rounded-full bg-yellow-50 text-yellow-500 flex items-center justify-center mb-4">
                <svg xmlns="http://www.w3.org/2000/svg" class="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                </svg>
            </div>
            <p class="text-lg font-semibold text-gray-900">{{ __('No driver profile') }}</p>
            <p class="text-sm text-gray-500 mt-1">{{ __('Your account is not linked to a driver profile. Please contact your operator.') }}</p>
        </div>
    @else
        <!-- Tabs -->
        <div class="bg-white rounded-lg shadow-md p-4 mb-6">
            <div class="flex flex-wrap gap-2 items-center">
                @foreach(['today' => __('Today'), 'upcoming' => __('Upcoming'), 'past' => __('Past')] as $key => $label)
                    <button wire:click="setFilter('{{ $key }}')"
                        class="px-3 py-1.5 text-sm rounded-full {{ $filter === $key ? 'bg-primary-600 text-white' : 'bg-gray-100 text-gray-700 hover:bg-gray-200' }}">
                        {{ $label }}
                        <span class="ml-1 inline-flex items-center justify-center text-xs font-semibold {{ $filter === $key ? 'text-white' : 'text-gray-500' }}">
                            ({{ $counts[$key] }})
                        </span>
                    </button>
                @endforeach
            </div>
        </div>

        <!-- Trips -->
        @if($trips->count() > 0)
            <div class="space-y-4">
                @foreach($trips as $trip)
                    <div class="bg-white rounded-lg shadow-md p-6">
                        <div class="flex justify-between items-start mb-4">
                            <div>
                                <p class="text-lg font-semibold text-gray-900">{{ $trip['route_name'] }}</p>
                                <p class="text-sm text-gray-500">{{ $trip['reference_number'] }} · {{ $trip['vehicle_type'] }}</p>
                            </div>
                            <span class="px-3 py-1 text-xs font-medium rounded-full
                                @switch($trip['status'])
                                    @case('completed') bg-green-100 text-green-800 @break
                                    @case('in_progress') bg-blue-100 text-blue-800 @break
                                    @case('boarding') bg-indigo-100 text-indigo-800 @break
                                    @case('delayed') bg-yellow-100 text-yellow-800 @break
                                    @case('cancelled') bg-red-100 text-red-800 @break
                                    @default bg-gray-100 text-gray-800
                                @endswitch">
                                {{ $trip['status_label'] }}
                            </span>
                        </div>

                        <div class="grid grid-cols-2 sm:grid-cols-3 gap-4 text-sm mb-4">
                            <div>
                                <p class="text-gray-400">{{ __('Departure') }}</p>
                                <p class="font-medium text-gray-900">{{ $trip['scheduled_departure']->translatedFormat('d M, H:i') }}</p>
                            </div>
                            <div>
                                <p class="text-gray-400">{{ __('Arrival') }}</p>
                                <p class="font-medium text-gray-900">{{ $trip['scheduled_arrival']->translatedFormat('d M, H:i') }}</p>
                            </div>
                            <div>
                                <p class="text-gray-400">{{ __('Passengers') }}</p>
                                <p class="font-medium text-gray-900">{{ $trip['passengers_count'] }}</p>
                            </div>
                        </div>

                        <a href="{{ route('website.driver.live', ['locale' => app()->getLocale(), 'tripId' => $trip['id']]) }}"
                            class="inline-flex items-center gap-2 px-4 py-2 text-sm font-medium rounded-lg bg-primary-600 text-white hover:bg-primary-700">
                            <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M9 20l-5.447-2.724A1 1 0 013 16.382V5.618a1 1 0 011.447-.894L9 7m0 13l6-3m-6 3V7m6 10l4.553 2.276A1 1 0 0021 18.382V7.618a1 1 0 00-.553-.894L15 4m0 13V4m0 0L9 7" />
                            </svg>
                            {{ __('Open live dashboard') }}
                        </a>
                    </div>
                @endforeach
            </div>
        @else
            <div class="bg-white rounded-lg shadow-md p-10 text-center">
                <div class="mx-auto w-12 h-12 rounded-full bg-gray-50 text-gray-400 flex items-center justify-center mb-4">
                    <svg xmlns="http://www.w3.org/2000/svg" class="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z" />
                    </svg>
                </div>
                <p class="text-lg font-semibold text-gray-900">{{ __('No trips') }}</p>
                <p class="text-sm text-gray-500 mt-1">
                    @switch($filter)
                        @case('today') {{ __('You have no trips scheduled for today.') }} @break
                        @case('upcoming') {{ __('You have no upcoming trips.') }} @break
                        @default {{ __('You have no past trips.') }}
                    @endswitch
                </p>
            </div>
        @endif
    @endunless
</div>
