<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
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
    }
}
