<?php

declare(strict_types=1);

namespace Modules\Reports\Tests\Feature;

use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Commission\App\Enums\CommissionAdjustmentType;
use Modules\Commission\App\Enums\CommissionStatus;
use Modules\Commission\App\Models\CommissionAdjustment;
use Modules\Commission\App\Models\OrderItemCommission;
use Modules\Invoice\App\Enums\InvoiceStatus;
use Modules\Invoice\App\Models\CreditNote;
use Modules\Invoice\App\Models\Invoice;
use Modules\Invoice\App\Models\InvoiceItem;
use Modules\Order\App\Enums\OrderStatus;
use Modules\Order\App\Enums\PaymentStatus as OrderPaymentStatus;
use Modules\Order\App\Models\Order;
use Modules\Order\App\Models\OrderItem;
use Modules\Payment\App\Enums\PaymentGatewayProvider;
use Modules\Payment\App\Enums\PaymentStatus;
use Modules\Payment\App\Models\Payment;
use Modules\Refund\App\Enums\RefundDestination;
use Modules\Refund\App\Enums\RefundStatus;
use Modules\Refund\App\Models\Refund;
use Modules\Refund\App\Models\RefundItem;
use Modules\Reports\App\Contracts\ReportServiceInterface;
use Modules\Tenant\App\Models\Tenant;
use Modules\Vendor\App\Models\Vendor;
use Tests\TestCase;

/**
 * Multi-vendor checkout (079) reporting: one invoice-level payment, N
 * single-vendor orders, vendor attribution frozen in order_items.vendor_id
 * (AUTH-001), refunds/commissions read from their ledgers.
 */
class ProfitAndRefundReportsTest extends TestCase
{
    use RefreshDatabase;

    private const PERIOD = '2026-09-01';

    private Tenant $tenant;

    private Vendor $vendorA;

    private Vendor $vendorB;

    private CarbonImmutable $at;

    private ReportServiceInterface $reports;

