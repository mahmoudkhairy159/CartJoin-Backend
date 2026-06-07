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
use Modules\Admin\Database\Seeders\RolesSeeder;
use Modules\Area\database\seeders\CitySeeder;
use Modules\Area\database\seeders\CountrySeeder;
use Modules\Area\database\seeders\StateSeeder;
use Modules\Core\Database\Seeders\ColorSeeder;
use Modules\Core\Database\Seeders\CoreConfigSeeder;
use Modules\Driver\Database\Seeders\DriverSeeder;
use Modules\Maintenance\database\seeders\FuelBrandSeeder;
use Modules\Maintenance\database\seeders\GasStationSeeder;
use Modules\Maintenance\database\seeders\OfficeSeeder;
use Modules\Maintenance\database\seeders\ServiceCenterSeeder;
use Modules\Tenant\database\seeders\TenantAdminRoleSeeder;
use Modules\Tenant\database\seeders\TenantAdminSeeder;
use Modules\Tenant\database\seeders\TenantContractSeeder;
use Modules\Tenant\database\seeders\TenantSeeder;
use Modules\TenantRoute\database\seeders\RouteShiftPassengerSeeder;
use Modules\TenantRoute\database\seeders\RouteShiftSeeder;
use Modules\TenantRoute\database\seeders\TenantRouteSeeder;
use Modules\User\Database\Seeders\UserSeeder;
use Modules\Vehicle\Database\Seeders\VehicleSeeder;

class DatabaseSeeder extends Seeder
{
    use ReportsSeederStatistics;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {

        // dev
        $devSeeders = [
            CoreConfigSeeder::class,
            CountrySeeder::class,
            StateSeeder::class,
            CitySeeder::class,
            ColorSeeder::class,
            RolesSeeder::class,
            TenantSeeder::class,
            TenantAdminRoleSeeder::class,
            AdminSeeder::class,
            DriverSeeder::class,
            VehicleSeeder::class,
            TenantAdminSeeder::class,
            TenantContractSeeder::class,
            UserSeeder::class,
            ServiceCenterSeeder::class,
            FuelBrandSeeder::class,
            GasStationSeeder::class,
            OfficeSeeder::class,
        ];
        $this->call($devSeeders);


    }
}
