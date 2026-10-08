<?php

declare(strict_types=1);

use App\Jobs\Concerns\TenantAware;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Modules\Organization\Actions\ProvisionTenantAction;
use Modules\Organization\Models\Tenant;

/**
 * Tenant context on the queue, proved through a real worker.
 *
 * ## Why these tests do not use Queue::fake()
 *
 * `Queue::assertPushed()` proves a job was dispatched. It says nothing about
 * the environment that job runs in, which is the entire subject here. Nor is
 * calling `$job->handle()` enough: that runs inside the test's own container,
 * with whatever the test happened to bind — and the existing
 * `SchedulerExecutionTest` binds `currentTenant` in its `beforeEach`, so it is
 * the *opposite* of worker conditions.
 *
 * Every test below therefore switches the queue to the `database` driver,
 * dispatches for real, asserts the row landed in the `jobs` table, and runs
 * `queue:work --once`, so the payload is genuinely serialised, unserialised
 * and passed through the middleware pipeline.
 */

/** Records what the worker actually saw, per job run. */
class TenantProbe
{
    /** @var list<array{tenant: ?string, team: int|string|null}> */
    public static array $observed = [];

    public static array $afterEach = [];

    public static function reset(): void
    {
        self::$observed = [];
        self::$afterEach = [];
    }
}

/** A tenant-aware job that reports the context it ran under. */
class ProbeTenantJob implements ShouldQueue
{
    use Queueable;
    use TenantAware;

    public function __construct(
        public readonly string $tenantId,
        public readonly bool $shouldFail = false,
    ) {
    }

    public function queueTenantId(): string
    {
        return $this->tenantId;
    }

    public function handle(): void
    {
        TenantProbe::$observed[] = [
            'tenant' => app()->bound('currentTenant') ? (string) app('currentTenant')->getKey() : null,
            'team' => getPermissionsTeamId(),
        ];

        if ($this->shouldFail) {
            throw new RuntimeException('probe failure');
        }
    }
}

/** Counts tenant-owned rows under whatever tenant the middleware bound. */
class ProbeScopeJob implements ShouldQueue
{
    use Queueable;
    use TenantAware;

    public function __construct(
        public readonly string $tenantId,
        public readonly string $otherTenantId,
    ) {
    }

    public function queueTenantId(): string
    {
        return $this->tenantId;
    }

    public function handle(): void
    {
        TenantProbe::$afterEach[] = [
            'own' => \Modules\Organization\Models\Branch::query()->count(),
            'other_visible' => \Modules\Organization\Models\Branch::query()
                ->where('tenant_id', $this->otherTenantId)->count(),
        ];
    }
}

/** Runs one job off the database queue through a real worker pass. */
function workOnce(string $queue = 'default'): void
{
    Artisan::call('queue:work', [
        '--once' => true,
        '--queue' => $queue,
        '--tries' => 1,
        '--no-interaction' => true,
    ]);
}

beforeEach(function (): void {
    // Real queue, not sync: sync would bypass serialisation entirely.
    config(['queue.default' => 'database']);
    TenantProbe::reset();

    $this->a = (new ProvisionTenantAction())->execute(
        companyName: 'Queue Tenant A',
        adminName: 'A Admin',
        adminEmail: 'queue-a@test.test',
        adminPassword: 'password',
    )['tenant'];

    $this->b = (new ProvisionTenantAction())->execute(
        companyName: 'Queue Tenant B',
        adminName: 'B Admin',
        adminEmail: 'queue-b@test.test',
        adminPassword: 'password',
    )['tenant'];
});

// ─── Worker fidelity ────────────────────────────────────────────────────────

it('really serialises through the jobs table rather than running inline', function (): void {
    // The control for the whole file. If the queue were still `sync` the job
    // would have run during dispatch and this row would never exist, making
    // every assertion below a statement about the test process, not a worker.
    ProbeTenantJob::dispatch($this->a->id);

    expect(DB::table('jobs')->count())->toBe(1);
    expect(TenantProbe::$observed)->toBe([]);

    workOnce();

    expect(DB::table('jobs')->count())->toBe(0);
    expect(TenantProbe::$observed)->toHaveCount(1);
});

