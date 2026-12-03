<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Modules\Booking\Models\Booking;
use Modules\Booking\Models\LuggagePolicy;
use Modules\Booking\Models\Passenger;
use Modules\Finance\Models\Coupon;
use Modules\Finance\Models\TaxDefinition;
use Modules\Finance\Models\Wallet;
use Modules\Fleet\Models\Seat;
use Modules\Fleet\Models\Vehicle;
use Modules\Fleet\Models\VehicleType;
use Modules\Geography\Models\Station;
use Modules\Identity\Enums\RoleName;
use Modules\Notifications\Models\ChannelConfig as NotificationChannelConfig;
use Modules\Operations\Models\Route;
use Modules\Operations\Models\RouteStop;
use Modules\Operations\Models\Trip;
use Modules\Operations\Models\TripStop;
use Modules\Organization\Models\Branch;
use Modules\Organization\Models\Employee;
use Modules\Organization\Models\Tenant;
use Modules\Sales\Models\SalesAgent;
use Modules\Website\Models\BlogPost;
use Modules\Website\Models\CmsPage;
use Modules\Website\Models\Faq;
use Modules\Website\Models\HomepageSection;
use Modules\Website\Models\Inquiry;
use Modules\Website\Models\NewsletterSubscriber;
use Spatie\Permission\Models\Role;

final class DemoDataSeeder extends Seeder
{
    private Tenant $tenant;
    private Branch $branch;
    private User $admin;

    public function run(): void
    {
        $this->tenant = Tenant::firstOrFail();

        if (app()->environment(['local', 'testing'])) {
            // All tenants seeded into the local demo environment are fixtures,
            // not real operators awaiting verification.
            Tenant::query()->update([
                'marketplace_status' => \Modules\Organization\Enums\MarketplaceApprovalStatus::Approved,
            ]);
        }

        $this->branch = Branch::where('tenant_id', $this->tenant->id)->firstOrFail();
        $this->admin = User::where('email', 'demo@transitx.test')->firstOrFail();

        // Roles gate everything in the company panel (default-deny), so the
        // team context must be bound before any assignRole() call below.
        setPermissionsTeamId($this->tenant->id);

        $this->seedVehicleTypes();
        $this->seedVehiclesAndSeats();
        $this->seedDrivers();
        $this->seedRoutes();
        $this->seedTrips();
        $this->seedBookings();
        $this->seedCmsPages();
        $this->seedFaqs();
        $this->seedBlogPosts();
        $this->seedHomepageSections();
        $this->seedNewsletterSubscribers();
        $this->seedInquiries();
        $this->seedTaxDefinitions();
        $this->seedCoupons();
        $this->seedLuggagePolicies();
        $this->seedSalesAgents();
        $this->seedNotificationChannelConfigs();
        $this->seedWallets();

        $this->command->info('✅ Demo data seeded successfully!');
    }

    // ─────────────────────────────────────────────
    //  1. Vehicle Types
    // ─────────────────────────────────────────────

    private function seedVehicleTypes(): void
    {
        VehicleType::firstOrCreate(['name' => 'VIP Bus'], [
            'name_ar' => 'حافلة VIP',
            'default_capacity' => 40,
            'is_active' => true,
            'sort_order' => 1,
        ]);

        VehicleType::firstOrCreate(['name' => 'Standard Bus'], [
            'name_ar' => 'حافلة عادية',
            'default_capacity' => 49,
            'is_active' => true,
            'sort_order' => 2,
        ]);

        VehicleType::firstOrCreate(['name' => 'Mini Bus'], [
            'name_ar' => 'حافلة صغيرة',
            'default_capacity' => 22,
            'is_active' => true,
            'sort_order' => 3,
        ]);
    }

    // ─────────────────────────────────────────────
    //  2. Vehicles & Seats
    // ─────────────────────────────────────────────

    private function seedVehiclesAndSeats(): void
    {
        $types = VehicleType::all()->keyBy('name');

        // VIP Bus — 40 seats (4 rows × 10 seats, 2+2 layout)
        $vipType = $types->get('VIP Bus');
        $vipVehicle = Vehicle::firstOrCreate(
            ['plate_number' => 'ABC 1234'],
            [
                'tenant_id' => $this->tenant->id,
                'branch_id' => $this->branch->id,
                'vehicle_type_id' => $vipType->id,
                'make' => 'Mercedes',
                'model' => 'Tourismo',
                'year' => 2024,
                'status' => 'active',
                'amenities' => json_encode(['AC', 'WiFi', 'USB Charger', 'Entertainment', 'WC']),
                'insurance_expiry' => '2026-12-31',
                'registration_expiry' => '2026-12-31',
            ]
        );
        $this->createSeatsForVehicle($vipVehicle, 40);

        // Standard Bus — 49 seats (7 rows × 7 seats, 2+3+2 layout)
        $stdType = $types->get('Standard Bus');
        $stdVehicle = Vehicle::firstOrCreate(
            ['plate_number' => 'DEF 5678'],
            [
                'tenant_id' => $this->tenant->id,
                'branch_id' => $this->branch->id,
                'vehicle_type_id' => $stdType->id,
                'make' => 'Volvo',
                'model' => 'B11R',
                'year' => 2023,
                'status' => 'active',
                'amenities' => json_encode(['AC', 'WiFi', 'USB Charger']),
                'insurance_expiry' => '2026-11-30',
                'registration_expiry' => '2026-11-30',
            ]
        );
        $this->createSeatsForVehicle($stdVehicle, 49);

        // Mini Bus — 22 seats
        $miniType = $types->get('Mini Bus');
        $miniVehicle = Vehicle::firstOrCreate(
            ['plate_number' => 'XYZ 9012'],
            [
                'tenant_id' => $this->tenant->id,
                'branch_id' => $this->branch->id,
                'vehicle_type_id' => $miniType->id,
                'make' => 'Toyota',
                'model' => 'Coaster',
                'year' => 2025,
                'status' => 'active',
                'amenities' => json_encode(['AC']),
                'insurance_expiry' => '2027-03-31',
                'registration_expiry' => '2027-03-31',
            ]
        );
        $this->createSeatsForVehicle($miniVehicle, 22);
    }

