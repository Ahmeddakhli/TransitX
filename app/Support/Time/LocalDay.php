<?php

declare(strict_types=1);

namespace App\Support\Time;

use App\Models\User;
use Carbon\CarbonImmutable;
use Carbon\CarbonTimeZone;
use DateTimeZone;
use Illuminate\Support\Facades\Auth;
use Throwable;

/**
 * What "today" means for the person asking.
 *
 * ## The problem this solves
 *
 * The application runs in UTC and stores every timestamp in UTC, which is
 * correct and does not change. But a *calendar day* is not a property of an
 * instant — it is a property of an instant **and a place**. "Today's takings"
 * asked in Cairo at 01:00 means a different set of rows from the same question
 * asked in London at 01:00, and until now both got the UTC day.
 *
 * For an Egyptian operator at UTC+2/+3 that made every dashboard wrong for the
 * first two to three hours of each local day, and right for the other
 * twenty-one. An error that is usually absent is worse than one that is always
 * present: it teaches people the numbers are unreliable rather than that they
 * are offset.
 *
 * ## The rule
 *
 *     effective timezone = user's own timezone, or config('app.default_user_timezone')
 *
 * One expression, in one place. Callers ask this class rather than reaching for
 * `now()` and hoping.
 *
 * ## Two shapes of date question, and why they differ
 *
 * `trips.departure_date` is a DATE — it already names a local operating day, so
 * comparing it wants a date **string** in the viewer's zone: {@see todayString}.
 *
 * `bookings.created_at` is an instant. "Created today" means "inside the
 * viewer's local day", which is a **half-open UTC range** whose bounds move
 * with the zone: {@see boundsFor}. A range is also what lets a b-tree index
 * answer the query; `whereDate('created_at', $d)` compiles to
 * `created_at::date = ?`, which no index can serve.
 *
 * ## What this class deliberately does not do
 *
 * It does not convert stored data, and it does not touch `config('app.timezone')`.
 * Changing the application timezone would reinterpret every existing timestamp
 * at once — a silent rewrite of history, and the opposite of a safe change.
 */
class LocalDay
{
    /**
     * The timezone to reason in for this user.
     *
     * Falls back, in order: the user's own setting, the configured default,
     * then `Africa/Cairo` hard-coded. The last step exists because a
     * misconfigured `app.default_user_timezone` should degrade to the product's
     * home market rather than throw inside a dashboard.
     */
    public function timezoneFor(?User $user = null): string
    {
        $user ??= $this->currentUser();

        $candidate = $user?->timezone;

        if (is_string($candidate) && $this->isValid($candidate)) {
            return $candidate;
        }

        $default = config('app.default_user_timezone');

        if (is_string($default) && $this->isValid($default)) {
            return $default;
        }

        return 'Africa/Cairo';
    }

    /**
     * The current moment, expressed in the user's timezone.
     *
     * The underlying instant is unchanged — this is the same point in time that
     * `now()` returns, read off a different clock.
     */
    public function now(?User $user = null): CarbonImmutable
    {
        return CarbonImmutable::now()->setTimezone($this->timezoneFor($user));
    }

    /**
     * Today's date in the user's timezone, as `Y-m-d`.
     *
     * This is what compares against a DATE column such as
     * `trips.departure_date`, which already holds a local operating day.
     */
    public function todayString(?User $user = null): string
    {
        return $this->now($user)->toDateString();
    }

    /**
     * The UTC instants bounding a local calendar day: `[start, end)`.
     *
     * Half-open, and that matters twice over. It is correct — `< tomorrow`
     * cannot miss a booking made at 23:59:59.7 the way `<= 23:59:59` does — and
     * it is fast, because a b-tree index can serve a range and cannot serve a
     * cast.
     *
     * DST is handled by Carbon rather than by arithmetic: on a transition day
     * the two bounds are 23 or 25 hours apart, not 24, and adding
     * `->addDay()` to a zoned start gives the right answer where adding
     * 86400 seconds would not. Egypt reintroduced DST in 2023, so this is a
     * live concern here, not a theoretical one.
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable} UTC start (inclusive), UTC end (exclusive)
     */
    public function boundsFor(?string $date = null, ?User $user = null): array
    {
        $timezone = $this->timezoneFor($user);

        $start = $date === null
            ? CarbonImmutable::now($timezone)->startOfDay()
            : CarbonImmutable::parse($date, $timezone)->startOfDay();

        $end = $start->addDay();

        return [$start->utc(), $end->utc()];
    }

    /**
     * The UTC instants bounding an inclusive range of local calendar days.
     *
     * `$to` is inclusive as a *day* and exclusive as an *instant*: asking for
     * 1–3 March returns everything up to the start of 4 March. The sibling bug
     * — `whereBetween` with a bare end date, which silently drops the final
     * day's rows because `'2026-03-03'` parses as midnight — has already been
     * fixed once in this codebase.
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    public function boundsForRange(string $from, string $to, ?User $user = null): array
    {
        $timezone = $this->timezoneFor($user);

        $start = CarbonImmutable::parse($from, $timezone)->startOfDay();
        $end = CarbonImmutable::parse($to, $timezone)->startOfDay()->addDay();

        return [$start->utc(), $end->utc()];
    }

    /**
     * Render a stored UTC timestamp in the user's timezone.
     *
     * For display only. Nothing here writes back.
     */
    public function present(\DateTimeInterface $moment, ?User $user = null, string $format = 'Y-m-d H:i'): string
    {
        return CarbonImmutable::instance($moment)
            ->setTimezone($this->timezoneFor($user))
            ->format($format);
    }

    /**
     * Whether a string is an IANA identifier this system knows.
     *
     * Validated rather than trusted: a stored value can be stale (zones are
     * renamed and retired), and an unknown one passed to Carbon throws inside
     * whatever page is rendering.
     */
    public function isValid(string $timezone): bool
    {
        if ($timezone === '') {
            return false;
        }

        try {
            new CarbonTimeZone($timezone);

            return true;
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * Every selectable timezone, for a preferences form.
     *
     * @return list<string>
     */
    public function selectable(): array
    {
        return DateTimeZone::listIdentifiers();
    }

    /**
     * The signed-in user, if there is one.
     *
     * Guarded because this class is also used from queued jobs and console
     * commands, where resolving the guard would either fail or return a user
     * left over from whatever ran before.
     */
    private function currentUser(): ?User
    {
        if (! app()->bound('auth')) {
            return null;
        }

        $user = Auth::user();

        return $user instanceof User ? $user : null;
    }
}
