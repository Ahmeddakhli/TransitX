<?php

declare(strict_types=1);

namespace Modules\Website\Livewire;

use Illuminate\View\View;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Modules\Booking\Models\Booking;
use Modules\Booking\Services\BookingReceiptCapability;

#[Layout('website::layouts.public')]
class BookingConfirmation extends Component
{
    public string $bookingId;

    /** @var array<string, mixed> */
    public array $booking = [];

    /** Inline SVG data URI of the e-ticket QR code. */
    public string $qrDataUri = '';

    /**
     * Other bookings sharing this one's group reference (e.g. the return
     * leg of a round trip, or the other seats of a group booking).
     *
     * @var array<int, array<string, mixed>>
     */
    public array $relatedBookings = [];

    public function mount(string $bookingId): void
    {
        $this->bookingId = $bookingId;

        // The booking UUID identifies a row; only the separate 256-bit
        // guest capability authorises this public receipt.
        $bookingModel = Booking::query()->findOrFail($this->bookingId);

        $receiptToken = request()->query('token');

        abort_unless(
            is_string($receiptToken)
                && app(BookingReceiptCapability::class)->verify($bookingModel, $receiptToken),
            404,
        );

        $bookingModel->load(['passenger.user', 'trip.route', 'seat', 'pickupStop.station', 'dropoffStop.station']);

        // Sibling bookings in the same group (round-trip return leg / group seats).
        if ($bookingModel->group_reference !== null && $bookingModel->group_reference !== '') {
            $this->relatedBookings = Booking::query()
                ->with(['trip.route', 'seat'])
                ->where('group_reference', $bookingModel->group_reference)
                ->where('tenant_id', $bookingModel->tenant_id)
                ->where('passenger_id', $bookingModel->passenger_id)
                ->where('id', '!=', $bookingModel->id)
                ->get()
                ->map(fn (Booking $b): array => [
                    'reference' => $b->reference_number ?? $b->id,
                    'route' => $b->trip?->route->name ?? 'N/A',
                    'departure' => $b->trip?->scheduled_departure?->format('Y-m-d H:i') ?? 'N/A',
                    'seat' => $b->seat->label ?? 'N/A',
                ])
                ->all();
        }

        $this->booking = [
            'id' => $bookingModel->id,
            'reference' => $bookingModel->reference_number ?? $bookingModel->id,
            'status' => $bookingModel->status->value,
            'operator_confirmation_status' => $bookingModel->operator_confirmation_status,
            'operator_confirmation_due_at' => $bookingModel->operator_confirmation_due_at?->format('Y-m-d H:i'),
            'fare_amount' => $bookingModel->fare_amount,
            'total_amount' => $bookingModel->total_amount,
            'paid_amount' => $bookingModel->paid_amount,
            'payment_collection_status' => $bookingModel->payment_collection_status,
            'passenger_name' => $bookingModel->passenger?->user->name ?? 'N/A',
            'trip_route' => $bookingModel->trip?->route->name ?? 'N/A',
            'trip_departure' => $bookingModel->trip?->scheduled_departure?->format('Y-m-d H:i') ?? 'N/A',
            'trip_arrival' => $bookingModel->trip?->scheduled_arrival?->format('Y-m-d H:i') ?? 'N/A',
            'seat_label' => $bookingModel->seat->label ?? 'N/A',
            'pickup_station' => $bookingModel->pickupStop->station->display_name ?? 'N/A',
            'dropoff_station' => $bookingModel->dropoffStop->station->display_name ?? 'N/A',
            'created_at' => $bookingModel->created_at?->format('Y-m-d H:i') ?? 'N/A',
        ];

        // A provisional operator request is not a ticket. Do not manufacture
        // a QR from its public reference: QR issuance begins only after an
        // authorized operator acceptance has committed.
        if (! in_array($bookingModel->status->value, ['confirmed', 'boarded', 'completed'], true) || $bookingModel->qr_code === '') {
            $this->qrDataUri = '';

            return;
        }

        $qrPayload = $bookingModel->qr_code;

        // QrCode::generate() returns a stringable HtmlString; see PHPStan note.
        $svg = \SimpleSoftwareIO\QrCode\Facades\QrCode::format('svg')
            ->size(180)
            ->margin(0)
            ->errorCorrection('M')
            ->generate($qrPayload);
        $this->qrDataUri = 'data:image/svg+xml;base64,'.base64_encode((string) $svg); // @phpstan-ignore cast.string

    }

    public function render(): View
    {
        return view('website::livewire.booking-confirmation')
            ->title(in_array($this->booking['status'], ['confirmed', 'boarded', 'completed'], true) ? __('Booking Confirmed') : __('Waiting for operator confirmation'));
    }
}
