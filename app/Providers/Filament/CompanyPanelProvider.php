<?php

declare(strict_types=1);

namespace App\Providers\Filament;

use App\Filament\Company\Widgets\MonthlyTicketSales;
use App\Filament\Company\Widgets\PaymentMethodBreakdown;
use App\Filament\Company\Widgets\TodayOverview;
use App\Http\Middleware\BindFilamentTenant;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Pages\Dashboard;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\Widgets\AccountWidget;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;
use Modules\Organization\Models\Tenant;

class CompanyPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->id('company')
            ->path('company')
            ->viteTheme('resources/css/filament/company/theme.css')
            ->login()
            ->brandName('TransitX')
            ->colors([
                'primary' => Color::Sky,
            ])
            ->tenant(Tenant::class, slugAttribute: 'slug')
            ->tenantMiddleware([
                BindFilamentTenant::class,
            ], isPersistent: true)
            ->discoverResources(in: app_path('Filament/Company/Resources'), for: 'App\Filament\Company\Resources')
            ->discoverPages(in: app_path('Filament/Company/Pages'), for: 'App\Filament\Company\Pages')
            ->pages([
                Dashboard::class,
            ])
            ->discoverWidgets(in: app_path('Filament/Company/Widgets'), for: 'App\Filament\Company\Widgets')
            ->widgets([
                AccountWidget::class,
                // The dashboard was empty apart from the account card. These
                // cover the BUS365 dashboard: today's trips/tickets/takings/
                // passengers, monthly ticket + revenue trend, and the split by
                // payment method.
                TodayOverview::class,
                MonthlyTicketSales::class,
                PaymentMethodBreakdown::class,
            ])
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                VerifyCsrfToken::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([
                Authenticate::class,
            ]);
    }
}