    protected function setUp(): void
    {
        parent::setUp();

        $this->at = CarbonImmutable::parse(self::PERIOD.' 10:00:00');
        $this->tenant = Tenant::factory()->create();
        $this->vendorA = Vendor::factory()->create();
        $this->vendorB = Vendor::factory()->create();

        foreach ([$this->vendorA, $this->vendorB] as $vendor) {
            \DB::table('tenant_vendors')->insert([
                'tenant_id' => $this->tenant->id,
                'vendor_id' => $vendor->id,
                'status' => 2,
                'commission_percentage' => '10.00',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $this->seedLedger();

        $this->reports = $this->app->make(ReportServiceInterface::class);
    }

    public function test_revenue_tenant_scope_uses_invoice_level_payments_net_of_settled_refunds(): void
    {
        $data = $this->generate('revenue');

        $this->assertSame('350.00', $data['paid_total']);
        $this->assertSame('30.00', $data['refunded_total']);
        $this->assertSame('320.00', $data['net_revenue']);
        $this->assertSame(2, $data['payment_count']);
        $this->assertArrayNotHasKey('order_count', $data);
    }

    public function test_revenue_vendor_scope_is_order_level_via_orders_vendor_id(): void
    {
        $vendorA = $this->generate('revenue', $this->vendorA->id);
        $this->assertSame('200.00', $vendorA['paid_total']);
        $this->assertSame('30.00', $vendorA['refunded_total']);
        $this->assertSame('170.00', $vendorA['net_revenue']);
        $this->assertSame(1, $vendorA['order_count']);
        $this->assertArrayNotHasKey('payment_count', $vendorA);

        $vendorB = $this->generate('revenue', $this->vendorB->id);
        $this->assertSame('100.00', $vendorB['paid_total']);
        $this->assertSame('0.00', $vendorB['refunded_total']);
        $this->assertSame('100.00', $vendorB['net_revenue']);
        $this->assertSame(1, $vendorB['order_count']);
    }

    public function test_revenue_ignores_orders_outside_the_period(): void
    {
        $data = $this->generate('revenue', null, '2026-08-01', '2026-08-31');

        $this->assertSame('0.00', $data['paid_total']);
        $this->assertSame('0.00', $data['refunded_total']);
        $this->assertSame('0.00', $data['net_revenue']);
        $this->assertSame(0, $data['payment_count']);
    }

    public function test_refunds_report_tenant_scope(): void
    {
        $data = $this->generate('refunds');

        $this->assertSame(2, $data['refund_count']);
        $this->assertSame(['pending' => 1, 'succeeded' => 1], $this->sorted($data['by_status']));
        $this->assertSame(['original_payment' => 2], $this->sorted($data['by_destination']));
        $this->assertSame('30.00', $data['refunded_total']);
        $this->assertSame('10.00', $data['pending_total']);
        $this->assertSame(1, $data['credit_note_count']);
        $this->assertSame('30.00', $data['credit_note_total']);
    }

    public function test_refunds_report_vendor_scope_only_sees_refunds_on_its_orders(): void
    {
        $vendorA = $this->generate('refunds', $this->vendorA->id);
        $this->assertSame(1, $vendorA['refund_count']);
        $this->assertSame(['succeeded' => 1], $vendorA['by_status']);
        $this->assertSame('30.00', $vendorA['refunded_total']);
        $this->assertSame('0.00', $vendorA['pending_total']);
        $this->assertSame(1, $vendorA['credit_note_count']);
        $this->assertSame('30.00', $vendorA['credit_note_total']);

        $vendorB = $this->generate('refunds', $this->vendorB->id);
        $this->assertSame(1, $vendorB['refund_count']);
        $this->assertSame(['pending' => 1], $vendorB['by_status']);
        $this->assertSame('0.00', $vendorB['refunded_total']);
        $this->assertSame('10.00', $vendorB['pending_total']);
        $this->assertSame(0, $vendorB['credit_note_count']);
        $this->assertSame('0.00', $vendorB['credit_note_total']);
    }

    public function test_profit_report_tenant_scope(): void
    {
        $data = $this->generate('profit');

        $this->assertSame('350.00', $data['gross_sales']);
        $this->assertSame('30.00', $data['refunds']);
        $this->assertSame('320.00', $data['net_sales']);
        $this->assertSame('10.00', $data['discounts']);
        $this->assertSame('20.00', $data['tax_collected']);
        $this->assertSame('5.00', $data['shipping_collected']);
        $this->assertSame('28.50', $data['commission_earned']);
        $this->assertSame('0.00', $data['commission_reversed']);
        $this->assertSame('-3.00', $data['commission_adjustments']);
        $this->assertSame('25.50', $data['net_commission']);
        $this->assertSame('294.50', $data['vendor_payable']);
        $this->assertSame('25.50', $data['platform_profit']);
        $this->assertSame('50.00', $data['first_party_sales']);
        $this->assertSame('75.50', $data['tenant_profit']);
        $this->assertSame(3, $data['order_count']);
        $this->assertSame(1, $data['refund_count']);
    }

    public function test_profit_report_vendor_scope(): void
    {
        $vendorA = $this->generate('profit', $this->vendorA->id);

        $this->assertSame([
            'gross_sales' => '200.00',
            'refunds' => '30.00',
            'net_sales' => '170.00',
            'commission_charged' => '16.00',
            'vendor_earnings' => '154.00',
            'manual_vendor_adjustments' => '0.00',
            'manual_vendor_adjustment_count' => 0,
            'order_count' => 1,
            'refund_count' => 1,
        ], $vendorA);

        $vendorB = $this->generate('profit', $this->vendorB->id);
        $this->assertSame('100.00', $vendorB['gross_sales']);
        $this->assertSame('0.00', $vendorB['refunds']);
        $this->assertSame('9.50', $vendorB['commission_charged']);
        $this->assertSame('90.50', $vendorB['vendor_earnings']);
        $this->assertSame(1, $vendorB['order_count']);
    }

    public function test_profit_report_is_isolated_per_tenant(): void
    {
        $otherTenant = Tenant::factory()->create();

        $data = $this->generate('profit', null, self::PERIOD, self::PERIOD, $otherTenant->id);

        $this->assertSame('0.00', $data['gross_sales']);
        $this->assertSame('0.00', $data['net_commission']);
        $this->assertSame(0, $data['order_count']);
    }

    public function test_products_report_is_net_of_refunds_and_vendor_scoped_by_order_item_snapshot(): void
    {
        $tenantWide = $this->generate('products');
        $byProduct = collect($tenantWide['top_products'])->keyBy('product_id');
        $this->assertSame('90.00', $byProduct[101]['revenue']);
        $this->assertSame('30.00', $byProduct[101]['refunded']);

        $vendorB = $this->generate('products', $this->vendorB->id);
        $this->assertCount(1, $vendorB['top_products']);
        $this->assertSame(201, $vendorB['top_products'][0]['product_id']);
        $this->assertSame('95.00', $vendorB['top_products'][0]['revenue']);
    }

    public function test_orders_report_vendor_scope_counts_each_order_once(): void
    {
        $vendorA = $this->generate('orders', $this->vendorA->id);

        // Order A1 (paid, two vendor-A lines) + order X (pending, vendor-A line).
        $this->assertSame(2, $vendorA['order_count']);
        $this->assertSame(['confirmed' => 1, 'pending' => 1], $this->sorted($vendorA['by_status']));
    }

    public function test_payments_report_vendor_scope_uses_invoice_items_and_order_id(): void
    {
        // Invoice-level payment P (order_id NULL) covers vendor A + vendor B
        // via invoice_items.vendor_id; payment P2 targets orderF1 directly
        // (order_id path, no invoice) and belongs to neither vendor.
        $tenantWide = $this->generate('payments');
        $this->assertSame(2, array_sum($tenantWide['by_status']));

        $vendorA = $this->generate('payments', $this->vendorA->id);
        $this->assertSame(1, array_sum($vendorA['by_status']));
        $this->assertSame(['partial_refund' => 1], $vendorA['by_status']);

        $vendorB = $this->generate('payments', $this->vendorB->id);
        $this->assertSame(1, array_sum($vendorB['by_status']));
        $this->assertSame(['partial_refund' => 1], $vendorB['by_status']);

        // Different vendors reading the same tenant/period/type must not
        // collapse to the tenant-wide numbers (the original bug).
        $this->assertNotSame($tenantWide['by_status'], $vendorA['by_status']);
    }

    public function test_new_report_keys_are_registered(): void
    {
        foreach (['refunds', 'profit'] as $type) {
            $this->generate($type);
            $read = $this->reports->read($type, (int) $this->tenant->id, null, 'daily', self::PERIOD, self::PERIOD);
            $this->assertTrue($read['available'], "{$type} should be readable after generateSnapshot()");
            $this->assertSame($type, $read['report_type']);
        }
    }

    // ---------------------------------------------------------------------
    // Fixtures
    // ---------------------------------------------------------------------

    private function generate(string $type, ?int $vendorId = null, string $start = self::PERIOD, string $end = self::PERIOD, ?int $tenantId = null): array
    {
        $snapshot = $this->reports->generateSnapshot($type, $tenantId ?? (int) $this->tenant->id, $vendorId, 'daily', $start, $end);

        return $snapshot->data['data'];
    }

    private function sorted(array $map): array
    {
        ksort($map);

        return $map;
    }

    /**
     * Ledger shape:
     *
     *   Invoice I (300.00) paid by ONE payment P (invoice_id = I, order_id NULL)
     *     Order A1  vendor A  grand 200.00  (disc 10, tax 15, ship 5)
     *       item A1-1 line 120.00 refunded 30.00   commission 12.00 available
     *       item A1-2 line  70.00                  commission  7.00 settled
     *     Order B1  vendor B  grand 100.00  (tax 5)
     *       item B1-1 line  95.00                  commission  9.50 available
     *   Order F1  first-party (vendor NULL)  grand 50.00, direct payment P2 50.00
     *   Order X   vendor A  pending payment (excluded everywhere money is counted)
     *       item X-1 line 999.00                   commission  3.00 reversed
     *   Refund R  order A1  30.00 succeeded (settled in period) -> credit note 30.00
     *   Refund R2 order B1  10.00 pending
     *   Adjustment: vendor A, refund R, -3.00 (clawback)
     */
    private function seedLedger(): void
    {
        $tenantId = (int) $this->tenant->id;

        $invoice = Invoice::create([
            'tenant_id' => $tenantId,
            'invoice_number' => 'INV-TEST-0001',
            'currency_id' => 1,
            'subtotal' => '285.00',
            'discount_total' => '10.00',
            'tax_total' => '20.00',
            'shipping_total' => '5.00',
            'grand_total' => '300.00',
            'status' => InvoiceStatus::PAID->value,
            'issued_at' => $this->at,
            'paid_at' => $this->at,
        ]);

        $orderA1 = $this->createPaidOrder($invoice->id, ['subtotal' => '190.00', 'discount_total' => '10.00', 'tax_total' => '15.00', 'shipping_total' => '5.00', 'grand_total' => '200.00'], $this->vendorA->id);
        $itemA1 = $this->createItem($orderA1, $this->vendorA->id, 101, '120.00', '30.00');
        $itemA2 = $this->createItem($orderA1, $this->vendorA->id, 102, '70.00');

        $orderB1 = $this->createPaidOrder($invoice->id, ['subtotal' => '95.00', 'discount_total' => '0.00', 'tax_total' => '5.00', 'shipping_total' => '0.00', 'grand_total' => '100.00'], $this->vendorB->id);
        $itemB1 = $this->createItem($orderB1, $this->vendorB->id, 201, '95.00');

        // Denormalized vendor attribution for the shared invoice-level
        // payment (see DatabaseReportGenerator::scopeVendorPayments()).
        $this->createInvoiceItem($invoice->id, $itemA1, $this->vendorA->id, '120.00');
        $this->createInvoiceItem($invoice->id, $itemB1, $this->vendorB->id, '95.00');

        $orderF1 = $this->createPaidOrder(null, ['subtotal' => '50.00', 'discount_total' => '0.00', 'tax_total' => '0.00', 'shipping_total' => '0.00', 'grand_total' => '50.00']);
        $this->createItem($orderF1, null, 301, '50.00');

        $orderX = Order::factory()->create([
            'tenant_id' => $tenantId,
            'vendor_id' => $this->vendorA->id,
            'currency_id' => 1,
            'status' => OrderStatus::PENDING->value,
            'payment_status' => OrderPaymentStatus::PENDING->value,
            'paid_at' => null,
            'placed_at' => $this->at,
            'subtotal' => '999.00',
            'discount_total' => '0.00',
            'tax_total' => '0.00',
            'shipping_total' => '0.00',
            'grand_total' => '999.00',
            'payable_total' => '999.00',
        ]);
        $itemX = $this->createItem($orderX, $this->vendorA->id, 103, '999.00');

        // One invoice-level payment covering both vendor-split orders.
        $paymentP = Payment::factory()->create([
            'tenant_id' => $tenantId,
            'order_id' => null,
            'invoice_id' => $invoice->id,
            'provider' => PaymentGatewayProvider::PAYMOB,
            'provider_transaction_id' => 'txn-test-1',
            'amount' => '300.00',
            'currency_id' => 1,
            'status' => PaymentStatus::PARTIAL_REFUND,
            'paid_at' => $this->at,
            'created_at' => $this->at,
            'refunded_amount' => '30.00',
        ]);
        Payment::factory()->create([
            'tenant_id' => $tenantId,
            'order_id' => $orderF1->id,
            'invoice_id' => null,
            'provider' => PaymentGatewayProvider::COD,
            'amount' => '50.00',
            'created_at' => $this->at,
            'currency_id' => 1,
            'status' => PaymentStatus::PAID,
            'paid_at' => $this->at,
        ]);

        $refundR = Refund::factory()->create([
            'tenant_id' => $tenantId,
            'order_id' => $orderA1->id,
            'payment_id' => $paymentP->id,
            'amount' => '30.00',
            'currency_id' => 1,
            'status' => RefundStatus::SUCCEEDED->value,
            'destination' => RefundDestination::ORIGINAL_PAYMENT->value,
            'settled_at' => $this->at->addHour(),
            'created_at' => $this->at,
            'updated_at' => $this->at->addHour(),
        ]);
        RefundItem::factory()->create([
            'refund_id' => $refundR->id,
            'order_item_id' => $itemA1->id,
            'quantity' => 1,
            'amount' => '30.00',
            'tax_amount' => '0.00',
        ]);
        Refund::factory()->create([
            'tenant_id' => $tenantId,
            'order_id' => $orderB1->id,
            'payment_id' => $paymentP->id,
            'amount' => '10.00',
            'currency_id' => 1,
            'status' => RefundStatus::PENDING->value,
            'destination' => RefundDestination::ORIGINAL_PAYMENT->value,
            'settled_at' => null,
            'created_at' => $this->at,
            'updated_at' => $this->at,
        ]);

        CreditNote::create([
            'tenant_id' => $tenantId,
            'credit_note_number' => 'CN-TEST-0001',
            'invoice_id' => $invoice->id,
            'refund_id' => $refundR->id,
            'subtotal' => '30.00',
            'tax_total' => '0.00',
            'grand_total' => '30.00',
            'issued_at' => $this->at->addHour(),
        ]);

        $feeA1 = $this->createCommission($orderA1, $itemA1, $this->vendorA->id, '120.00', '12.00', CommissionStatus::AVAILABLE);
        $this->createCommission($orderA1, $itemA2, $this->vendorA->id, '70.00', '7.00', CommissionStatus::SETTLED);
        $this->createCommission($orderB1, $itemB1, $this->vendorB->id, '95.00', '9.50', CommissionStatus::AVAILABLE);
        $this->createCommission($orderX, $itemX, $this->vendorA->id, '999.00', '3.00', CommissionStatus::REVERSED);

        CommissionAdjustment::factory()->create([
            'tenant_id' => $tenantId,
            'vendor_id' => $this->vendorA->id,
            'order_id' => $orderA1->id,
            'order_item_id' => $itemA1->id,
            'refund_id' => $refundR->id,
            'order_item_commission_id' => $feeA1->id,
            'type' => CommissionAdjustmentType::REFUND->value,
            'currency_id' => 1,
            'amount' => '-3.00',
            'reason' => 'Refund clawback',
            'created_at' => $this->at->addHour(),
        ]);
    }

    /** @param array<string, string> $totals */
    private function createPaidOrder(?int $invoiceId, array $totals, ?int $vendorId = null): Order
    {
        return Order::factory()->create([
            'tenant_id' => $this->tenant->id,
            'vendor_id' => $vendorId,
            'invoice_id' => $invoiceId,
            'currency_id' => 1,
            'status' => OrderStatus::CONFIRMED->value,
            'payment_status' => OrderPaymentStatus::PAID->value,
            'paid_at' => $this->at,
            'placed_at' => $this->at,
            'payable_total' => $totals['grand_total'],
            'refunded_total' => '0.00',
        ] + $totals);
    }

    private function createItem(Order $order, ?int $vendorId, int $productId, string $lineTotal, string $refundedAmount = '0.00'): OrderItem
    {
        return OrderItem::factory()->create([
            'order_id' => $order->id,
            'tenant_id' => $this->tenant->id,
            'product_id' => $productId,
            'variant_id' => null,
            'vendor_id' => $vendorId,
            'product_name' => "Product {$productId}",
            'quantity' => 1,
            'unit_price' => $lineTotal,
            'tax_amount' => '0.00',
            'line_total' => $lineTotal,
            'refunded_amount' => $refundedAmount,
            'refunded_qty' => $refundedAmount === '0.00' ? 0 : 1,
        ]);
    }

    private function createInvoiceItem(int $invoiceId, OrderItem $orderItem, int $vendorId, string $lineTotal): InvoiceItem
    {
        return InvoiceItem::create([
            'invoice_id' => $invoiceId,
            'order_item_id' => $orderItem->id,
            'product_id' => $orderItem->product_id,
            'vendor_id' => $vendorId,
            'sku' => "SKU-{$orderItem->product_id}",
            'quantity' => 1,
            'unit_price' => $lineTotal,
            'line_subtotal' => $lineTotal,
            'discount_amount' => '0.00',
            'tax_amount' => '0.00',
            'line_total' => $lineTotal,
            'tax_rate' => '0.00',
        ]);
    }

    private function createCommission(Order $order, OrderItem $item, int $vendorId, string $gross, string $commission, CommissionStatus $status): OrderItemCommission
    {
        return OrderItemCommission::factory()->create([
            'tenant_id' => $this->tenant->id,
            'order_id' => $order->id,
            'order_item_id' => $item->id,
            'vendor_id' => $vendorId,
            'gross_amount' => $gross,
            'commission_base_amount' => $gross,
            'commission_amount' => $commission,
            'currency_id' => 1,
            'status' => $status->value,
            'settled_at' => $status === CommissionStatus::SETTLED ? $this->at->addHour() : null,
            'created_at' => $this->at,
        ]);
    }
}
