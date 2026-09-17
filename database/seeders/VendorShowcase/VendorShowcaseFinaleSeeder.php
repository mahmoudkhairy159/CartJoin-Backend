<?php

declare(strict_types=1);

namespace Database\Seeders\VendorShowcase;

use Illuminate\Database\Seeder;

/**
 * The LATE half of the vendor showcase scenario — see `VendorShowcaseSeeder`
 * for the early half (catalog + orders) and why the split exists.
 *
 * Runs last in `database/seeders/DatabaseSeeder.php`, after every generic
 * seeder (including `RefundSeeder`/`CreditNoteSeeder`, which by then have
 * already processed the showcase orders seeded earlier). Each seeder here
 * fills a gap the generic seeders leave for a vendor-owned order: commission
 * and settlement (nothing generic computes these at all), a vendor shipment
 * (`ShipmentSeeder` explicitly excludes vendor-owned orders), a verified
 * review/Q&A, and the broader customer-engagement tables (cart, wishlist,
 * coupon, gift card, loyalty, wallet, price list, recommendations, support
 * ticket) that today have zero or near-zero seeded rows for any tenant.
 */
class VendorShowcaseFinaleSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            // Commission before Settlement — settlement lines are built
            // directly from the order_item_commissions/commission_adjustments
            // rows the commission layer creates.
            ShowcaseCommissionSeeder::class,
            ShowcaseSettlementSeeder::class,

            // Fulfillment / post-purchase — independent of each other and of
            // the finance layer above, each keyed off a different showcase
            // order.
            ShowcaseShipmentSeeder::class,
            ShowcaseReturnSeeder::class,
            ShowcaseReviewSeeder::class,

            // Customer engagement — ShowcaseCartSeeder before
            // ShowcaseCouponRedemptionSeeder, since the latter applies its
            // coupon to the cart the former creates. The rest are mutually
            // independent.
            ShowcaseCartSeeder::class,
            ShowcaseCouponRedemptionSeeder::class,
            ShowcaseWishlistSeeder::class,
            ShowcaseGiftCardSeeder::class,
            ShowcaseLoyaltySeeder::class,
            ShowcaseWalletSeeder::class,
            ShowcasePriceListSeeder::class,
            ShowcaseRecommendationSeeder::class,
            ShowcaseSupportTicketSeeder::class,
            ShowcaseVendorAdminSeeder::class,
        ]);
    }
}
