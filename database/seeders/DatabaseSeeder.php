<?php

declare(strict_types=1);

namespace Database\Seeders;

use Database\Seeders\Concerns\ReportsSeederStatistics;
use Illuminate\Database\Seeder;

/**
 * Application seeders must store all datetime values in UTC so that
 * exports and API responses (which convert to the requester's timezone)
 * display correctly. Use Database\Seeders\Concerns\SeedsWithUtcTimestamps
 * and seedNow() / seedToday() when seeding datetime columns.
 *
 * Call order follows config/modules.php paths.module_order (FK-safe),
 * with TenantAdmin interleaved after Tenant branches. All leaf seeders
 * live under Database\Seeders\* (not Modules\*\Database\Seeders\* calls).
 */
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
            // ---- Layer 0: no DB dependencies ----
            CoreConfigSeeder::class,
            CurrencySeeder::class,
            CountrySeeder::class,
            StateSeeder::class,
            CitySeeder::class,
            ColorSeeder::class,
            TagSeeder::class,
            RoleSeeder::class,

            // ---- Layer 1: Area/Currency ----
            TenantSeeder::class,
            TenantBranchSeeder::class,
            PlatformSettingSeeder::class,

            // ---- Layer 2: Admin/Tenant ----
            NotificationSeeder::class,
            AdminSeeder::class,
            TenantAdminRoleSeeder::class,
            TenantAdminSeeder::class,
            UserSeeder::class,

            // ---- Layer 3: foundation-adjacent ----
            VendorSeeder::class,
            TenantVendorSeeder::class,
            VendorAddressSeeder::class,
            VendorPayoutAccountSeeder::class,
            VendorAdminRoleSeeder::class,
            VendorAdminSeeder::class,

            // ---- Layer 4: catalog & content ----
            CategorySeeder::class,
            BrandSeeder::class,
            CmsSeeder::class,
            FaqCategorySeeder::class,
            FaqSeeder::class,
            SeoSeeder::class,

            // ---- Layer 5–6: product + pricing ----
            ProductSeeder::class,
            PricingSeeder::class,
            SearchSeeder::class,

            // ---- Layer 7: promotions & storefront ----
            BannerSeeder::class,
            FlashSaleSeeder::class,
            PromotionSeeder::class,
            StorefrontSeeder::class,
            ReviewSeeder::class,
            WishlistSeeder::class,
            CouponSeeder::class,

            // ---- Layer 8: operations ----
            InventorySeeder::class,
            ShippingSeeder::class,
            TaxSeeder::class,
            CommissionSeeder::class,

            // ---- Layer 9: cart & loyalty ----
            CartSeeder::class,
            LoyaltySeeder::class,

            // ---- Layer 10: order lifecycle ----
            // Wallet intentionally omitted (no monetary seed / lazy-create).
            OrderSeeder::class,
            OrderReturnSeeder::class,

            // ---- Layer 11: post-order / fulfillment ----
            PaymentSeeder::class,
            RefundSeeder::class,
            InvoiceSeeder::class,
            SettlementPayoutSeeder::class,
            ShippingProviderSeeder::class,
            GiftCardSeeder::class,
            PriceListSeeder::class,
            SupportTicketSeeder::class,
            WebhookSeeder::class,

            // ---- Layer 12: analytics & aggregates ----
            ReportsSeeder::class,
            DashboardSeeder::class,
            AuditLogSeeder::class,
            RecommendationEngineSeeder::class,
        ]);
    }
}
