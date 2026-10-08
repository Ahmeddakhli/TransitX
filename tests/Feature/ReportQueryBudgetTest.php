<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\Organization\Actions\ProvisionTenantAction;

uses(RefreshDatabase::class);

/**
 * Platform reports must not scale their query count with the data.
 *
 * `TenantPerformanceTable` lists every tenant with per-tenant aggregates —
 * the classic shape for an N+1, where the page is fast with three tenants on a
 * developer's machine and unusable with three hundred in production. It is
 * currently written as grouped aggregates rather than a query per row; this
 * pins that, because the naive rewrite is the one somebody reaches for when
 * adding a column.
 *
 * The budget is a constant, deliberately. Asserting "fewer than N" would let
 * the count creep; asserting it does not change between 2 tenants and 6 is the
 * property that actually matters.
 */
function measureQueries(callable $work): int
{
    /*
     * The cache is cleared first, and that is load-bearing rather than tidying.
     *
     * Both widgets now wrap their aggregates in Cache::remember. Without this
     * line the first measurement runs cold and the second runs warm, so the
     * comparison reads 3 against 0 and the test fails for a reason that has
     * nothing to do with an N+1. Worse, if both measurements happened to be
     * warm it would read 0 against 0 and pass while measuring nothing at all
     * — a green test that could no longer detect the defect it exists for.
     *
     * What this file is actually asserting is that the query *plan* does not
     * scale with the number of tenants. A cache changes how often the plan
     * runs, not what it is, so measuring the plan means measuring it cold
     * every time.
     */
    Cache::flush();

    DB::flushQueryLog();
    DB::enableQueryLog();

    $work();

    $count = count(DB::getQueryLog());
    DB::disableQueryLog();

    return $count;
}

function widgetRows(object $widget): mixed
{
    $method = new ReflectionMethod($widget, 'getViewData');
    $method->setAccessible(true);

    return $method->invoke($widget);
}

function makeTenants(int $count, string $prefix): void
{
    for ($i = 0; $i < $count; $i++) {
        (new ProvisionTenantAction())->execute(
            companyName: "{$prefix} Co {$i}",
            adminName: "{$prefix} Admin {$i}",
            adminEmail: strtolower($prefix) . "-{$i}@budget.test",
            adminPassword: 'password',
        );
    }
}

it('keeps the tenant performance table at a fixed query count as tenants grow', function (): void {
    makeTenants(2, 'Small');

    $withTwo = measureQueries(fn () => widgetRows(new \App\Filament\Widgets\TenantPerformanceTable()));

    makeTenants(4, 'More');

    $withSix = measureQueries(fn () => widgetRows(new \App\Filament\Widgets\TenantPerformanceTable()));

    expect(\Modules\Organization\Models\Tenant::query()->count())->toBe(6)
        ->and($withSix)->toBe(
            $withTwo,
            "query count grew from {$withTwo} to {$withSix} when tenants went 2 → 6; that is an N+1",
        );
});

it('keeps the platform overview at a fixed query count', function (): void {
    makeTenants(2, 'Alpha');

    $compute = function (): void {
        $widget = new \App\Filament\Widgets\PlatformOverview();
        $method = new ReflectionMethod($widget, 'getStats');
        $method->setAccessible(true);
        $method->invoke($widget);
    };

    // Warm the (DB-backed) translation loader before measuring: the widget's
    // stat labels are translated, and the first __() call for a given group
    // costs one query that every later call in this process reuses from an
    // in-memory cache. Left unwarmed, that one-time cost lands in whichever
    // of the two measurements below runs first — an artifact of translation
    // loading, not of tenant count, which is the only thing this test cares
    // about.
    $compute();

    $withTwo = measureQueries($compute);

    makeTenants(4, 'Beta');

    $withSix = measureQueries($compute);

    expect($withSix)->toBe(
        $withTwo,
        "query count grew from {$withTwo} to {$withSix}; platform totals must be aggregates, not per-tenant loops",
    );
});
