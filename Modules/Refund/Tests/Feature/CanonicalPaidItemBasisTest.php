<?php

declare(strict_types=1);

namespace Modules\Refund\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Loyalty\App\Contracts\LoyaltyAllocationInterface;
use Modules\Order\App\Contracts\PaidOrderItemBasisInterface;
use Modules\Order\App\Models\Order;
use Modules\Order\App\Models\OrderItem;
use Modules\Refund\App\Contracts\RefundServiceInterface;
use Modules\Refund\App\Exceptions\RefundAmountExceededException;
use Modules\Refund\Tests\Feature\Concerns\BuildsRefundFixtures;
use Tests\TestCase;

final class CanonicalPaidItemBasisTest extends TestCase
{
    use BuildsRefundFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpRefundFixtures();
    }

    public function test_discounted_paid_unit_refund_is_capped_at_actual_money_and_one_unit(): void
    {
        [$order, $item] = $this->discountedPurchase();
        $service = app(RefundServiceInterface::class);
        $preview = $service->preview($order, [['order_item_id' => $item->id, 'quantity' => 1]], '40.00');
        self::assertSame('40.00', $preview['total_refundable']);
        $refunds = $service->initiate($order, [['order_item_id' => $item->id, 'quantity' => 1]], '40.00', $this->makeTenantAdmin());
        self::assertSame(1, (int) $refunds[0]->items()->firstOrFail()->quantity);
        $this->expectException(RefundAmountExceededException::class);
        $service->preview($order, [['order_item_id' => $item->id, 'quantity' => 1]], '50.00');
    }

    public function test_explicit_money_adjustment_never_infers_physical_units(): void
    {
        [$order, $item] = $this->discountedPurchase();
        $preview = app(RefundServiceInterface::class)->preview($order, [['order_item_id' => $item->id, 'quantity' => 0]], '40.00');
        $refunds = app(RefundServiceInterface::class)->initiate($order, [['order_item_id' => $item->id, 'quantity' => 0]], '40.00', $this->makeTenantAdmin());
        self::assertSame(0, (int) $refunds[0]->items()->firstOrFail()->quantity);
        self::assertSame('80.00', $preview['total_refundable']);
    }

    public function test_wallet_and_gift_card_are_paid_tenders_and_do_not_reduce_refundable_basis(): void
    {
        [$order] = $this->discountedPurchase();
        $order->update(['wallet_total' => '30.00', 'gift_card_total' => '40.00', 'external_payment_due' => '10.00']);
        $basis = app(PaidOrderItemBasisInterface::class)->forOrder($this->tenantId, $order->id);
        self::assertSame('80.00', $basis->items[0]->paidGross);
    }

    public function test_shipping_funded_loyalty_conserves_payable_and_incompatible_actual_allocation_fails_closed(): void
    {
        [$order, $item] = $this->discountedPurchase();
        $order->update(['shipping_total' => '10.00', 'loyalty_discount_total' => '105.00', 'discount_total' => '105.00', 'grand_total' => '5.00']);
        $basis = app(PaidOrderItemBasisInterface::class)->forOrder($this->tenantId, $order->id);
        self::assertSame('0.00', $basis->items[0]->paidGross);
        self::assertSame('100.00', $basis->items[0]->loyaltyDiscount);
        self::assertSame('5.00', $basis->paidShipping);
        self::assertSame('5.00', $basis->shippingLoyaltyDiscount);
        $this->mock(LoyaltyAllocationInterface::class)->shouldReceive('forOrder')->andReturn([
            ['order_item_id' => $item->id, 'value_minor' => 10500],
        ]);
        $this->expectException(\DomainException::class);
        app(PaidOrderItemBasisInterface::class)->forOrder($this->tenantId, $order->id);
    }

    public function test_coupon_cent_allocations_conserve_the_canonical_paid_goods_total(): void
    {
        [$order] = $this->discountedPurchase();
        $order->update(['subtotal' => '120.00', 'coupon_discount' => '10.01', 'loyalty_discount_total' => '0.00',
            'discount_total' => '10.01', 'grand_total' => '109.99']);
        $line = $this->createOrderItems($order, [['line_total' => '20.00', 'quantity' => 1]])[0];
        $line->update(['unit_price' => '20.00', 'unit_discount' => '0.00', 'tax_amount' => '0.00']);
        $basis = app(PaidOrderItemBasisInterface::class)->forOrder($this->tenantId, $order->id);
        self::assertSame('10.01', bcadd($basis->items[0]->couponDiscount, $basis->items[1]->couponDiscount, 2));
        self::assertSame('109.99', bcadd($basis->items[0]->paidGross, $basis->items[1]->paidGross, 2));
    }

    public function test_split_payment_legs_partition_one_paid_unit_once(): void
    {
        [$order, $item] = $this->discountedPurchase();
        $order->payments()->firstOrFail()->update(['amount' => '20.00']);
        $this->createPaidPayment($order, '60.00');
        $refunds = app(RefundServiceInterface::class)->initiate($order, [['order_item_id' => $item->id, 'quantity' => 1]], '40.00', $this->makeTenantAdmin());
        self::assertCount(2, $refunds);
        self::assertSame(1, (int) collect($refunds)->sum(fn ($refund) => $refund->items()->sum('quantity')));
    }

    public function test_legacy_line_total_contract_is_explicit_and_canonical_corruption_fails_closed(): void
    {
        [$order] = $this->discountedPurchase();
        $order->update(['pricing_snapshot_version' => null]);
        $basis = app(PaidOrderItemBasisInterface::class)->forOrder($this->tenantId, $order->id);
        self::assertSame(1, $basis->schemaVersion);
        self::assertSame('100.00', $basis->items[0]->paidGross);
        $order->update(['pricing_snapshot_version' => 2, 'grand_total' => '81.00']);
        $this->expectException(\DomainException::class);
        app(PaidOrderItemBasisInterface::class)->forOrder($this->tenantId, $order->id);
    }

    /** @return array{Order,OrderItem} */
    private function discountedPurchase(): array
    {
        $order = $this->createOrder('80.00');
        $order->update(['pricing_snapshot_version' => 2, 'subtotal' => '100.00', 'tax_total' => '0.00',
            'shipping_total' => '0.00', 'coupon_discount' => '0.00', 'loyalty_discount_total' => '20.00', 'discount_total' => '20.00']);
        $item = $this->createOrderItems($order, [['line_total' => '100.00', 'quantity' => 2]])[0];
        $item->update(['unit_price' => '50.00', 'unit_discount' => '0.00', 'tax_amount' => '0.00']);
        $this->createPaidPayment($order, '80.00');

        return [$order, $item];
    }
}
