<?php

declare(strict_types=1);

use App\Models\User;
use Modules\Booking\Services\TripLocationAccess;
use Modules\Identity\Enums\RoleName;
use Modules\Organization\Models\Branch;
use Modules\Organization\Models\Employee;
use Spatie\Permission\PermissionRegistrar;

/**
 * Who may subscribe to a private broadcast channel.
 *
 * ## Why this file exists
 *
 * `routes/channels.php` held its own copy of the live-location rule. The copy
 * had drifted from {@see TripLocationAccess}, which exists precisely so that
 * live location cannot be reachable through two paths that disagree — its own
 * docblock claims the broadcast channel routes through it, and it did not.
 * The REST controller and the Livewire page were migrated; this file was
 * missed.
 *
 * That gap was dormant only because no Echo client existed. The moment one
 * does, this is the gate.
 *
 * ## Why these tests drive the Pusher-protocol broadcaster
 *
 * The suite runs with `BROADCAST_CONNECTION=null`, and `NullBroadcaster::auth()`
 * is an empty method — it authorises everything. A test posting to
 * `/broadcasting/auth` under that driver passes whatever the channel callback
 * says, including "deny", and would therefore prove nothing at all.
 *
 * So each test binds the `reverb` connection, which resolves to the
 * Pusher-protocol broadcaster that production uses, with local dummy
 * credentials. Nothing leaves the process: authorisation is decided in PHP and
 * the returned signature is an HMAC over the dummy secret. This exercises the
 * real registration in `routes/channels.php` through the real broadcaster.
 */
beforeEach(function (): void {
    config([
        'broadcasting.default' => 'reverb',
        'broadcasting.connections.reverb.key' => 'test-key',
        'broadcasting.connections.reverb.secret' => 'test-secret',
        'broadcasting.connections.reverb.app_id' => 'test-app',
        'broadcasting.connections.reverb.options.host' => '127.0.0.1',
        'broadcasting.connections.reverb.options.port' => 8080,
        'broadcasting.connections.reverb.options.scheme' => 'http',
        'broadcasting.connections.reverb.options.useTLS' => false,
    ]);

    /*
     * Channels are registered against whichever broadcaster was default when
     * routes/channels.php was loaded at boot — the null driver, under this
     * suite's configuration. Switching the default above resolves a *new*
     * driver that has no channels registered on it at all, so every
     * subscription would be refused by the "no pattern matched" branch of
     * Broadcaster::verifyUserCanAccessChannel rather than by the rule.
     *
     * That is not a hypothetical. The first version of this file did exactly
     * that, and every deny test passed while proving nothing, because 403 is
     * also what an unmatched channel returns. Re-running the file registers
     * the real callbacks on the driver now under test, and the "actually
     * refuses something" case below is paired with the allow cases so a
     * regression to that state fails loudly instead of passing quietly.
     */
    require base_path('routes/channels.php');

    $this->fixture = tenantBookingFixture('chan');
    $this->trip = $this->fixture['trip'];
    $this->tenant = $this->fixture['tenant'];

    // tenantBookingFixture creates a Driver with no linked user, so give the
    // trip's assigned driver an account to sign in as.
    $this->driverUser = User::query()->create([
        'name' => 'Channel Driver',
        'email' => 'chan-driver@test.test',
        'password' => bcrypt('password'),
        'phone' => '+201900000001',
    ]);
    $this->trip->driver->forceFill(['user_id' => $this->driverUser->id])->save();
});

/** Ask the broadcasting auth endpoint whether $user may join $channel. */
function subscribe(User $user, string $channel): \Illuminate\Testing\TestResponse
{
    return test()
        ->actingAs($user)
        ->postJson('/broadcasting/auth', [
            'socket_id' => '1234.5678',
            'channel_name' => $channel,
        ]);
}

function makeStaff(string $email, string $tenantId, ?RoleName $role): User
{
    $user = User::query()->create([
        'name' => 'Staff',
        'email' => $email,
        'password' => bcrypt('password'),
        'phone' => '+2019'.random_int(10000000, 99999999),
    ]);

    Employee::query()->create([
        'tenant_id' => $tenantId,
        'branch_id' => (string) Branch::query()->withoutGlobalScopes()->where('tenant_id', $tenantId)->value('id'),
        'user_id' => $user->id,
        'title' => 'Staff',
    ]);

    if ($role !== null) {
        app(PermissionRegistrar::class)->setPermissionsTeamId($tenantId);
        $user->assignRole($role->value);
    }

    return $user;
}