it('binds the tenant named in the payload when the worker runs the job', function (): void {
    ProbeTenantJob::dispatch($this->a->id);
    workOnce();

    expect(TenantProbe::$observed[0]['tenant'])->toBe($this->a->id);
    // Both bindings, not just the scope one: role lookups read the team id.
    expect((string) TenantProbe::$observed[0]['team'])->toBe($this->a->id);
});

// ─── Context leakage across a reused worker process ─────────────────────────

it('gives each job its own tenant when one worker runs A then B then A', function (): void {
    /*
     * The failure this is written against: a worker process is reused, so a
     * tenant left bound by one job silently scopes the next job's queries to
     * the wrong operator.
     */
    ProbeTenantJob::dispatch($this->a->id);
    workOnce();
    ProbeTenantJob::dispatch($this->b->id);
    workOnce();
    ProbeTenantJob::dispatch($this->a->id);
    workOnce();

    expect(array_column(TenantProbe::$observed, 'tenant'))
        ->toBe([$this->a->id, $this->b->id, $this->a->id]);
});

it('clears the tenant after a job finishes', function (): void {
    ProbeTenantJob::dispatch($this->a->id);
    workOnce();

    expect(app()->bound('currentTenant'))->toBeFalse();
    expect(getPermissionsTeamId())->toBeNull();
});

// ─── Failure cleanup ────────────────────────────────────────────────────────

it('does not leak tenant A into tenant B after tenant A job throws', function (): void {
    /*
     * Mandatory case. A thrown exception must not skip the teardown, or an
     * unrelated failure turns into a cross-tenant read on the next job.
     */
    ProbeTenantJob::dispatch($this->a->id, true);   // throws
    workOnce();

    expect(app()->bound('currentTenant'))->toBeFalse();

    ProbeTenantJob::dispatch($this->b->id);
    workOnce();

    expect(TenantProbe::$observed[0]['tenant'])->toBe($this->a->id);
    expect(TenantProbe::$observed[1]['tenant'])->toBe($this->b->id);
});

// ─── Fail closed ────────────────────────────────────────────────────────────

it('refuses to run when the named tenant does not exist', function (): void {
    /*
     * Security requirement: no fallback to a shared scope, a platform tenant,
     * the first tenant, or the dispatcher's tenant. handle() must never be
     * reached, and nothing may be bound.
     */
    ProbeTenantJob::dispatch('019f0000-0000-7000-8000-000000000000');
    workOnce();

    expect(TenantProbe::$observed)->toBe([]);
    expect(app()->bound('currentTenant'))->toBeFalse();
    expect(DB::table('failed_jobs')->count())->toBe(1);

    $exception = (string) DB::table('failed_jobs')->value('exception');
    expect($exception)->toContain('does not exist');
});

it('names the offending tenant id in the failure so it is diagnosable', function (): void {
    ProbeTenantJob::dispatch('019f0000-0000-7000-8000-000000000000');
    workOnce();

    expect((string) DB::table('failed_jobs')->value('exception'))
        ->toContain('019f0000-0000-7000-8000-000000000000');
});

// ─── Cross-tenant identifier ────────────────────────────────────────────────

it('scopes queries to the payload tenant, so another tenant record is invisible', function (): void {
    /*
     * tenantId = A, record belongs to B. Under the bound tenant the scope must
     * hide B's rows rather than let the job act on them. This is the property
     * the middleware buys that the inert-scope status quo does not: without a
     * bound tenant, `Branch::query()->count()` returns every operator's rows.
     */
    ProbeScopeJob::dispatch($this->a->id, $this->b->id);
    workOnce();

    expect(TenantProbe::$afterEach)->toHaveCount(1);
    // Own tenant's branches are visible …
    expect(TenantProbe::$afterEach[0]['own'])->toBeGreaterThan(0);
    // … the other tenant's are not, despite being named explicitly.
    expect(TenantProbe::$afterEach[0]['other_visible'])->toBe(0);
});

it('would see both tenants without the middleware, which is what makes the test above meaningful', function (): void {
    /*
     * The control. Counting the same table with no tenant bound returns rows
     * from both operators, so the zero above is the scope working rather than
     * an empty table.
     */
    expect(app()->bound('currentTenant'))->toBeFalse();

    expect(\Modules\Organization\Models\Branch::query()->where('tenant_id', $this->b->id)->count())
        ->toBeGreaterThan(0);
});

