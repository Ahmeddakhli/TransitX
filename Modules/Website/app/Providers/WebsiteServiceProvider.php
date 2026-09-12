<?php

declare(strict_types=1);

namespace Modules\Website\Providers;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\View;
use Livewire\Livewire;
use Modules\Organization\Models\Tenant;
use Modules\Organization\Services\SettingsRepository;
use Modules\Website\Livewire\BookingConfirmation;
use Modules\Website\Livewire\BookingSearch;
use Modules\Website\Livewire\Checkout;
use Modules\Website\Livewire\CmsPageView;
use Modules\Website\Livewire\ContactForm;
use Modules\Website\Livewire\NewsletterSubscribe;
use Modules\Website\Livewire\SeatSelection;
use Modules\Website\Livewire\TicketLookup;
use Nwidart\Modules\Support\ModuleServiceProvider;

class WebsiteServiceProvider extends ModuleServiceProvider
{
    /**
     * The name of the module.
     */
    protected string $name = 'Website';

    /**
     * The lowercase version of the module name.
     */
    protected string $nameLower = 'website';

    /**
     * Provider classes to register.
     *
     * @var string[]
     */
    protected array $providers = [
        EventServiceProvider::class,
        RouteServiceProvider::class,
    ];

    /**
     * Bootstrap module services.
     */
    public function boot(): void
    {
        parent::boot();

        Livewire::component('booking-search', BookingSearch::class);
        Livewire::component('booking.seat-selection', SeatSelection::class);
        Livewire::component('booking.checkout', Checkout::class);
        Livewire::component('booking.confirmation', BookingConfirmation::class);
        Livewire::component('ticket.lookup', TicketLookup::class);
        Livewire::component('contact.form', ContactForm::class);
        Livewire::component('newsletter.subscribe', NewsletterSubscribe::class);
        Livewire::component('cms.page.view', CmsPageView::class);

        // Share the operator's settings with every public page, so the layout
        // renders the tenant's own name, contact details and social links
        // instead of the hardcoded placeholders it shipped with (the footer
        // pointed at facebook.com/ and a wa.me/ URL carrying no number).
        //
        // Resolved per request and cached inside SettingsRepository, so this
        // adds no query on a warm cache.
        View::composer('website::layouts.public', function (\Illuminate\View\View $view): void {
            $tenant = app()->bound('currentTenant')
                ? app('currentTenant')
                : Tenant::query()->first();

            $view->with(
                'siteSettings',
                $tenant === null
                    ? SettingsRepository::DEFAULTS
                    : app(SettingsRepository::class)->all($tenant->getKey()),
            );
        });
    }

    /**
     * Define module schedules.
     *
     * @param $schedule
     */
    // protected function configureSchedules(Schedule $schedule): void
    // {
    //     $schedule->command('inspire')->hourly();
    // }
}
