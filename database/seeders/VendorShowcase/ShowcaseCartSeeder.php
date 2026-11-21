<?php

declare(strict_types=1);

namespace Database\Seeders\VendorShowcase;

use Illuminate\Database\Seeder;
use Modules\Cart\App\Models\Cart;
use Modules\Cart\App\Models\CartItem;
use Modules\Core\Database\Seeders\Concerns\ReportsSeederStatistics;
use Modules\Core\Database\Seeders\Concerns\SeedsWithUtcTimestamps;
use Modules\Order\App\Enums\OrderStatusCode;
use Modules\Order\App\Models\Order;
use Modules\Product\App\Models\Product;
use Modules\Product\App\Models\ProductVariant;
use Modules\Tenant\App\Models\Tenant;
use Modules\Tenant\App\Models\TenantSetting;
use Modules\Vendor\App\Models\Vendor;

/**
 * An in-progress cart for the showcase scenario: the customer attached to
 * the still-`pending` showcase order (see `ShowcaseOrderSeeder`) also has
 * an active cart with a couple of showcase-vendor items, which is a
 * realistic "mid-checkout" shape (one order already placed and awaiting
 * payment, another basket still being built).
 */
class ShowcaseCartSeeder extends Seeder
{
    use ReportsSeederStatistics;
    use SeedsWithUtcTimestamps;

    public function run(): void
    {
        $tenant = Tenant::query()->where('code', ShowcaseCatalogSeeder::TENANT_CODE)->first();
        $vendor = Vendor::withoutGlobalScopes()->where('slug', ShowcaseCatalogSeeder::VENDOR_SLUG)->first();

        if (! $tenant || ! $vendor) {
            $this->command?->warn('ShowcaseCartSeeder: anchor tenant/vendor not found.');

            return;
        }

        $pendingOrder = Order::withoutGlobalScopes()
            ->where('tenant_id', $tenant->id)
            ->where('order_number', 'like', 'SHOWCASE-%')
            ->where('status', OrderStatusCode::PENDING->value)
            ->orderBy('id')
            ->first();

        if ($pendingOrder === null || $pendingOrder->user_id === null) {
            $this->command?->warn('ShowcaseCartSeeder: run ShowcaseOrderSeeder first (no pending showcase order found).');

            return;
        }

        $currencyId = TenantSetting::withoutGlobalScopes()->where('tenant_id', $tenant->id)->value('currency_id');

        $variants = ProductVariant::withoutGlobalScopes()
            ->whereIn('product_id', Product::withoutGlobalScopes()
                ->where('tenant_id', $tenant->id)
                ->where('vendor_id', $vendor->id)
                ->where('sku', 'like', ShowcaseCatalogSeeder::SKU_PREFIX.'%')
                ->orderBy('id')
                ->pluck('id'))
            ->orderBy('id')
            ->limit(2)
            ->get(['id', 'price']);

        if ($variants->isEmpty() || $currencyId === null) {
            $this->command?->warn('ShowcaseCartSeeder: run ShowcaseCatalogSeeder/TenantSetting seeders first.');

            return;
        }

        $now = $this->seedNow();

        $cart = Cart::withoutGlobalScopes()->updateOrCreate(
            [
                'tenant_id' => $tenant->id,
                'user_id' => $pendingOrder->user_id,
            ],
            [
                'currency_id' => $currencyId,
                'coupon_id' => null,
                'coupon_code' => null,
                'coupon_discount' => '0.00',
                'expires_at' => $now->copy()->addDays(14),
            ]
        );

        $itemsCreated = 0;
        $subtotal = '0.00';

        foreach ($variants as $variant) {
            $unit = (string) $variant->price;
            $lineTotal = bcmul($unit, '1', 2);

            $item = CartItem::withoutGlobalScopes()->updateOrCreate(
                [
                    'cart_id' => $cart->id,
                    'variant_id' => $variant->id,
                ],
                [
                    'tenant_id' => $tenant->id,
                    'quantity' => 1,
                    'unit_price' => $unit,
                    'unit_discount' => '0.00',
                    'tax_amount' => '0.00',
                    'line_total' => $lineTotal,
                ]
            );

            if ($item->wasRecentlyCreated) {
                $itemsCreated++;
            }

            $subtotal = bcadd($subtotal, $lineTotal, 2);
        }

        $cart->forceFill([
            'subtotal' => $subtotal,
            'discount_total' => '0.00',
            'tax_total' => '0.00',
            'shipping_total' => '0.00',
            'grand_total' => $subtotal,
        ])->save();

        $this->seedStatistics('ShowcaseCartSeeder', [
            'Tenant' => $tenant->code,
            'Customer user_id' => $pendingOrder->user_id,
            'Cart id' => $cart->id,
            'Cart items created' => $itemsCreated,
            'Cart grand_total' => $cart->grand_total,
        ]);
    }
}
