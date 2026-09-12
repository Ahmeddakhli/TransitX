<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Invoice #{{ $booking->reference_number }}</title>
    <style>
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 12px; color: #333; }
        .header { border-bottom: 2px solid #1a73e8; padding-bottom: 15px; margin-bottom: 20px; }
        .header h1 { margin: 0; font-size: 26px; color: #1a73e8; }
        .header p { margin: 2px 0; color: #666; }
        .details { margin-bottom: 25px; }
        .details table { width: 100%; border-collapse: collapse; }
        .details td { padding: 4px 8px; vertical-align: top; }
        .details td:first-child { font-weight: bold; width: 140px; color: #555; }
        .items { width: 100%; border-collapse: collapse; margin-bottom: 20px; }
        .items th, .items td { border: 1px solid #ddd; padding: 8px 10px; text-align: left; }
        .items th { background: #f5f5f5; font-weight: 600; font-size: 11px; text-transform: uppercase; }
        .items td { font-size: 12px; }
        .items .amount { text-align: right; }
        .total-row { font-weight: bold; font-size: 14px; }
        .total-row td { border-top: 2px solid #333; }
        .footer { margin-top: 30px; font-size: 10px; color: #999; text-align: center; border-top: 1px solid #eee; padding-top: 10px; }
    </style>
</head>
<body>
    <div class="header">
        <h1>{{ $company['name'] }}</h1>
        <p>{{ $company['address'] }}</p>
        <p>Tel: {{ $company['phone'] }} &middot; Email: {{ $company['email'] }}</p>
    </div>

    <h2 style="color:#1a73e8;">{{ __('Invoice') }}</h2>
    <p style="font-size:11px; color:#888;">
        <strong>{{ __('Reference:') }}</strong> {{ $booking->reference_number }}<br>
        <strong>{{ __('Date:') }}</strong> {{ $booking->created_at->translatedFormat('d M Y, H:i') }}
    </p>

    <div class="details">
        <table>
            <tr><td>{{ __('Passenger') }}</td><td>{{ $booking->passenger?->name ?? 'N/A' }}</td></tr>
            <tr><td>{{ __('Email') }}</td><td>{{ $booking->passenger?->email ?? 'N/A' }}</td></tr>
            <tr><td>{{ __('Phone') }}</td><td>{{ $booking->passenger?->phone ?? 'N/A' }}</td></tr>
            <tr><td>{{ __('Trip') }}</td><td>{{ $booking->trip?->origin ?? 'N/A' }} → {{ $booking->trip?->destination ?? 'N/A' }}</td></tr>
            <tr><td>{{ __('Departure') }}</td><td>{{ $booking->trip?->departure_time?->translatedFormat('d M Y, H:i') ?? 'N/A' }}</td></tr>
            <tr><td>{{ __('Seat') }}</td><td>{{ $booking->seat?->seat_number ?? 'N/A' }}</td></tr>
            <tr><td>{{ __('Status') }}</td><td>{{ ucfirst($booking->status->value ?? $booking->status) }}</td></tr>
        </table>
    </div>

    <table class="items">
        <thead>
            <tr>
                <th>{{ __('Description') }}</th>
                <th class="amount">{{ __('Amount') }}</th>
            </tr>
        </thead>
        <tbody>
            <tr>
                <td>Fare ({{ $booking->trip?->origin ?? '—' }} → {{ $booking->trip?->destination ?? '—' }})</td>
                <td class="amount">{{ number_format($booking->fare_amount / 100, 2) }} {{ config('finance.currency', 'EGP') }}</td>
            </tr>
            @if ($booking->service_charge > 0)
            <tr>
                <td>{{ __('Service Charge') }}</td>
                <td class="amount">{{ number_format($booking->service_charge / 100, 2) }} {{ config('finance.currency', 'EGP') }}</td>
            </tr>
            @endif
            @if ($booking->discount_amount > 0)
            <tr>
                <td style="color:#e53935;">{{ __('Discount') }}</td>
                <td class="amount" style="color:#e53935;">-{{ number_format($booking->discount_amount / 100, 2) }} {{ config('finance.currency', 'EGP') }}</td>
            </tr>
            @endif
            <tr class="total-row">
                <td>{{ __('Total') }}</td>
                <td class="amount">{{ number_format($booking->total_amount / 100, 2) }} {{ config('finance.currency', 'EGP') }}</td>
            </tr>
        </tbody>
    </table>

    @if ($booking->payment)
    <p style="font-size:11px; color:#888;">
        <strong>{{ __('Payment:') }}</strong> {{ $booking->payment->gateway }} &middot; Ref: {{ $booking->payment->gateway_reference ?? '—' }}<br>
        <strong>{{ __('Paid on:') }}</strong> {{ $booking->payment->created_at?->translatedFormat('d M Y, H:i') ?? '—' }}
    </p>
    @endif

    <div class="footer">
        <p>{{ $company['name'] }} &middot; Thank you for travelling with us!</p>
        <p>{{ __('This invoice was generated automatically.') }}</p>
    </div>
</body>
</html>
