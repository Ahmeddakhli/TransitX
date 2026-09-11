<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Modules\Geography\Database\Seeders\GeographyDatabaseSeeder;
use Modules\Identity\Database\Seeders\RoleSeeder;
use Modules\Organization\Actions\ProvisionTenantAction;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $this->call(RoleSeeder::class);

        $this->call(LanguageSeeder::class);

        $superAdmin = User::factory()->create([
            'name' => 'Platform Super Admin',
            'email' => 'admin@transitx.test',
            'locale' => 'en',
        ]);
        $superAdmin->forceFill(['is_platform_admin' => true])->save();

        if (app()->environment('local')) {
            app(ProvisionTenantAction::class)->execute(
                companyName: 'Demo Transport Co',
                adminName: 'Demo Company Admin',
                adminEmail: 'demo@transitx.test',
                adminPassword: 'password',
            );
        }

        // Seed geography data (Egypt country, governorates, cities, stations)
        $this->call(GeographyDatabaseSeeder::class);

        // Seed comprehensive demo data for all website functions
        $this->call(DemoDataSeeder::class);
    }
}
