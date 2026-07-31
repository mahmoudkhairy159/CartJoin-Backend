<?php

declare(strict_types=1);

namespace Modules\Coupon\Tests\Feature;

use Illuminate\Support\Facades\DB;
use Modules\Coupon\App\Contracts\CouponPriceResolverInterface;
use Modules\Coupon\App\DTOs\CouponCartContext;
use Modules\Coupon\App\Enums\CouponRedemptionStatus;
use Modules\Coupon\App\Enums\CouponRejectionReason;
use Modules\Coupon\App\Models\CouponRedemption;

/**
 * REQ-042-002 / REQ-042-008 — every rejection reason, individually.
 *
 * The resolver is the single call CouponStage and Cart rely on, so each
 * refusal must be reachable and must carry its own reason code (spec 042
 * Clarifications: never a generic "not applicable").
 */
class CouponResolverEligibilityTest extends CouponTestCase
{
    private function resolver(): CouponPriceResolverInterface
    {
        return $this->app->make(CouponPriceResolverInterface::class);
    }

    private function context(array $overrides = []): CouponCartContext
    {
        return new CouponCartContext(
            tenantId: $overrides['tenantId'] ?? $this->tenantA->id,
            userId: $overrides['userId'] ?? $this->customerA->id,
            subtotal: $overrides['subtotal'] ?? '100.00',
            shippingTotal: $overrides['shippingTotal'] ?? '0.00',
            productIds: $overrides['productIds'] ?? [],
            categoryIds: $overrides['categoryIds'] ?? [],
            hasExistingDiscount: $overrides['hasExistingDiscount'] ?? false,
            evaluatedAt: now(),
        );
    }

    public function test_an_eligible_coupon_resolves_with_a_discount(): void
    {
        $coupon = $this->makeCoupon($this->tenantA->id, ['code' => 'OK10', 'value' => '10.00']);

        $result = $this->resolver()->resolveForCart('OK10', $this->context());

        $this->assertTrue($result->eligible);
        $this->assertNull($result->reason);
        $this->assertSame('10.00', $result->discountAmount);
        $this->assertSame($coupon->id, $result->couponId);
    }

    public function test_an_unknown_code_is_not_found(): void
    {
        $result = $this->resolver()->resolveForCart('NOPE', $this->context());

        $this->assertFalse($result->eligible);
        $this->assertSame(CouponRejectionReason::NOT_FOUND, $result->reason);
    }

    /**
     * Tenant isolation: a code valid in tenant A is invisible in tenant B,
     * even though the row exists (REQ-042 Tenant Isolation Rules).
     */
    public function test_a_coupon_from_another_tenant_is_not_found(): void
    {
        $this->makeCoupon($this->tenantA->id, ['code' => 'TENANTA']);

        $result = $this->resolver()->resolveForCart('TENANTA', $this->context([
            'tenantId' => $this->tenantB->id,
        ]));

        $this->assertSame(CouponRejectionReason::NOT_FOUND, $result->reason);
    }

    public function test_an_inactive_coupon_is_rejected(): void
    {
        $this->makeCoupon($this->tenantA->id, ['code' => 'OFF', 'is_active' => 0]);

        $result = $this->resolver()->resolveForCart('OFF', $this->context());

        $this->assertSame(CouponRejectionReason::INACTIVE, $result->reason);
    }

    public function test_a_coupon_whose_window_has_not_opened_is_not_started(): void
    {
        $this->makeCoupon($this->tenantA->id, [
            'code' => 'FUTURE',
            'starts_at' => now()->addDay(),
        ]);

        $result = $this->resolver()->resolveForCart('FUTURE', $this->context());

        $this->assertSame(CouponRejectionReason::NOT_STARTED, $result->reason);
    }

    public function test_a_coupon_past_its_window_is_expired(): void
    {
        $this->makeCoupon($this->tenantA->id, [
            'code' => 'PAST',
            'starts_at' => now()->subDays(2),
            'ends_at' => now()->subDay(),
        ]);

        $result = $this->resolver()->resolveForCart('PAST', $this->context());

        $this->assertSame(CouponRejectionReason::EXPIRED, $result->reason);
    }

    public function test_a_coupon_at_its_global_cap_is_rejected(): void
    {
        $this->makeCoupon($this->tenantA->id, [
            'code' => 'CAPPED',
            'usage_limit_global' => 5,
            'used_count' => 5,
        ]);

        $result = $this->resolver()->resolveForCart('CAPPED', $this->context());

        $this->assertSame(CouponRejectionReason::USAGE_LIMIT_REACHED, $result->reason);
    }

    public function test_a_coupon_at_the_users_personal_cap_is_rejected(): void
    {
        $coupon = $this->makeCoupon($this->tenantA->id, [
            'code' => 'ONCE',
            'usage_limit_per_user' => 1,
        ]);

        CouponRedemption::create([
            'coupon_id' => $coupon->id,
            'tenant_id' => $this->tenantA->id,
            'user_id' => $this->customerA->id,
            'discount_amount' => '10.00',
            'status' => CouponRedemptionStatus::CONFIRMED->value,
        ]);

        $result = $this->resolver()->resolveForCart('ONCE', $this->context());

        $this->assertSame(CouponRejectionReason::PER_USER_LIMIT_REACHED, $result->reason);
    }

