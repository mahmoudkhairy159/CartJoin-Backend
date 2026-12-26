<?php

declare(strict_types=1);

namespace Modules\Reports\Tests\Feature;

use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Commission\App\Enums\CommissionAdjustmentType;
use Modules\Commission\App\Enums\CommissionStatus;
use Modules\Commission\App\Models\CommissionAdjustment;
use Modules\Commission\App\Models\OrderItemCommission;
use Modules\Coupon\App\Enums\CouponType;
use Modules\Coupon\App\Models\Coupon;
use Modules\Invoice\App\Enums\InvoiceStatus;
use Modules\Invoice\App\Models\CreditNote;
use Modules\Invoice\App\Models\Invoice;
use Modules\Invoice\App\Models\InvoiceItem;
use Modules\Order\App\Enums\OrderStatus;
use Modules\Order\App\Enums\PaymentStatus as OrderPaymentStatus;
use Modules\Order\App\Models\Order;
use Modules\Order\App\Models\OrderItem;
use Modules\Payment\App\Enums\PaymentGatewayProvider;
use Modules\Payment\App\Enums\PaymentIntentStatus;
use Modules\Payment\App\Enums\PaymentStatus;
use Modules\Payment\App\Models\Payment;
use Modules\Payment\App\Models\PaymentIntent;
use Modules\Product\App\Models\Product;
use Modules\Product\App\Models\ProductVariant;
use Modules\Refund\App\Enums\RefundDestination;
use Modules\Refund\App\Enums\RefundStatus;
use Modules\Refund\App\Models\Refund;
use Modules\Refund\App\Models\RefundItem;
use Modules\Reports\App\Contracts\ReportServiceInterface;
use Modules\Tenant\App\Models\Tenant;
use Modules\User\App\Models\TenantCustomer;
use Modules\User\App\Models\User;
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

    public function test_gift_card_funding_is_reported_as_payment_activity_without_merchandise_revenue(): void
    {
        $invoice = Invoice::create([
            'tenant_id' => $this->tenant->id,
            'invoice_number' => 'INV-REPORT-GIFT-CARD',
            'currency_id' => 1,
            'subtotal' => '80.00',
            'grand_total' => '80.00',
            'status' => InvoiceStatus::PAID->value,
            'issued_at' => $this->at,
            'paid_at' => $this->at,
        ]);
        $order = $this->createPaidOrder($invoice->id, [
            'subtotal' => '80.00', 'discount_total' => '0.00', 'tax_total' => '0.00',
            'shipping_total' => '0.00', 'grand_total' => '80.00',
        ]);
        $order->update(['is_gift_card_purchase' => 1]);
        $payment = Payment::factory()->create([
            'tenant_id' => $this->tenant->id, 'order_id' => null, 'invoice_id' => $invoice->id,
            'provider' => PaymentGatewayProvider::PAYMOB, 'amount' => '80.00', 'currency_id' => 1,
            'status' => PaymentStatus::REFUNDED, 'paid_at' => $this->at, 'created_at' => $this->at,
        ]);
        Refund::factory()->create([
            'tenant_id' => $this->tenant->id, 'order_id' => $order->id, 'payment_id' => $payment->id,
            'amount' => '80.00', 'currency_id' => 1, 'status' => RefundStatus::SUCCEEDED->value,
            'destination' => RefundDestination::ORIGINAL_PAYMENT->value, 'settled_at' => $this->at, 'created_at' => $this->at,
        ]);

        $revenue = $this->generate('revenue');
        $profit = $this->generate('profit')['currency_rows'][0];
        $this->assertSame('350.00', $revenue['paid_total']);
        $this->assertSame('30.00', $revenue['refunded_total']);
        $this->assertSame('350.00', $profit['gross_sales']);
        $this->assertSame('30.00', $profit['refunds']);
        $this->assertSame(3, array_sum($this->generate('payments')['by_status']));
        $this->assertSame('110.00', $this->generate('refunds')['refunded_total']);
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

    public function test_vendor_currency_rows_do_not_disclose_tenant_funding_or_a_siblings_share(): void
    {
        $a = $this->generate('revenue', $this->vendorA->id)['by_currency'];
        $b = $this->generate('revenue', $this->vendorB->id)['by_currency'];
        self::assertCount(1, $a);
        self::assertCount(1, $b);
        self::assertSame('200.00', $a[0]['paid_total']);
        self::assertSame('170.00', $a[0]['net_revenue']);
        self::assertSame('100.00', $b[0]['paid_total']);
        self::assertSame('100.00', $b[0]['net_revenue']);
        self::assertNotContains('300.00', $a[0]['gross_by_provider']);
        self::assertNotContains('50.00', $a[0]['gross_by_provider']);
        self::assertSame('350.00', $this->generate('revenue')['by_currency'][0]['paid_total']);
    }

    public function test_seller_provider_breakdown_uses_only_its_frozen_share_of_a_split_charge(): void
    {
        $payment = Payment::where('tenant_id', $this->tenant->id)->where('provider_transaction_id', 'txn-test-1')->sole();
        $intent = PaymentIntent::query()->create([
            'tenant_id' => $this->tenant->id, 'invoice_id' => $payment->invoice_id,
            'provider' => PaymentGatewayProvider::PAYMOB->value, 'status' => PaymentIntentStatus::SUCCEEDED,
            'amount' => '300.00', 'currency_id' => 1,
        ]);
        foreach (Order::where('tenant_id', $this->tenant->id)->where('invoice_id', $payment->invoice_id)->get() as $order) {
            $intent->orderAllocations()->create([
                'tenant_id' => $this->tenant->id, 'order_id' => $order->id, 'currency_id' => 1,
                'external_amount' => $order->grand_total, 'wallet_amount' => '0.00', 'gift_card_amount' => '0.00',
            ]);
        }
        $payment->update(['payment_intent_id' => $intent->id, 'metadata' => ['has_order_allocations' => true]]);

        foreach ([[$this->vendorA, '200.00'], [$this->vendorB, '100.00']] as [$seller, $amount]) {
            $currency = $this->generate('revenue', $seller->id)['by_currency'][0];
            self::assertSame([$amount], array_values($currency['gross_by_provider']));
            self::assertSame(1, $currency['payment_count']);
        }

        $payment->update(['metadata' => []]);
        self::assertSame([], $this->generate('revenue', $this->vendorA->id)['by_currency'][0]['gross_by_provider']);
        $payment->update(['metadata' => ['has_order_allocations' => true]]);
        $intent->update(['provider' => PaymentGatewayProvider::COD->value]);
        self::assertSame([], $this->generate('revenue', $this->vendorA->id)['by_currency'][0]['gross_by_provider']);
    }

    public function test_seller_net_external_counts_loyalty_once_for_mixed_checkout_versions(): void
    {
        $order = Order::where('tenant_id', $this->tenant->id)->where('vendor_id', $this->vendorA->id)->whereNotNull('paid_at')->sole();
        $order->update(['pricing_snapshot_version' => 4, 'wallet_total' => '5.00', 'gift_card_total' => '10.00', 'loyalty_discount_total' => '15.00']);
        $this->createPaidOrder(null, [
            'grand_total' => '20.00', 'pricing_snapshot_version' => 3, 'loyalty_discount_total' => '5.00',
        ], $this->vendorA->id);
        $currency = $this->generate('revenue', $this->vendorA->id)['by_currency'][0];
        // Current 200 - 5 - 10 - 15, legacy 20 already discounted, 30 external refund.
        self::assertSame('160.00', $currency['net_external']);
    }

    public function test_inventory_aggregates_owned_balances_in_one_query_without_following_foreign_variants(): void
    {
        $location = \DB::table('inventory_locations')->insertGetId(['tenant_id' => $this->tenant->id, 'code' => 'REPORTS']);
        foreach ([[$this->tenant, 7, 2, 5], [$this->tenant, 4, 4, null], [Tenant::factory()->create(), 99, 9, 100]] as [$store, $onHand, $reserved, $threshold]) {
            $product = Product::factory()->create(['tenant_id' => $store->id, 'vendor_id' => $this->vendorA->id]);
            $variant = ProductVariant::factory()->create(['tenant_id' => $store->id, 'product_id' => $product->id]);
            \DB::table('inventory_balances')->insert([
                'tenant_id' => $this->tenant->id, 'location_id' => $location, 'variant_id' => $variant->id,
                'on_hand' => $onHand, 'reserved' => $reserved, 'low_stock_threshold' => $threshold,
            ]);
        }
        \DB::enableQueryLog();
        try {
            $inventory = $this->generate('inventory', $this->vendorA->id);
            self::assertSame(['on_hand' => 11, 'reserved' => 6, 'low_stock' => 1, 'out_of_stock' => 1], $inventory);
            self::assertCount(1, array_filter(\DB::getQueryLog(), fn ($row) => str_contains($row['query'], 'inventory_balances')));
        } finally {
            \DB::disableQueryLog();
        }
    }

    public function test_store_customer_counts_include_the_reporting_day_until_the_next_local_midnight(): void
    {
        $store = Tenant::factory()->create();
        foreach ([$this->at, $this->at->addDay()] as $createdAt) {
            $buyer = User::factory()->create(['tenant_id' => $store->id, 'is_guest' => 0]);
            TenantCustomer::query()->updateOrCreate(
                ['tenant_id' => $store->id, 'user_id' => $buyer->id],
                ['is_active' => 1, 'blocked' => 0],
            )->forceFill(['created_at' => $createdAt])->saveOrFail();
        }

        self::assertSame(1, $this->generate('users', tenantId: $store->id)['new_users']);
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
        $data = $this->generate('profit')['currency_rows'][0];

        $this->assertSame('350.00', $data['gross_sales']);
        $this->assertSame('30.00', $data['refunds']);
        $this->assertSame('320.00', $data['net_sales']);
        $this->assertSame('10.00', $data['discounts']);
        $this->assertSame('20.00', $data['tax_collected']);
        $this->assertSame('5.00', $data['shipping_collected']);
        $this->assertSame('28.50', $data['commission_earned']);
        $this->assertSame('-3.00', $data['commission_adjustments']);
        $this->assertSame('25.50', $data['net_commission']);
        $this->assertSame('0.00', $data['closed_statement_movement']);
        $this->assertSame('0.00', $data['vendor_paid']);
        $this->assertArrayNotHasKey('vendor_payable', $data);
        $this->assertSame(3, $data['order_count']);
        $this->assertSame(1, $data['refund_count']);
    }

    public function test_profit_report_vendor_scope(): void
    {
        $vendorA = $this->generate('profit', $this->vendorA->id)['currency_rows'][0];

        $this->assertSame('200.00', $vendorA['gross_sales']);
        $this->assertSame('30.00', $vendorA['refunds']);
        $this->assertSame('170.00', $vendorA['net_sales']);
        $this->assertSame('16.00', $vendorA['net_commission']);
        $this->assertSame('0.00', $vendorA['vendor_paid']);
        $this->assertSame(1, $vendorA['order_count']);
        $this->assertSame(1, $vendorA['refund_count']);

        $vendorB = $this->generate('profit', $this->vendorB->id)['currency_rows'][0];
        $this->assertSame('100.00', $vendorB['gross_sales']);
        $this->assertSame('0.00', $vendorB['refunds']);
        $this->assertSame('9.50', $vendorB['net_commission']);
        $this->assertSame(1, $vendorB['order_count']);
    }

    public function test_profit_report_is_isolated_per_tenant(): void
    {
        $otherTenant = Tenant::factory()->create();

        $data = $this->generate('profit', null, self::PERIOD, self::PERIOD, $otherTenant->id);

        $this->assertSame([], $data['currency_rows']);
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

    public function test_shared_coupon_counts_once_and_reports_each_vendors_frozen_amount(): void
    {
        $invoice = Invoice::where('tenant_id', $this->tenant->id)->where('invoice_number', 'INV-TEST-0001')->firstOrFail();
        $coupon = Coupon::create(['tenant_id' => $this->tenant->id, 'code' => 'REPORT17',
            'type' => CouponType::FIXED, 'value' => '27.00']);
        Order::where('tenant_id', $this->tenant->id)->where('invoice_id', $invoice->id)
            ->where('vendor_id', $this->vendorA->id)->update(['coupon_id' => $coupon->id, 'coupon_discount' => '10.00', 'coupon_shipping_discount' => '2.00']);
        Order::where('tenant_id', $this->tenant->id)->where('invoice_id', $invoice->id)
            ->where('vendor_id', $this->vendorB->id)->update(['coupon_id' => $coupon->id, 'coupon_discount' => '4.00', 'coupon_shipping_discount' => '1.00']);
        Order::factory()->create(['tenant_id' => $this->tenant->id, 'invoice_id' => $invoice->id, 'vendor_id' => null,
            'currency_id' => 1, 'coupon_id' => $coupon->id, 'coupon_discount' => '10.00',
            'status' => OrderStatus::CANCELLED, 'payment_status' => OrderPaymentStatus::FAILED, 'paid_at' => null]);

        \DB::table('coupon_redemptions')->insert([
            'coupon_id' => $coupon->id, 'tenant_id' => $this->tenant->id,
            'invoice_id' => $invoice->id, 'currency_id' => 1, 'coupon_code' => $coupon->code,
            'discount_amount' => '27.00', 'shipping_discount_amount' => '3.00', 'status' => 'confirmed',
            'confirmed_at' => $this->at, 'created_at' => $this->at->subDay(),
        ]);

        $tenant = $this->generate('coupons');
        $vendorA = $this->generate('coupons', $this->vendorA->id);
        $vendorB = $this->generate('coupons', $this->vendorB->id);
        self::assertSame(['17.00', '12.00', '5.00'], [$tenant['discount_total'], $vendorA['discount_total'], $vendorB['discount_total']]);
        self::assertSame([1, 1, 1], [$tenant['redemption_count'], $vendorA['redemption_count'], $vendorB['redemption_count']]);
        self::assertSame('2.00', $vendorA['currency_totals'][0]['shipping_discount_total']);
        self::assertSame('0.00', $this->generate('coupons', $this->vendorB->id, tenantId: Tenant::factory()->create()->id)['discount_total']);
        self::assertSame([0, 1, 1, '30.00'], array_values(array_intersect_key(
            $tenant['campaigns'][0],
            array_flip(['reserved_uses', 'confirmed_uses', 'refund_count', 'refunded_total']),
        )));
        $byVendor = collect($tenant['campaign_vendors'])->keyBy('vendor_id');
        self::assertSame('30.00', $byVendor[$this->vendorA->id]['refunded_total']);
        self::assertSame('0.00', $byVendor[$this->vendorB->id]['refunded_total']);
        self::assertArrayNotHasKey('campaign_vendors', $vendorA);

        \DB::table('currencies')->insertOrIgnore(['id' => 1, 'code' => 'USD']);
        $alternateCurrency = \DB::table('currencies')->insertGetId(['code' => 'XTS']);
        $pendingInvoice = Invoice::create([
            'tenant_id' => $this->tenant->id, 'invoice_number' => 'INV-REPORT-HOLD', 'currency_id' => $alternateCurrency,
            'subtotal' => '10.00', 'grand_total' => '6.00', 'status' => InvoiceStatus::ISSUED->value,
        ]);
        foreach ([$this->vendorA, $this->vendorB] as $vendor) {
            Order::factory()->create([
                'tenant_id' => $this->tenant->id, 'vendor_id' => $vendor->id, 'invoice_id' => $pendingInvoice->id,
                'currency_id' => $alternateCurrency, 'coupon_id' => $coupon->id, 'coupon_discount' => '2.00',
            ]);
        }
        \DB::table('coupon_redemptions')->insert([
            'coupon_id' => $coupon->id, 'tenant_id' => $this->tenant->id,
            'invoice_id' => $pendingInvoice->id, 'currency_id' => $alternateCurrency, 'coupon_code' => 'REPORT17',
            'discount_amount' => '4.00', 'status' => 'pending', 'created_at' => $this->at,
        ]);
        $coupon->update(['code' => 'RENAMED']);

        $campaigns = collect($this->generate('coupons')['campaigns'])->keyBy('currency_id');
        self::assertSame('REPORT17', $campaigns[1]['coupon_code']);
        $hold = $campaigns[$alternateCurrency];
        self::assertSame('XTS', $hold['currency_code']);
        self::assertSame(1, $hold['reserved_uses']);
        self::assertSame(0, $hold['confirmed_uses']);
        self::assertSame('0.00', $hold['discount_total']);
        self::assertSame(1, collect($this->generate('coupons', $this->vendorB->id)['campaigns'])->firstWhere('currency_id', $alternateCurrency)['reserved_uses']);

        $nextDay = $this->at->addDay();
        Refund::where('tenant_id', $this->tenant->id)->where('status', RefundStatus::SUCCEEDED)->update(['settled_at' => $nextDay]);
        $refundOnly = $this->generate('coupons', start: $nextDay->toDateString(), end: $nextDay->toDateString())['campaigns'];
        self::assertCount(1, $refundOnly);
        self::assertSame(0, $refundOnly[0]['confirmed_uses']);
        self::assertSame('30.00', $refundOnly[0]['refunded_total']);

        Order::where('tenant_id', $this->tenant->id)->where('invoice_id', $pendingInvoice->id)
            ->update(['payment_status' => OrderPaymentStatus::PAID->value, 'paid_at' => $this->at]);
        \DB::table('coupon_redemptions')->where('invoice_id', $pendingInvoice->id)
            ->update(['status' => 'confirmed', 'confirmed_at' => $this->at]);
        $multipleCurrencies = $this->generate('coupons');
        self::assertSame(2, $multipleCurrencies['redemption_count']);
        self::assertNull($multipleCurrencies['discount_total']);
        self::assertSame(['17.00', '4.00'], array_column($multipleCurrencies['currency_totals'], 'discount_total'));
    }

    public function test_coupon_batch_report_rolls_up_codes_in_each_seller_scope(): void
    {
        $batchId = \DB::table('coupon_batches')->insertGetId([
            'tenant_id' => $this->tenant->id, 'name' => 'Store welcome', 'quantity' => 3,
            'request_id' => (string) \Illuminate\Support\Str::uuid(), 'request_hash' => str_repeat('0', 64),
        ]);
        $invoice = Invoice::where('tenant_id', $this->tenant->id)->where('invoice_number', 'INV-TEST-0001')->firstOrFail();
        $coupon = Coupon::create(['tenant_id' => $this->tenant->id, 'coupon_batch_id' => $batchId,
            'code' => 'BATCH-FIRST', 'type' => CouponType::FIXED, 'value' => '15.00', 'usage_limit_global' => 1]);

        Order::where('invoice_id', $invoice->id)->where('tenant_id', $this->tenant->id)->update([
            'coupon_id' => $coupon->id, 'coupon_discount' => '5.00',
        ]);
        \DB::table('coupon_redemptions')->insert([
            'coupon_id' => $coupon->id, 'tenant_id' => $this->tenant->id, 'invoice_id' => $invoice->id,
            'currency_id' => 1, 'coupon_code' => $coupon->code, 'discount_amount' => '10.00',
            'status' => 'confirmed', 'confirmed_at' => $this->at, 'created_at' => $this->at,
        ]);
        $otherCode = Coupon::create(['tenant_id' => $this->tenant->id, 'coupon_batch_id' => $batchId,
            'code' => 'BATCH-SECOND', 'type' => CouponType::FIXED, 'value' => '4.00', 'usage_limit_global' => 1]);
        $order = Order::factory()->create(['tenant_id' => $this->tenant->id, 'vendor_id' => $this->vendorB->id,
            'currency_id' => 1, 'coupon_id' => $otherCode->id, 'coupon_discount' => '4.00']);
        \DB::table('coupon_redemptions')->insert([
            'coupon_id' => $otherCode->id, 'tenant_id' => $this->tenant->id, 'order_id' => $order->id,
            'currency_id' => 1, 'coupon_code' => $otherCode->code, 'discount_amount' => '4.00',
            'status' => 'pending', 'created_at' => $this->at,
        ]);

        $snapshot = $this->generate('coupons');
        self::assertSame([$batchId, $batchId], array_column($snapshot['campaigns'], 'batch_id'));
        self::assertCount(1, $snapshot['batches']);
        $summary = $snapshot['batches'][0];
        self::assertSame('Store welcome', $summary['batch_name']);
        self::assertSame(1, $summary['reserved_uses']);
        self::assertSame(1, $summary['confirmed_uses']);
        self::assertSame('10.00', $summary['discount_total']);
        self::assertSame('30.00', $summary['refunded_total']);
        $vendors = collect($snapshot['batch_vendors'])->keyBy('vendor_id');
        self::assertSame(0, $vendors[$this->vendorA->id]['reserved_uses']);
        self::assertSame(1, $vendors[$this->vendorB->id]['reserved_uses']);
        self::assertSame('5.00', $vendors[$this->vendorB->id]['discount_total']);
        $vendor = $this->generate('coupons', $this->vendorA->id);
        self::assertSame('5.00', $vendor['batches'][0]['discount_total']);
        self::assertArrayNotHasKey('batch_vendors', $vendor);
        self::assertSame([], $this->generate('coupons', tenantId: Tenant::factory()->create()->id)['batches']);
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
        // payment (see CommerceReportReadRepository::scopeVendorPayments()).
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
