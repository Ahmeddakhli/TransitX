<?php

declare(strict_types=1);

namespace Modules\Website\Livewire;

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Livewire\Component;
use Modules\Booking\Models\Booking;
use Modules\Booking\Models\BookingSupportCase;

class SupportCases extends Component
{
    private const CATEGORIES = [
        'trip_cancellation',
        'operator_no_show',
        'overbooking',
        'ticket_qr',
        'payment',
        'refund',
        'accessibility',
        'safety',
        'other',
    ];

    public string $bookingId = '';

    public string $category = 'other';

    public string $subject = '';

    public string $description = '';

    public string $replyBody = '';

    public string $message = '';

    public string $error = '';

    public function mount(string $bookingId): void
    {
        if (Auth::user() === null) {
            $this->redirect(route('website.login', ['locale' => app()->getLocale()]));

            return;
        }

        $this->bookingId = $bookingId;
        $this->passengerBooking();
    }

    public function render(): View
    {
        $booking = $this->passengerBooking();
        $user = Auth::user();

        $cases = BookingSupportCase::query()
            ->where('booking_id', $booking->getKey())
            ->where('opened_by_user_id', $user?->getKey())
            ->with(['messages' => static fn ($query) => $query
                ->where('audience', '!=', 'internal')
                ->orderBy('created_at')])
            ->latest('created_at')
            ->get();

        return view('website::livewire.support-cases', [
            'booking' => $booking,
            'cases' => $cases,
        ])->layout('website::layouts.public', ['title' => __('Support cases')]);
    }

    public function openCase(): void
    {
        $validated = $this->validate([
            'category' => ['required', 'string', 'in:'.implode(',', self::CATEGORIES)],
            'subject' => ['required', 'string', 'max:180'],
            'description' => ['required', 'string', 'min:5', 'max:5000'],
        ]);

        $booking = $this->passengerBooking();
        $user = Auth::user();

        $case = DB::transaction(function () use ($booking, $user, $validated): BookingSupportCase {
            $case = BookingSupportCase::query()->create([
                'tenant_id' => $booking->tenant_id,
                'booking_id' => $booking->getKey(),
                'opened_by_user_id' => $user?->getKey(),
                'category' => $validated['category'],
                'subject' => $validated['subject'],
                'status' => 'open',
                'priority' => 'normal',
            ]);

            $case->messages()->create([
                'tenant_id' => $booking->tenant_id,
                'author_user_id' => $user?->getKey(),
                'audience' => 'passenger',
                'body' => $validated['description'],
            ]);

            $case->statusLogs()->create([
                'tenant_id' => $booking->tenant_id,
                'actor_user_id' => $user?->getKey(),
                'previous_status' => null,
                'new_status' => 'open',
                'reason' => 'Passenger opened the support case.',
            ]);

            return $case;
        });

        app(\Modules\Notifications\Services\SupportCaseNotificationService::class)
            ->notifyOperatorStaff($case, (string) $case->getKey(), 'opened');

        $this->reset(['subject', 'description']);
        $this->category = 'other';
        $this->error = '';
        $this->message = __('Support case opened.');
    }

    public function addReply(string $caseId): void
    {
        $validated = $this->validate([
            'replyBody' => ['required', 'string', 'min:1', 'max:5000'],
        ]);

        $booking = $this->passengerBooking();
        $user = Auth::user();

        $message = DB::transaction(function () use ($booking, $user, $caseId, $validated): \Modules\Booking\Models\BookingSupportCaseMessage {
            $case = BookingSupportCase::query()
                ->where('booking_id', $booking->getKey())
                ->where('opened_by_user_id', $user?->getKey())
                ->whereKey($caseId)
                ->lockForUpdate()
                ->firstOrFail();

            if ($case->status === 'closed') {
                throw ValidationException::withMessages([
                    'replyBody' => __('Closed support cases cannot receive new messages.'),
                ]);
            }

            return $case->messages()->create([
                'tenant_id' => $case->tenant_id,
                'author_user_id' => $user?->getKey(),
                'audience' => 'passenger',
                'body' => $validated['replyBody'],
            ]);
        });

        $case = BookingSupportCase::query()
            ->where('booking_id', $booking->getKey())
            ->where('opened_by_user_id', $user?->getKey())
            ->whereKey($caseId)
            ->firstOrFail();

        app(\Modules\Notifications\Services\SupportCaseNotificationService::class)
            ->notifyOperatorStaff($case, (string) $message->getKey(), 'passenger_reply');

        $this->replyBody = '';
        $this->error = '';
        $this->message = __('Your reply was sent.');
    }


    public function categoryLabel(string $category): string
    {
        return match ($category) {
            'trip_cancellation' => __('Trip cancellation'),
            'operator_no_show' => __('Operator no show'),
            'overbooking' => __('Overbooking'),
            'ticket_qr' => __('Ticket QR'),
            'payment' => __('Payment'),
            'refund' => __('Refund'),
            'accessibility' => __('Accessibility'),
            'safety' => __('Safety'),
            'other' => __('Other'),
            default => $category,
        };
    }

    public function statusLabel(string $status): string
    {
        return match ($status) {
            'open' => __('Open'),
            'triaged' => __('Triaged'),
            'awaiting_operator' => __('Awaiting Operator'),
            'awaiting_passenger' => __('Awaiting Passenger'),
            'escalated' => __('Escalated'),
            'resolved' => __('Resolved'),
            'closed' => __('Closed'),
            'disputed' => __('Disputed'),
            default => $status,
        };
    }

    private function passengerBooking(): Booking
    {
        $user = Auth::user();
        $passenger = $user?->passenger;

        abort_if($passenger === null, 404);

        return Booking::query()
            ->whereKey($this->bookingId)
            ->where('passenger_id', $passenger->getKey())
            ->firstOrFail();
    }
}
