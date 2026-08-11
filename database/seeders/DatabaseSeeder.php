<?php

namespace database\seeders;

// use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Database\Seeders\Concerns\ReportsSeederStatistics;
use Illuminate\Database\Seeder;
/**
 * Application seeders must store all datetime values in UTC so that
 * exports and API responses (which convert to the requester's timezone)
 * display correctly. Use Database\Seeders\Concerns\SeedsWithUtcTimestamps
 * and seedNow() / seedToday() when seeding datetime columns.
 */

use Modules\Admin\Database\Seeders\AdminSeeder;
use Modules\Admin\Database\Seeders\RoleSeeder;
use Modules\Area\database\seeders\CitySeeder;
use Modules\Area\database\seeders\CountrySeeder;
use Modules\Area\database\seeders\StateSeeder;
use Modules\Core\Database\Seeders\ColorSeeder;
use Modules\Core\Database\Seeders\CoreConfigSeeder;
use Modules\Tenant\database\seeders\TenantSeeder;
use Modules\TenantAdmin\database\seeders\TenantAdminRoleSeeder;
use Modules\TenantAdmin\database\seeders\TenantAdminSeeder;
use Modules\User\Database\Seeders\UserSeeder;

class DatabaseSeeder extends Seeder
{
    use ReportsSeederStatistics;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        // SEC-001: this list creates privileged, all-permission platform/tenant
        // identities (RoleSeeder, AdminSeeder, TenantAdminSeeder). It must never
        // run outside local/testing — there is no environment guard that would
        // otherwise stop `php artisan migrate --seed` from provisioning known
        // credentials in staging/production.
        if (! app()->environment(['local', 'testing'])) {
            $this->command?->error(
                'DatabaseSeeder dev seed set skipped: only allowed in local/testing environments '.
                '(current: '.app()->environment().'). Provision the first platform administrator '.
                'through an explicit, one-use bootstrap command instead.'
            );

            return;
        }

        // dev
        $devSeeders = [
            CoreConfigSeeder::class,
            CountrySeeder::class,
            StateSeeder::class,
            CitySeeder::class,
            ColorSeeder::class,
            RoleSeeder::class,
            TenantSeeder::class,
            TenantAdminRoleSeeder::class,
            AdminSeeder::class,
            TenantAdminSeeder::class,
            UserSeeder::class,
        ];
        $this->call($devSeeders);

    }
}