    private function createSeatsForVehicle(Vehicle $vehicle, int $totalSeats): void
    {
        $positions = ['window', 'aisle'];
        $colsPerRow = 4; // 2+2 layout

        for ($i = 1; $i <= $totalSeats; $i++) {
            $row = (int) ceil($i / $colsPerRow);
            $posInRow = (($i - 1) % $colsPerRow) + 1;
            $position = ($posInRow === 1 || $posInRow === $colsPerRow) ? 'window' : 'aisle';
            // Alternate window/aisle for readability
            if ($totalSeats === 49) {
                $colsPerRow = 7; // 2+3+2 layout
                $row = (int) ceil($i / $colsPerRow);
                $posInRow = (($i - 1) % $colsPerRow) + 1;
                $position = match (true) {
                    $posInRow === 1 || $posInRow === 7 => 'window',
                    $posInRow === 2 || $posInRow === 6 => 'aisle',
                    default => 'middle',
                };
            } elseif ($totalSeats === 22) {
                $colsPerRow = 4; // 2+2 layout
                $row = (int) ceil($i / $colsPerRow);
                $posInRow = (($i - 1) % $colsPerRow) + 1;
                $position = ($posInRow === 1 || $posInRow === $colsPerRow) ? 'window' : 'aisle';
            }

            Seat::firstOrCreate(
                ['vehicle_id' => $vehicle->id, 'label' => (string) $i],
                [
                    'row_number' => $row,
                    'position' => $position,
                    'is_active' => true,
                ]
            );
        }
    }

    // ─────────────────────────────────────────────
    //  3. Drivers
    // ─────────────────────────────────────────────

    private function seedDrivers(): void
    {
        $driverUser = User::firstOrCreate(
            ['email' => 'driver1@transitx.test'],
            [
                'name' => 'Ahmed Hassan',
                'password' => Hash::make('password'),
                'phone' => '+20 100 000 0001',
                'locale' => 'ar',
                'email_verified_at' => now(),
            ]
        );

        Employee::firstOrCreate(
            ['user_id' => $driverUser->id],
            [
                'tenant_id' => $this->tenant->id,
                'branch_id' => $this->branch->id,
                'title' => 'Senior Driver',
            ]
        );

        \Modules\Fleet\Models\Driver::firstOrCreate(
            ['license_number' => 'LIC-001'],
            [
                'tenant_id' => $this->tenant->id,
                'branch_id' => $this->branch->id,
                'user_id' => $driverUser->id,
                'name' => 'Ahmed Hassan',
                'phone' => '+20 100 000 0001',
                'license_expiry' => '2027-06-15',
                'status' => 'active',
            ]
        );

        $driverUser2 = User::firstOrCreate(
            ['email' => 'driver2@transitx.test'],
            [
                'name' => 'Mohamed Ali',
                'password' => Hash::make('password'),
                'phone' => '+20 100 000 0002',
                'locale' => 'ar',
                'email_verified_at' => now(),
            ]
        );

        Employee::firstOrCreate(
            ['user_id' => $driverUser2->id],
            [
                'tenant_id' => $this->tenant->id,
                'branch_id' => $this->branch->id,
                'title' => 'Driver',
            ]
        );

        \Modules\Fleet\Models\Driver::firstOrCreate(
            ['license_number' => 'LIC-002'],
            [
                'tenant_id' => $this->tenant->id,
                'branch_id' => $this->branch->id,
                'user_id' => $driverUser2->id,
                'name' => 'Mohamed Ali',
                'phone' => '+20 100 000 0002',
                'license_expiry' => '2027-09-20',
                'status' => 'active',
            ]
        );

        // Without the Driver role these users would fall through the panel's
        // default-deny matrix and see nothing at all.
        $this->assignRole($driverUser, RoleName::Driver);
        $this->assignRole($driverUser2, RoleName::Driver);
    }

    /**
     * Idempotently grant a tenant-scoped role, creating the role if the
     * tenant has not been provisioned with it yet.
     */
    private function assignRole(User $user, RoleName $role): void
    {
        Role::findOrCreate($role->value, 'web');

        if (! $user->hasRole($role->value)) {
            $user->assignRole($role->value);
        }
    }

    // ─────────────────────────────────────────────
    //  4. Routes & Route Stops
    // ─────────────────────────────────────────────

