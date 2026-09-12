<div class="min-h-screen bg-background">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8">
        {{-- Sent here by checkout when a seat was taken between picking it and
             reaching the form. Saying so on the seat map, where another seat
             can be chosen, is better than a dead end at the payment step. --}}
        @if(request()->query('taken'))
            <div class="bg-warning-soft border border-warning rounded-lg p-4 mb-6" role="alert">
                <p class="text-sm text-warning-strong">
                    {{ __('One of your seats was taken while you were choosing. Please pick another.') }}
                </p>
            </div>
        @endif

        <!-- Trip Info Header -->
        <div class="bg-surface rounded-lg shadow-sm p-6 mb-6">
            <div class="flex items-center justify-between">
                <div>
                    <h1 class="text-2xl font-bold text-text">{{ $tripData['origin_name'] }} → {{ $tripData['destination_name'] }}</h1>
                    <p class="text-text-muted mt-1">
                        <span class="font-medium">{{ $tripData['vehicle_type'] }}</span>
                        &middot;
                        {{ \Carbon\Carbon::parse($tripData['scheduled_departure'])->translatedFormat('D، j M Y') }}
                        &middot;
                        {{ \Carbon\Carbon::parse($tripData['scheduled_departure'])->format('H:i') }} - {{ \Carbon\Carbon::parse($tripData['scheduled_arrival'])->format('H:i') }}
                    </p>
                </div>
                <div class="text-right text-sm text-text-muted">
                    <p>{{ __('From:') }} <strong>{{ $segments[0]['from_station'] ?? 'N/A' }}</strong></p>
                    <p>{{ __('To:') }} <strong>{{ $segments[count($segments) - 1]['to_station'] ?? 'N/A' }}</strong></p>
                </div>
            </div>
        </div>

        <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
            <!-- Seat Map -->
            <div class="lg:col-span-2">
                <div class="bg-surface rounded-lg shadow-sm p-6 mb-6">
                    <div class="flex items-center justify-between mb-6">
                        <h2 class="text-lg font-semibold text-text">{{ __('Select Your Seat') }}</h2>
                        <div class="flex items-center gap-4 text-sm text-text-muted">
                            <span class="flex items-center gap-1">
                                <span class="inline-block w-4 h-4 rounded border-2 border-border-strong bg-surface"></span> Available
                            </span>
                            <span class="flex items-center gap-1">
                                <span class="inline-block w-4 h-4 rounded border-2 border-brand bg-brand"></span> Selected
                            </span>
                            <span class="flex items-center gap-1">
                                <span class="inline-block w-4 h-4 rounded border-2 border-border-strong bg-gray-200"></span> Booked
                            </span>
                        </div>
                    </div>

                    <!-- Gender Filter -->
                    <div class="flex flex-wrap items-center justify-center gap-2 mb-6">
                        <span class="text-sm font-medium text-text-muted me-2">{{ __('Show:') }}</span>
                        <button wire:click="setPreferredGender('all')"
                                class="px-4 py-1.5 rounded-full text-sm font-medium transition-all duration-150
                                {{ $preferredGender === 'all'
                                    ? 'bg-gray-800 text-white shadow-sm'
                                    : 'bg-surface-muted text-text-muted hover:bg-gray-200' }}">
                            All
                        </button>
                        <button wire:click="setPreferredGender('female')"
                                class="px-4 py-1.5 rounded-full text-sm font-medium transition-all duration-150
                                {{ $preferredGender === 'female'
                                    ? 'bg-rose-600 text-white shadow-sm'
                                    : 'bg-rose-50 text-rose-700 hover:bg-rose-100' }}">
                            &#9792; Female
                        </button>
                        <button wire:click="setPreferredGender('male')"
                                class="px-4 py-1.5 rounded-full text-sm font-medium transition-all duration-150
                                {{ $preferredGender === 'male'
                                    ? 'bg-brand text-white shadow-sm'
                                    : 'bg-brand-soft text-brand-text hover:bg-brand-soft' }}">
                            &#9794; Male
                        </button>
                        <button wire:click="setPreferredGender('unisex')"
                                class="px-4 py-1.5 rounded-full text-sm font-medium transition-all duration-150
                                {{ $preferredGender === 'unisex'
                                    ? 'bg-success-strong text-white shadow-sm'
                                    : 'bg-success-soft text-success-strong hover:bg-success-soft' }}">
                            &#9895; Unisex
                        </button>
                    </div>

                    @if($preferredGender !== 'all')
                        <div class="text-center text-sm text-text-muted mb-4">
                            Showing <strong class="capitalize">{{ $preferredGender }}</strong> seats only.
                            Other seats are hidden for quick selection.
                        </div>
                    @endif

                    <!-- Bus Container -->
                    <div class="flex justify-center">
                        <div class="bg-background rounded-2xl border-2 border-border-strong p-4 sm:p-6 inline-block w-full max-w-md">
                            <!-- Driver Area (Front of Bus) -->
                            <div class="mb-6">
                                <div class="flex items-center justify-between bg-gray-200 rounded-xl px-4 py-3 border border-border-strong">
                                    <div class="flex items-center gap-3">
                                        <div class="w-10 h-10 rounded-full bg-gray-400 flex items-center justify-center text-white text-lg">
                                            &#9881;
                                        </div>
                                        <div>
                                            <p class="text-xs text-text-muted font-medium">{{ __('DRIVER') }}</p>
                                            <p class="text-sm font-semibold text-text">{{ __('Steering Wheel') }}</p>
                                        </div>
                                    </div>
                                    <div class="text-right">
                                        <p class="text-xs text-text-muted">{{ __('Entrance') }}</p>
                                        <div class="w-8 h-12 bg-gray-400 rounded border border-gray-500 mx-auto mt-1"></div>
                                        <p class="text-xs text-text-muted mt-1">{{ __('Door') }}</p>
                                    </div>
                                </div>
                            </div>

                            <!-- Seats Grid -->
                            @forelse($seatRows as $row)
                                <div class="flex items-center justify-center mb-3 last:mb-0">
                                    <!-- Row number -->
                                    <div class="w-6 text-xs text-text-muted font-medium text-center me-1">{{ $row['row'] }}</div>

                                    <!-- Left side seats -->
                                    <div class="flex gap-1.5">
                                        @foreach($row['left'] as $seat)
                                            @php
                                                $isBooked = ($seat['status'] ?? 'available') === 'booked';
                                                $isSelected = !$isBooked && in_array($seat['id'], $selectedSeatIds);
                                                $seatColors = 'bg-surface border-border-strong text-text hover:bg-surface-muted hover:border-border-strong';
                                                $selectedColors = 'bg-brand text-white border-brand shadow-md z-10 scale-110 ring-2 ring-blue-300';
                                                $bookedColors = 'bg-gray-200 border-border-strong text-text-muted cursor-not-allowed';
                                            @endphp
                                            @if($isBooked)
                                                @php
                                                    $bg = $seat['booked_gender'] ?? null;
                                                    $genderBadge = null;
                                                    if ($bg === 'male') {
                                                        $genderBadge = '<span class="text-[9px] font-bold leading-tight bg-brand-hover text-white px-1 rounded">M</span>';
                                                    } elseif ($bg === 'female') {
                                                        $genderBadge = '<span class="text-[9px] font-bold leading-tight bg-rose-600 text-white px-1 rounded">F</span>';
                                                    }
                                                @endphp
                                                <div title="Seat {{ $seat['label'] }} is already booked"
                                                     class="w-10 h-10 sm:w-12 sm:h-12 rounded-lg border-2 flex flex-col items-center justify-center text-sm font-medium relative {{ $bookedColors }}">
                                                    <span class="line-through">{{ $seat['label'] }}</span>
                                                    @if($genderBadge)
                                                        <span class="text-[9px] mt-0.5 leading-none">{!! $genderBadge !!}</span>
                                                    @else
                                                        <span class="text-[9px] mt-0.5 text-text-muted font-bold">?</span>
                                                    @endif
                                                    @if($seat['position'] === 'window')
                                                        <span class="absolute -start-1.5 top-1/2 -translate-y-1/2 w-1.5 h-6 bg-gray-300 rounded-s"></span>
                                                    @endif
                                                    <span class="absolute -top-2 -end-2 bg-danger text-white text-[9px] font-bold px-1 rounded-full leading-tight py-0.5">X</span>
                                                </div>
                                            @else
                                                <button wire:click="selectSeat('{{ $seat['id'] }}')"
                                                        title="{{ ucfirst($seat['position']) }} seat {{ $seat['label'] }} ({{ ucfirst($seat['gender']) }})"
                                                        class="w-10 {{ $isSelected ? 'h-12' : 'h-10' }} sm:w-12 {{ $isSelected ? 'sm:h-14' : 'sm:h-12' }} rounded-lg border-2 transition-all duration-150 flex flex-col items-center justify-center gap-0.5 text-sm font-medium relative cursor-pointer
                                                        {{ $isSelected ? $selectedColors : $seatColors }}">
                                                    <span>{{ $seat['label'] }}</span>
                                                    @if($isSelected)
                                                        <div class="flex gap-0.5 leading-none">
                                                            <span wire:click.stop="setSeatPassengerGender('{{ $seat['id'] }}', 'male')"
                                                                  class="text-[9px] px-1 rounded font-bold {{ ($seatPassengerGender[$seat['id']] ?? 'male') === 'male' ? 'bg-brand-hover text-white' : 'bg-brand-soft text-brand-text' }}">
                                                                M
                                                            </span>
                                                            <span wire:click.stop="setSeatPassengerGender('{{ $seat['id'] }}', 'female')"
                                                                  class="text-[9px] px-1 rounded font-bold {{ ($seatPassengerGender[$seat['id']] ?? 'male') === 'female' ? 'bg-rose-600 text-white' : 'bg-rose-200 text-rose-800' }}">
                                                                F
                                                            </span>
                                                        </div>
                                                    @endif
                                                    @if($seat['position'] === 'window')
                                                        <span class="absolute -start-1.5 top-1/2 -translate-y-1/2 w-1.5 h-6 bg-gray-300 rounded-s"></span>
                                                    @endif
                                                </button>
                                            @endif
                                        @endforeach
                                    </div>

                                    <!-- Aisle -->
                                    <div class="w-8 flex-shrink-0 flex items-center justify-center">
                                        <span class="text-xs text-gray-300 font-mono">|</span>
                                    </div>

                                    <!-- Right side seats -->
                                    <div class="flex gap-1.5">
                                        @foreach($row['right'] as $seat)
                                            @php
                                                $isBooked = ($seat['status'] ?? 'available') === 'booked';
                                                $isSelected = !$isBooked && in_array($seat['id'], $selectedSeatIds);
                                                $seatColors = 'bg-surface border-border-strong text-text hover:bg-surface-muted hover:border-border-strong';
                                                $selectedColors = 'bg-brand text-white border-brand shadow-md z-10 scale-110 ring-2 ring-blue-300';
                                                $bookedColors = 'bg-gray-200 border-border-strong text-text-muted cursor-not-allowed';
                                            @endphp
                                            @if($isBooked)
                                                @php
                                                    $bg = $seat['booked_gender'] ?? null;
                                                    $genderBadge = null;
                                                    if ($bg === 'male') {
                                                        $genderBadge = '<span class="text-[9px] font-bold leading-tight bg-brand-hover text-white px-1 rounded">M</span>';
                                                    } elseif ($bg === 'female') {
                                                        $genderBadge = '<span class="text-[9px] font-bold leading-tight bg-rose-600 text-white px-1 rounded">F</span>';
                                                    }
                                                @endphp
                                                <div title="Seat {{ $seat['label'] }} is already booked"
                                                     class="w-10 h-10 sm:w-12 sm:h-12 rounded-lg border-2 flex flex-col items-center justify-center text-sm font-medium relative {{ $bookedColors }}">
                                                    <span class="line-through">{{ $seat['label'] }}</span>
                                                    @if($genderBadge)
                                                        <span class="text-[9px] mt-0.5 leading-none">{!! $genderBadge !!}</span>
                                                    @else
                                                        <span class="text-[9px] mt-0.5 text-text-muted font-bold">?</span>
                                                    @endif
                                                    @if($seat['position'] === 'window')
                                                        <span class="absolute -end-1.5 top-1/2 -translate-y-1/2 w-1.5 h-6 bg-gray-300 rounded-e"></span>
                                                    @endif
                                                    <span class="absolute -top-2 -end-2 bg-danger text-white text-[9px] font-bold px-1 rounded-full leading-tight py-0.5">X</span>
                                                </div>
                                            @else
                                                <button wire:click="selectSeat('{{ $seat['id'] }}')"
                                                        title="{{ ucfirst($seat['position']) }} seat {{ $seat['label'] }} ({{ ucfirst($seat['gender']) }})"
                                                        class="w-10 {{ $isSelected ? 'h-12' : 'h-10' }} sm:w-12 {{ $isSelected ? 'sm:h-14' : 'sm:h-12' }} rounded-lg border-2 transition-all duration-150 flex flex-col items-center justify-center gap-0.5 text-sm font-medium relative cursor-pointer
                                                        {{ $isSelected ? $selectedColors : $seatColors }}">
                                                    <span>{{ $seat['label'] }}</span>
                                                    @if($isSelected)
                                                        <div class="flex gap-0.5 leading-none">
                                                            <span wire:click.stop="setSeatPassengerGender('{{ $seat['id'] }}', 'male')"
                                                                  class="text-[9px] px-1 rounded font-bold {{ ($seatPassengerGender[$seat['id']] ?? 'male') === 'male' ? 'bg-brand-hover text-white' : 'bg-brand-soft text-brand-text' }}">
                                                                M
                                                            </span>
                                                            <span wire:click.stop="setSeatPassengerGender('{{ $seat['id'] }}', 'female')"
                                                                  class="text-[9px] px-1 rounded font-bold {{ ($seatPassengerGender[$seat['id']] ?? 'male') === 'female' ? 'bg-rose-600 text-white' : 'bg-rose-200 text-rose-800' }}">
                                                                F
                                                            </span>
                                                        </div>
                                                    @endif
                                                    @if($seat['position'] === 'window')
                                                        <span class="absolute -end-1.5 top-1/2 -translate-y-1/2 w-1.5 h-6 bg-gray-300 rounded-e"></span>
                                                    @endif
                                                </button>
                                            @endif
                                        @endforeach
                                    </div>

                                    <!-- Row number (right side) -->
                                    <div class="w-6 text-xs text-text-muted font-medium text-center ms-1">{{ $row['row'] }}</div>
                                </div>
                            @empty
                                <div class="text-center py-8 text-text-muted">
                                    <p>{{ __('No seats available for this trip.') }}</p>
                                </div>
                            @endforelse

                            <!-- Legend -->
                            <div class="mt-6 pt-4 border-t border-border">
                                <div class="flex flex-wrap justify-center gap-x-6 gap-y-2 text-xs text-text-muted">
                                    <span class="flex items-center gap-1.5">
                                        <span class="w-3 h-3 rounded bg-gray-300"></span> Window
                                    </span>
                                    <span class="flex items-center gap-1.5">
                                        <span class="w-3 h-3 rounded border border-border-strong bg-surface"></span> Aisle
                                    </span>
                                    <span class="flex items-center gap-1.5">
                                        <span class="w-3 h-3 rounded bg-gray-200 border border-border-strong"></span> Booked
                                    </span>
                                </div>
                            </div>
                        </div>
                    </div>

                    @if(count($selectedSeatIds) > 0)
                        <div class="mt-4 p-3 bg-brand-soft border border-brand-soft rounded-lg">
                            <div class="flex items-center justify-between text-brand-text">
                                <span class="font-medium">{{ count($selectedSeatIds) }} seat(s) selected:</span>
                                <div class="flex flex-wrap gap-1 justify-end">
                                    @foreach($selectedSeatIds as $sid)
                                        @php
                                            $selSeat = collect($seats)->firstWhere('id', $sid);
                                        @endphp
                                        @if($selSeat)
                                            <span class="inline-flex items-center gap-1 px-2 py-0.5 bg-brand text-white text-xs rounded-full">
                                                {{ $selSeat['label'] }}
                                                <span class="flex gap-0.5 text-[9px] font-bold mx-0.5">
                                                    <span wire:click.stop="setSeatPassengerGender('{{ $sid }}', 'male')"
                                                          class="cursor-pointer px-0.5 rounded {{ ($seatPassengerGender[$sid] ?? 'male') === 'male' ? 'bg-surface text-brand-text' : 'text-blue-200 hover:text-white' }}">
                                                        M
                                                    </span>
                                                    <span wire:click.stop="setSeatPassengerGender('{{ $sid }}', 'female')"
                                                          class="cursor-pointer px-0.5 rounded {{ ($seatPassengerGender[$sid] ?? 'male') === 'female' ? 'bg-surface text-rose-600' : 'text-blue-200 hover:text-white' }}">
                                                        F
                                                    </span>
                                                </span>
                                                <button wire:click="selectSeat('{{ $sid }}')" class="hover:text-blue-200 ms-0.5" title="{{ __('Remove seat') }}">&times;</button>
                                            </span>
                                        @endif
                                    @endforeach
                                </div>
                            </div>
                        </div>
                    @endif
                </div>
            </div>

            <!-- Right Sidebar: Pickup/Dropoff & Checkout -->
            <div class="lg:col-span-1">
                <!-- Pickup/Dropoff Selection -->
                <div class="bg-surface rounded-lg shadow-sm p-6 mb-6">
                    <h2 class="text-lg font-semibold text-text mb-4">{{ __('Pickup & Dropoff') }}</h2>
                    <div class="space-y-4">
                        <div>
                            <label for="pickup" class="block text-sm font-medium text-text mb-1">{{ __('Pickup Point') }}</label>
                            <select id="pickup" wire:model.live="pickupStopId"
                                    class="block w-full rounded-lg border-border-strong shadow-sm focus:border-brand focus:ring-brand text-sm">
                                <option value="">{{ __('Select pickup point') }}</option>
                                @foreach($segments as $segment)
                                    <option value="{{ $segment['from_id'] }}">
                                        {{ $segment['from_station'] }} ({{ $segment['departure_time'] }})
                                    </option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label for="dropoff" class="block text-sm font-medium text-text mb-1">{{ __('Dropoff Point') }}</label>
                            <select id="dropoff" wire:model.live="dropoffStopId"
                                    class="block w-full rounded-lg border-border-strong shadow-sm focus:border-brand focus:ring-brand text-sm">
                                <option value="">{{ __('Select dropoff point') }}</option>
                                @foreach($segments as $segment)
                                    <option value="{{ $segment['to_id'] }}">
                                        {{ $segment['to_station'] }} ({{ $segment['arrival_time'] }})
                                    </option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                </div>

                <!-- Trip Summary & Checkout -->
                <div class="bg-surface rounded-lg shadow-sm p-6 sticky top-8">
                    <h2 class="text-lg font-semibold text-text mb-4">{{ __('Trip Summary') }}</h2>

                    <div class="space-y-3 text-sm">
                        <div class="flex justify-between">
                            <span class="text-text-muted">{{ __('Vehicle') }}</span>
                            <span class="font-medium">{{ $tripData['vehicle_type'] }}</span>
                        </div>
                        <div class="flex justify-between">
                            <span class="text-text-muted">{{ __('Date') }}</span>
                            <span class="font-medium">{{ \Carbon\Carbon::parse($tripData['scheduled_departure'])->translatedFormat('j M Y') }}</span>
                        </div>
                        <div class="flex justify-between">
                            <span class="text-text-muted">{{ __('Time') }}</span>
                            <span class="font-medium">{{ \Carbon\Carbon::parse($tripData['scheduled_departure'])->format('H:i') }} - {{ \Carbon\Carbon::parse($tripData['scheduled_arrival'])->format('H:i') }}</span>
                        </div>
                        <div class="flex justify-between">
                            <span class="text-text-muted">{{ __('Seats') }}</span>
                            <span class="font-medium">{{ $tripData['total_seats'] }} total</span>
                        </div>

                        @if(count($selectedSeatIds) > 0)
                            <div class="border-t border-border pt-3 mt-3">
                                <div class="flex justify-between text-base mb-2">
                                    <span class="text-text font-medium">{{ __('Selected Seats') }}</span>
                                    <span class="font-bold text-brand-text">{{ count($selectedSeatIds) }}</span>
                                </div>
                                <div class="space-y-1.5">
                                    @foreach($selectedSeatIds as $sid)
                                        @php
                                            $selSeat = collect($seats)->firstWhere('id', $sid);
                                        @endphp
                                        @if($selSeat)
                                            <div class="flex items-center justify-between bg-background rounded-lg px-3 py-2">
                                                <div>
                                                    <span class="font-semibold text-text">{{ $selSeat['label'] }}</span>
                                                    <span class="text-xs text-text-muted ms-2 capitalize">{{ $selSeat['position'] }}</span>
                                                </div>
                                                <div class="flex items-center gap-2">
                                                    <!-- Passenger Gender -->
                                                    <div class="flex gap-0.5 text-xs font-bold">
                                                        <span wire:click.stop="setSeatPassengerGender('{{ $sid }}', 'male')"
                                                              class="cursor-pointer px-1.5 py-0.5 rounded {{ ($seatPassengerGender[$sid] ?? 'male') === 'male' ? 'bg-brand text-white' : 'bg-gray-200 text-text-muted hover:bg-gray-300' }}">
                                                            M
                                                        </span>
                                                        <span wire:click.stop="setSeatPassengerGender('{{ $sid }}', 'female')"
                                                              class="cursor-pointer px-1.5 py-0.5 rounded {{ ($seatPassengerGender[$sid] ?? 'male') === 'female' ? 'bg-rose-500 text-white' : 'bg-gray-200 text-text-muted hover:bg-gray-300' }}">
                                                            F
                                                        </span>
                                                    </div>
                                                    <button wire:click="selectSeat('{{ $sid }}')"
                                                            class="text-danger hover:text-danger-strong text-sm font-medium ms-1"
                                                            title="{{ __('Remove seat') }}">
                                                        &times;
                                                    </button>
                                                </div>
                                            </div>
                                        @endif
                                    @endforeach
                                </div>
                            </div>
                        @endif
                    </div>

                    <button wire:click="proceedToCheckout"
                            @if(count($selectedSeatIds) === 0) disabled @endif
                            class="w-full mt-6 px-6 py-3 rounded-lg font-semibold transition-all duration-150 text-center
                                   {{ count($selectedSeatIds) > 0
                                       ? 'bg-brand text-white hover:bg-brand shadow-md hover:shadow-lg active:scale-[0.98]'
                                       : 'bg-gray-300 text-text-muted cursor-not-allowed' }}">
                        @if(count($selectedSeatIds) > 0)
                            Proceed to Checkout ({{ count($selectedSeatIds) }} seat{{ count($selectedSeatIds) > 1 ? 's' : '' }})
                        @else
                            Select seats to continue
                        @endif
                    </button>
                </div>
            </div>
        </div>
    </div>
</div>
