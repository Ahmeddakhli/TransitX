<?php

declare(strict_types=1);

namespace Modules\Website\Livewire;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Modules\Booking\Models\Booking;

/**
 * Public, anonymous e-ticket retrieval.
 *
 * A passenger who has lost the confirmation email needs a way back to their
 * ticket, so this page is deliberately outside the auth group. That makes the
 * matching rule the entire access control for it, and it previously had three
 * separate problems:
 *
 * 1. A booking reference alone was accepted. References are a dense per-tenant
 *    daily series — TX-BK-<date>-0001 upwards — so the keyspace is small
 *    enough to walk by hand, and every hit returned a passenger's name, email
 *    and phone.
 *
 * 2. The public site binds no tenant (TenantScope derives one from the
 *    authenticated user and there is none here), so TenantOwnedScope is inert
 *    and the query ran across every tenant. Since 2026-09-12 references are
 *    only unique PER TENANT, so the same reference exists once per operator
 *    and `first()` returned whichever row the planner reached first. A
 *    passenger entering their own correct reference could be shown a different
 *    operator's passenger instead of their own ticket.
 *
 * 3. `->where('reference_number', $ref)->orWhere('id', $ref)` compiled to
 *    `(tenant_id = ? AND reference_number = ?) OR id = ?`. The ungrouped OR
 *    put the id branch outside the tenant predicate, so a raw booking UUID
 *    escaped the tenant scope wherever one WAS bound. On PostgreSQL it was
 *    also a hard error: `bookings.id` is a real `uuid` column, and comparing
 *    it to 'TX-BK-20260918-0001' raises SQLSTATE 22P02, so the page returned
 *    500 for every ordinary reference. The suite runs on SQLite, where `uuid`
 *    is just TEXT and the comparison quietly returns nothing, so nothing
 *    failed.
 *
 * The rule now is the one airlines use: the reference identifies the booking,
 * and a contact detail the holder already knows proves they are the holder.
 * That makes the pair unique in practice across tenants and makes guessing
 * cost something, which the rate limiter then charges for.
 */
#[Layout('website::layouts.public')]
class TicketLookup extends Component
{
    /** Attempts allowed per IP before the page stops answering. */
    private const MAX_ATTEMPTS = 10;

    private const DECAY_SECONDS = 900;

    public string $reference = '';

    /** Email address or phone number recorded on the booking. */
    public string $verification = '';

    /** @var array<string, mixed>|null */
    public ?array $booking = null;

    public bool $searched = false;

    public bool $notFound = false;

    public bool $throttled = false;

    public function mount(): void
    {
        $reference = request()->query('reference');

        if (is_string($reference) && strlen($reference) <= 64) {
            $this->reference = $reference;
        }
    }

    /** @return array<string, list<string>> */
    protected function rules(): array
    {
        return [
            'reference' => ['required', 'string', 'max:64'],
            'verification' => ['required', 'string', 'max:255'],
        ];
    }

    /** @return array<string, string> */
    protected function messages(): array
    {
        return [
            'verification.required' => __('Enter the email address or phone number used for the booking.'),
        ];
    }

    public function lookup(): void
    {
        $this->validate();

        $this->searched = true;
        $this->notFound = false;
        $this->throttled = false;
        $this->booking = null;

        // Keyed per IP rather than per reference: the attack is walking many
        // references from one place, not hammering one reference.
        $throttleKey = 'ticket-lookup:'.request()->ip();

        if (RateLimiter::tooManyAttempts($throttleKey, self::MAX_ATTEMPTS)) {
            $this->throttled = true;

            return;
        }

        RateLimiter::hit($throttleKey, self::DECAY_SECONDS);

        $reference = trim($this->reference);

        // A reference matches at most one booking PER TENANT, so this set is
        // bounded by the number of operators, not by traffic. Resolving the
        // contact match in PHP rather than SQL keeps it portable: the suite
        // runs on SQLite and production on PostgreSQL, and the two disagree
        // about regexp_replace and about comparing a uuid column to arbitrary
        // text. That disagreement is what hid this bug in the first place.
        $candidates = Booking::query()
            ->with(['passenger.user', 'trip.route', 'seat', 'pickupStop.station', 'dropoffStop.station'])
            // Grouped, so the identifier branch can never escape a tenant
            // predicate the global scope may have added.
            ->where(function (Builder $query) use ($reference): void {
                $query->where('reference_number', $reference);

                // Only compare against the uuid column when the input could
                // actually BE a uuid. PostgreSQL rejects the comparison
                // outright otherwise, with SQLSTATE 22P02.
                if (Str::isUuid($reference)) {
                    $query->orWhere('id', $reference);
                }
            })
            ->limit(100)
            ->get();

        $bookingModel = $candidates->first(
            fn (Booking $candidate): bool => $this->proves($candidate),
        );

        if ($bookingModel === null) {
            $this->notFound = true;

            return;
        }

        // Only what the ticket itself shows. `$booking` is a public Livewire
        // property, so every key here is serialised into the wire snapshot and
        // sent to the browser — the passenger's email and phone used to travel
        // with it even though the view never rendered them.
        $this->booking = [
            'id' => $bookingModel->id,
            'reference' => $bookingModel->reference_number ?? $bookingModel->id,
            'status' => $bookingModel->status->value,
            'fare_amount' => $bookingModel->fare_amount,
            'passenger_name' => $bookingModel->passenger?->user->name ?? 'N/A',
            'trip_route' => $bookingModel->trip?->route->name ?? 'N/A',
            'trip_departure' => $bookingModel->trip?->scheduled_departure?->format('Y-m-d H:i') ?? 'N/A',
            'trip_arrival' => $bookingModel->trip?->scheduled_arrival?->format('Y-m-d H:i') ?? 'N/A',
            'seat_label' => $bookingModel->seat->label ?? 'N/A',
            'pickup_station' => $bookingModel->pickupStop->station->display_name ?? 'N/A',
            'dropoff_station' => $bookingModel->dropoffStop->station->display_name ?? 'N/A',
            'created_at' => $bookingModel->created_at?->format('Y-m-d H:i') ?? 'N/A',
        ];
    }

    /**
     * Whether the supplied contact detail matches the one recorded on the
     * booking. Email is compared case-insensitively; phone numbers are written
     * inconsistently (+20 10…, 0020…, spaces, dashes) so only the digits are
     * compared, and the last nine of them, which is the part that identifies
     * an Egyptian subscriber regardless of how the country code was written.
     */
    private function proves(Booking $booking): bool
    {
        $user = $booking->passenger?->user;

        if ($user === null) {
            return false;
        }

        $supplied = trim($this->verification);

        if ($supplied === '') {
            return false;
        }

        if (Str::lower($user->email) === Str::lower($supplied)) {
            return true;
        }

        $suppliedDigits = self::significantDigits($supplied);
        $storedDigits = self::significantDigits((string) $user->phone);

        return $suppliedDigits !== '' && $suppliedDigits === $storedDigits;
    }

    /**
     * The last nine digits of a phone number, or '' if there are not nine.
     */
    private static function significantDigits(string $value): string
    {
        $digits = preg_replace('/\\D+/', '', $value) ?? '';

        return strlen($digits) >= 9 ? substr($digits, -9) : '';
    }

    public function render(): View
    {
        return view('website::livewire.ticket-lookup')
            ->title(__('Ticket Lookup'));
    }
}
