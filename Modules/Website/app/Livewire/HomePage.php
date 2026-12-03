<?php

declare(strict_types=1);

namespace Modules\Website\Livewire;

use Illuminate\View\View;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Modules\Geography\Models\Station;
use Modules\Operations\Models\Route;
use Modules\Organization\Models\Tenant;
use Modules\Website\Models\BlogPost;

#[Layout('website::layouts.public')]
class HomePage extends Component
{
    public string $fromStation = '';

    public string $toStation = '';

    public string $tripDate = '';

    public bool $roundTrip = false;

    public function render(): View
    {
        $featuredBlogs = BlogPost::query()
            ->where('published_at', '<=', now())
            ->orderByDesc('published_at')
            ->limit(3)
            ->get();

        $stations = Station::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get();

        $popularRoutes = Route::query()
            ->whereIn('tenant_id', Tenant::query()->marketplacePublishable()->select('id'))
            ->with(['originStation', 'destinationStation'])
            ->where('is_active', true)
            ->limit(8)
            ->get();

        $totalTrips = \Modules\Operations\Models\Trip::query()->marketplacePublishable()->count();
        $totalStations = Station::query()->where('is_active', true)->count();
        $totalRoutes = Route::query()
            ->whereIn('tenant_id', Tenant::query()->marketplacePublishable()->select('id'))
            ->where('is_active', true)
            ->count();
        $totalBookings = \Modules\Booking\Models\Booking::query()
            ->whereIn('tenant_id', Tenant::query()->marketplacePublishable()->select('id'))
            ->count();

        return view('website::livewire.home-page', [
            'featuredBlogs' => $featuredBlogs,
            'stations' => $stations,
            'popularRoutes' => $popularRoutes,
            'totalTrips' => $totalTrips,
            'totalStations' => $totalStations,
            'totalRoutes' => $totalRoutes,
            'totalBookings' => $totalBookings,
        ])
            ->title(__('Home'));
    }

    /**
     * Search trips with the selected criteria.
     */
    public function searchTrips(): void
    {
        $params = ['locale' => app()->getLocale()];

        if (! empty($this->fromStation)) {
            $params['from'] = $this->fromStation;
        }
        if (! empty($this->toStation)) {
            $params['to'] = $this->toStation;
        }
        if (! empty($this->tripDate)) {
            $params['date'] = $this->tripDate;
        }

        $this->redirect(route('website.booking', $params), navigate: true);
    }
}