    private function seedRoutes(): void
    {
        // Cairo → Alexandria
        $cairoStation = Station::where('code', 'CAI-TUR')->first();
        $alexStation = Station::where('code', 'ALX-SGD')->first();
        $tantaStation = Station::where('code', 'TAN-STA')->first();

        if ($cairoStation && $alexStation) {
            $route1 = Route::firstOrCreate(
                ['tenant_id' => $this->tenant->id, 'name' => 'Cairo → Alexandria'],
                [
                    'tenant_id' => $this->tenant->id,
                    'branch_id' => $this->branch->id,
                    'name_ar' => 'القاهرة → الإسكندرية',
                    'origin_station_id' => $cairoStation->id,
                    'destination_station_id' => $alexStation->id,
                    'distance_km' => 220,
                    'estimated_duration_minutes' => 180,
                    'round_trip_discount_percent' => 10,
                    'is_active' => true,
                ]
            );

            // Route stops
            RouteStop::firstOrCreate(
                ['route_id' => $route1->id, 'station_id' => $cairoStation->id],
                [
                    'sequence_order' => 0,
                    'time_offset_minutes' => 0,
                    'fare_from_origin' => 0,
                    'pickup_allowed' => true,
                    'dropoff_allowed' => false,
                ]
            );

            if ($tantaStation) {
                RouteStop::firstOrCreate(
                    ['route_id' => $route1->id, 'station_id' => $tantaStation->id],
                    [
                        'sequence_order' => 1,
                        'time_offset_minutes' => 90,
                        'fare_from_origin' => 30000, // 300 EGP
                        'child_fare_from_origin' => 20000,
                        'pickup_allowed' => true,
                        'dropoff_allowed' => true,
                    ]
                );
            }

            RouteStop::firstOrCreate(
                ['route_id' => $route1->id, 'station_id' => $alexStation->id],
                [
                    'sequence_order' => 2,
                    'time_offset_minutes' => 180,
                    'fare_from_origin' => 55000, // 550 EGP
                    'child_fare_from_origin' => 40000,
                    'pickup_allowed' => false,
                    'dropoff_allowed' => true,
                ]
            );
        }

        // Alexandria → Cairo (reverse route)
        if ($alexStation && $cairoStation) {
            $route2 = Route::firstOrCreate(
                ['tenant_id' => $this->tenant->id, 'name' => 'Alexandria → Cairo'],
                [
                    'tenant_id' => $this->tenant->id,
                    'branch_id' => $this->branch->id,
                    'name_ar' => 'الإسكندرية → القاهرة',
                    'origin_station_id' => $alexStation->id,
                    'destination_station_id' => $cairoStation->id,
                    'distance_km' => 220,
                    'estimated_duration_minutes' => 180,
                    'round_trip_discount_percent' => 10,
                    'is_active' => true,
                ]
            );

            RouteStop::firstOrCreate(
                ['route_id' => $route2->id, 'station_id' => $alexStation->id],
                [
                    'sequence_order' => 0,
                    'time_offset_minutes' => 0,
                    'fare_from_origin' => 0,
                    'pickup_allowed' => true,
                    'dropoff_allowed' => false,
                ]
            );

            if ($tantaStation) {
                RouteStop::firstOrCreate(
                    ['route_id' => $route2->id, 'station_id' => $tantaStation->id],
                    [
                        'sequence_order' => 1,
                        'time_offset_minutes' => 90,
                        'fare_from_origin' => 25000, // 250 EGP
                        'child_fare_from_origin' => 15000,
                        'pickup_allowed' => true,
                        'dropoff_allowed' => true,
                    ]
                );
            }

            RouteStop::firstOrCreate(
                ['route_id' => $route2->id, 'station_id' => $cairoStation->id],
                [
                    'sequence_order' => 2,
                    'time_offset_minutes' => 180,
                    'fare_from_origin' => 55000, // 550 EGP
                    'child_fare_from_origin' => 40000,
                    'pickup_allowed' => false,
                    'dropoff_allowed' => true,
                ]
            );
        }

        // Cairo → Hurghada
        $hurghadaStation = Station::where('code', 'HRG-STA')->first();
        if ($cairoStation && $hurghadaStation) {
            $route3 = Route::firstOrCreate(
                ['tenant_id' => $this->tenant->id, 'name' => 'Cairo → Hurghada'],
                [
                    'tenant_id' => $this->tenant->id,
                    'branch_id' => $this->branch->id,
                    'name_ar' => 'القاهرة → الغردقة',
                    'origin_station_id' => $cairoStation->id,
                    'destination_station_id' => $hurghadaStation->id,
                    'distance_km' => 500,
                    'estimated_duration_minutes' => 360,
                    'round_trip_discount_percent' => 15,
                    'is_active' => true,
                ]
            );

            RouteStop::firstOrCreate(
                ['route_id' => $route3->id, 'station_id' => $cairoStation->id],
                [
                    'sequence_order' => 0,
                    'time_offset_minutes' => 0,
                    'fare_from_origin' => 0,
                    'pickup_allowed' => true,
                    'dropoff_allowed' => false,
                ]
            );

            RouteStop::firstOrCreate(
                ['route_id' => $route3->id, 'station_id' => $hurghadaStation->id],
                [
                    'sequence_order' => 1,
                    'time_offset_minutes' => 360,
                    'fare_from_origin' => 90000, // 900 EGP
                    'child_fare_from_origin' => 65000,
                    'pickup_allowed' => false,
                    'dropoff_allowed' => true,
                ]
            );
        }
    }

    // ─────────────────────────────────────────────
    //  5. Trips
    // ─────────────────────────────────────────────

    private function seedTrips(): void
    {
        $vehicles = Vehicle::where('tenant_id', $this->tenant->id)->get();
        $vipVehicle = $vehicles->firstWhere('plate_number', 'ABC 1234');
        $stdVehicle = $vehicles->firstWhere('plate_number', 'DEF 5678');
        $drivers = \Modules\Fleet\Models\Driver::where('tenant_id', $this->tenant->id)->get();
        $driver1 = $drivers->firstWhere('license_number', 'LIC-001');
        $driver2 = $drivers->firstWhere('license_number', 'LIC-002');

        $routes = Route::where('tenant_id', $this->tenant->id)->get()->keyBy('name');

        $today = now()->format('Y-m-d');
        $tomorrow = now()->addDay()->format('Y-m-d');

        // Trip 1: Cairo → Alexandria, today 08:00, VIP
        if ($route = $routes->get('Cairo → Alexandria')) {
            $this->createTrip(
                route: $route,
                vehicle: $vipVehicle,
                driver: $driver1,
                date: $today,
                departureTime: '08:00',
                arrivalTime: '11:00',
            );
        }

        // Trip 2: Cairo → Alexandria, today 14:00, Standard
        if ($route = $routes->get('Cairo → Alexandria')) {
            $this->createTrip(
                route: $route,
                vehicle: $stdVehicle,
                driver: $driver2,
                date: $today,
                departureTime: '14:00',
                arrivalTime: '17:00',
            );
        }

        // Trip 3: Cairo → Alexandria, tomorrow 08:00, VIP
        if ($route = $routes->get('Cairo → Alexandria')) {
            $this->createTrip(
                route: $route,
                vehicle: $vipVehicle,
                driver: $driver1,
                date: $tomorrow,
                departureTime: '08:00',
                arrivalTime: '11:00',
            );
        }

        // Trip 4: Alexandria → Cairo, today 09:00, Standard
        if ($route = $routes->get('Alexandria → Cairo')) {
            $this->createTrip(
                route: $route,
                vehicle: $stdVehicle,
                driver: $driver2,
                date: $today,
                departureTime: '09:00',
                arrivalTime: '12:00',
            );
        }

        // Trip 5: Cairo → Hurghada, today 22:00 (overnight), VIP
        if ($route = $routes->get('Cairo → Hurghada')) {
            $this->createTrip(
                route: $route,
                vehicle: $vipVehicle,
                driver: $driver1,
                date: $today,
                departureTime: '22:00',
                arrivalTime: '04:00',
            );
        }
    }

