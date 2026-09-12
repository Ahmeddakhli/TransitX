<!DOCTYPE html>
<html dir="{{ app()->getLocale() === 'ar' ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <title>{{ $title ?? 'Report' }}</title>
    <style>
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 10pt; color: #333; }
        h1 { font-size: 16pt; margin-bottom: 4pt; color: #111; }
        h2 { font-size: 12pt; margin-top: 16pt; margin-bottom: 8pt; color: #444; }
        table { width: 100%; border-collapse: collapse; margin-top: 8pt; }
        th, td { border: 1px solid #ccc; padding: 4pt 6pt; text-align: {{ app()->getLocale() === 'ar' ? 'right' : 'left' }}; }
        th { background: #f5f5f5; font-weight: bold; }
        .summary { margin: 12pt 0; padding: 8pt; background: #fafafa; border: 1px solid #ddd; }
        .summary-row { display: flex; justify-content: space-between; margin: 2pt 0; }
        .footer { margin-top: 20pt; font-size: 8pt; color: #999; text-align: center; }
    </style>
</head>
<body>
    <h1>{{ $title }}</h1>
    <p style="color:#666; font-size:9pt;">
        Period: {{ $period['from'] }} — {{ $period['to'] }}
    </p>

    <div class="summary">
        <h2>{{ __('Summary') }}</h2>
        <div class="summary-row"><span>{{ __('Total Trips') }}</span><strong>{{ number_format($summary['total_trips']) }}</strong></div>
        <div class="summary-row"><span>{{ __('Completed Trips') }}</span><strong>{{ number_format($summary['completed_trips']) }}</strong></div>
        <div class="summary-row"><span>{{ __('Cancelled Trips') }}</span><strong>{{ number_format($summary['cancelled_trips']) }}</strong></div>
        <div class="summary-row"><span>{{ __('Total Bookings') }}</span><strong>{{ number_format($summary['total_bookings']) }}</strong></div>
        <div class="summary-row"><span>{{ __('Total Revenue') }}</span><strong>{{ number_format($summary['total_revenue'] / 100, 2) }} EGP</strong></div>
        <div class="summary-row"><span>{{ __('Occupancy Rate') }}</span><strong>{{ number_format($summary['occupancy_rate'], 1) }}%</strong></div>
        <div class="summary-row"><span>{{ __('On-Time Rate') }}</span><strong>{{ number_format($summary['on_time_departure_rate'], 1) }}%</strong></div>
        <div class="summary-row"><span>{{ __('Cancellation Rate') }}</span><strong>{{ number_format($summary['cancellation_rate'], 1) }}%</strong></div>
    </div>

    @if(count($daily_breakdown) > 0)
        <h2>{{ __('Daily Breakdown') }}</h2>
        <table>
            <thead>
                <tr>
                    <th>{{ __('Date') }}</th>
                    <th>{{ __('Trips') }}</th>
                    <th>{{ __('Bookings') }}</th>
                    <th>{{ __('Revenue') }}</th>
                    <th>{{ __('Occupancy') }}</th>
                    <th>{{ __('Cancelled') }}</th>
                </tr>
            </thead>
            <tbody>
                @foreach($daily_breakdown as $day)
                <tr>
                    <td>{{ $day['date'] }}</td>
                    <td>{{ number_format($day['trips']) }}</td>
                    <td>{{ number_format($day['bookings']) }}</td>
                    <td>{{ number_format($day['revenue'] / 100, 2) }}</td>
                    <td>{{ number_format($day['occupancy'], 1) }}%</td>
                    <td>{{ number_format($day['cancelled_trips']) }}</td>
                </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    <div class="footer">
        Generated {{ now()->format('Y-m-d H:i:s') }} — TransitX Platform
    </div>
</body>
</html>
