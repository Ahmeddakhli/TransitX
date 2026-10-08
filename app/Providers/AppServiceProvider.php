<?php

declare(strict_types=1);

namespace App\Providers;

use App\Support\RichTextSanitizer;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Built once per request: the allowlist is compiled in the
        // constructor, and every sanitised attribute on every model would
        // otherwise rebuild it.
        $this->app->singleton(RichTextSanitizer::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureRateLimiting();
    }

    /**
     * API rate limits (FR-043, ENG-017). Authenticated clients are limited
     * per user, anonymous traffic per IP. Auth endpoints carry their own
     * stricter throttle in routes/api/v1/auth.php.
     */
    private function configureRateLimiting(): void
    {
        RateLimiter::for('api', function (Request $request): Limit {
            return Limit::perMinute(120)->by($request->user()?->getAuthIdentifier() ?? $request->ip());
        });

        // Payment gateway webhooks are unauthenticated but signature-verified;
        // limit per IP to blunt flooding without dropping legitimate retries.
        RateLimiter::for('gateway-webhooks', function (Request $request): Limit {
            return Limit::perMinute(240)->by($request->ip());
        });

        // Reaching checkout now places a real seat hold, so an unthrottled
        // checkout URL is an inventory-suppression tool: a script can reserve
        // every seat on a route for ten minutes at a time. Keyed by session
        // first, because several passengers in an internet café or behind one
        // mobile carrier NAT share an IP, and throttling them together would
        // block real bookings. 20/minute leaves ample room for someone
        // comparing trips and changing their mind.
        // Geocoding is the expensive, policy-bound capability: Nominatim asks
        // for roughly one request a second and blocks heavy users. The cache
        // absorbs repeats, so this limits how fast a single client can create
        // *new* lookups.
        RateLimiter::for('maps', function (Request $request): Limit {
            return Limit::perMinute((int) config('maps.geocoding.rate_limit', 20))
                ->by($request->session()->getId() . '|' . $request->ip());
        });

        RateLimiter::for('booking-funnel', function (Request $request): Limit {
            return Limit::perMinute(20)
                ->by($request->session()->getId() . '|' . $request->ip());
        });
    }
}