    private function createTrip(
        Route $route,
        ?Vehicle $vehicle,
        ?\Modules\Fleet\Models\Driver $driver,
        string $date,
        string $departureTime,
        string $arrivalTime,
    ): void {
        if (! $vehicle || ! $driver) {
            return;
        }

        $departure = \Carbon\Carbon::parse($date.' '.$departureTime);
        $arrival = \Carbon\Carbon::parse($date.' '.$arrivalTime);
        if ($arrival < $departure) {
            $arrival->addDay();
        }

        $reference = 'TRP-'.strtoupper(uniqid());

        $trip = Trip::firstOrCreate(
            ['reference_number' => $reference],
            [
                'tenant_id' => $this->tenant->id,
                'branch_id' => $this->branch->id,
                'route_id' => $route->id,
                'vehicle_id' => $vehicle->id,
                'driver_id' => $driver->id,
                'departure_date' => $date,
                'scheduled_departure' => $departure,
                'scheduled_arrival' => $arrival,
                'status' => 'scheduled',
                'metadata' => '{}',
            ]
        );

        // Create trip stops from route stops
        $routeStops = RouteStop::where('route_id', $route->id)
            ->orderBy('sequence_order')
            ->get();

        foreach ($routeStops as $rs) {
            $stopArrival = $departure->copy()->addMinutes($rs->time_offset_minutes);
            $stopDeparture = $stopArrival->copy()->addMinutes(5);

            TripStop::firstOrCreate(
                ['trip_id' => $trip->id, 'sequence_order' => $rs->sequence_order],
                [
                    'station_id' => $rs->station_id,
                    'scheduled_arrival' => $stopArrival,
                    'scheduled_departure' => $stopDeparture,
                    'pickup_allowed' => $rs->pickup_allowed,
                    'dropoff_allowed' => $rs->dropoff_allowed,
                ]
            );
        }
    }

    // ─────────────────────────────────────────────
    //  6. Passengers & Bookings
    // ─────────────────────────────────────────────

    private function seedBookings(): void
    {
        $passengerUser = User::firstOrCreate(
            ['email' => 'passenger1@transitx.test'],
            [
                'name' => 'Sara Ahmed',
                'password' => Hash::make('password'),
                'phone' => '+20 100 000 0003',
                'locale' => 'en',
                'email_verified_at' => now(),
            ]
        );

        $passenger = Passenger::firstOrCreate(
            ['user_id' => $passengerUser->id],
            [
                'tenant_id' => $this->tenant->id,
                'national_id' => '29801011234567',
                'date_of_birth' => '1998-01-01',
                'gender' => 'female',
            ]
        );

        // Find a trip and book a seat
        $trip = Trip::where('tenant_id', $this->tenant->id)
            ->where('status', 'scheduled')
            ->first();

        if ($trip) {
            $seat = Seat::where('vehicle_id', $trip->vehicle_id)
                ->where('is_active', true)
                ->first();

            $pickupStop = TripStop::where('trip_id', $trip->id)
                ->where('pickup_allowed', true)
                ->orderBy('sequence_order')
                ->first();

            $dropoffStop = TripStop::where('trip_id', $trip->id)
                ->where('dropoff_allowed', true)
                ->orderBy('sequence_order', 'desc')
                ->first();

            if ($seat && $pickupStop && $dropoffStop) {
                $booking = Booking::firstOrCreate(
                    ['reference_number' => 'BKG-DEMO-001'],
                    [
                        'tenant_id' => $this->tenant->id,
                        'trip_id' => $trip->id,
                        'passenger_id' => $passenger->id,
                        'seat_id' => $seat->id,
                        'pickup_stop_id' => $pickupStop->id,
                        'dropoff_stop_id' => $dropoffStop->id,
                        'from_stop_sequence' => $pickupStop->sequence_order,
                        'to_stop_sequence' => $dropoffStop->sequence_order,
                        'qr_code' => 'QR-DEMO-001',
                        'status' => 'confirmed',
                        'fare_type' => 'adult',
                        'fare_amount' => 55000,
                        'discount_amount' => 0,
                        'tax_amount' => 7700,
                        'total_amount' => 62700,
                        'paid_amount' => 62700,
                        'refunded_amount' => 0,
                        'currency' => 'EGP',
                        'payment_method' => 'wallet',
                        'booked_by' => $this->admin->id,
                    ]
                );

                // Also create a wallet transaction for this booking
                $wallet = Wallet::firstOrCreate(
                    ['owner_type' => 'passenger', 'owner_id' => $passenger->id],
                    [
                        'tenant_id' => $this->tenant->id,
                        'balance' => 1000000, // 10,000 EGP
                        'reserved_balance' => 0,
                        'currency' => 'EGP',
                        'created_at' => now(),
                    ]
                );
            }
        }
    }

    // ─────────────────────────────────────────────
    //  7. CMS Pages
    // ─────────────────────────────────────────────

