<?php

declare(strict_types=1);

namespace Modules\Coupon\Tests\Feature;

use Modules\Cart\App\Models\Cart;
use Modules\Coupon\App\Contracts\CouponRedemptionServiceInterface;
use Modules\Coupon\App\Enums\CouponRedemptionStatus;
use Modules\Product\App\Enums\ProductStatus;
use Modules\Product\App\Models\Product;
use Modules\Product\App\Models\ProductVariant;

/**
 * REQ-042-004 / REQ-042-008 — pending → confirmed → released, and the
 * usage-count accounting that goes with each transition (quickstart.md
 * Scenario 5).
 */
class CouponRedemptionLifecycleTest extends CouponTestCase
{
    private function service(): CouponRedemptionServiceInterface
    {
        return $this->app->make(CouponRedemptionServiceInterface::class);
    }

    public function test_checkout_persistence_contracts_are_bound(): void
    {
        self::assertInstanceOf(\Modules\Coupon\App\Repositories\CouponRepository::class, app(\Modules\Coupon\App\Contracts\CouponRepositoryInterface::class));
        self::assertInstanceOf(\Modules\Coupon\App\Repositories\CouponBatchRepository::class, app(\Modules\Coupon\App\Contracts\CouponBatchRepositoryInterface::class));
        self::assertInstanceOf(\Modules\Coupon\App\Repositories\CouponRedemptionRepository::class, app(\Modules\Coupon\App\Contracts\CouponRedemptionRepositoryInterface::class));
    }

    public function test_stale_redemption_identity_cannot_release_a_different_coupons_usage_slot(): void
    {
        $tenantId = (int) $this->tenantA->id;
        $first = $this->makeCoupon($tenantId, ['code' => 'FIRST']);
        $other = $this->makeCoupon($tenantId, ['code' => 'OTHER']);
        $receipt = $this->service()->recordPending($first->id, $tenantId, $this->customerA->id, null, '2.00');
        $this->service()->recordPending($other->id, $tenantId, $this->customerA->id, null, '2.00');
        foreach (['confirm', 'release'] as $action) {
            foreach (['tenant_id' => $this->tenantB->id, 'coupon_id' => $other->id] as $field => $value) {
                $stale = clone $receipt;
                $stale->{$field} = $value;
                try {
                    $this->service()->{$action}($stale);
                    self::fail("Mismatched {$field} accepted while attempting {$action}.");
                } catch (\Illuminate\Database\Eloquent\ModelNotFoundException) {
                    self::assertSame(CouponRedemptionStatus::PENDING->value, $receipt->fresh()->status);
                    self::assertSame(1, (int) $first->fresh()->used_count);
                    self::assertSame(1, (int) $other->fresh()->used_count);
                }
            }
        }
    }

    public function test_placing_an_order_records_a_pending_redemption_and_increments_the_count(): void
    {
        $coupon = $this->makeCoupon($this->tenantA->id, ['code' => 'LIFE1', 'usage_limit_global' => 3]);

        $redemption = $this->service()->recordPending(
            $coupon->id,
            $this->tenantA->id,
            $this->customerA->id,
            null,
            '10.00',
        );

        $this->assertNotNull($redemption);
        $this->assertSame(CouponRedemptionStatus::PENDING->value, $redemption->status);
        $this->assertSame(1, (int) $coupon->refresh()->used_count);
    }

    public function test_confirming_a_redemption_keeps_the_usage_count_unchanged(): void
    {
        $coupon = $this->makeCoupon($this->tenantA->id, ['code' => 'LIFE2']);

        $redemption = $this->service()->recordPending(
            $coupon->id, $this->tenantA->id, $this->customerA->id, null, '10.00'
        );

        $confirmed = $this->service()->confirm($redemption);

        $this->assertSame(CouponRedemptionStatus::CONFIRMED->value, $confirmed->status);
        // The slot was claimed at `pending`; confirming must not double-count.
        $this->assertSame(1, (int) $coupon->refresh()->used_count);
    }

    public function test_releasing_a_redemption_reverts_the_usage_count(): void
    {
        $coupon = $this->makeCoupon($this->tenantA->id, ['code' => 'LIFE3']);

        $redemption = $this->service()->recordPending(
            $coupon->id, $this->tenantA->id, $this->customerA->id, null, '10.00'
        );

        $this->assertSame(1, (int) $coupon->refresh()->used_count);

        $released = $this->service()->release($redemption);

        $this->assertSame(CouponRedemptionStatus::RELEASED->value, $released->status);
        $this->assertSame(0, (int) $coupon->refresh()->used_count);
    }

    public function test_releasing_twice_does_not_give_back_two_slots(): void
    {
        $coupon = $this->makeCoupon($this->tenantA->id, ['code' => 'LIFE4']);

        $redemption = $this->service()->recordPending(
            $coupon->id, $this->tenantA->id, $this->customerA->id, null, '10.00'
        );

        $this->service()->release($redemption);
        $this->service()->release($redemption->refresh());

        $this->assertSame(0, (int) $coupon->refresh()->used_count);
    }

