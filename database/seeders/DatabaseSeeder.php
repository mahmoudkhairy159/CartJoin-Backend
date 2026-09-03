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
use Modules\Area\Database\Seeders\CitySeeder;
use Modules\Area\Database\Seeders\CountrySeeder;
use Modules\Area\Database\Seeders\StateSeeder;
use Modules\Banner\Database\Seeders\BannerSeeder;
use Modules\Brand\Database\Seeders\BrandSeeder;
use Modules\Category\Database\Seeders\CategorySeeder;
use Modules\Core\Database\Seeders\ColorSeeder;
use Modules\Core\Database\Seeders\CoreConfigSeeder;
use Modules\Coupon\Database\Seeders\CouponSeeder;
use Modules\Currency\Database\Seeders\CurrencySeeder;
use Modules\Faqs\Database\Seeders\FaqCategorySeeder;
use Modules\Faqs\Database\Seeders\FaqSeeder;
use Modules\FlashSale\Database\Seeders\FlashSaleSeeder;
use Modules\Invoice\Database\Seeders\InvoiceDatabaseSeeder;
use Modules\Order\Database\Seeders\OrderSeeder;
use Modules\Payment\Database\Seeders\PaymentSeeder;
use Modules\Product\Database\Seeders\ProductSeeder;
use Modules\Refund\Database\Seeders\RefundSeeder;
use Modules\Tax\Database\Seeders\TaxSeeder;
use Modules\Tenant\Database\Seeders\TenantBranchSeeder;
use Modules\Tenant\Database\Seeders\TenantSeeder;
use Modules\TenantAdmin\Database\Seeders\TenantAdminRoleSeeder;
use Modules\TenantAdmin\Database\Seeders\TenantAdminSeeder;
use Modules\User\Database\Seeders\UserSeeder;
use Modules\Vendor\Database\Seeders\TenantVendorSeeder;
use Modules\Vendor\Database\Seeders\VendorAddressSeeder;
use Modules\Vendor\Database\Seeders\VendorPayoutAccountSeeder;
use Modules\Vendor\Database\Seeders\VendorSeeder;
use Modules\VendorAdmin\Database\Seeders\VendorAdminRoleSeeder;
use Modules\VendorAdmin\Database\Seeders\VendorAdminSeeder;

class DatabaseSeeder extends Seeder
{
    use ReportsSeederStatistics;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        // SEC-001: never plant demo / privileged identities (or their supporting
        // role/tenant fixtures) via `migrate --seed` outside local/testing.
        // Production bootstrap is `php artisan admin:bootstrap`.
        if (! app()->environment(['local', 'testing'])) {
            $this->command?->error(
                'DatabaseSeeder skipped outside local/testing (current: '.app()->environment().'). '.
                    'Provision the first platform administrator with: php artisan admin:bootstrap'
            );

            return;
        }

        $this->call([
            CoreConfigSeeder::class,
            CurrencySeeder::class,
            CountrySeeder::class,
            StateSeeder::class,
            CitySeeder::class,
            ColorSeeder::class,
            RoleSeeder::class,
            TenantSeeder::class,
            VendorSeeder::class,
            TenantVendorSeeder::class,
            VendorAddressSeeder::class,
            VendorPayoutAccountSeeder::class,
            VendorAdminRoleSeeder::class,
            VendorAdminSeeder::class,
            TaxSeeder::class,
            TenantBranchSeeder::class,
            TenantAdminRoleSeeder::class,
            // AdminSeeder also requires ADMIN_SEED_PASSWORD (no fixed credential in source).
            AdminSeeder::class,
            TenantAdminSeeder::class,
            UserSeeder::class,
            BrandSeeder::class,
            CategorySeeder::class,
            ProductSeeder::class,
            BannerSeeder::class,
            FlashSaleSeeder::class,
            CouponSeeder::class,
            OrderSeeder::class,
            PaymentSeeder::class,
            InvoiceDatabaseSeeder::class,
            RefundSeeder::class,
            FaqCategorySeeder::class,
            FaqSeeder::class,
        ]);
    }
}
