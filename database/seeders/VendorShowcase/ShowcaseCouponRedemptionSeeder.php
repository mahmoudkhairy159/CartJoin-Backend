<?php

declare(strict_types=1);

namespace Database\Seeders\VendorShowcase;

use Illuminate\Database\Seeder;
use Modules\Cart\App\Models\Cart;
use Modules\Core\Database\Seeders\Concerns\ReportsSeederStatistics;
use Modules\Core\Database\Seeders\Concerns\SeedsWithUtcTimestamps;
use Modules\Coupon\App\Models\Coupon;
use Modules\Coupon\App\Models\CouponRedemption;
use Modules\Order\App\Enums\OrderStatusCode;
use Modules\Order\App\Models\Order;
use Modules\Tenant\App\Models\Tenant;

/**
 * A standalone coupon redemption for the showcase customer.
 *
 * None of the 5 `ShowcaseOrderSeeder` orders used a coupon
 * (`coupon_id`/`coupon_discount` are committed as null/0.00 on every one of
 * them), so retroactively attaching a redemption to any of those orders
 * would make the order's own totals inconsistent with the redemption row.
 * `coupon_redemptions.order_id` is nullable and explicitly documented as
 * exempt from the (coupon_id, order_id) uniqueness rule ("NULL order_id
 * rows (carts without orders) stay exempt"), so a cart-level ("pending")
 * redemption is the only shape that's both realistic and non-conflicting.
 *
 * If `ShowcaseCartSeeder` has already run, this also applies the coupon to
 * the showcase customer's cart so the two rows agree on the discount
 * amount; if it hasn't run yet, the redemption is still seeded standalone
 * and will simply not be reflected on the cart until it exists.
 */
class ShowcaseCouponRedemptionSeeder extends Seeder
{
    use ReportsSeederStatistics;
    use SeedsWithUtcTimestamps;

    /** Reuses one of CouponSeeder's tenant-wide coupons — no vendor scoping exists on `coupons`. */
    private const COUPON_CODE = 'WELCOME10';

    public function run(): void
    {
        $tenant = Tenant::query()->where('code', ShowcaseCatalogSeeder::TENANT_CODE)->first();

        if (! $tenant) {
            $this->command?->warn('ShowcaseCouponRedemptionSeeder: anchor tenant not found.');

            return;
        }

        $pendingOrder = Order::withoutGlobalScopes()
            ->where('tenant_id', $tenant->id)
            ->where('order_number', 'like', 'SHOWCASE-%')
            ->where('status', OrderStatusCode::PENDING->value)
            ->orderBy('id')
            ->first();

        if ($pendingOrder === null || $pendingOrder->user_id === null) {
            $this->command?->warn('ShowcaseCouponRedemptionSeeder: run ShowcaseOrderSeeder first (no showcase customer found).');

            return;
        }

        $coupon = Coupon::withoutGlobalScopes()
            ->where('tenant_id', $tenant->id)
            ->where('code', self::COUPON_CODE)
            ->first();

        if ($coupon === null) {
            $this->command?->warn('ShowcaseCouponRedemptionSeeder: run CouponSeeder first (WELCOME10 not found for TEN001).');

            return;
        }

        $userId = $pendingOrder->user_id;

        $cart = Cart::withoutGlobalScopes()
            ->where('tenant_id', $tenant->id)
            ->where('user_id', $userId)
            ->first();

        $discount = $cart !== null
            ? $this->percentageDiscount((string) $cart->subtotal, (string) $coupon->value, (string) $coupon->max_discount_amount)
            : '44.40'; // 10% of the showcase cart's known 444.00 subtotal, capped at 50.00 — matches ShowcaseCartSeeder even if it hasn't run yet.

        $redemption = CouponRedemption::withoutGlobalScopes()->updateOrCreate(
            [
                'coupon_id' => $coupon->id,
                'order_id' => null,
                'tenant_id' => $tenant->id,
                'user_id' => $userId,
            ],
            [
                'discount_amount' => $discount,
                'status' => 'pending',
                'confirmed_at' => null,
                'released_at' => null,
            ]
        );

        if ($cart !== null) {
            $cart->forceFill([
                'coupon_id' => $coupon->id,
                'coupon_code' => $coupon->code,
                'coupon_discount' => $discount,
                'discount_total' => $discount,
                'grand_total' => $this->nonNegative(bcsub((string) $cart->subtotal, $discount, 2)),
            ])->save();
        }

        $this->seedStatistics('ShowcaseCouponRedemptionSeeder', [
            'Tenant' => $tenant->code,
            'Coupon' => $coupon->code,
            'Customer user_id' => $userId,
            'Redemption id' => $redemption->id,
            'Redemption created' => $redemption->wasRecentlyCreated ? 'yes' : 'no (updated)',
            'Cart updated' => $cart !== null ? 'yes' : 'no (cart not seeded yet)',
        ]);
    }

    private function percentageDiscount(string $subtotal, string $percentValue, ?string $cap): string
    {
        $discount = bcmul($subtotal, bcdiv($percentValue, '100', 4), 2);

        if ($cap !== null && bccomp($discount, $cap, 2) > 0) {
            return $cap;
        }

        return $discount;
    }

    private function nonNegative(string $value): string
    {
        return bccomp($value, '0.00', 2) < 0 ? '0.00' : $value;
    }
}
