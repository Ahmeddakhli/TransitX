<?php

declare(strict_types=1);

namespace Modules\Website\Livewire;

use Illuminate\View\View;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Modules\Geography\Models\Station;
use Modules\Operations\Models\Route;
use Modules\Operations\Models\RouteStop;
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

        $publishableRouteIds = Route::query()
            ->whereIn('tenant_id', Tenant::query()->marketplacePublishable()->select('id'))
            ->where('is_active', true)
            ->whereHas('originStation', fn ($query) => $query->where('is_active', true))
            ->whereHas('destinationStation', fn ($query) => $query->where('is_active', true))
            ->select('id');

        // The public homepage's station pickers are marketplace inventory,
        // not the global geography catalogue. Only expose stops served by an
        // active route owned by an approved, operational operator.
        $stations = Station::query()
            ->where('is_active', true)
            ->whereIn('id', RouteStop::query()
                ->whereIn('route_id', $publishableRouteIds)
                ->select('station_id'))
            ->orderBy('name')
            ->get();

        $popularRoutes = Route::query()
            ->whereIn('tenant_id', Tenant::query()->marketplacePublishable()->select('id'))
            ->with(['originStation', 'destinationStation'])
            ->where('is_active', true)
            ->whereHas('originStation', fn ($query) => $query->where('is_active', true))
            ->whereHas('destinationStation', fn ($query) => $query->where('is_active', true))
            ->limit(8)
            ->get();

        $totalTrips = \Modules\Operations\Models\Trip::query()->marketplacePublishable()->count();
        $totalStations = $stations->count();
        $totalRoutes = Route::query()
            ->whereIn('tenant_id', Tenant::query()->marketplacePublishable()->select('id'))
            ->where('is_active', true)
            ->whereHas('originStation', fn ($query) => $query->where('is_active', true))
            ->whereHas('destinationStation', fn ($query) => $query->where('is_active', true))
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