    /**
     * A released redemption gave its slot back, so it must not burn the
     * customer's per-user allowance (REQ-042-004 acceptance).
     */
    public function test_a_released_redemption_does_not_consume_the_per_user_cap(): void
    {
        $coupon = $this->makeCoupon($this->tenantA->id, [
            'code' => 'RELEASED',
            'usage_limit_per_user' => 1,
        ]);

        CouponRedemption::create([
            'coupon_id' => $coupon->id,
            'tenant_id' => $this->tenantA->id,
            'user_id' => $this->customerA->id,
            'discount_amount' => '10.00',
            'status' => CouponRedemptionStatus::RELEASED->value,
        ]);

        $result = $this->resolver()->resolveForCart('RELEASED', $this->context());

        $this->assertTrue($result->eligible);
    }

    public function test_a_cart_below_the_minimum_order_value_is_rejected(): void
    {
        $this->makeCoupon($this->tenantA->id, [
            'code' => 'BIGSPEND',
            'min_order_amount' => '200.00',
        ]);

        $result = $this->resolver()->resolveForCart('BIGSPEND', $this->context(['subtotal' => '100.00']));

        $this->assertSame(CouponRejectionReason::BELOW_MINIMUM_ORDER, $result->reason);
    }

    public function test_a_product_restricted_coupon_rejects_a_cart_without_those_products(): void
    {
        $coupon = $this->makeCoupon($this->tenantA->id, ['code' => 'ONLYP1']);

        DB::table('coupon_products')->insert([
            'coupon_id' => $coupon->id,
            'product_id' => 4242,
        ]);

        $result = $this->resolver()->resolveForCart('ONLYP1', $this->context(['productIds' => [7]]));

        $this->assertSame(CouponRejectionReason::PRODUCT_NOT_ELIGIBLE, $result->reason);
    }

    public function test_a_product_restricted_coupon_accepts_a_cart_containing_one_of_them(): void
    {
        $coupon = $this->makeCoupon($this->tenantA->id, ['code' => 'ONLYP2']);

        DB::table('coupon_products')->insert([
            'coupon_id' => $coupon->id,
            'product_id' => 4242,
        ]);

        $result = $this->resolver()->resolveForCart('ONLYP2', $this->context(['productIds' => [7, 4242]]));

        $this->assertTrue($result->eligible);
    }

    public function test_a_category_restricted_coupon_rejects_a_cart_without_those_categories(): void
    {
        $coupon = $this->makeCoupon($this->tenantA->id, ['code' => 'ONLYCAT']);

        DB::table('coupon_categories')->insert([
            'coupon_id' => $coupon->id,
            'category_id' => 99,
        ]);

        $result = $this->resolver()->resolveForCart('ONLYCAT', $this->context(['categoryIds' => [1, 2]]));

        $this->assertSame(CouponRejectionReason::PRODUCT_NOT_ELIGIBLE, $result->reason);
    }

    public function test_a_non_stackable_coupon_is_rejected_when_a_discount_already_applied(): void
    {
        $this->makeCoupon($this->tenantA->id, [
            'code' => 'SOLO',
            'is_stackable' => 0,
        ]);

        $result = $this->resolver()->resolveForCart('SOLO', $this->context(['hasExistingDiscount' => true]));

        $this->assertSame(CouponRejectionReason::NOT_STACKABLE, $result->reason);
    }

    public function test_a_stackable_coupon_still_applies_alongside_another_discount(): void
    {
        $this->makeCoupon($this->tenantA->id, [
            'code' => 'STACKME',
            'is_stackable' => 1,
        ]);

        $result = $this->resolver()->resolveForCart('STACKME', $this->context(['hasExistingDiscount' => true]));

        $this->assertTrue($result->eligible);
    }

    public function test_a_coupon_producing_no_discount_is_rejected(): void
    {
        $this->makeCoupon($this->tenantA->id, ['code' => 'ZERO', 'value' => '0.00']);

        $result = $this->resolver()->resolveForCart('ZERO', $this->context());

        $this->assertSame(CouponRejectionReason::ZERO_DISCOUNT, $result->reason);
    }

    /**
     * The refusal carries a machine-readable code the storefront can render.
     */
    public function test_the_result_exposes_a_reason_code_string(): void
    {
        $this->makeCoupon($this->tenantA->id, [
            'code' => 'GONE',
            'ends_at' => now()->subDay(),
        ]);

        $result = $this->resolver()->resolveForCart('GONE', $this->context());

        $this->assertSame('expired', $result->reasonCode());
        $this->assertSame('expired', $result->toArray()['reason_code']);
    }
}
