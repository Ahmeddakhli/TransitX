<?php

declare(strict_types=1);

namespace Modules\Analytics\Console;

use Illuminate\Console\Command;
use Modules\Analytics\Services\MetricsAggregationService;
use Modules\Organization\Models\Tenant;

/**
 * Nightly command that recomputes TripMetrics and DailyAggregates
 * for the previous day across all tenants.
 */
class AggregateDailyMetrics extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'analytics:aggregate-daily
                            {--date= : The date to aggregate (YYYY-MM-DD). Defaults to yesterday.}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Recompute daily aggregates for all tenants';

    /**
     * Execute the console command.
     */
    public function handle(MetricsAggregationService $service): int
    {
        $date = $this->option('date') ?? now()->subDay()->toDateString();

        $tenants = Tenant::query()->get();

        if ($tenants->isEmpty()) {
            $this->info('No tenants found.');

            return 0;
        }

        $bar = $this->output->createProgressBar($tenants->count());
        $bar->start();

        foreach ($tenants as $tenant) {
            $service->recomputeDailyMetrics($tenant->id, $date);
            $bar->advance();
        }

        $bar->finish();
        $this->newLine();
        $this->info("Daily aggregates computed for {$date} across {$tenants->count()} tenant(s).");

        return 0;
    }
}