    private function seedCmsPages(): void
    {
        CmsPage::firstOrCreate(
            ['tenant_id' => $this->tenant->id, 'slug' => 'about-us'],
            [
                'title' => 'About Us',
                'title_ar' => 'من نحن',
                'body' => '<h2>Our Story</h2><p>We are a leading bus transportation company in Egypt, connecting cities with comfort and reliability. Founded in 2020, we have served over 1 million passengers across the country.</p><h2>Our Mission</h2><p>To provide safe, comfortable, and affordable bus travel for everyone.</p><h2>Our Values</h2><ul><li><strong>Safety:</strong> Your safety is our top priority.</li><li><strong>Comfort:</strong> Modern fleet with premium amenities.</li><li><strong>Reliability:</strong> On-time departures and arrivals.</li><li><strong>Affordability:</strong> Competitive pricing for all routes.</li></ul>',
                'body_ar' => '<h2>قصتنا</h2><p>نحن شركة رائدة في مجال النقل بالحافلات في مصر، تربط المدن بالراحة والموثوقية. تأسست عام 2020، وقد خدمنا أكثر من مليون راكب في جميع أنحاء البلاد.</p><h2>مهمتنا</h2><p>توفير سفر آمن ومريح وبأسعار معقولة بالحافلات للجميع.</p><h2>قيمنا</h2><ul><li><strong>السلامة:</strong> سلامتك هي أولويتنا القصوى.</li><li><strong>الراحة:</strong> أسطول حديث مع وسائل راحة متميزة.</li><li><strong>الموثوقية:</strong> مواعيد إقلاع ووصول في الوقت المحدد.</li><li><strong>القدرة على تحمل التكاليف:</strong> أسعار تنافسية لجميع الوجهات.</li></ul>',
                'is_published' => true,
            ]
        );

        CmsPage::firstOrCreate(
            ['tenant_id' => $this->tenant->id, 'slug' => 'privacy-policy'],
            [
                'title' => 'Privacy Policy',
                'title_ar' => 'سياسة الخصوصية',
                'body' => '<h2>Privacy Policy</h2><p>We respect your privacy and are committed to protecting your personal data. This privacy policy explains how we collect, use, and safeguard your information when you use our services.</p><h3>Information We Collect</h3><p>We collect information you provide when creating an account, making a booking, or contacting us, including your name, email, phone number, and payment details.</p><h3>How We Use Your Information</h3><p>We use your information to process bookings, communicate with you about your trips, improve our services, and comply with legal obligations.</p><h3>Data Security</h3><p>We implement appropriate security measures to protect your personal information.</p>',
                'body_ar' => '<h2>سياسة الخصوصية</h2><p>نحن نحترم خصوصيتك ونلتزم بحماية بياناتك الشخصية. تشرح سياسة الخصوصية هذه كيفية جمع معلوماتك واستخدامها وحمايتها عند استخدام خدماتنا.</p><h3>المعلومات التي نجمعها</h3><p>نجمع المعلومات التي تقدمها عند إنشاء حساب أو إجراء حجز أو الاتصال بنا، بما في ذلك اسمك وبريدك الإلكتروني ورقم هاتفك وتفاصيل الدفع.</p><h3>كيف نستخدم معلوماتك</h3><p>نستخدم معلوماتك لمعالجة الحجوزات والتواصل معك بشأن رحلاتك وتحسين خدماتنا والامتثال للالتزامات القانونية.</p><h3>أمن البيانات</h3><p>ننفذ إجراءات أمنية مناسبة لحماية معلوماتك الشخصية.</p>',
                'is_published' => true,
            ]
        );

        CmsPage::firstOrCreate(
            ['tenant_id' => $this->tenant->id, 'slug' => 'terms-of-service'],
            [
                'title' => 'Terms of Service',
                'title_ar' => 'شروط الخدمة',
                'body' => '<h2>Terms of Service</h2><p>By using our bus booking service, you agree to these terms and conditions. Please read them carefully.</p><h3>Booking and Cancellation</h3><p>Tickets can be cancelled up to 2 hours before departure for a full refund. Cancellations less than 2 hours before departure are subject to a 25% fee.</p><h3>Travel Documents</h3><p>Passengers must present a valid ticket (digital or printed) and valid ID when boarding.</p><h3>Luggage</h3><p>Each passenger is entitled to one piece of luggage (up to 20kg) and one carry-on bag free of charge.</p>',
                'body_ar' => '<h2>شروط الخدمة</h2><p>باستخدام خدمة حجز الحافلات لدينا، فإنك توافق على هذه الشروط والأحكام. يرجى قراءتها بعناية.</p><h3>الحجز والإلغاء</h3><p>يمكن إلغاء التذاكر قبل ساعتين من موعد الإقلاع لاسترداد كامل المبلغ. تخضع عمليات الإلغاء قبل أقل من ساعتين من موعد الإقلاع لرسوم 25٪.</p><h3>وثائق السفر</h3><p>يجب على الركاب تقديم تذكرة صالحة (رقمية أو مطبوعة) وهوية سارية عند الصعود.</p><h3>الأمتعة</h3><p>يحق لكل راكب قطعة واحدة من الأمتعة (حتى 20 كجم) وحقيبة يد واحدة مجانًا.</p>',
                'is_published' => true,
            ]
        );
    }

    // ─────────────────────────────────────────────
    //  8. Blog Posts
    // ─────────────────────────────────────────────

    // ─────────────────────────────────────────────
    //  8. FAQs
    // ─────────────────────────────────────────────

    private function seedFaqs(): void
    {
        $faqs = [
            [
                'question' => 'How do I book a trip?',
                'question_ar' => 'كيف أحجز رحلة؟',
                'answer' => 'Choose your departure and destination, select a travel date and available trip, then choose your seat and complete checkout.',
                'answer_ar' => 'اختر محطة المغادرة والوصول وتاريخ السفر والرحلة المناسبة، ثم اختر مقعدك وأكمل خطوات الحجز.',
                'sort_order' => 1,
            ],
            [
                'question' => 'How can I find my e-ticket?',
                'question_ar' => 'كيف أجد تذكرتي الإلكترونية؟',
                'answer' => 'Open My Ticket and enter your booking reference together with the contact detail requested on the lookup page.',
                'answer_ar' => 'افتح صفحة تذكرتي وأدخل رقم الحجز مع بيانات التواصل المطلوبة في صفحة البحث.',
                'sort_order' => 2,
            ],
            [
                'question' => 'Can I cancel my booking?',
                'question_ar' => 'هل يمكنني إلغاء الحجز؟',
                'answer' => 'You can request cancellation from My Trips when your booking status and pickup time are within the cancellation policy.',
                'answer_ar' => 'يمكنك طلب إلغاء الحجز من صفحة رحلاتي إذا كانت حالة الحجز والوقت المتبقي على موعد الصعود يسمحان بذلك وفق سياسة الإلغاء.',
                'sort_order' => 3,
            ],
        ];

        foreach ($faqs as $faq) {
            Faq::firstOrCreate(
                ['tenant_id' => $this->tenant->id, 'question' => $faq['question']],
                $faq,
            );
        }
    }

