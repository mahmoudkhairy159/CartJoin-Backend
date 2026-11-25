<?php

declare(strict_types=1);

namespace Database\Seeders;

use Database\Seeders\VendorShowcase\VendorShowcaseFinaleSeeder;
use Database\Seeders\VendorShowcase\VendorShowcaseSeeder;
use Illuminate\Database\Seeder;
use Modules\Admin\Database\Seeders\AdminSeeder;
use Modules\Admin\Database\Seeders\RoleSeeder;
use Modules\Area\Database\Seeders\CitySeeder;
use Modules\Area\Database\Seeders\CountrySeeder;
use Modules\Area\Database\Seeders\StateSeeder;
use Modules\AuditLog\Database\Seeders\AuditLogSeeder;
use Modules\Banner\Database\Seeders\BannerSeeder;
use Modules\Brand\Database\Seeders\BrandSeeder;
use Modules\Cart\Database\Seeders\CartSeeder;
use Modules\Category\Database\Seeders\CategorySeeder;
use Modules\Cms\Database\Seeders\CmsSeeder;
use Modules\Commission\Database\Seeders\CommissionSeeder;
use Modules\Core\Database\Seeders\ColorSeeder;
use Modules\Core\Database\Seeders\CoreConfigSeeder;
use Modules\Core\Database\Seeders\DemoAccountsSeeder;
use Modules\Core\Database\Seeders\TagSeeder;
use Modules\Coupon\Database\Seeders\CouponSeeder;
use Modules\Currency\Database\Seeders\CurrencySeeder;
use Modules\Dashboard\Database\Seeders\DashboardSeeder;
use Modules\Faqs\Database\Seeders\FaqCategorySeeder;
use Modules\Faqs\Database\Seeders\FaqSeeder;
use Modules\FlashSale\Database\Seeders\FlashSaleSeeder;
use Modules\GiftCard\Database\Seeders\GiftCardSeeder;
use Modules\Inventory\Database\Seeders\InventorySeeder;
use Modules\Invoice\Database\Seeders\CreditNoteSeeder;
use Modules\Invoice\Database\Seeders\InvoiceSeeder;
use Modules\Invoice\Database\Seeders\InvoiceSettingSeeder;
use Modules\Loyalty\Database\Seeders\LoyaltySeeder;
use Modules\Notification\Database\Seeders\NotificationSeeder;
use Modules\Order\Database\Seeders\OrderSeeder;
use Modules\OrderReturn\Database\Seeders\OrderReturnSeeder;
use Modules\Payment\Database\Seeders\PaymentGatewaySeeder;
use Modules\Payment\Database\Seeders\PaymentSeeder;
use Modules\PriceList\Database\Seeders\PriceListSeeder;
use Modules\Pricing\Database\Seeders\PricingSeeder;
use Modules\Product\Database\Seeders\ProductSeeder;
use Modules\Product\Database\Seeders\AttributeCatalogSeeder;
use Modules\Promotion\Database\Seeders\PromotionSeeder;
use Modules\RecommendationEngine\Database\Seeders\RecommendationEngineSeeder;
use Modules\Refund\Database\Seeders\RefundSeeder;
use Modules\Reports\Database\Seeders\ReportsSeeder;
use Modules\Review\Database\Seeders\ReviewSeeder;
use Modules\Search\Database\Seeders\SearchSeeder;
use Modules\Seo\Database\Seeders\SeoSeeder;
use Modules\Settings\Database\Seeders\PlatformSettingSeeder;
use Modules\SettlementPayout\Database\Seeders\SettlementPayoutSeeder;
use Modules\Shipping\Database\Seeders\ShipmentSeeder;
use Modules\Shipping\Database\Seeders\ShippingSeeder;
use Modules\ShippingProvider\Database\Seeders\ShippingProviderSeeder;
use Modules\Storefront\Database\Seeders\StorefrontContentSeeder;
use Modules\Storefront\Database\Seeders\StorefrontSeeder;
use Modules\Subscription\Database\Seeders\SubscriptionPlanSeeder;
use Modules\SupportTicket\Database\Seeders\SupportTicketSeeder;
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
use Modules\Webhook\Database\Seeders\WebhookSeeder;
use Modules\Wishlist\Database\Seeders\WishlistSeeder;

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
            CoreConfigSeeder::class,
            CurrencySeeder::class,
            SubscriptionPlanSeeder::class,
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
            InvoiceSettingSeeder::class,
            PaymentGatewaySeeder::class,

            // ---- Layer 2: Admin/Tenant ----
            NotificationSeeder::class,
            AdminSeeder::class,
            TenantAdminRoleSeeder::class,
            TenantAdminSeeder::class,

            // ---- Layer 3: foundation-adjacent ----
            VendorSeeder::class,
            TenantVendorSeeder::class,
            VendorAddressSeeder::class,
            VendorPayoutAccountSeeder::class,
            VendorAdminRoleSeeder::class,
            VendorAdminSeeder::class,

            // Put the demo customer among the first accounts so the existing
            // cart, wishlist and order fixtures include it on a fresh database.
            DemoAccountsSeeder::class,
            UserSeeder::class,

            // ---- Layer 4: catalog & content ----
            CategorySeeder::class,
            BrandSeeder::class,
            CmsSeeder::class,
            FaqCategorySeeder::class,
            FaqSeeder::class,
            SeoSeeder::class,

            // ---- Layer 5–6: product + pricing ----
            AttributeCatalogSeeder::class,
            ProductSeeder::class,
            PricingSeeder::class,
            SearchSeeder::class,

            // ---- Layer 7: promotions & storefront ----
            FlashSaleSeeder::class,
            PromotionSeeder::class,
            // Banners link to and share dates with the flash sales and promotions above.
            BannerSeeder::class,
            StorefrontSeeder::class,
            StorefrontContentSeeder::class,
            ReviewSeeder::class,
            WishlistSeeder::class,
            CouponSeeder::class,

            // ---- Layer 8: operations ----
            InventorySeeder::class,
            ShippingSeeder::class,
            ShippingProviderSeeder::class,
            TaxSeeder::class,
            CommissionSeeder::class,

            // ---- Layer 9: cart & loyalty ----
            CartSeeder::class,
            LoyaltySeeder::class,
            GiftCardSeeder::class,

            // ---- Layer 10: order lifecycle ----
            // Wallet intentionally omitted (no monetary seed / lazy-create).
            OrderSeeder::class,

            // Vendor showcase orders (early half) — positioned here,
            // deliberately BEFORE InvoiceSeeder/PaymentSeeder/RefundSeeder/
            // CreditNoteSeeder below, so those generic seeders' broad,
            // cross-tenant queries pick these vendor-owned orders up the
            // exact same way they do every native order. See
            // VendorShowcaseSeeder's own doc comment for why.
            VendorShowcaseSeeder::class,

            InvoiceSeeder::class,

            // ---- Layer 11: post-order / fulfillment ----
            PaymentSeeder::class,
            ShipmentSeeder::class,
            OrderReturnSeeder::class,
            RefundSeeder::class,
            CreditNoteSeeder::class,
            SettlementPayoutSeeder::class,
            PriceListSeeder::class,
            SupportTicketSeeder::class,
            WebhookSeeder::class,

            // ---- Layer 12: analytics & aggregates ----
            ReportsSeeder::class,
            DashboardSeeder::class,
            AuditLogSeeder::class,
            RecommendationEngineSeeder::class,

            // ---- Layer 13: vendor showcase finale (commission, settlement,
            // vendor shipment, reviews, engagement — everything downstream
            // of the orders/payments/refunds seeded above) ----
            VendorShowcaseFinaleSeeder::class,
        ]);
    }
}
