# ENG-002 · Filament UI System Prompt
> **تصميم SaaS — Filament Admin Panel Design System**
> Version: 1.0 | Status: ACTIVE | Filament 5 · Livewire · AlpineJS

---

## 1. Design Philosophy

TransitX admin panel must NOT look like a traditional CRUD admin panel.

**Inspiration matrix:**

| Platform | What we adopt |
|---|---|
| **Stripe** | Clean data-dense layout, excellent typography, status badges |
| **Linear** | Minimal navigation, keyboard shortcuts, instant search |
| **Supabase** | Dark mode first, monospace accents, developer-friendly |
| **Vercel** | Deployment-style cards, activity feeds |
| **Notion** | Flexible views, inline editing |
| **Laravel Cloud** | Modern SaaS control panel aesthetics |

---

## 2. Panel Architecture

```
TransitX Filament Panels
├── AdminPanel      → /admin
│   ├── Platform management
│   ├── Tenant overview
│   ├── Billing & subscriptions
│   └── Global analytics
│
├── CompanyPanel    → /app (tenant-aware)
│   ├── Dashboard
│   ├── Fleet management
│   ├── Trip operations
│   ├── Booking management
│   ├── Passenger management
│   └── Finance & reports
│
├── FleetPanel      → /fleet (driver-facing web)
│   ├── My trips
│   ├── My vehicle
│   └── Trip logs
│
└── SupportPanel    → /support
    ├── Support tickets
    ├── Customer lookup
    └── Refunds
```

---

## 3. Panel Registration

```php
<?php

declare(strict_types=1);

namespace App\Providers\Filament;

use App\Filament\Admin\Pages\AdminDashboard;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Navigation\NavigationGroup;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\AuthenticateSession;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;

final class CompanyPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->id('company')
            ->path('app')
            ->tenant(Company::class, ownershipRelationship: 'company')
            ->tenantRegistration(RegisterCompanyPage::class)
            ->tenantProfile(EditCompanyProfilePage::class)
            ->tenantMenu()
            ->login()
            ->registration()
            ->passwordReset()
            ->emailVerification()
            ->profile()
            ->colors([
                'primary'   => Color::Violet,
                'secondary' => Color::Slate,
                'success'   => Color::Emerald,
                'warning'   => Color::Amber,
                'danger'    => Color::Rose,
                'info'      => Color::Blue,
            ])
            ->font('Inter', provider: GoogleFontProvider::class)
            ->darkMode(isForced: false)
            ->brandLogo(asset('images/logo.svg'))
            ->brandLogoHeight('2rem')
            ->favicon(asset('images/favicon.ico'))
            ->globalSearch()
            ->globalSearchKeyBindings(['ctrl+k', 'cmd+k'])
            ->databaseNotifications()
            ->databaseNotificationsPolling('30s')
            ->spa()                              // Single Page Application mode
            ->unsavedChangesAlerts()
            ->navigationGroups([
                NavigationGroup::make('Operations')
                    ->icon('heroicon-o-bolt')
                    ->collapsible(),
                NavigationGroup::make('Fleet')
                    ->icon('heroicon-o-truck')
                    ->collapsible(),
                NavigationGroup::make('Finance')
                    ->icon('heroicon-o-banknotes')
                    ->collapsible(),
                NavigationGroup::make('Customers')
                    ->icon('heroicon-o-users')
                    ->collapsible(),
                NavigationGroup::make('Reports')
                    ->icon('heroicon-o-chart-bar')
                    ->collapsible(),
                NavigationGroup::make('Settings')
                    ->icon('heroicon-o-cog-6-tooth')
                    ->collapsible(),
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
            ])
            ->discoverResources(
                in: app_path('Filament/Company/Resources'),
                for: 'App\\Filament\\Company\\Resources',
            )
            ->discoverPages(
                in: app_path('Filament/Company/Pages'),
                for: 'App\\Filament\\Company\\Pages',
            )
            ->discoverWidgets(
                in: app_path('Filament/Company/Widgets'),
                for: 'App\\Filament\\Company\\Widgets',
            );
    }
}
```

---

## 4. Dashboard Design

### Dashboard Widget Grid

The dashboard must use a **bento-grid layout** with high-information-density cards:

