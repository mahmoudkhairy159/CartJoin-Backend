<?php

declare(strict_types=1);

namespace Modules\Coupon\Tests\Feature;

use Modules\Coupon\App\Contracts\CouponPriceResolverInterface;
use Modules\Coupon\App\DTOs\CouponCartContext;
use Modules\Coupon\App\Enums\CouponType;

/**
 * REQ-042-003 / REQ-042-008 — the three discount types and their caps.
 *
 * These are the quickstart.md Scenario 2 cases, plus the stacking sum from
 * Scenario 4.
 */
class CouponDiscountTypeTest extends CouponTestCase
{
    private function resolver(): CouponPriceResolverInterface
    {
        return $this->app->make(CouponPriceResolverInterface::class);
    }

    private function context(string $subtotal, string $shipping = '0.00', bool $discounted = false): CouponCartContext
    {
        return new CouponCartContext(
            tenantId: $this->tenantA->id,
            userId: $this->customerA->id,
            subtotal: $subtotal,
            shippingTotal: $shipping,
            hasExistingDiscount: $discounted,
            evaluatedAt: now(),
        );
    }

    /**
     * Scenario 2.1: a 10%-off coupon capped at $20 on a $300 cart discounts
     * $20, not $30.
     */
    public function test_a_percentage_discount_is_capped_by_max_discount_amount(): void
    {
        $this->makeCoupon($this->tenantA->id, [
            'code' => 'PCT10CAP',
            'type' => CouponType::PERCENTAGE->value,
            'value' => '10.00',
            'max_discount_amount' => '20.00',
        ]);

        $result = $this->resolver()->resolveForCart('PCT10CAP', $this->context('300.00'));

        $this->assertTrue($result->eligible);
        $this->assertSame('20.00', $result->discountAmount);
    }

    public function test_an_uncapped_percentage_discount_is_the_full_percentage(): void
    {
        $this->makeCoupon($this->tenantA->id, [
            'code' => 'PCT10',
            'type' => CouponType::PERCENTAGE->value,
            'value' => '10.00',
        ]);

        $result = $this->resolver()->resolveForCart('PCT10', $this->context('300.00'));

        $this->assertSame('30.00', $result->discountAmount);
    }

    /**
     * Scenario 2.2: a $15 fixed coupon on a $10 cart discounts $10, so the
     * order total can never go negative.
     */
    public function test_a_fixed_discount_never_exceeds_the_subtotal(): void
    {
        $this->makeCoupon($this->tenantA->id, [
            'code' => 'FLAT15',
            'type' => CouponType::FIXED->value,
            'value' => '15.00',
        ]);

        $result = $this->resolver()->resolveForCart('FLAT15', $this->context('10.00'));

        $this->assertTrue($result->eligible);
        $this->assertSame('10.00', $result->discountAmount);
    }

    public function test_a_fixed_discount_below_the_subtotal_applies_in_full(): void
    {
        $this->makeCoupon($this->tenantA->id, [
            'code' => 'FLAT5',
            'type' => CouponType::FIXED->value,
            'value' => '5.00',
        ]);

        $result = $this->resolver()->resolveForCart('FLAT5', $this->context('50.00'));

        $this->assertSame('5.00', $result->discountAmount);
    }

    /**
     * Scenario 2.3: free shipping zeroes the shipping line and leaves the
     * product subtotal untouched.
     */
    public function test_free_shipping_discounts_the_shipping_line_only(): void
    {
        $this->makeCoupon($this->tenantA->id, [
            'code' => 'FREESHIP',
            'type' => CouponType::FREE_SHIPPING->value,
            'value' => '0.00',
        ]);

        $result = $this->resolver()->resolveForCart('FREESHIP', $this->context('80.00', '12.50'));

        $this->assertTrue($result->eligible);
        $this->assertSame('0.00', $result->discountAmount, 'the goods subtotal must be untouched');
        $this->assertSame('12.50', $result->shippingDiscountAmount);
        $this->assertSame('12.50', $result->totalDiscountAmount());
    }

    public function test_free_shipping_on_a_cart_with_no_shipping_cost_is_rejected_as_zero_discount(): void
    {
        $this->makeCoupon($this->tenantA->id, [
            'code' => 'FREESHIP0',
            'type' => CouponType::FREE_SHIPPING->value,
        ]);

        $result = $this->resolver()->resolveForCart('FREESHIP0', $this->context('80.00', '0.00'));

        $this->assertFalse($result->eligible);
        $this->assertSame('zero_discount', $result->reasonCode());
    }

    /**
     * Scenario 4.1: two stackable coupons sum. The resolver scores one code
     * at a time, so the caller compounds them — each still respecting its own
     * cap, and the running subtotal shrinking between calls is what keeps the
     * total from exceeding the cart value.
     */
    public function test_two_stackable_coupons_sum_their_discounts(): void
    {
        $this->makeCoupon($this->tenantA->id, [
            'code' => 'STACK1',
            'type' => CouponType::FIXED->value,
            'value' => '10.00',
            'is_stackable' => 1,
        ]);

        $this->makeCoupon($this->tenantA->id, [
            'code' => 'STACK2',
            'type' => CouponType::FIXED->value,
            'value' => '15.00',
            'is_stackable' => 1,
        ]);

        $first = $this->resolver()->resolveForCart('STACK1', $this->context('100.00'));
        $this->assertSame('10.00', $first->discountAmount);

        $running = bcsub('100.00', $first->discountAmount, 2);
        $second = $this->resolver()->resolveForCart('STACK2', $this->context($running, '0.00', true));

        $this->assertTrue($second->eligible);
        $this->assertSame('15.00', $second->discountAmount);
        $this->assertSame('25.00', bcadd($first->discountAmount, $second->discountAmount, 2));
    }

    /**
     * Stacking can never take more off than the cart is worth: the second
     * coupon is clamped to the remaining subtotal.
     */
    public function test_stacked_discounts_never_exceed_the_cart_subtotal(): void
    {
        $this->makeCoupon($this->tenantA->id, [
            'code' => 'BIG1',
            'type' => CouponType::FIXED->value,
            'value' => '30.00',
        ]);

        $this->makeCoupon($this->tenantA->id, [
            'code' => 'BIG2',
            'type' => CouponType::FIXED->value,
            'value' => '30.00',
        ]);

        $first = $this->resolver()->resolveForCart('BIG1', $this->context('40.00'));
        $running = bcsub('40.00', $first->discountAmount, 2);
        $second = $this->resolver()->resolveForCart('BIG2', $this->context($running, '0.00', true));

        $total = bcadd($first->discountAmount, $second->discountAmount, 2);

        $this->assertSame('40.00', $total);
    }
}
