<?php

declare(strict_types=1);

namespace Modules\Refund\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Order\App\Models\Order;
use Modules\Order\App\Models\OrderItem;
use Modules\Refund\App\Contracts\RefundServiceInterface;
use Modules\Refund\App\Models\RefundItem;
use Modules\Refund\Tests\Feature\Concerns\BuildsRefundFixtures;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Tests\TestCase;

/**
 * BE-1: the legacy (pre-pricing-snapshot) refund path must round HALF UP
 * instead of truncating. bcmath truncation at 4dp/2dp stranded the last
 * cent (100.00 across 3 units offered only 99.99 of refundable cap) and
 * understated every derived tax split (a 14% line refunded tax 13.99
 * instead of 14.00).
 *
 * The integer-cents largest-remainder allocator keeps SUM(amount + tax)
 * exactly at the leg amount — no cent may be stranded.
 */
final class RefundLegacyRoundingTest extends TestCase
{
    use BuildsRefundFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpRefundFixtures();
    }

    /**
     * A legacy 100.00 line across 3 units is refundable in full: the old
     * truncation capped it at 99.99 and the remaining cent was stranded
     * forever (remaining_qty hits 0 before the money does).
     */
    public function test_legacy_full_line_refund_is_not_stranded_a_cent(): void
    {
        [$order, $item] = $this->legacyOrder('100.00', 3, '0.0000');
        $service = app(RefundServiceInterface::class);

        $preview = $service->preview($order, [['order_item_id' => $item->id]], '100.00');
        self::assertSame('100.00', $preview['total_refundable']);

        $refunds = $service->initiate($order, [['order_item_id' => $item->id]], '100.00', $this->actor());
        self::assertNotSame([], $refunds);

        $line = $refunds[0]->items()->firstOrFail();
        self::assertSame('100.00', bcadd($line->amount, $line->tax_amount, 2));
        self::assertSame(3, (int) $line->quantity);
    }

    /**
     * Asking for 1 of 3 units still caps at that unit's share — rounding
     * must not unlock the whole line.
     */
    public function test_legacy_partial_quantity_cap_rounds_the_unit_share(): void
    {
        [$order, $item] = $this->legacyOrder('100.00', 3, '0.0000');
        $service = app(RefundServiceInterface::class);

        $refunds = $service->initiate($order, [['order_item_id' => $item->id, 'quantity' => 1]], '33.33', $this->actor());

        $line = $refunds[0]->items()->firstOrFail();
        self::assertSame('33.33', bcadd($line->amount, $line->tax_amount, 2));
        self::assertSame(1, (int) $line->quantity);
    }

    /**
     * Legacy-basis tax rounds HALF UP. The per-unit tax_amount column is a
     * decimal:2 cast, so 4.67 per unit over 3 units is 14.01 of tax on a
     * 100.00 gross (ratio 0.1401) — conserved exactly at the full amount.
     */
    public function test_legacy_tax_ratio_rounds_half_up(): void
    {
        [$order, $item] = $this->legacyOrder('100.00', 3, '4.67');
        $service = app(RefundServiceInterface::class);

        $refunds = $service->initiate($order, [['order_item_id' => $item->id]], '100.00', $this->actor());

        /** @var RefundItem $line */
        $line = $refunds[0]->items()->firstOrFail();
        self::assertSame('14.01', $line->tax_amount);
        self::assertSame('85.99', $line->amount);
        self::assertSame('100.00', bcadd($line->amount, $line->tax_amount, 2));
    }

    /**
     * The truncation-vs-rounding cent: a single unit's share of 33.33 at
     * ratio 0.1401 is 4.669433 — half up gives 4.67 of tax, truncation
     * gave 4.66 and understated it.
     */
    public function test_legacy_partial_share_tax_rounds_half_up(): void
    {
        [$order, $item] = $this->legacyOrder('100.00', 3, '4.67');
        $service = app(RefundServiceInterface::class);

        $refunds = $service->initiate($order, [['order_item_id' => $item->id, 'quantity' => 1]], '33.33', $this->actor());

        /** @var RefundItem $line */
        $line = $refunds[0]->items()->firstOrFail();
        self::assertSame('4.67', $line->tax_amount);
        self::assertSame('28.66', $line->amount);
        self::assertSame('33.33', bcadd($line->amount, $line->tax_amount, 2));
    }

    /**
     * The exact-basis cumulative tax path is untouched by BE-1 — v2/v3
     * orders still use their frozen checkout amounts.
     */
    public function test_exact_basis_tax_split_is_unchanged_and_conserves_the_total(): void
    {
        $order = $this->createOrder('80.00');
        $order->update(['pricing_snapshot_version' => 2, 'subtotal' => '100.00', 'tax_total' => '0.00',
            'shipping_total' => '0.00', 'coupon_discount' => '0.00', 'loyalty_discount_total' => '20.00',
            'discount_total' => '20.00']);
        $item = $this->createOrderItems($order, [['line_total' => '100.00', 'quantity' => 2, 'tax_amount' => '0.00']])[0];
        $item->update(['unit_price' => '50.00', 'unit_discount' => '0.00', 'tax_amount' => '0.00']);
        $this->createPaidPayment($order, '80.00');

        $refunds = app(RefundServiceInterface::class)
            ->initiate($order, [['order_item_id' => $item->id, 'quantity' => 1]], '40.00', $this->actor());

        $line = $refunds[0]->items()->firstOrFail();
        self::assertSame('40.00', bcadd($line->amount, $line->tax_amount, 2));
        self::assertSame('0.00', $line->tax_amount);
    }

    /** @return array{0:Order,1:OrderItem} */
    private function legacyOrder(string $lineTotal, int $quantity, string $perUnitTax): array
    {
        $order = $this->createOrder($lineTotal);
        // pricing_snapshot_version null = legacy basis: paid gross follows the
        // human-approved line_total contract (CanonicalPaidItemBasisTest).
        $order->update(['pricing_snapshot_version' => null]);
        $item = $this->createOrderItems($order, [
            ['line_total' => $lineTotal, 'quantity' => $quantity, 'tax_amount' => $perUnitTax],
        ])[0];
        $this->createPaidPayment($order, $lineTotal);

        return [$order, $item];
    }

    private function actor(): TenantAdmin
    {
        return $this->makeTenantAdmin();
    }
}