```
┌─────────────────────────────────────────────────────────────┐
│  COMPANY NAME · Branch Selector · Date: Today               │
├──────────┬──────────┬──────────┬──────────────────────────┤
│ Revenue  │  Trips   │ Booking  │   Revenue Chart (30d)      │
│ Today    │  Active  │  Today   │   (ApexCharts area chart)  │
│ EGP 24K  │   12     │   87     │                            │
├──────────┴──────────┴──────────┤                            │
│ Passengers Today               │                            │
│   342 boarded · 18 pending     │                            │
│   Live map of active trips →   ├──────────────────────────┤
├───────────────────────────────┤  Trip Status Distribution   │
│ Recent Bookings (live table)  │  (Donut chart)              │
│ [Passenger] [Route] [Status]  │  On-time: 78%               │
│ [Passenger] [Route] [Status]  │  Delayed: 15%               │
│ [Passenger] [Route] [Status]  │  Cancelled: 7%              │
├───────────────────────────────┴──────────────────────────┤
│ Fleet Status:  ● Active: 8  ● Maintenance: 2  ● Idle: 3  │
└──────────────────────────────────────────────────────────┘
```

### Stats Widget Implementation:

```php
<?php

declare(strict_types=1);

namespace App\Filament\Company\Widgets;

use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Modules\Finance\Services\RevenueService;
use Modules\Booking\Services\BookingMetricsService;

final class OperationsOverviewWidget extends StatsOverviewWidget
{
    protected static ?int $sort = 1;
    protected ?string $heading = null;
    protected int | string | array $columnSpan = 'full';

    public function __construct(
        private readonly RevenueService $revenueService,
        private readonly BookingMetricsService $bookingMetrics,
    ) {}

    protected function getStats(): array
    {
        $tenantId = filament()->getTenant()->id;

        return [
            Stat::make(
                label: __('Revenue Today'),
                value: $this->revenueService->todayFormatted($tenantId),
            )
                ->description($this->revenueService->todayVsYesterday($tenantId))
                ->descriptionIcon('heroicon-m-arrow-trending-up')
                ->color('success')
                ->chart($this->revenueService->last7DaysChart($tenantId)),

            Stat::make(
                label: __('Active Trips'),
                value: $this->bookingMetrics->activeTripsCount($tenantId),
            )
                ->description(__('trips currently running'))
                ->descriptionIcon('heroicon-m-truck')
                ->color('info'),

            Stat::make(
                label: __('Bookings Today'),
                value: $this->bookingMetrics->todayCount($tenantId),
            )
                ->description($this->bookingMetrics->todayTrend($tenantId))
                ->descriptionIcon('heroicon-m-ticket')
                ->color('primary'),

            Stat::make(
                label: __('Passengers Today'),
                value: $this->bookingMetrics->passengersToday($tenantId),
            )
                ->description(__('across all routes'))
                ->descriptionIcon('heroicon-m-user-group')
                ->color('warning'),
        ];
    }
}
```

---

## 5. Resource Design Pattern

Every Filament Resource follows this structure:

