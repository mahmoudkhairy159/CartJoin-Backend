<?php

declare(strict_types=1);

namespace Modules\Coupon\Tests\Feature;

use Modules\Coupon\App\Contracts\CouponRedemptionRepositoryInterface;
use Modules\Coupon\App\Contracts\CouponRedemptionServiceInterface;
use Modules\Coupon\App\DTOs\CouponCartContext;
use Modules\Coupon\App\DTOs\CouponDiscountResult;
use Modules\Coupon\App\Enums\CouponRedemptionStatus;
use Modules\Coupon\App\Enums\CouponRejectionReason;
use Modules\Coupon\App\Enums\CouponType;
use Modules\Invoice\App\Enums\InvoiceStatus;
use Modules\Invoice\App\Models\Invoice;
use Modules\Order\App\Models\Order;
use Modules\Payment\App\Enums\PaymentStatus;
use Modules\Payment\App\Models\Payment;

/**
 * documentation/modules/coupon.md's central invariant: "Coupon eligibility is
 * always re-validated at checkout — never trusted from cart state alone...
 * the invariant that kills stale-coupon exploits."
 *
 * Each test here puts a coupon in a state that was valid when the customer
 * added it to their cart but is not valid at placement, and asserts the
 * redemption is refused with the reason rather than silently applied.
 */
class CouponCheckoutRevalidationTest extends CouponTestCase
{
    private function service(): CouponRedemptionServiceInterface
    {
        return $this->app->make(CouponRedemptionServiceInterface::class);
    }

    private function context(string $subtotal = '100.00'): CouponCartContext
    {
        return new CouponCartContext(
            tenantId: $this->tenantA->id,
            userId: $this->customerA->id,
            subtotal: $subtotal,
            evaluatedAt: now(),
        );
    }

    public function test_a_valid_coupon_redeems_and_claims_a_usage_slot(): void
    {
        $coupon = $this->makeCoupon($this->tenantA->id, ['code' => 'GOOD', 'value' => '10.00']);

        $result = $this->service()->redeem('GOOD', $this->context(), orderId: 1001);

        $this->assertTrue($result->redeemed);
        $this->assertSame('10.00', $result->discountAmount);
        $this->assertSame(CouponRedemptionStatus::PENDING->value, $result->redemption->status);
        $this->assertSame(1, (int) $coupon->refresh()->used_count);
    }

    private function invoice(string $number): Invoice
    {
        return Invoice::create([
            'tenant_id' => $this->tenantA->id, 'user_id' => $this->customerA->id, 'currency_id' => 1,
            'invoice_number' => $number, 'series' => 'standard', 'idempotency_key' => $number,
            'subtotal' => '100.00', 'discount_total' => '10.00', 'grand_total' => '90.00',
            'tax_total' => '0.00', 'shipping_total' => '0.00', 'tax_rate' => '0.00',
            'status' => InvoiceStatus::ISSUED, 'issued_at' => now(),
        ]);
    }

    public function test_invoice_replay_refuses_a_conflicting_receipt_currency_and_accepts_legacy_null(): void
    {
        $invoice = $this->invoice('INV-CURRENCY');
        $coupon = $this->makeCoupon($this->tenantA->id, ['code' => 'REPLAY']);
        $quote = CouponDiscountResult::eligible($coupon->id, $coupon->code, CouponType::FIXED, '10.00');
        $reserve = fn () => $this->service()->reserveForInvoice($this->tenantA->id, $this->customerA->id, $invoice->id, $quote, 1);
        $receipt = $reserve()->redemption;
        $receipt->forceFill(['currency_id' => 2])->save();
        self::assertFalse($reserve()->redeemed);
        $receipt->forceFill(['currency_id' => null])->save();
        self::assertSame($receipt->id, $reserve()->redemption->id);
        self::assertSame(1, (int) $coupon->fresh()->used_count);
    }

