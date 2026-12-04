<div class="max-w-4xl mx-auto py-8">
    <h1 class="text-2xl font-bold text-text mb-6">{{ __('My Trips') }}</h1>

    @if($message)
        <div class="bg-success-soft border border-success-soft text-success-strong px-4 py-3 rounded-lg mb-4 text-sm">{{ $message }}</div>
    @endif
    @if($error)
        <div class="bg-danger-soft border border-danger-soft text-danger-strong px-4 py-3 rounded-lg mb-4 text-sm">{{ $error }}</div>
    @endif

    <!-- Filters -->
    <div class="bg-surface rounded-lg shadow-md p-4 mb-6">
        <div class="flex flex-wrap gap-2 items-center">
            <button wire:click="clearFilters"
                class="px-3 py-1.5 text-sm rounded-full {{ empty($statusFilter) ? 'bg-primary-600 text-white' : 'bg-surface-muted text-text hover:bg-gray-200' }}">
                {{ __('All') }}
            </button>
            @foreach(['pending', 'confirmed', 'boarded', 'completed', 'cancelled', 'refunded'] as $status)
                <button wire:click="filterByStatus('{{ $status }}')"
                    class="px-3 py-1.5 text-sm rounded-full {{ $statusFilter === $status ? 'bg-primary-600 text-white' : 'bg-surface-muted text-text hover:bg-gray-200' }}">
                    {{ __(ucfirst($status)) }}
                </button>
            @endforeach
        </div>
    </div>

    <!-- Bookings List -->
    @if($bookings->count() > 0)
        <div class="space-y-4">
            @foreach($bookings as $booking)
                <div class="bg-surface rounded-lg shadow-md p-6">
                    <div class="flex justify-between items-start mb-4">
                        <div>
                            <p class="text-lg font-semibold text-text">{{ $booking->reference_number }}</p>
                            <p class="text-sm text-text-muted">
                                {{ $booking->created_at->translatedFormat('d M Y, H:i') }}
                            </p>
                        </div>
                        <span class="px-3 py-1 text-xs font-medium rounded-full
                            @if($booking->status->value === 'completed') bg-success-soft text-success-strong
                            @elseif($booking->status->value === 'cancelled' || $booking->status->value === 'refunded') bg-danger-soft text-danger-strong
                            @elseif($booking->status->value === 'boarded') bg-brand-soft text-brand-text
                            @else bg-warning-soft text-warning-strong
                            @endif">
                            {{ $booking->status->label() }}
                        </span>
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-3 gap-4 text-sm">
                        <div>
                            <p class="text-text-muted">{{ __('Route') }}</p>
                            <p class="font-medium">
                                {{ $booking->pickupStop?->station?->display_name ?? 'N/A' }}
                                → {{ $booking->dropoffStop?->station?->display_name ?? 'N/A' }}
                            </p>
                        </div>
                        <div>
                            <p class="text-text-muted">{{ __('Date & Time') }}</p>
                            <p class="font-medium">
                                {{ $booking->trip?->scheduled_departure?->translatedFormat('d M Y, H:i') ?? 'N/A' }}
                            </p>
                        </div>
                        <div>
                            <p class="text-text-muted">{{ __('Seat / Amount') }}</p>
                            <p class="font-medium">
                                {{ __('Seat') }} {{ $booking->seat?->label ?? 'N/A' }}
                                · {{ number_format($booking->total_amount / 100, 2) }} {{ $booking->currency }}
                            </p>
                        </div>
                    </div>

                    <div class="mt-4 pt-4 border-t border-border flex justify-end">
                        <a href="{{ route('website.booking.support', ['bookingId' => $booking->id, 'locale' => app()->getLocale()]) }}" wire:navigate
                            class="inline-flex items-center px-4 py-2 min-h-[44px] text-sm font-semibold text-primary-700 hover:underline">
                            {{ __('Contact support') }}
                        </a>
                    </div>

                    @if($booking->payment_collection_status === 'refund_requested')
                        <p class="mt-3 rounded-lg bg-warning-soft px-3 py-2 text-sm text-warning-strong">{{ __('Your operator refund request is awaiting the operator.') }}</p>
                    @elseif($booking->payment_collection_status === 'operator_refund_reported')
                        <p class="mt-3 rounded-lg bg-brand-soft px-3 py-2 text-sm text-brand-text">{{ __('The operator reported that the refund was issued. If you have not received it, contact support.') }}</p>
                    @elseif($booking->payment_collection_status === 'refund_disputed')
                        <p class="mt-3 rounded-lg bg-danger-soft px-3 py-2 text-sm text-danger-strong">{{ __('The operator disputed this refund request. Contact support.') }}</p>
                    @endif

                    {{-- Cancel. Only rendered when the rules allow it, and the
                         component re-checks server-side regardless: a Livewire
                         method is callable by anyone who can reach the
                         component, whether or not a button was drawn. --}}
                    @if($this->canCancel($booking))
                        <div class="mt-4 pt-4 border-t border-border flex items-center justify-between gap-3 flex-wrap">
                            <p class="text-xs text-text-muted">
                                @if($booking->status->value === 'pending')
                                    {{ __('Not paid yet — cancelling releases the seat immediately.') }}
                                @elseif(in_array($booking->payment_method, ['operator_cash', 'cash', 'pay_later'], true))
                                    {{ __('If you paid the operator in cash, any refund is handled by the operator.') }}
                                @elseif($booking->payment_method === 'wallet')
                                    {{ __('Cancelling refunds the amount to your wallet.') }}
                                @else
                                    {{ __('Any refund is handled through the original payment method under the cancellation policy.') }}
                                @endif
                            </p>
                            <button type="button"
                                    wire:click="cancelBooking('{{ $booking->id }}')"
                                    wire:confirm="{{ __('Cancel this booking?') }}"
                                    wire:loading.attr="disabled"
                                    wire:target="cancelBooking('{{ $booking->id }}')"
                                    class="inline-flex items-center gap-1.5 px-4 py-2 min-h-[44px] bg-danger-soft text-danger-strong text-sm font-semibold rounded-lg hover:bg-danger hover:text-white disabled:opacity-50 transition-colors">
                                {{ __('Cancel booking') }}
                            </button>
                        </div>
                    @endif

                    <!-- Rating prompt for completed bookings -->
                    @if($booking->status->value === 'completed' && !$booking->rating)
                        <div class="mt-4 pt-4 border-t border-border">
                            <a href="{{ route('website.booking.rate', ['bookingId' => $booking->id, 'locale' => app()->getLocale()]) }}" wire:navigate
                                class="text-primary-700 hover:underline text-sm font-medium">
                                {{ __('Rate this trip') }} →
                            </a>
                        </div>
                    @endif

                    @if($booking->rating)
                        <div class="mt-4 pt-4 border-t border-border">
                            <div class="flex items-center gap-1">
                                @for($i = 1; $i <= 5; $i++)
                                    <span class="text-lg {{ $i <= $booking->rating->stars ? 'text-yellow-400' : 'text-gray-300' }}">★</span>
                                @endfor
                                @if($booking->rating->comment)
                                    <span class="text-sm text-text-muted ml-2">"{{ $booking->rating->comment }}"</span>
                                @endif
                            </div>
                        </div>
                    @endif
                </div>
            @endforeach
        </div>

        <div class="mt-6">
            {{ $bookings->links() }}
        </div>
    @else
        <div class="bg-surface rounded-lg shadow-md p-8 text-center">
            <div class="text-5xl mb-4">🎫</div>
            <h2 class="text-xl font-semibold text-text mb-2">{{ __('No Trips Found') }}</h2>
            <p class="text-text-muted mb-4">{{ __('You have not made any bookings yet.') }}</p>
            <a href="{{ route('website.booking', ['locale' => app()->getLocale()]) }}" wire:navigate
                class="inline-block bg-primary-600 text-white font-medium py-2 px-6 rounded-lg hover:bg-primary-700 transition-colors">
                {{ __('Book a Trip') }}
            </a>
        </div>
    @endif
</div>