```php
<?php

declare(strict_types=1);

namespace App\Filament\Company\Resources;

use App\Filament\Company\Resources\TripResource\Pages;
use App\Filament\Company\Resources\TripResource\RelationManagers;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables\Table;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\BadgeColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Actions\Action;
use Filament\Tables\Actions\BulkAction;
use Modules\Trip\Models\Trip;
use Modules\Trip\Enums\TripStatus;

final class TripResource extends Resource
{
    protected static ?string $model = Trip::class;
    protected static ?string $navigationIcon = 'heroicon-o-map';
    protected static ?string $navigationGroup = 'Operations';
    protected static ?int $navigationSort = 1;
    protected static ?string $recordTitleAttribute = 'reference_number';

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\Section::make('Trip Details')
                ->schema([
                    Forms\Components\Select::make('route_id')
                        ->label('Route')
                        ->relationship('route', 'name')
                        ->searchable()
                        ->preload()
                        ->required()
                        ->columnSpanFull(),

                    Forms\Components\Select::make('vehicle_id')
                        ->label('Vehicle')
                        ->relationship('vehicle', 'plate_number')
                        ->searchable()
                        ->preload()
                        ->required(),

                    Forms\Components\Select::make('driver_id')
                        ->label('Driver')
                        ->relationship('driver', 'full_name')
                        ->searchable()
                        ->preload()
                        ->required(),

                    Forms\Components\DateTimePicker::make('departure_at')
                        ->label('Departure')
                        ->required()
                        ->seconds(false),

                    Forms\Components\Select::make('status')
                        ->options(TripStatus::class)
                        ->default(TripStatus::Scheduled)
                        ->required(),
                ])
                ->columns(2),

            Forms\Components\Section::make('Trip Stops')
                ->schema([
                    Forms\Components\Repeater::make('tripStops')
                        ->relationship()
                        ->schema([
                            Forms\Components\Select::make('station_id')
                                ->label('Station')
                                ->relationship('station', 'name')
                                ->searchable()
                                ->required(),
                            Forms\Components\TimePicker::make('scheduled_arrival')
                                ->label('Arrival'),
                            Forms\Components\TimePicker::make('scheduled_departure')
                                ->label('Departure')
                                ->required(),
                            Forms\Components\Toggle::make('pickup_allowed')
                                ->label('Allow Pickup')
                                ->default(true),
                            Forms\Components\Toggle::make('dropoff_allowed')
                                ->label('Allow Dropoff')
                                ->default(true),
                        ])
                        ->orderColumn('sequence_order')
                        ->reorderable()
                        ->columns(3)
                        ->minItems(2)
                        ->addActionLabel('Add Stop'),
                ])
                ->collapsible(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('reference_number')
                    ->label('Reference')
                    ->searchable()
                    ->sortable()
                    ->copyable()
                    ->fontFamily('mono')
                    ->weight(FontWeight::Medium),

                TextColumn::make('route.name')
                    ->label('Route')
                    ->searchable()
                    ->sortable(),

                TextColumn::make('vehicle.plate_number')
                    ->label('Vehicle')
                    ->badge()
                    ->color('gray'),

                TextColumn::make('driver.full_name')
                    ->label('Driver')
                    ->searchable(),

                TextColumn::make('departure_at')
                    ->label('Departure')
                    ->dateTime('d M Y, H:i')
                    ->sortable(),

                TextColumn::make('bookings_count')
                    ->label('Passengers')
                    ->counts('bookings')
                    ->badge()
                    ->color('info'),

                BadgeColumn::make('status')
                    ->colors([
                        'gray'    => TripStatus::Scheduled,
                        'info'    => TripStatus::InProgress,
                        'success' => TripStatus::Completed,
                        'danger'  => TripStatus::Cancelled,
                        'warning' => TripStatus::Delayed,
                    ]),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->options(TripStatus::class),
                SelectFilter::make('route')
                    ->relationship('route', 'name'),
            ])
            ->actions([
                Action::make('view_manifest')
                    ->label('Manifest')
                    ->icon('heroicon-o-document-text')
                    ->url(fn (Trip $record) => TripResource::getUrl('manifest', ['record' => $record])),
                Tables\Actions\EditAction::make(),
                Tables\Actions\ViewAction::make(),
            ])
            ->bulkActions([
                Tables\Actions\BulkActionGroup::make([
                    Tables\Actions\DeleteBulkAction::make(),
                ]),
            ])
            ->defaultSort('departure_at', 'asc')
            ->poll('30s');    // Auto-refresh every 30 seconds
    }
}
```

---

## 6. Theme System

### CSS Variables (resources/css/filament/company/theme.css)

