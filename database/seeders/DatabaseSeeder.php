<?php

declare(strict_types=1);

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * Application seeders must store all datetime values in UTC so that
 * exports and API responses (which convert to the requester's timezone)
 * display correctly. Module seeders use
 * Modules\Core\Database\Seeders\Concerns\SeedsWithUtcTimestamps
 * and seedNow() / seedToday() when seeding datetime columns.
 *
 * Call order follows config/modules.php paths.module_order (FK-safe), with
 * TenantAdmin interleaved after Tenant branches. Every leaf seeder lives in
 * its owning module; this class is the only application-level orchestrator.
 */
class DatabaseSeeder extends Seeder
{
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
            \Modules\Core\Database\Seeders\CoreConfigSeeder::class,
            \Modules\Currency\Database\Seeders\CurrencySeeder::class,
            \Modules\Area\Database\Seeders\CountrySeeder::class,
            \Modules\Area\Database\Seeders\StateSeeder::class,
            \Modules\Area\Database\Seeders\CitySeeder::class,
            \Modules\Core\Database\Seeders\ColorSeeder::class,
            \Modules\Core\Database\Seeders\TagSeeder::class,
            \Modules\Admin\Database\Seeders\RoleSeeder::class,

            // ---- Layer 1: Area/Currency ----
            \Modules\Tenant\Database\Seeders\TenantSeeder::class,
            \Modules\Tenant\Database\Seeders\TenantBranchSeeder::class,
            \Modules\Settings\Database\Seeders\PlatformSettingSeeder::class,

            // ---- Layer 2: Admin/Tenant ----
            \Modules\Notification\Database\Seeders\NotificationSeeder::class,
            \Modules\Admin\Database\Seeders\AdminSeeder::class,
            \Modules\TenantAdmin\Database\Seeders\TenantAdminRoleSeeder::class,
            \Modules\TenantAdmin\Database\Seeders\TenantAdminSeeder::class,
            \Modules\User\Database\Seeders\UserSeeder::class,

            // ---- Layer 3: foundation-adjacent ----
            \Modules\Vendor\Database\Seeders\VendorSeeder::class,
            \Modules\Vendor\Database\Seeders\TenantVendorSeeder::class,
            \Modules\Vendor\Database\Seeders\VendorAddressSeeder::class,
            \Modules\Vendor\Database\Seeders\VendorPayoutAccountSeeder::class,
            \Modules\VendorAdmin\Database\Seeders\VendorAdminRoleSeeder::class,
            \Modules\VendorAdmin\Database\Seeders\VendorAdminSeeder::class,

            // ---- Layer 4: catalog & content ----
            \Modules\Category\Database\Seeders\CategorySeeder::class,
            \Modules\Brand\Database\Seeders\BrandSeeder::class,
            \Modules\Cms\Database\Seeders\CmsSeeder::class,
            \Modules\Faqs\Database\Seeders\FaqCategorySeeder::class,
            \Modules\Faqs\Database\Seeders\FaqSeeder::class,
            \Modules\Seo\Database\Seeders\SeoSeeder::class,

            // ---- Layer 5–6: product + pricing ----
            \Modules\Product\Database\Seeders\ProductSeeder::class,
            \Modules\Pricing\Database\Seeders\PricingSeeder::class,
            \Modules\Search\Database\Seeders\SearchSeeder::class,

            // ---- Layer 7: promotions & storefront ----
            \Modules\Banner\Database\Seeders\BannerSeeder::class,
            \Modules\FlashSale\Database\Seeders\FlashSaleSeeder::class,
            \Modules\Promotion\Database\Seeders\PromotionSeeder::class,
            \Modules\Storefront\Database\Seeders\StorefrontSeeder::class,
            \Modules\Review\Database\Seeders\ReviewSeeder::class,
            \Modules\Wishlist\Database\Seeders\WishlistSeeder::class,
            \Modules\Coupon\Database\Seeders\CouponSeeder::class,

            // ---- Layer 8: operations ----
            \Modules\Inventory\Database\Seeders\InventorySeeder::class,
            \Modules\Shipping\Database\Seeders\ShippingSeeder::class,
            \Modules\Tax\Database\Seeders\TaxSeeder::class,
            \Modules\Commission\Database\Seeders\CommissionSeeder::class,

            // ---- Layer 9: cart & loyalty ----
            \Modules\Cart\Database\Seeders\CartSeeder::class,
            \Modules\Loyalty\Database\Seeders\LoyaltySeeder::class,

            // ---- Layer 10: order lifecycle ----
            // Wallet intentionally omitted (no monetary seed / lazy-create).
            \Modules\Order\Database\Seeders\OrderSeeder::class,
            \Modules\OrderReturn\Database\Seeders\OrderReturnSeeder::class,

            // ---- Layer 11: post-order / fulfillment ----
            \Modules\Payment\Database\Seeders\PaymentSeeder::class,
            \Modules\Refund\Database\Seeders\RefundSeeder::class,
            \Modules\Invoice\Database\Seeders\InvoiceDatabaseSeeder::class,
            \Modules\SettlementPayout\Database\Seeders\SettlementPayoutSeeder::class,
            \Modules\ShippingProvider\Database\Seeders\ShippingProviderSeeder::class,
            \Modules\GiftCard\Database\Seeders\GiftCardSeeder::class,
            \Modules\PriceList\Database\Seeders\PriceListSeeder::class,
            \Modules\SupportTicket\Database\Seeders\SupportTicketSeeder::class,
            \Modules\Webhook\Database\Seeders\WebhookSeeder::class,

            // ---- Layer 12: analytics & aggregates ----
            \Modules\Reports\Database\Seeders\ReportsSeeder::class,
            \Modules\Dashboard\Database\Seeders\DashboardSeeder::class,
            \Modules\AuditLog\Database\Seeders\AuditLogSeeder::class,
            \Modules\RecommendationEngine\Database\Seeders\RecommendationEngineSeeder::class,
        ]);
    }
}