    public function test_payment_attempts_fall_back_to_the_order_only_when_the_invoice_id_is_absent(): void
    {
        $invoice = $this->invoice('INV-ORDER');
        $other = $this->invoice('INV-ATTEMPT');
        $tenantId = $this->tenantA->id;
        $order = Order::factory()->create(['tenant_id' => $tenantId, 'user_id' => $this->customerA->id, 'invoice_id' => $invoice->id]);
        $payment = Payment::factory()->create(['tenant_id' => $tenantId, 'order_id' => $order->id, 'invoice_id' => $other->id]);
        $repository = app(CouponRedemptionRepositoryInterface::class);
        self::assertFalse($repository->hasOpenAttempt($tenantId, $invoice->id));
        $payment->forceFill(['status' => PaymentStatus::PAID])->save();
        self::assertFalse($repository->hasCapture($tenantId, $invoice->id));
        $payment->forceFill(['invoice_id' => null])->save();
        self::assertTrue($repository->hasCapture($tenantId, $invoice->id));
        self::assertFalse($repository->hasCapture($tenantId, $other->id));
    }

    public function test_order_replay_cannot_return_another_buyers_receipt(): void
    {
        $coupon = $this->makeCoupon($this->tenantA->id, ['code' => 'ONLYMINE']);
        $original = $this->service()->redeem('ONLYMINE', $this->context(), orderId: 1001);
        self::assertTrue($original->redeemed);
        $anonymous = new CouponCartContext(
            tenantId: $this->tenantA->id, userId: null, subtotal: '100.00', evaluatedAt: now(),
        );
        $replay = $this->service()->redeem('ONLYMINE', $anonymous, orderId: 1001);
        self::assertFalse($replay->redeemed);
        self::assertNull($replay->redemption);
        self::assertNull($this->service()->recordPending($coupon->id, $this->tenantA->id, null, 1001, '10.00'));
        self::assertSame(1, (int) $coupon->fresh()->used_count);
        $this->assertDatabaseCount('coupon_redemptions', 1);
    }

    public function test_a_coupon_that_expired_while_in_the_cart_is_refused_at_placement(): void
    {
        $coupon = $this->makeCoupon($this->tenantA->id, ['code' => 'STALE']);

        // The customer added it while valid; it lapsed before they checked out.
        $coupon->forceFill(['ends_at' => now()->subMinute()])->save();

        $result = $this->service()->redeem('STALE', $this->context(), orderId: 1002);

        $this->assertFalse($result->redeemed);
        $this->assertSame(CouponRejectionReason::EXPIRED, $result->reason);
        $this->assertSame(0, (int) $coupon->refresh()->used_count, 'no slot may be claimed');
        $this->assertDatabaseCount('coupon_redemptions', 0);
    }

    public function test_a_coupon_deactivated_while_in_the_cart_is_refused_at_placement(): void
    {
        $coupon = $this->makeCoupon($this->tenantA->id, ['code' => 'PULLED']);

        $coupon->forceFill(['is_active' => 0])->save();

        $result = $this->service()->redeem('PULLED', $this->context(), orderId: 1003);

        $this->assertFalse($result->redeemed);
        $this->assertSame(CouponRejectionReason::INACTIVE, $result->reason);
        $this->assertSame(0, (int) $coupon->refresh()->used_count);
    }

    /**
     * The cart shrank below the coupon's minimum after it was applied.
     */
    public function test_a_cart_that_fell_below_the_minimum_is_refused_at_placement(): void
    {
        $this->makeCoupon($this->tenantA->id, [
            'code' => 'MIN50',
            'min_order_amount' => '50.00',
        ]);

        $result = $this->service()->redeem('MIN50', $this->context('20.00'), orderId: 1004);

        $this->assertFalse($result->redeemed);
        $this->assertSame(CouponRejectionReason::BELOW_MINIMUM_ORDER, $result->reason);
    }