// ─── Guard: the harness must be able to fail ────────────────────────────────

it('actually refuses something, so a pass means the rule ran', function (): void {
    /*
     * The control for the NullBroadcaster problem described above. If the
     * driver were still one that authorises everything, this would return 200
     * and every deny assertion in this file would be vacuous.
     */
    $stranger = User::query()->create([
        'name' => 'Nobody', 'email' => 'chan-nobody@test.test',
        'password' => bcrypt('password'), 'phone' => '+201900000099',
    ]);

    subscribe($stranger, "private-trips.{$this->trip->id}")->assertForbidden();
});

// ─── private-trips.{tripId} ─────────────────────────────────────────────────

it('lets the assigned driver subscribe to their trip', function (): void {
    $response = subscribe($this->driverUser, "private-trips.{$this->trip->id}");

    $response->assertOk();
    // A private channel's response carries the auth signature and nothing
    // else — see the note in routes/channels.php about why the old callback's
    // ['type' => ...] payload never reached anyone.
    expect($response->json('auth'))->toBeString()->not->toBeEmpty();
});

it('lets a passenger holding a confirmed booking subscribe', function (): void {
    bookFixtureSeat($this->fixture);

    subscribe($this->fixture['user'], "private-trips.{$this->trip->id}")->assertOk();
});

it('refuses a signed-in user with no booking on the trip', function (): void {
    $stranger = User::query()->create([
        'name' => 'Stranger', 'email' => 'chan-stranger@test.test',
        'password' => bcrypt('password'), 'phone' => '+201900000002',
    ]);

    subscribe($stranger, "private-trips.{$this->trip->id}")->assertForbidden();
});

it('refuses a passenger whose booking is on another operator trip', function (): void {
    // The rule that stops a booking with one operator authorising a look at
    // another operator's bus.
    $other = tenantBookingFixture('chanb');
    bookFixtureSeat($other);

    subscribe($other['user'], "private-trips.{$this->trip->id}")->assertForbidden();
});

it('lets a dispatcher of the operating company subscribe', function (): void {
    // The old callback refused them, while the REST endpoint allowed them —
    // the exact divergence TripLocationAccess exists to prevent.
    $dispatcher = makeStaff('chan-dispatch@test.test', $this->tenant->id, RoleName::Dispatcher);

    subscribe($dispatcher, "private-trips.{$this->trip->id}")->assertOk();
});

it('refuses a dispatcher employed by a different operator', function (): void {
    $other = tenantBookingFixture('chanc');
    $rival = makeStaff('chan-rival@test.test', $other['tenant']->id, RoleName::Dispatcher);

    subscribe($rival, "private-trips.{$this->trip->id}")->assertForbidden();
});

it('refuses a malformed trip id instead of raising a database error', function (): void {
    /*
     * trips.id is a real PostgreSQL uuid column. Comparing it to arbitrary
     * text raises SQLSTATE 22P02, which surfaces as HTTP 500 from the
     * broadcasting auth endpoint rather than as a refusal — and a 500 both
     * leaks that the input reached a query and turns a malformed id into an
     * error instead of a no. The old callback had no uuid guard; SQLite
     * returns nothing quietly, so this could only ever have failed in
     * production.
     */
    $stranger = User::query()->create([
        'name' => 'Malformed', 'email' => 'chan-malformed@test.test',
        'password' => bcrypt('password'), 'phone' => '+201900000003',
    ]);

    subscribe($stranger, 'private-trips.not-a-uuid')->assertForbidden();
});

// ─── private-tenant.{tenantId} ──────────────────────────────────────────────

it('lets a dispatcher subscribe to their own operator ops channel', function (): void {
    $dispatcher = makeStaff('chan-ops@test.test', $this->tenant->id, RoleName::Dispatcher);

    subscribe($dispatcher, "private-tenant.{$this->tenant->id}")->assertOk();
});

