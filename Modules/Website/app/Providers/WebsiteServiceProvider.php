<?php

declare(strict_types=1);

namespace Modules\Website\Providers;

use Illuminate\Console\Scheduling\Schedule;
use Livewire\Livewire;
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
