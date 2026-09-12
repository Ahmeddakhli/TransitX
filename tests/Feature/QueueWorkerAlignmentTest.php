<?php

declare(strict_types=1);

/**
 * The scheduler dispatches HoldExpiryJob and CancelExpiredPayLaterJob every
 * minute, so seat inventory correctness (SC-015, SC-016) depends entirely on a
 * worker actually draining those queues.
 *
 * Two ways that silently fails:
 *   1. A job is dispatched to a queue no supervisor watches — it sits forever.
 *   2. Horizon is run while QUEUE_CONNECTION is not redis. Horizon only
 *      supports the redis driver, so with QUEUE_CONNECTION=database the jobs
 *      land in the `jobs` table and Horizon never sees them.
 *
 * Neither shows up as an error anywhere. These tests pin both invariants.
 */

/**
 * Every queue name any job is dispatched to, read from the source.
 *
 * @return list<string>
 */
function queuesUsedByJobs(): array
{
    $roots = [base_path('app'), base_path('Modules')];
    $found = [];

    foreach ($roots as $root) {
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root));

        foreach ($files as $file) {
            if (! $file->isFile() || $file->getExtension() !== 'php') {
                continue;
            }

            // Skip tests — they may reference throwaway queue names.
            if (str_contains($file->getPathname(), '/tests/')) {
                continue;
            }

            preg_match_all("/onQueue\('([a-z-]+)'\)/", (string) file_get_contents($file->getPathname()), $m);
            $found = array_merge($found, $m[1]);
        }
    }

    return array_values(array_unique($found));
}

/**
 * Every queue name covered by a Horizon supervisor.
 *
 * @return list<string>
 */
function queuesCoveredByHorizon(): array
{
    $covered = [];

    foreach (config('horizon.defaults', []) as $supervisor) {
        foreach ((array) ($supervisor['queue'] ?? []) as $queue) {
            $covered[] = $queue;
        }
    }

    return array_values(array_unique($covered));
}

it('has a Horizon supervisor for every queue a job is dispatched to', function (): void {
    $uncovered = array_diff(queuesUsedByJobs(), queuesCoveredByHorizon());

    expect($uncovered)->toBe(
        [],
        'These queues have no Horizon supervisor, so their jobs would never run: '
        . implode(', ', $uncovered),
    );
});

it('watches the default queue so jobs without an explicit queue are drained', function (): void {
    expect(queuesCoveredByHorizon())->toContain('default');
});

it('configures every Horizon supervisor on redis, the only driver it supports', function (): void {
    $connections = [];

    foreach (config('horizon.defaults', []) as $name => $supervisor) {
        $connections[$name] = $supervisor['connection'] ?? null;
    }

    expect(array_unique(array_values($connections)))->toBe(['redis']);
});

it('ships a default queue connection that Horizon can actually serve', function (): void {
    // .env.example is what a new deployment starts from. If it says anything
    // other than redis, running Horizon there drains nothing — the pairing that
    // breaks the every-minute expiry jobs.
    $example = (string) file_get_contents(base_path('.env.example'));

    preg_match('/^QUEUE_CONNECTION=(.*)$/m', $example, $m);

    expect(trim($m[1] ?? ''))->toBe('redis');
});