it('refuses a passenger of the same operator on the ops channel', function (): void {
    /*
     * The reason this channel was rewritten. The rule was
     * `$user->tenantId() === $tenantId`, and User::tenantId() resolves through
     * employee, then passenger, then driver — so it answers for a passenger
     * too. Any passenger who had ever booked with an operator could subscribe
     * to that operator's dispatch channel. Ops activity is not passenger data,
     * and the page itself is already restricted to operational roles.
     */
    bookFixtureSeat($this->fixture);

    subscribe($this->fixture['user'], "private-tenant.{$this->tenant->id}")->assertForbidden();
});

it('refuses an employee of the right operator holding no operational role', function (): void {
    // Employment is not authorisation. Both halves are required.
    $clerk = makeStaff('chan-clerk@test.test', $this->tenant->id, null);

    subscribe($clerk, "private-tenant.{$this->tenant->id}")->assertForbidden();
});

it('refuses a dispatcher on another operator ops channel', function (): void {
    $other = tenantBookingFixture('chand');
    $rival = makeStaff('chan-rival-ops@test.test', $other['tenant']->id, RoleName::Dispatcher);

    subscribe($rival, "private-tenant.{$this->tenant->id}")->assertForbidden();
});

it('lets a platform administrator subscribe to any operator ops channel', function (): void {
    // forceFill, not create: is_platform_admin is deliberately outside
    // User::$fillable, so passing it to create() drops it silently and the
    // test would assert the wrong thing.
    $admin = User::query()->create([
        'name' => 'Platform Admin', 'email' => 'chan-platform@test.test',
        'password' => bcrypt('password'), 'phone' => '+201900000004',
    ]);
    $admin->forceFill(['is_platform_admin' => true])->save();

    subscribe($admin, "private-tenant.{$this->tenant->id}")->assertOk();
});

// ─── The wire contract the browser depends on ───────────────────────────────

it('broadcasts trip location on the channel and event name the client subscribes to', function (): void {
    /*
     * resources/js/live.js subscribes to `private-trips.{tripId}` and listens
     * for `.trip-location-updated`. Those two strings are duplicated across a
     * language boundary — PHP names them in broadcastOn() and broadcastAs(),
     * JavaScript names them in the view — so nothing but a test connects them.
     *
     * If either side is renamed, realtime stops working silently: no error,
     * no failed request, just a page that quietly falls back to polling. This
     * is the only place that failure becomes visible.
     */
    $event = new \Modules\Operations\Events\TripLocationUpdated(
        tripId: $this->trip->id,
        status: 'in_progress',
        latitude: 30.0444,
        longitude: 31.2357,
    );

    expect($event->broadcastAs())->toBe('trip-location-updated');

    $channels = array_map(
        fn ($channel): string => (string) $channel,
        $event->broadcastOn(),
    );

    expect($channels)->toBe(["private-trips.{$this->trip->id}"]);

    // And the payload keys the marker is drawn from.
    expect($event->broadcastWith())
        ->toHaveKeys(['trip_id', 'status', 'location'])
        ->and($event->broadcastWith()['location'])->toHaveKeys(['latitude', 'longitude']);
});

it('broadcasts ops dashboard updates on the channel the panel listens to', function (): void {
    // OperationsDashboard::getListeners() registers
    // "echo-private:tenant.{id},ops-dashboard-updated". Same cross-language
    // contract, same silent failure mode.
    $event = new \Modules\Operations\Events\OpsDashboardUpdated($this->tenant->id);

    expect($event->broadcastAs())->toBe('ops-dashboard-updated');

    $channels = array_map(
        fn ($channel): string => (string) $channel,
        $event->broadcastOn(),
    );

    expect($channels)->toBe(["private-tenant.{$this->tenant->id}"]);

    // The listener must address the custom name with a leading dot, or Echo
    // listens for "App\\Events\\ops-dashboard-updated" and never fires.
    $page = new \App\Filament\Company\Pages\OperationsDashboard();
    $page->tenantId = $this->tenant->id;
    $listeners = (fn (): array => $this->getListeners())->call($page);

    expect($listeners)->toHaveKey("echo-private:tenant.{$this->tenant->id},.ops-dashboard-updated");
});
