<?php

declare(strict_types=1);

namespace Database\Seeders\VendorShowcase;

use Illuminate\Database\Seeder;
use Modules\Core\Database\Seeders\Concerns\ReportsSeederStatistics;
use Modules\Core\Database\Seeders\Concerns\SeedsWithUtcTimestamps;
use Modules\Order\App\Enums\OrderStatusCode;
use Modules\Order\App\Models\Order;
use Modules\Order\App\Models\OrderItem;
use Modules\Product\App\Models\Product;
use Modules\Product\App\Models\ProductVariant;
use Modules\Tenant\App\Models\Tenant;
use Modules\Vendor\App\Models\Vendor;
use Modules\Wishlist\App\Models\Wishlist;
use Modules\Wishlist\App\Models\WishlistItem;

/**
 * A wishlist for the showcase customer, anchored on the `delivered`
 * showcase order (someone who already received one item and has saved
 * one or two other showcase-vendor products for later).
 */
class ShowcaseWishlistSeeder extends Seeder
{
    use ReportsSeederStatistics;
    use SeedsWithUtcTimestamps;

    public function run(): void
    {
        $tenant = Tenant::query()->where('code', ShowcaseCatalogSeeder::TENANT_CODE)->first();
        $vendor = Vendor::withoutGlobalScopes()->where('slug', ShowcaseCatalogSeeder::VENDOR_SLUG)->first();

        if (! $tenant || ! $vendor) {
            $this->command?->warn('ShowcaseWishlistSeeder: anchor tenant/vendor not found.');

            return;
        }

        $deliveredOrder = Order::withoutGlobalScopes()
            ->where('tenant_id', $tenant->id)
            ->where('order_number', 'like', 'SHOWCASE-%')
            ->where('status', OrderStatusCode::DELIVERED->value)
            ->orderBy('id')
            ->first();

        if ($deliveredOrder === null || $deliveredOrder->user_id === null) {
            $this->command?->warn('ShowcaseWishlistSeeder: run ShowcaseOrderSeeder first (no delivered showcase order found).');

            return;
        }

        // Product ids already purchased on the delivered order, so the
        // wishlist only ever contains something the customer does NOT
        // already own — a realistic "bought one, still eyeing another" set.
        $purchasedProductIds = OrderItem::withoutGlobalScopes()
            ->where('order_id', $deliveredOrder->id)
            ->pluck('product_id');

        $variants = ProductVariant::withoutGlobalScopes()
            ->whereIn('product_id', Product::withoutGlobalScopes()
                ->where('tenant_id', $tenant->id)
                ->where('vendor_id', $vendor->id)
                ->where('sku', 'like', ShowcaseCatalogSeeder::SKU_PREFIX.'%')
                ->whereNotIn('id', $purchasedProductIds)
                ->orderBy('id')
                ->pluck('id'))
            ->orderBy('id')
            ->limit(2)
            ->pluck('id');

        if ($variants->isEmpty()) {
            $this->command?->warn('ShowcaseWishlistSeeder: no un-purchased showcase variants left to wishlist.');

            return;
        }

        $wishlist = Wishlist::withoutGlobalScopes()->firstOrCreate([
            'tenant_id' => $tenant->id,
            'user_id' => $deliveredOrder->user_id,
        ]);

        $itemsCreated = 0;
        $now = $this->seedNow();

        foreach ($variants as $variantId) {
            $item = WishlistItem::withoutGlobalScopes()->firstOrCreate(
                [
                    'wishlist_id' => $wishlist->id,
                    'variant_id' => $variantId,
                ],
                [
                    'tenant_id' => $tenant->id,
                    'added_at' => $now->copy()->subDays(3),
                ]
            );

            if ($item->wasRecentlyCreated) {
                $itemsCreated++;
            }
        }

        $this->seedStatistics('ShowcaseWishlistSeeder', [
            'Tenant' => $tenant->code,
            'Customer user_id' => $deliveredOrder->user_id,
            'Wishlist id' => $wishlist->id,
            'Wishlist items created' => $itemsCreated,
        ]);
    }
}