```css
:root {
    /* ── Brand Colors ────────────────────────────────── */
    --transitx-primary-50:  #f5f3ff;
    --transitx-primary-100: #ede9fe;
    --transitx-primary-200: #ddd6fe;
    --transitx-primary-300: #c4b5fd;
    --transitx-primary-400: #a78bfa;
    --transitx-primary-500: #8b5cf6;
    --transitx-primary-600: #7c3aed;   /* Default brand purple */
    --transitx-primary-700: #6d28d9;
    --transitx-primary-800: #5b21b6;
    --transitx-primary-900: #4c1d95;
    --transitx-primary-950: #2e1065;

    /* ── Spacing ─────────────────────────────────────── */
    --fi-sidebar-width: 17rem;

    /* ── Glassmorphism Card ───────────────────────────── */
    --card-bg: rgba(255, 255, 255, 0.8);
    --card-border: rgba(255, 255, 255, 0.6);
    --card-shadow: 0 4px 24px rgba(0, 0, 0, 0.06);
    --card-blur: blur(12px);
}

.dark {
    --card-bg: rgba(17, 24, 39, 0.8);
    --card-border: rgba(55, 65, 81, 0.6);
    --card-shadow: 0 4px 24px rgba(0, 0, 0, 0.4);
}

/* Glassmorphism panels */
.fi-sidebar,
.fi-topbar {
    backdrop-filter: var(--card-blur);
    -webkit-backdrop-filter: var(--card-blur);
}

/* Rounded everything */
.fi-card {
    border-radius: 1rem;
    background: var(--card-bg);
    border: 1px solid var(--card-border);
    box-shadow: var(--card-shadow);
}

/* Beautiful stat cards */
.fi-stats-overview-stat {
    border-radius: 0.875rem;
    padding: 1.5rem;
    background: var(--card-bg);
    border: 1px solid var(--card-border);
    transition: transform 0.2s ease, box-shadow 0.2s ease;
}

.fi-stats-overview-stat:hover {
    transform: translateY(-2px);
    box-shadow: 0 8px 32px rgba(0, 0, 0, 0.1);
}
```

---

## 7. Custom Filament Components

### Booking Status Timeline

```php
// app/Filament/Company/Infolists/Components/BookingTimeline.php
final class BookingTimeline extends Entry
{
    protected string $view = 'filament.company.infolists.booking-timeline';
}
```

### Live Trip Map Widget

```php
final class LiveTripMapWidget extends Widget
{
    protected static string $view = 'filament.company.widgets.live-trip-map';
    protected int | string | array $columnSpan = 'full';
    protected static ?int $sort = 5;

    // Uses Leaflet.js loaded via CDN
    // WebSocket connection via Laravel Reverb for real-time GPS
}
```

---

## 8. RTL Support

All Filament components support RTL via the `direction` utility:

```php
// In panel provider
->rtl()  // Enable RTL layout

// In Blade templates
@if(app()->getLocale() === 'ar')
    <div dir="rtl" class="font-cairo">
@else
    <div dir="ltr" class="font-inter">
@endif
```

```css
/* RTL-aware spacing */
[dir="rtl"] .fi-sidebar {
    right: 0;
    left: auto;
    border-right: none;
    border-left: 1px solid var(--card-border);
}
```

---

## 9. Global Search Configuration

```php
// In each searchable resource:
public static function getGlobalSearchResultTitle(Model $record): string
{
    return $record->reference_number;
}

public static function getGlobalSearchResultDetails(Model $record): array
{
    return [
        'Route'    => $record->route->name,
        'Status'   => $record->status->label(),
        'Date'     => $record->departure_at->format('d M Y'),
    ];
}

public static function getGlobalSearchResultUrl(Model $record): string
{
    return TripResource::getUrl('view', ['record' => $record]);
}

public static function getGloballySearchableAttributes(): array
{
    return ['reference_number', 'route.name', 'vehicle.plate_number'];
}
```

---

## 10. Design Rules (Hard Rules)

1. **Minimum padding**: 24px on all cards
2. **Border radius**: 12px on cards, 8px on inputs, 6px on badges
3. **Typography**: Inter for Latin, Cairo for Arabic
4. **Font sizes**: never below 13px for body text
5. **Color**: never use raw CSS color values — always use CSS variables
6. **Icons**: Heroicons only — no Font Awesome, no custom SVG inline
7. **Empty states**: every table/list MUST have a beautiful empty state with illustration
8. **Loading**: every async operation MUST show skeleton loading, not spinner
9. **Confirmation**: every destructive action MUST require confirmation modal
10. **Mobile**: all panels must be fully usable on mobile (responsive first)

---

## 11. Notification Design

```php
// Success notifications — green, top-right, 5 second auto-dismiss
Notification::make()
    ->title('Booking Confirmed')
    ->body("Booking {$booking->reference_number} has been confirmed.")
    ->success()
    ->icon('heroicon-o-check-circle')
    ->actions([
        Action::make('view')
            ->button()
            ->url(TripResource::getUrl('view', ['record' => $booking->trip_id])),
    ])
    ->persistent()
    ->send();

// Error notifications
Notification::make()
    ->title('No Seats Available')
    ->body('There are no available seats for the selected segment.')
    ->danger()
    ->send();
```