// ─── Global sweeps must stay global ─────────────────────────────────────────

it('keeps CancelExpiredPayLaterJob sweeping every tenant, not just one', function (): void {
    /*
     * The regression this guards against is the opposite of a leak: giving a
     * scheduled platform sweep a tenant would quietly turn "expire every
     * operator's abandoned pay-later bookings" into "expire one operator's",
     * and the symptom — seats never returning to sale for everybody else —
     * would look like a booking bug, not a queue bug.
     *
     * CancelExpiredPayLaterJob and HoldExpiryJob therefore deliberately do NOT
     * use the TenantAware trait, and this pins that decision.
     */
    expect(class_uses_recursive(\Modules\Booking\Jobs\CancelExpiredPayLaterJob::class))
        ->not->toContain(TenantAware::class);
    expect(class_uses_recursive(\Modules\Booking\Jobs\HoldExpiryJob::class))
        ->not->toContain(TenantAware::class);

    $alpha = tenantBookingFixture('sweepa');
    $beta = tenantBookingFixture('sweepb');

    $one = bookFixtureSeat($alpha);
    $two = bookFixtureSeat($beta);

    foreach ([$one, $two] as $booking) {
        DB::table('bookings')->where('id', $booking->id)->update([
            'payment_method' => 'pay_later',
            'status' => 'pending',
            'pay_later_expires_at' => now()->subHour(),
        ]);
    }

    // Run with no tenant bound, exactly as the scheduler does.
    expect(app()->bound('currentTenant'))->toBeFalse();
    (new \Modules\Booking\Jobs\CancelExpiredPayLaterJob())->handle();

    expect(DB::table('bookings')->where('id', $one->id)->value('status'))->toBe('cancelled');
    expect(DB::table('bookings')->where('id', $two->id)->value('status'))->toBe('cancelled');
});

// ─── Report exports land in the right operator's directory ──────────────────

it('writes a queued export under the payload tenant, never exports/shared', function (): void {
    /*
     * ReportExportService picks its directory from the bound tenant and falls
     * back to `exports/shared` when nothing is bound. That fallback is
     * deliberate — PlatformReports uses the service synchronously for
     * genuinely platform-wide exports — but on a worker nothing is ever
     * bound, so this job silently took it too, and two operators exporting
     * the same period collided on one filename.
     *
     * The service is unchanged. The middleware binds the tenant, and the
     * service's existing per-tenant branch does the rest.
     */
    // Faked, so the assertion reads only what this test wrote. Without it
    // `allFiles('exports')` also returns historical un-namespaced exports
    // sitting in storage/app/private/exports from before the namespacing
    // existed, and the first match is one of those.
    \Illuminate\Support\Facades\Storage::fake('local');

    $payload = [
        'period' => ['from' => '2026-09-01', 'to' => '2026-09-30'],
        'summary' => [
            'total_trips' => 10, 'completed_trips' => 9, 'cancelled_trips' => 1,
            'cancellation_rate' => 10.0, 'on_time_departure_rate' => 90.0,
            'total_bookings' => 100, 'total_revenue' => 500000, 'occupancy_rate' => 75.0,
        ],
        'daily_breakdown' => [[
            'date' => '2026-09-01', 'trips' => 10, 'bookings' => 100,
            'revenue' => 500000, 'occupancy' => 75.0, 'cancelled_trips' => 1,
        ]],
    ];

    \Modules\Reports\Jobs\ExportReportJob::dispatch('csv', $payload, $this->a->id);
    workOnce('default');

    $written = collect(\Illuminate\Support\Facades\Storage::disk('local')->allFiles('exports'))
        ->filter(fn (string $f): bool => str_ends_with($f, '.csv'));

    expect($written)->not->toBeEmpty();
    expect($written->first())->toStartWith('exports/tenant-' . $this->a->id);
    expect($written->filter(fn (string $f): bool => str_starts_with($f, 'exports/shared')))->toBeEmpty();
    expect($written)->toHaveCount(1);
});
