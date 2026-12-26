<?php

declare(strict_types=1);

namespace Modules\Reports\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Modules\Commission\App\Contracts\CommissionFinanceReportInterface;
use Modules\Commission\App\Enums\CommissionAdjustmentType as Type;
use Modules\Commission\App\Enums\CommissionStatus;
use Modules\Commission\App\Models\CommissionAdjustment;
use Modules\Commission\App\Models\OrderItemCommission;
use Modules\Currency\App\Models\Currency;
use Modules\Order\App\Enums\PaymentStatus;
use Modules\Order\App\Models\Order;
use Modules\Order\App\Models\OrderItem;
use Modules\Refund\App\Enums\RefundStatus;
use Modules\Refund\App\Models\Refund;
use Modules\Refund\App\Models\RefundItem;
use Modules\Reports\App\Services\Generators\DatabaseReportGenerator;
use Modules\Tenant\App\Models\Tenant;
use Modules\Vendor\App\Models\Vendor;
use Tests\TestCase;

final class ProfitFeeAttributionTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;

    private Vendor $vendor;

    private Currency $currency;

    protected function setUp(): void
    {
        parent::setUp();
        $this->tenant = Tenant::factory()->create();
        $this->vendor = Vendor::factory()->create();
        $this->currency = Currency::factory()->create();
    }

    private function fee(array $overrides = []): OrderItemCommission
    {
        $tenant = (int) ($overrides['tenant_id'] ?? $this->tenant->id);
        $vendor = (int) ($overrides['vendor_id'] ?? $this->vendor->id);
        $currency = (int) ($overrides['currency_id'] ?? $this->currency->id);
        $order = Order::factory()->create(['tenant_id' => $tenant, 'vendor_id' => $vendor, 'currency_id' => $currency, 'grand_total' => '100.00', 'payment_status' => PaymentStatus::PAID, 'paid_at' => '2026-11-19 09:00:00']);
        $item = OrderItem::factory()->create(['tenant_id' => $tenant, 'order_id' => $order->id, 'vendor_id' => $vendor, 'product_id' => null, 'variant_id' => null, 'line_total' => '100.00']);

        return OrderItemCommission::factory()->create(array_replace(['tenant_id' => $tenant, 'vendor_id' => $vendor, 'currency_id' => $this->currency->id, 'order_id' => $order->id, 'order_item_id' => $item->id, 'commission_amount' => '10.00', 'status' => CommissionStatus::AVAILABLE, 'created_at' => '2026-11-19 10:00:00', 'available_at' => '2026-11-19 10:00:00'], $overrides));
    }

    private function reversal(OrderItemCommission $fee, array $overrides = []): CommissionAdjustment
    {
        $refund = Refund::factory()->create(['tenant_id' => $fee->tenant_id, 'order_id' => $fee->order_id, 'currency_id' => $fee->currency_id, 'status' => RefundStatus::SUCCEEDED, 'amount' => '100.00', 'settled_at' => '2026-11-19 11:00:00']);
        RefundItem::factory()->create(['refund_id' => $refund->id, 'order_item_id' => $fee->order_item_id, 'amount' => '100.00']);

        return CommissionAdjustment::factory()->create(array_replace(['tenant_id' => $fee->tenant_id, 'vendor_id' => $fee->vendor_id, 'currency_id' => $fee->currency_id, 'order_id' => $fee->order_id, 'order_item_id' => $fee->order_item_id, 'order_item_commission_id' => $fee->id, 'refund_id' => $refund->id, 'type' => Type::REFUND, 'amount' => '-10.00', 'created_at' => '2026-11-19 11:00:00'], $overrides));
    }

    private function manual(string $amount, Type $type = Type::MANUAL, array $overrides = []): void
    {
        CommissionAdjustment::factory()->create(array_replace(['tenant_id' => $this->tenant->id, 'vendor_id' => $this->vendor->id, 'currency_id' => $this->currency->id, 'type' => $type, 'amount' => $amount, 'created_at' => '2026-11-19 12:00:00'], $overrides));
    }

    private function report(?int $vendorId = null, string $day = '2026-11-19', ?int $tenantId = null): array
    {
        $response = $this->payload($vendorId, $day, $tenantId);

        return array_column($response['currency_rows'], null, 'currency_id')[$this->currency->id];
    }

    private function payload(?int $vendorId = null, string $day = '2026-11-19', ?int $tenantId = null): array
    {
        return app()->make(DatabaseReportGenerator::class, ['reportKey' => 'profit'])->generate($tenantId ?? (int) $this->tenant->id, $vendorId, $day, $day);
    }

    public function test_signed_manual_vendor_balances_never_become_platform_fees_or_profit(): void
    {
        $this->fee();
        $before = $this->report();
        $this->manual('20.00');
        $this->manual('-5.00', Type::CORRECTION);
        $this->manual('2.00', Type::GOODWILL);
        $after = $this->report();
        foreach (['net_commission', 'closed_statement_movement', 'vendor_paid'] as $key) {
            $this->assertSame($before[$key], $after[$key]);
        }
        $this->assertSame('10.00', $after['net_commission']);
        $this->assertSame('0.00', $after['commission_adjustments']);
        $this->assertSame('17.00', $after['manual_vendor_adjustments']);
        $this->assertSame(3, $after['manual_vendor_adjustment_count']);
        $vendor = $this->report((int) $this->vendor->id);
        $this->assertSame('10.00', $vendor['net_commission']);
        $this->assertSame('17.00', $vendor['manual_vendor_adjustments']);
        $this->assertSame(3, $vendor['manual_vendor_adjustment_count']);
    }

    public function test_full_reversal_keeps_original_earned_fee_and_subtracts_negative_reversal_once(): void
    {
        $fee = $this->fee(['status' => CommissionStatus::REVERSED]);
        $this->reversal($fee);
        $r = $this->report();
        $this->assertSame('10.00', $r['commission_earned']);
        $this->assertSame('-10.00', $r['commission_adjustments']);
        $this->assertSame('0.00', $r['net_commission']);
    }

    public function test_pending_and_unfunded_reversed_snapshots_cannot_claim_earned_fees_or_fee_reversals(): void
    {
        foreach ([CommissionStatus::PENDING, CommissionStatus::REVERSED] as $status) {
            $fee = $this->fee(['status' => $status, 'available_at' => null, 'settled_at' => null]);
            $this->reversal($fee);
        }
        $r = $this->report();
        $this->assertSame('0.00', $r['commission_earned']);
        $this->assertSame('0.00', $r['commission_adjustments']);
        $this->assertSame('0.00', $r['net_commission']);
    }

    public function test_early_reversal_is_recognized_with_later_funding_not_lost_in_earlier_closed_window(): void
    {
        $fee = $this->fee(['status' => CommissionStatus::REVERSED, 'created_at' => '2026-11-18 10:00:00', 'available_at' => '2026-11-20 10:00:00']);
        $this->reversal($fee);
        $early = $this->report();
        $this->assertSame('0.00', $early['commission_earned']);
        $this->assertSame('0.00', $early['commission_adjustments']);
        $later = $this->report(day: '2026-11-20');
        $this->assertSame('10.00', $later['commission_earned']);
        $this->assertSame('-10.00', $later['commission_adjustments']);
        $this->assertSame('0.00', $later['net_commission']);
    }

    public function test_automatic_return_reversal_is_negative_fee_effect_and_manual_references_do_not_change_type(): void
    {
        $fee = $this->fee();
        $this->reversal($fee, ['type' => Type::RETURN, 'amount' => '-2.00']);
        $this->manual('12.00', Type::MANUAL, ['order_id' => $fee->order_id, 'order_item_id' => $fee->order_item_id, 'order_item_commission_id' => $fee->id]);
        $r = $this->report();
        $this->assertSame('-2.00', $r['commission_adjustments']);
        $this->assertSame('8.00', $r['net_commission']);
        $this->assertSame('12.00', $r['manual_vendor_adjustments']);
    }

    public function test_malformed_positive_unlinked_or_wrong_owner_reversals_cannot_affect_platform_fees(): void
    {
        $fee = $this->fee();
        $this->reversal($fee, ['amount' => '5.00']);
        $this->reversal($fee, ['order_item_commission_id' => null]);
        $this->reversal($fee, ['vendor_id' => Vendor::factory()->create()->id]);
        $this->reversal($fee, ['currency_id' => Currency::factory()->create()->id]);
        $r = $this->report();
        $this->assertSame('0.00', $r['commission_adjustments']);
        $this->assertNull($r['net_commission']);
        $this->assertFalse($r['fee_summary_complete']);
        $this->assertSame(3, $r['unknown_automatic_adjustment_count']);
    }

    public function test_scope_and_period_are_applied_independently_to_fee_and_manual_totals(): void
    {
        $this->fee();
        $otherVendor = Vendor::factory()->create();
        $otherTenant = Tenant::factory()->create();
        $this->fee(['vendor_id' => $otherVendor->id, 'commission_amount' => '90.00']);
        $this->fee(['tenant_id' => $otherTenant->id, 'commission_amount' => '900.00']);
        $this->manual('3.00');
        $this->manual('80.00', Type::MANUAL, ['vendor_id' => $otherVendor->id]);
        $this->manual('900.00', Type::MANUAL, ['tenant_id' => $otherTenant->id]);
        $this->manual('60.00', Type::MANUAL, ['created_at' => '2026-11-20 12:00:00']);
        $own = $this->report((int) $this->vendor->id);
        $this->assertSame('10.00', $own['net_commission']);
        $this->assertSame('3.00', $own['manual_vendor_adjustments']);
        $this->assertSame(1, $own['manual_vendor_adjustment_count']);
        $tenant = $this->report();
        $this->assertSame('100.00', $tenant['net_commission']);
        $this->assertSame('83.00', $tenant['manual_vendor_adjustments']);
    }

    public function test_admin_and_profit_reports_keep_currency_and_frozen_categories_separate(): void
    {
        $otherCurrency = Currency::factory()->create();
        $this->fee(['commission_amount' => '1.20', 'base_components' => ['category_id' => 39], 'available_at' => '2026-11-19 23:59:59.999999']);
        $this->fee(['commission_amount' => '40.00', 'currency_id' => $otherCurrency->id, 'base_components' => []]);
        $this->fee(['commission_amount' => '100.00', 'available_at' => '2026-11-20 00:00:00']);
        $this->manual('21.00', overrides: ['currency_id' => $otherCurrency->id]);

        $profit = array_column($this->payload()['currency_rows'], null, 'currency_id');
        $commission = app(CommissionFinanceReportInterface::class)->forAdmin((int) $this->tenant->id, '2026-11-19', '2026-11-19');
        $byCurrency = array_column($commission['currency_rows'], null, 'currency_id');
        $this->assertArrayNotHasKey('take_rate', $commission);
        $this->assertSame('1.20', $profit[$this->currency->id]['net_commission']);
        $this->assertSame('40.00', $profit[$otherCurrency->id]['net_commission']);
        $this->assertSame('21.00', $profit[$otherCurrency->id]['manual_vendor_adjustments']);
        $this->assertSame('0.00', $profit[$this->currency->id]['closed_statement_movement']);
        $this->assertSame('1.20', $byCurrency[$this->currency->id]['net_commission']);
        $this->assertSame([['category_id' => 39, 'commission_count' => 1, 'gross_commission' => '1.20']], $byCurrency[$this->currency->id]['by_category']);
        $this->assertSame([['category_id' => null, 'commission_count' => 1, 'gross_commission' => '40.00']], $byCurrency[$otherCurrency->id]['by_category']);
    }

    public function test_succeeded_refund_awaiting_fee_effect_prevents_a_complete_net_fee(): void
    {
        $fee = $this->fee();
        $refund = Refund::factory()->create([
            'tenant_id' => $fee->tenant_id, 'order_id' => $fee->order_id, 'currency_id' => $fee->currency_id,
            'status' => RefundStatus::SUCCEEDED, 'amount' => '40.00', 'settled_at' => '2026-11-19 11:00:00',
        ]);
        $refund->forceFill(['effects_requested_at' => '2026-11-19 11:00:00', 'effects_published_at' => null])->save();
        RefundItem::factory()->create(['refund_id' => $refund->id, 'order_item_id' => $fee->order_item_id, 'amount' => '40.00']);

        $profit = $this->report((int) $this->vendor->id);
        $admin = app(CommissionFinanceReportInterface::class)->forAdmin((int) $this->tenant->id, '2026-11-19', '2026-11-19');
        $this->assertSame('10.00', $profit['commission_earned']);
        $this->assertSame(1, $profit['pending_refund_effect_count']);
        $this->assertFalse($profit['fee_summary_complete']);
        $this->assertNull($profit['net_commission']);
        $this->assertNull($admin['currency_rows'][0]['clawback_ratio']['clawback_ratio']);
    }

    public function test_repeated_profit_reads_never_change_financial_rows(): void
    {
        $fee = $this->fee(['status' => CommissionStatus::REVERSED]);
        $this->reversal($fee);
        $this->manual('-4.00');
        $tables = ['orders', 'payments', 'refunds', 'order_item_commissions', 'commission_adjustments'];
        $before = [];
        foreach ($tables as $table) {
            $before[$table] = DB::table($table)->orderBy('id')->get()->toJson();
        }
        $this->report();
        $this->report((int) $this->vendor->id);
        foreach ($tables as $table) {
            $this->assertSame($before[$table], DB::table($table)->orderBy('id')->get()->toJson());
        }
    }

    public function test_no_charge_confirmation_and_manual_credit_do_not_create_platform_commission(): void
    {
        $fee = $this->fee(['status' => CommissionStatus::PENDING, 'available_at' => null]);
        Order::query()->whereKey($fee->order_id)->update(['grand_total' => '0.00', 'payment_status' => PaymentStatus::PENDING->value, 'paid_at' => null]);
        $this->manual('20.00');
        $result = $this->report();
        $this->assertSame('0.00', $result['gross_sales']);
        $this->assertSame('0.00', $result['commission_earned']);
        $this->assertSame('0.00', $result['net_commission']);
        $this->assertSame('20.00', $result['manual_vendor_adjustments']);
    }
}