    private function seedBlogPosts(): void
    {
        BlogPost::firstOrCreate(
            ['tenant_id' => $this->tenant->id, 'slug' => 'tips-for-comfortable-bus-travel'],
            [
                'title' => '10 Tips for a Comfortable Bus Journey',
                'title_ar' => '10 نصائح لرحلة حافلة مريحة',
                'excerpt' => 'Planning a bus trip? Here are our top tips to make your journey as comfortable as possible.',
                'body' => '<p>Traveling by bus doesn\'t have to be uncomfortable. With a little preparation, you can enjoy a smooth and relaxing journey.</p><ol><li><strong>Book in advance</strong> — Secure your preferred seat by booking early.</li><li><strong>Pack light</strong> — Bring only what you need for the journey.</li><li><strong>Bring a neck pillow</strong> — Essential for longer trips.</li><li><strong>Stay hydrated</strong> — Bring a water bottle.</li><li><strong>Wear comfortable clothes</strong> — Loose, breathable fabrics are best.</li><li><strong>Download entertainment</strong> — Movies, podcasts, or music for the ride.</li><li><strong>Bring snacks</strong> — Healthy options to keep you energized.</li><li><strong>Arrive early</strong> — Give yourself 15-20 minutes before departure.</li><li><strong>Choose your seat wisely</strong> — Window seats offer the best views.</li><li><strong>Use our app</strong> — Manage your booking and access your e-ticket easily.</li></ol>',
                'body_ar' => '<p>السفر بالحافلة لا يجب أن يكون غير مريح. مع القليل من التحضير، يمكنك الاستمتاع برحلة سلسة ومريحة.</p><ol><li><strong>احجز مقدمًا</strong> — احجز مقعدك المفضل بالحجز المبكر.</li><li><strong>احزم أمتعتك بخفة</strong> — أحضر فقط ما تحتاجه للرحلة.</li><li><strong>أحضر وسادة رقبة</strong> — ضرورية للرحلات الطويلة.</li><li><strong>حافظ على ترطيب جسمك</strong> — أحضر زجاجة ماء.</li><li><strong>ارتد ملابس مريحة</strong> — الأقمشة الفضفاضة القابلة للتنفس هي الأفضل.</li><li><strong>حمّل وسائل الترفيه</strong> — أفلام أو بودكاست أو موسيقى للرحلة.</li><li><strong>أحضر وجبات خفيفة</strong> — خيارات صحية تمنحك الطاقة.</li><li><strong>وصل مبكرًا</strong> — امنح نفسك 15-20 دقيقة قبل المغادرة.</li><li><strong>اختر مقعدك بحكمة</strong> — مقاعد النافذة توفر أفضل المناظر.</li><li><strong>استخدم تطبيقنا</strong> — إدارة حجزك والوصول إلى تذكرتك الإلكترونية بسهولة.</li></ol>',
                'published_at' => now()->subDays(5),
            ]
        );

        BlogPost::firstOrCreate(
            ['tenant_id' => $this->tenant->id, 'slug' => 'exploring-egypt-by-bus'],
            [
                'title' => 'Exploring Egypt by Bus: A Traveler\'s Guide',
                'title_ar' => 'استكشاف مصر بالحافلة: دليل المسافر',
                'excerpt' => 'Discover the beauty of Egypt through its bus network. From Cairo to Luxor, here\'s what you need to know.',
                'body' => '<p>Egypt\'s extensive bus network makes it easy to explore the country\'s rich history and stunning landscapes without breaking the bank.</p><h3>Popular Routes</h3><p><strong>Cairo to Alexandria:</strong> A 3-hour journey connecting Egypt\'s two largest cities. Perfect for a weekend getaway to the Mediterranean.</p><p><strong>Cairo to Hurghada:</strong> An overnight trip to the Red Sea paradise. Book a VIP bus for maximum comfort.</p><p><strong>Alexandria to Marsa Matruh:</strong> A scenic coastal route with stunning Mediterranean views.</p><h3>Best Times to Travel</h3><p>Early morning departures (6-8 AM) offer the most reliable schedules. Night buses to destinations like Hurghada and Sharm El Sheikh save you accommodation costs.</p>',
                'body_ar' => '<p>شبكة الحافلات الواسعة في مصر تجعل من السهل استكشاف تاريخ البلاد الغني والمناظر الطبيعية الخلابة دون إنفاق الكثير.</p><h3>وجهات شائعة</h3><p><strong>القاهرة إلى الإسكندرية:</strong> رحلة مدتها 3 ساعات تربط بين أكبر مدينتين في مصر. مثالية لقضاء عطلة نهاية الأسبوع على البحر المتوسط.</p><p><strong>القاهرة إلى الغردقة:</strong> رحلة ليلية إلى جنة البحر الأحمر. احجز حافلة VIP لأقصى درجات الراحة.</p><p><strong>الإسكندرية إلى مرسى مطروح:</strong> طريق ساحلي خلاب مع إطلالات رائعة على البحر المتوسط.</p><h3>أفضل أوقات السفر</h3><p>توفر رحلات الصباح الباكر (6-8 صباحًا) أكثر الجداول موثوقية. الحافلات الليلية إلى وجهات مثل الغردقة وشرم الشيخ توفر عليك تكاليف الإقامة.</p>',
                'published_at' => now()->subDays(2),
            ]
        );

        BlogPost::firstOrCreate(
            ['tenant_id' => $this->tenant->id, 'slug' => 'safety-measures-on-our-buses'],
            [
                'title' => 'Safety Measures on Our Buses: What We Do to Protect You',
                'title_ar' => 'إجراءات السلامة في حافلاتنا: ما نفعله لحمايتك',
                'excerpt' => 'Your safety is our priority. Learn about the measures we take to ensure a safe journey for all passengers.',
                'body' => '<p>At Demo Transport Co, passenger safety is at the heart of everything we do. Here are the key safety measures we implement:</p><ul><li><strong>Regular Maintenance:</strong> Every bus undergoes thorough inspection before each trip.</li><li><strong>Experienced Drivers:</strong> Our drivers are professionally trained and regularly evaluated.</li><li><strong>GPS Tracking:</strong> All buses are equipped with real-time GPS tracking.</li><li><strong>Speed Monitoring:</strong> We enforce strict speed limits through onboard systems.</li><li><strong>Emergency Equipment:</strong> First aid kits, fire extinguishers, and emergency exits on every bus.</li><li><strong>COVID-19 Protocols:</strong> Regular sanitization and mask requirements in place.</li></ul>',
                'body_ar' => '<p>في شركة النقل التجريبي، سلامة الركاب هي جوهر كل ما نقوم به. فيما يلي إجراءات السلامة الرئيسية التي ننفذها:</p><ul><li><strong>الصيانة الدورية:</strong> تخضع كل حافلة لفحص شامل قبل كل رحلة.</li><li><strong>سائقون ذوو خبرة:</strong> سائقونا مدربون مهنيًا ويتم تقييمهم بانتظام.</li><li><strong>تتبع GPS:</strong> جميع الحافلات مجهزة بتتبع GPS في الوقت الفعلي.</li><li><strong>مراقبة السرعة:</strong> نطبق حدود سرعة صارمة من خلال الأنظمة الموجودة على متن الحافلة.</li><li><strong>معدات الطوارئ:</strong> أدوات الإسعافات الأولية وطفايات الحريق ومخارج الطوارئ في كل حافلة.</li><li><strong>بروتوكولات كوفيد-19:</strong> التعقيم المنتظم ومتطلبات ارتداء الكمامات.</li></ul>',
                'published_at' => now()->subDays(1),
            ]
        );
    }

