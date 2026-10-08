<?php

declare(strict_types=1);

namespace App\Providers;

use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Laravel\Horizon\Horizon;
use Laravel\Horizon\HorizonApplicationServiceProvider;

class HorizonServiceProvider extends HorizonApplicationServiceProvider
{
    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        parent::boot();

        // Horizon::routeSmsNotificationsTo('15556667777');
        // Horizon::routeMailNotificationsTo('example@example.com');
        // Horizon::routeSlackNotificationsTo('slack-webhook-url', '#channel');
    }

    /**
     * Register the Horizon gate.
     *
     * Applies outside `local`. The shipped list was empty — `in_array($email, [])`
     * — which denies *everyone*, so in production nobody could open Horizon at
     * all. A queue dashboard nobody can reach is the same as not having one:
     * the failure it exists to surface, a worker draining nothing, stays
     * invisible.
     *
     * Two ways in, in this order:
     *
     *  1. `users.is_platform_admin`. This is already the application's answer
     *     to "who operates the platform" — it is what `/admin` checks — and
     *     keeping a second, hand-maintained list of administrators would drift
     *     from it the first time somebody joined or left.
     *
     *  2. `HORIZON_ALLOWED_EMAILS`, a comma-separated break-glass list for an
     *     on-call engineer who needs to read the queue without being granted a
     *     platform-admin account. Empty by default, which is safe: it means
     *     platform admins only.
     *
     * Tenant staff, drivers and passengers are never admitted by either route.
     * Horizon exposes job payloads — booking references, wallet amounts, phone
     * numbers — across every tenant at once, so it is a platform-level view
     * even when the job belongs to one company.
     */
    protected function gate(): void
    {
        Gate::define('viewHorizon', function (?User $user = null): bool {
            if (! $user instanceof User) {
                return false;
            }

            if ($user->is_platform_admin) {
                return true;
            }

            $email = Str::lower(trim((string) $user->email));

            if ($email === '') {
                return false;
            }

            $allowed = collect(explode(',', (string) config('horizon.allowed_emails', '')))
                ->map(static fn (string $candidate): string => Str::lower(trim($candidate)))
                ->filter()
                ->all();

            // Strict comparison: a loose in_array would match a null or an
            // empty email against a list entry under PHP's juggling rules.
            return in_array($email, $allowed, true);
        });
    }
}