    /**
     * The cap check and the increment are one statement, so the coupon's
     * last remaining use cannot be handed out twice.
     */
    public function test_a_redemption_beyond_the_global_cap_is_refused(): void
    {
        $coupon = $this->makeCoupon($this->tenantA->id, [
            'code' => 'LASTONE',
            'usage_limit_global' => 1,
        ]);

        $first = $this->service()->recordPending(
            $coupon->id, $this->tenantA->id, $this->customerA->id, null, '10.00'
        );
        $second = $this->service()->recordPending(
            $coupon->id, $this->tenantA->id, $this->customerA->id, null, '10.00'
        );

        $this->assertNotNull($first);
        $this->assertNull($second, 'the second redemption must not be issued');
        $this->assertSame(1, (int) $coupon->refresh()->used_count);
    }

    /**
     * A released redemption frees the slot for someone else — the whole point
     * of the released state.
     */
    public function test_a_released_slot_can_be_claimed_again(): void
    {
        $coupon = $this->makeCoupon($this->tenantA->id, [
            'code' => 'REUSE',
            'usage_limit_global' => 1,
        ]);

        $first = $this->service()->recordPending(
            $coupon->id, $this->tenantA->id, $this->customerA->id, null, '10.00'
        );
        $this->service()->release($first);

        $second = $this->service()->recordPending(
            $coupon->id, $this->tenantA->id, $this->customerA->id, null, '10.00'
        );

        $this->assertNotNull($second);
        $this->assertSame(1, (int) $coupon->refresh()->used_count);
    }

    // ─── Storefront apply endpoint ───────────────────────────────────────

    public function test_the_apply_endpoint_returns_an_eligible_verdict(): void
    {
        $this->makeCoupon($this->tenantA->id, ['code' => 'APPLYOK', 'value' => '10.00']);
        $product = Product::factory()->create(['tenant_id' => $this->tenantA->id, 'status' => ProductStatus::ACTIVE]);
        $variant = ProductVariant::factory()->create([
            'product_id' => $product->id, 'tenant_id' => $this->tenantA->id, 'price' => '100.00', 'is_active' => 1,
        ]);
        $cart = Cart::create(['tenant_id' => $this->tenantA->id, 'user_id' => $this->customerA->id, 'currency_id' => 1]);
        $cart->items()->create(['tenant_id' => $cart->tenant_id, 'variant_id' => $variant->id, 'quantity' => 1, 'unit_price' => '100.00', 'line_total' => '100.00']);

        $this->actingAs($this->customerA, 'user-api')
            ->withHeader('X-Tenant-ID', (string) $this->tenantA->id)
            ->postJson('/api/user/v1/coupons/apply', [
                'code' => 'APPLYOK',
                'subtotal' => 9999,
            ])
            ->assertOk()
            ->assertJsonPath('data.eligible', true)
            ->assertJsonPath('data.discount_amount', '10.00');
        $this->assertNull($cart->fresh()->coupon_code);

        $this->postJson('/api/user/v1/cart/coupon', ['code' => 'applyok'])
            ->assertOk()
            ->assertJsonPath('data.coupon_discount', '10.00')
            ->assertJsonPath('data.grand_total', '90.00');

        $this->makeCoupon($this->tenantA->id, ['code' => 'LARGE', 'min_order_amount' => '200.00']);
        $this->postJson('/api/user/v1/cart/coupon', ['code' => 'LARGE'])
            ->assertUnprocessable()
            ->assertJsonPath('errors.reason_code', 'below_minimum_order');
        $this->assertSame('APPLYOK', $cart->fresh()->coupon_code);
    }

    public function test_the_apply_endpoint_returns_the_specific_rejection_reason(): void
    {
        $this->makeCoupon($this->tenantA->id, [
            'code' => 'APPLYOLD',
            'ends_at' => now()->subDay(),
        ]);

        $this->actingAs($this->customerA, 'user-api')
            ->withHeader('X-Tenant-ID', (string) $this->tenantA->id)
            ->postJson('/api/user/v1/coupons/apply', [
                'code' => 'APPLYOLD',
                'subtotal' => 100,
            ])
            ->assertOk()
            ->assertJsonPath('data.eligible', false)
            ->assertJsonPath('data.reason_code', 'expired');
    }

    /**
     * The customer's tenant comes from the guard, so a code belonging to
     * another tenant is simply unknown.
     */
    public function test_the_apply_endpoint_cannot_reach_another_tenants_coupon(): void
    {
        $this->makeCoupon($this->tenantB->id, ['code' => 'OTHERTENANT']);

        $this->actingAs($this->customerA, 'user-api')
            ->withHeader('X-Tenant-ID', (string) $this->tenantA->id)
            ->postJson('/api/user/v1/coupons/apply', [
                'code' => 'OTHERTENANT',
                'subtotal' => 100,
            ])
            ->assertOk()
            ->assertJsonPath('data.reason_code', 'not_found');
    }

    public function test_the_apply_endpoint_requires_authentication(): void
    {
        $this->postJson('/api/user/v1/coupons/apply', ['code' => 'X', 'subtotal' => 10])
            ->assertUnauthorized();
    }
}
