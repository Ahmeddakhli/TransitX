<div class="min-h-screen bg-background">
    <div class="max-w-2xl mx-auto px-4 sm:px-6 lg:px-8 py-8">
        <!-- Booking state banner -->
        <div class="{{ in_array($booking['status'], ['confirmed', 'boarded', 'completed'], true) ? 'bg-success-soft border-success-soft' : 'bg-brand-soft border-brand' }} border rounded-lg p-6 mb-6 text-center">
            <svg class="mx-auto h-12 w-12 {{ $booking['status'] === 'confirmed' ? 'text-success' : 'text-brand' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                @if($booking['status'] === 'confirmed')
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/>
                @else
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/>
                @endif
            </svg>
            @if($booking['status'] === 'confirmed')
                <h1 class="mt-4 text-2xl font-bold text-text">{{ __('Booking Confirmed!') }}</h1>
                <p class="mt-2 text-text-muted">{{ __('Your booking has been confirmed successfully.') }}</p>
            @elseif($booking['operator_confirmation_status'] === 'pending')
                <h1 class="mt-4 text-2xl font-bold text-text">{{ __('Waiting for operator confirmation') }}</h1>
                <p class="mt-2 text-text-muted">{{ __('Your request has been sent. The seat is not confirmed until the operator accepts it.') }}</p>
                @if($booking['operator_confirmation_due_at'])
                    <p class="mt-1 text-sm text-text-muted">{{ __('Please wait for the operator response before departure.') }}</p>
                @endif
            @else
                <h1 class="mt-4 text-2xl font-bold text-text">{{ ucfirst($booking['status']) }}</h1>
                <p class="mt-2 text-text-muted">{{ __('Your booking request is not confirmed.') }}</p>
            @endif
            <p class="mt-1 text-lg font-semibold text-success-strong">Reference: {{ $booking['reference'] }}</p>
        </div>

        @if($booking['payment_collection_status'] === 'refund_requested')
            <div class="rounded-lg border border-warning-soft bg-warning-soft px-4 py-3 mb-6 text-sm text-warning-strong" role="status">
                {{ __('Your operator refund request is awaiting the operator.') }}
            </div>
        @elseif($booking['payment_collection_status'] === 'operator_refund_reported')
            <div class="rounded-lg border border-brand bg-brand-soft px-4 py-3 mb-6 text-sm text-brand-text" role="status">
                {{ __('The operator reported that the refund was issued. If you have not received it, contact support.') }}
            </div>
        @elseif($booking['payment_collection_status'] === 'refund_disputed')
            <div class="rounded-lg border border-danger-soft bg-danger-soft px-4 py-3 mb-6 text-sm text-danger-strong" role="status">
                {{ __('The operator disputed this refund request. Contact support.') }}
            </div>
        @endif

        <!-- E-Ticket -->
        <div id="ticket-printable" class="bg-surface rounded-lg shadow-sm p-6 mb-6">
            <h2 class="text-lg font-semibold text-text mb-4">{{ __('E-Ticket') }}</h2>

            <div class="border rounded-lg p-4 bg-background">
                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <p class="text-sm text-text-muted">{{ __('Passenger') }}</p>
                        <p class="font-medium">{{ $booking['passenger_name'] }}</p>
                    </div>
                    <div>
                        <p class="text-sm text-text-muted">{{ __('Status') }}</p>
                        <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-success-soft text-success-strong">
                            {{ ucfirst($booking['status']) }}
                        </span>
                    </div>
                </div>
            </div>

            <div class="mt-4 border-t pt-4">
                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <p class="text-sm text-text-muted">{{ __('Route') }}</p>
                        <p class="font-medium">{{ $booking['trip_route'] }}</p>
                    </div>
                    <div>
                        <p class="text-sm text-text-muted">{{ __('Seat') }}</p>
                        <p class="font-medium">{{ $booking['seat_label'] }}</p>
                    </div>
                    <div>
                        <p class="text-sm text-text-muted">{{ __('Departure') }}</p>
                        <p class="font-medium">{{ $booking['trip_departure'] }}</p>
                    </div>
                    <div>
                        <p class="text-sm text-text-muted">{{ __('Arrival') }}</p>
                        <p class="font-medium">{{ $booking['trip_arrival'] }}</p>
                    </div>
                    <div>
                        <p class="text-sm text-text-muted">{{ __('Pickup') }}</p>
                        <p class="font-medium">{{ $booking['pickup_station'] }}</p>
                    </div>
                    <div>
                        <p class="text-sm text-text-muted">{{ __('Dropoff') }}</p>
                        <p class="font-medium">{{ $booking['dropoff_station'] }}</p>
                    </div>
                    <div class="col-span-2">
                        <p class="text-sm text-text-muted">{{ $booking['paid_amount'] >= $booking['total_amount'] ? __('Fare Paid') : __('Amount payable to operator') }}</p>
                        <p class="text-xl font-bold text-text">{{ number_format($booking['fare_amount'] / 100, 2) }} EGP</p>
                    </div>
                </div>
            </div>

            {{-- QR code --}}
            @if($qrDataUri)
                <div class="mt-6 flex flex-col items-center">
                    <img src="{{ $qrDataUri }}" alt="{{ __('E-ticket QR code') }}" class="h-40 w-40" />
                    <p class="mt-2 text-xs text-text-muted">Show this code when boarding · {{ $booking['reference'] }}</p>
                </div>
            @endif

            <div class="mt-4 pt-4 border-t border-border">
                <p class="text-xs text-text-muted">
                    Booked on: {{ $booking['created_at'] }}<br>
                    Please arrive at the pickup point at least 15 minutes before departure.
                </p>
            </div>
        </div>

        {{-- Other legs / tickets in this booking (e.g. round-trip return) --}}
        @if(count($relatedBookings) > 0)
            <div class="bg-surface rounded-lg shadow-sm p-6 mb-6">
                <h2 class="text-lg font-semibold text-text mb-4">{{ __('Also in this booking') }}</h2>
                <div class="space-y-3">
                    @foreach($relatedBookings as $rb)
                        <div class="flex items-center justify-between border rounded-lg p-3 bg-background">
                            <div>
                                <p class="font-medium text-text">{{ $rb['route'] }}</p>
                                <p class="text-sm text-text-muted">{{ $rb['departure'] }} · Seat {{ $rb['seat'] }} · Ref {{ $rb['reference'] }}</p>
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
        @endif

        <!-- Actions -->
        <div class="flex flex-wrap justify-center gap-4 print:hidden">
            <button type="button" onclick="window.print()"
                    class="px-6 py-3 bg-success-strong text-white rounded-lg font-semibold hover:bg-success-strong shadow-md transition-all duration-150">
                Print / Save PDF
            </button>
            <a href="{{ route('website.home') }}"
               class="px-6 py-3 bg-gray-600 text-white rounded-lg font-semibold hover:bg-gray-700 shadow-md transition-all duration-150">
                Back to Home
            </a>
            <a href="{{ route('website.ticket.lookup') }}"
               class="px-6 py-3 bg-brand text-white rounded-lg font-semibold hover:bg-brand-hover shadow-md transition-all duration-150">
                View My Tickets
            </a>
        </div>
    </div>

    {{-- Print styling: show only the ticket, hide site chrome --}}
    <style>
        @media print {
            body * { visibility: hidden; }
            #ticket-printable, #ticket-printable * { visibility: visible; }
            #ticket-printable { position: absolute; inset: 0; margin: 0; }
            header, footer, nav { display: none !important; }
        }
    </style>
</div>