    // ─────────────────────────────────────────────
    //  9. Homepage Sections
    // ─────────────────────────────────────────────

    private function seedHomepageSections(): void
    {
        HomepageSection::firstOrCreate(
            ['tenant_id' => $this->tenant->id, 'key' => 'hero'],
            [
                'content' => [
                    'title' => 'Travel Across Egypt with Ease',
                    'title_ar' => 'سافر عبر مصر بسهولة',
                    'subtitle' => 'Book bus tickets online, choose your seat, and travel comfortably to your destination.',
                    'subtitle_ar' => 'احجز تذاكر الحافلات عبر الإنترنت، اختر مقعدك، وسافر براحة إلى وجهتك.',
                    'background_color' => 'bg-gradient-to-r from-blue-600 to-blue-800',
                    'cta_text' => 'Book a Trip Now',
                    'cta_text_ar' => 'احجز رحلة الآن',
                    'cta_url' => '/en/booking',
                ],
                'sort_order' => 1,
                'is_active' => true,
            ]
        );

        HomepageSection::firstOrCreate(
            ['tenant_id' => $this->tenant->id, 'key' => 'features'],
            [
                'content' => [
                    'title' => 'Why Choose Us',
                    'title_ar' => 'لماذا تختارنا',
                    'items' => [
                        [
                            'icon' => 'shield-check',
                            'title' => 'Safe & Secure',
                            'title_ar' => 'آمن ومضمون',
                            'description' => 'All buses undergo rigorous safety checks before every trip.',
                            'description_ar' => 'جميع الحافلات تخضع لفحوصات سلامة صارمة قبل كل رحلة.',
                        ],
                        [
                            'icon' => 'clock',
                            'title' => 'On-Time Departures',
                            'title_ar' => 'مواعيد إقلاع دقيقة',
                            'description' => 'We pride ourselves on punctuality and reliable schedules.',
                            'description_ar' => 'نحن نفخر بالمواعيد الدقيقة والجداول الموثوقة.',
                        ],
                        [
                            'icon' => 'star',
                            'title' => 'Premium Comfort',
                            'title_ar' => 'راحة متميزة',
                            'description' => 'Spacious seats, AC, WiFi, and entertainment on all VIP buses.',
                            'description_ar' => 'مقاعد واسعة، تكييف، واي فاي، وترفيه في جميع حافلات VIP.',
                        ],
                        [
                            'icon' => 'currency-pound',
                            'title' => 'Best Prices',
                            'title_ar' => 'أفضل الأسعار',
                            'description' => 'Competitive fares with regular promotions and discounts.',
                            'description_ar' => 'أسعار تنافسية مع عروض ترويجية وخصومات منتظمة.',
                        ],
                    ],
                ],
                'sort_order' => 2,
                'is_active' => true,
            ]
        );

        HomepageSection::firstOrCreate(
            ['tenant_id' => $this->tenant->id, 'key' => 'stats'],
            [
                'content' => [
                    'title' => 'Our Numbers',
                    'title_ar' => 'أرقامنا',
                    'stats' => [
                        ['label' => 'Passengers Served', 'label_ar' => 'الركاب الذين تمت خدمتهم', 'value' => '1,000,000+'],
                        ['label' => 'Daily Trips', 'label_ar' => 'الرحلات اليومية', 'value' => '150+'],
                        ['label' => 'Cities Connected', 'label_ar' => 'المدن المرتبطة', 'value' => '25+'],
                        ['label' => 'Bus Fleet', 'label_ar' => 'أسطول الحافلات', 'value' => '80+'],
                    ],
                ],
                'sort_order' => 3,
                'is_active' => true,
            ]
        );
    }

    // ─────────────────────────────────────────────
    // 10. Newsletter Subscribers
    // ─────────────────────────────────────────────

    private function seedNewsletterSubscribers(): void
    {
        $subscribers = [
            ['email' => 'ahmed@example.com', 'subscribed_at' => now()->subDays(30)],
            ['email' => 'mariam@example.com', 'subscribed_at' => now()->subDays(20)],
            ['email' => 'mostafa@example.com', 'subscribed_at' => now()->subDays(15)],
            ['email' => 'nadia@example.com', 'subscribed_at' => now()->subDays(10)],
            ['email' => 'khaled@example.com', 'subscribed_at' => now()->subDays(5)],
        ];

        foreach ($subscribers as $sub) {
            NewsletterSubscriber::firstOrCreate(
                ['tenant_id' => $this->tenant->id, 'email' => $sub['email']],
                [
                    'subscribed_at' => $sub['subscribed_at'],
                ]
            );
        }
    }

    // ─────────────────────────────────────────────
    // 11. Inquiries (Contact Form)
    // ─────────────────────────────────────────────

