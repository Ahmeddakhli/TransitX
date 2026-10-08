<?php

declare(strict_types=1);

namespace App\Providers\Filament;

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
use Filament\Widgets\FilamentInfoWidget;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;

class AdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('admin')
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
                scopes: \App\Filament\Pages\LiveOperations::class,
            )
            ->path('admin')
            ->login()
            ->brandName('TransitX Platform')
            ->viteTheme('resources/css/filament/company/theme.css')
            ->colors([
                // Amber read as a permanent warning state and collided with
                // the warning colour itself. Platform admin is the same brand
                // as everything else; it is distinguished by path and brand
                // name, not by a clashing hue.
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
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\Filament\Resources')
            ->discoverResources(in: base_path('Modules/Finance/app/Filament/Resources'), for: 'Modules\Finance\Filament\Resources')
            ->discoverResources(in: base_path('Modules/Website/app/Filament/Resources'), for: 'Modules\Website\Filament\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\Filament\Pages')
            ->pages([
                Dashboard::class,
            ])
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\Filament\Widgets')
            ->widgets([
                AccountWidget::class,
                FilamentInfoWidget::class,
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
