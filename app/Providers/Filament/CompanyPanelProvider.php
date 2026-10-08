<?php

declare(strict_types=1);

namespace App\Providers\Filament;

use App\Filament\Company\Widgets\MonthlyTicketSales;
use App\Filament\Company\Widgets\PaymentMethodBreakdown;
use App\Filament\Company\Widgets\TodayOverview;
use App\Http\Middleware\BindFilamentTenant;
use Filament\FontProviders\BunnyFontProvider;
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
            ->userMenuItems([
                \Filament\Actions\Action::make('guides')
                    ->label(fn (): string => __('User guides'))
                    ->url(fn (): string => asset('guides/index.html'), shouldOpenInNewTab: true)
                    ->icon('heroicon-o-book-open'),
            ])
            // Map config + the map/live bundle, only on the page with the live
            // fleet map. Filament itself never loads resources/js/app.js.
            ->renderHook(
                \Filament\View\PanelsRenderHook::HEAD_END,
                fn (): string => \Illuminate\Support\Facades\Blade::render(
                    "<x-website::map-config />\n@vite('resources/js/app.js')",
                ),
                scopes: \App\Filament\Company\Pages\OperationsDashboard::class,
            )
            ->path('company')
            ->viteTheme('resources/css/filament/company/theme.css')
            ->login()
            ->brandName('TransitX')
            ->colors([
                // The brand indigo, not a Filament preset: the panel and the
                // public site are the same product to the same operator.
                'primary' => Color::hex('#6D5EF7'),
                'danger' => Color::hex('#DC2626'),
                'success' => Color::hex('#16A34A'),
                'warning' => Color::hex('#F59E0B'),
                'info' => Color::hex('#0EA5E9'),
            ])
            // Arabic is the panel's primary language, so the Arabic face
            // leads. Bunny subsets by unicode-range, so an Arabic session
            // never downloads the Latin faces.
            ->font(
                'IBM Plex Sans Arabic',
                url: 'https://fonts.bunny.net/css?family=ibm-plex-sans-arabic:400,500,600,700&display=swap',
                provider: BunnyFontProvider::class,
            )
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