    private function seedInquiries(): void
    {
        Inquiry::firstOrCreate(
            ['tenant_id' => $this->tenant->id, 'email' => 'feedback1@example.com'],
            [
                'name' => 'Omar Hassan',
                'phone' => '+20 100 111 2222',
                'subject' => 'General Inquiry',
                'message' => 'I would like to know more about the VIP bus services to Hurghada. What amenities are included?',
            ]
        );

        Inquiry::firstOrCreate(
            ['tenant_id' => $this->tenant->id, 'email' => 'feedback2@example.com'],
            [
                'name' => 'Laila Mohamed',
                'phone' => '+20 100 333 4444',
                'subject' => 'Booking Support',
                'message' => 'I need help changing my booking date from Cairo to Alexandria. Can you assist with rescheduling?',
            ]
        );

        Inquiry::firstOrCreate(
            ['tenant_id' => $this->tenant->id, 'email' => 'feedback3@example.com'],
            [
                'name' => 'Youssef Ibrahim',
                'subject' => 'Suggestion',
                'message' => 'Great service overall! I suggest adding more departure times for the Cairo-Hurghada route, especially on weekends.',
            ]
        );
    }

    // ─────────────────────────────────────────────
    // 12. Tax Definitions
    // ─────────────────────────────────────────────

    private function seedTaxDefinitions(): void
    {
        TaxDefinition::firstOrCreate(
            ['tenant_id' => $this->tenant->id, 'name' => 'VAT'],
            [
                'name_ar' => 'ضريبة القيمة المضافة',
                'percentage' => 1400, // 14% in basis points
                'is_active' => true,
            ]
        );
    }

    // ─────────────────────────────────────────────
    // 13. Coupons
    // ─────────────────────────────────────────────

    private function seedCoupons(): void
    {
        Coupon::firstOrCreate(
            ['tenant_id' => $this->tenant->id, 'code' => 'WELCOME10'],
            [
                'type' => 'percentage',
                'value' => 1000, // 10% in basis points
                'max_uses' => 100,
                'used_count' => 5,
                'min_order_amount' => 20000, // 200 EGP minimum
                'max_discount' => 50000, // 500 EGP max discount
                'valid_from' => now()->subMonth(),
                'valid_until' => now()->addMonths(3),
                'is_active' => true,
            ]
        );

        Coupon::firstOrCreate(
            ['tenant_id' => $this->tenant->id, 'code' => 'SAVE50'],
            [
                'type' => 'fixed',
                'value' => 5000, // 50 EGP
                'max_uses' => 50,
                'used_count' => 12,
                'min_order_amount' => 30000, // 300 EGP minimum
                'max_discount' => 5000, // 50 EGP max (same)
                'valid_from' => now()->subWeek(),
                'valid_until' => now()->addMonth(),
                'is_active' => true,
            ]
        );

        Coupon::firstOrCreate(
            ['tenant_id' => $this->tenant->id, 'code' => 'SUMMER25'],
            [
                'type' => 'percentage',
                'value' => 2500, // 25% in basis points
                'max_uses' => 200,
                'used_count' => 0,
                'min_order_amount' => 10000, // 100 EGP minimum
                'max_discount' => 100000, // 1000 EGP max discount
                'valid_from' => now(),
                'valid_until' => now()->addMonths(2),
                'is_active' => true,
            ]
        );
    }

    // ─────────────────────────────────────────────
    // 14. Luggage Policies
    // ─────────────────────────────────────────────

    private function seedLuggagePolicies(): void
    {
        LuggagePolicy::firstOrCreate(
            ['tenant_id' => $this->tenant->id, 'free_allowance_kg' => 20],
            [
                'max_paid_pieces' => 2,
                'price_per_piece' => 5000, // 50 EGP per extra piece
                'is_active' => true,
            ]
        );
    }

    // ─────────────────────────────────────────────
    // 15. Sales Agents
    // ─────────────────────────────────────────────

    private function seedSalesAgents(): void
    {
        $agentUser = User::firstOrCreate(
            ['email' => 'agent1@transitx.test'],
            [
                'name' => 'Karim Mansour',
                'password' => Hash::make('password'),
                'phone' => '+20 100 555 6666',
                'locale' => 'ar',
                'email_verified_at' => now(),
            ]
        );

        SalesAgent::firstOrCreate(
            ['user_id' => $agentUser->id],
            [
                'tenant_id' => $this->tenant->id,
                'branch_id' => $this->branch->id,
                'name' => 'Karim Mansour',
                'phone' => '+20 100 555 6666',
                'commission_percent' => 500, // 5% in basis points
                'max_discount_percent' => 300, // 3% max discount
                'status' => 'active',
            ]
        );

        // Without an employee record the user resolves to no tenant and the
        // company panel refuses them, role or not.
        Employee::firstOrCreate(
            ['user_id' => $agentUser->id],
            [
                'tenant_id' => $this->tenant->id,
                'branch_id' => $this->branch->id,
                'title' => 'Sales Agent',
            ]
        );

        // Counter staff role — required by CounterSaleController::STAFF_ROLES.
        $this->assignRole($agentUser, RoleName::Dispatcher);
    }

    // ─────────────────────────────────────────────
    // 16. Notification Channel Configs
    // ─────────────────────────────────────────────

    private function seedNotificationChannelConfigs(): void
    {
        NotificationChannelConfig::firstOrCreate(
            ['tenant_id' => $this->tenant->id, 'channel' => 'mail'],
            [
                'enabled' => true,
                'config' => json_encode(['from_address' => 'noreply@transitx.test', 'from_name' => 'Demo Transport Co']),
            ]
        );

        NotificationChannelConfig::firstOrCreate(
            ['tenant_id' => $this->tenant->id, 'channel' => 'fcm'],
            [
                'enabled' => true,
                'config' => json_encode(['server_key' => 'demo-server-key']),
            ]
        );
    }

    // ─────────────────────────────────────────────
    // 17. Wallets
    // ─────────────────────────────────────────────

    private function seedWallets(): void
    {
        // Admin wallet
        Wallet::firstOrCreate(
            ['owner_type' => 'employee', 'owner_id' => $this->admin->id],
            [
                'tenant_id' => $this->tenant->id,
                'balance' => 5000000, // 50,000 EGP
                'reserved_balance' => 0,
                'currency' => 'EGP',
                'created_at' => now(),
            ]
        );
    }
}
