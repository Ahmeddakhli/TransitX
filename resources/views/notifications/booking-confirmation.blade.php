@component('mail::message')
# {{ __('Booking Confirmed') }}

{{ __('Dear :name,', ['name' => $passengerName]) }}

{{ __('Your booking has been confirmed.') }}

@component('mail::table')
| {{ __('Reference: :ref', ['ref' => $referenceNumber]) }} | |
|:---|:---|
| {{ __('Seat: :seat', ['seat' => $seatLabel]) }} | |
| {{ __('Departure: :time', ['time' => $departureTime]) }} | |
| {{ __('From: :from', ['from' => $fromStop]) }} | |
| {{ __('To: :to', ['to' => $toStop]) }} | |
| {{ $payAtOperator ? __('Amount payable to operator: :amount', ['amount' => number_format($totalAmount / 100, 2)]) : __('Amount paid: :amount', ['amount' => number_format($totalAmount / 100, 2)]) }} | |
@endcomponent

@component('mail::button', ['url' => $bookingUrl ?? '#', 'color' => 'primary'])
{{ __('View Booking') }}
@endcomponent

{{ __('Thank you for choosing our service.') }}
@endcomponent
