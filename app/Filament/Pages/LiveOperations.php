<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use Filament\Pages\Page;
use Modules\Operations\Services\LiveFleet;

/**
 * Every operator's buses on one map, for the platform administrator.
 */
class LiveOperations extends Page
{
    protected string $view = 'filament.pages.live-operations';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-map';

    protected static ?string $slug = 'live-operations';

    protected static ?int $navigationSort = 2;

    /** @var list<array<string, mixed>> */
    public array $fleet = [];

    public static function getNavigationLabel(): string
    {
        return __('Live Operations');
    }

    public function getTitle(): string
    {
        return __('Live Operations');
    }

    public function mount(): void
    {
        $this->refreshFleet();
    }

    public function refreshFleet(): void
    {
        $this->fleet = app(LiveFleet::class)->positions(null);
        $this->dispatch('fleetUpdated', $this->fleet);
    }
}