    public function test_a_coupon_exhausted_by_other_customers_is_refused_at_placement(): void
    {
        $coupon = $this->makeCoupon($this->tenantA->id, [
            'code' => 'GONE',
            'usage_limit_global' => 1,
            'used_count' => 1,
        ]);

        $result = $this->service()->redeem('GONE', $this->context(), orderId: 1005);

        $this->assertFalse($result->redeemed);
        $this->assertSame(CouponRejectionReason::USAGE_LIMIT_REACHED, $result->reason);
        $this->assertSame(1, (int) $coupon->refresh()->used_count, 'the count must not move');
    }

    /**
     * Tenant isolation holds at redemption too, not just at quote time.
     */
    public function test_another_tenants_code_cannot_be_redeemed(): void
    {
        $this->makeCoupon($this->tenantB->id, ['code' => 'FOREIGN']);

        $result = $this->service()->redeem('FOREIGN', $this->context(), orderId: 1006);

        $this->assertFalse($result->redeemed);
        $this->assertSame(CouponRejectionReason::NOT_FOUND, $result->reason);
    }

    /**
     * Redeeming the same coupon twice for one order — a retried placement —
     * must not claim a second usage slot.
     */
    public function test_redeeming_twice_for_the_same_order_is_idempotent(): void
    {
        $coupon = $this->makeCoupon($this->tenantA->id, ['code' => 'RETRY']);

        $first = $this->service()->redeem('RETRY', $this->context(), orderId: 2001);
        $second = $this->service()->redeem('RETRY', $this->context(), orderId: 2001);

        $this->assertTrue($first->redeemed);
        $this->assertTrue($second->redeemed);
        $this->assertSame($first->redemption->id, $second->redemption->id);
        $this->assertSame(1, (int) $coupon->refresh()->used_count);
        $this->assertDatabaseCount('coupon_redemptions', 1);
    }

    public function test_a_per_user_cap_is_enforced_at_placement(): void
    {
        $this->makeCoupon($this->tenantA->id, [
            'code' => 'ONEEACH',
            'usage_limit_per_user' => 1,
        ]);

        $first = $this->service()->redeem('ONEEACH', $this->context(), orderId: 3001);
        $second = $this->service()->redeem('ONEEACH', $this->context(), orderId: 3002);

        $this->assertTrue($first->redeemed);
        $this->assertFalse($second->redeemed);
        $this->assertSame(CouponRejectionReason::PER_USER_LIMIT_REACHED, $second->reason);
    }

    /**
     * Releasing a redemption returns the customer's per-user allowance, so a
     * failed payment does not cost them their one use.
     */
    public function test_releasing_restores_the_customers_per_user_allowance(): void
    {
        $this->makeCoupon($this->tenantA->id, [
            'code' => 'SECONDCHANCE',
            'usage_limit_per_user' => 1,
        ]);

        $first = $this->service()->redeem('SECONDCHANCE', $this->context(), orderId: 4001);
        $this->service()->release($first->redemption);

        $second = $this->service()->redeem('SECONDCHANCE', $this->context(), orderId: 4002);

        $this->assertTrue($second->redeemed);
    }

    // ─── Lifecycle auditability ──────────────────────────────────────────

    public function test_confirming_stamps_confirmed_at(): void
    {
        $this->makeCoupon($this->tenantA->id, ['code' => 'STAMP1']);

        $result = $this->service()->redeem('STAMP1', $this->context(), orderId: 5001);
        $confirmed = $this->service()->confirm($result->redemption);

        $this->assertNotNull($confirmed->confirmed_at);
        $this->assertNull($confirmed->released_at);
    }

    public function test_releasing_stamps_released_at(): void
    {
        $this->makeCoupon($this->tenantA->id, ['code' => 'STAMP2']);

        $result = $this->service()->redeem('STAMP2', $this->context(), orderId: 5002);
        $released = $this->service()->release($result->redemption);

        $this->assertNotNull($released->released_at);
    }
}
