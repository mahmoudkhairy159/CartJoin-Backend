<?php

declare(strict_types=1);

namespace Modules\Commission\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Commission\App\Actions\CreateCommissionAdjustmentAction;
use Modules\Commission\App\Actions\CreateOrderItemCommissionAction;
use Modules\Commission\App\Actions\ReverseCommissionAction;
use Modules\Commission\App\DTOs\CommissionAdjustmentData;
use Modules\Commission\App\Enums\CommissionAdjustmentType;
use Modules\Commission\App\Enums\CommissionStatus;
use Modules\Commission\App\Models\CommissionAdjustment;
use Modules\Commission\App\Models\CommissionRule;
use Modules\Commission\App\Ports\RefundClawbackHandler;
use Modules\Currency\App\Models\Currency;
use Modules\Order\App\Models\Order;
use Modules\Order\App\Models\OrderItem;
use Modules\Refund\App\Models\Refund;
use Modules\Refund\App\Models\RefundItem;
use Modules\Tenant\App\Models\Tenant;
use Modules\Vendor\App\Models\Vendor;
use Tests\TestCase;

/**
 * Backs spec US5 — refund/return reversal: proportional, append-only,
 * capped, idempotent, original unchanged.
 */
class CommissionReversalTest extends TestCase
{
    use RefreshDatabase;

    private CreateOrderItemCommissionAction $captureAction;

    private ReverseCommissionAction $reverseAction;

    private Tenant $tenant;

    private Vendor $vendor;

    private Currency $currency;

    protected function setUp(): void
    {
        parent::setUp();
        $this->tenant = Tenant::factory()->create();
        $this->vendor = Vendor::factory()->create();
        $this->currency = Currency::factory()->create();

        \DB::table('tenant_vendors')->insert([
            'tenant_id' => $this->tenant->id,
            'vendor_id' => $this->vendor->id,
            'status' => 2,
            'commission_percentage' => '10.00',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->captureAction = $this->app->make(CreateOrderItemCommissionAction::class);
        $this->reverseAction = $this->app->make(ReverseCommissionAction::class);
    }

    private function captureCommission(string $lineTotal = '100.00'): array
    {
        $productId = \DB::table('products')->insertGetId([
            'tenant_id' => $this->tenant->id,
            'vendor_id' => $this->vendor->id,
            'type' => 1,
            'status' => 1,
            'sku' => 'SKU-'.uniqid(),
            'slug' => 'p-'.uniqid(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $order = Order::factory()->create([
            'tenant_id' => $this->tenant->id,
            'user_id' => null,
            'currency_id' => $this->currency->id,
            'grand_total' => $lineTotal,
        ]);
        $item = OrderItem::factory()->create([
            'order_id' => $order->id,
            'tenant_id' => $this->tenant->id,
            'product_id' => $productId,
            'line_total' => $lineTotal,
            'tax_amount' => '0.00',
            'quantity' => 1,
        ]);

        $commission = $this->captureAction->execute($item);

        return [$order, $item, $commission];
    }

    private function makeRefund(Order $order, OrderItem $item, string $amount, string $taxAmount = '0.00', int $quantity = 1): Refund
    {
        $refund = Refund::factory()->create([
            'tenant_id' => $this->tenant->id,
            'order_id' => $order->id,
            'amount' => $amount,
            'currency_id' => $order->currency_id,
            'status' => 3, // SUCCEEDED
            'settled_at' => now(),
        ]);
        RefundItem::factory()->create([
            'refund_id' => $refund->id,
            'order_item_id' => $item->id,
            'quantity' => $quantity,
            'amount' => $amount,
            'tax_amount' => $taxAmount,
        ]);

        return $refund;
    }

    public function test_reversal_without_a_snapshot_must_still_match_the_refunded_order(): void
    {
        $order = Order::factory()->create(['tenant_id' => $this->tenant->id, 'currency_id' => $this->currency->id]);
        $different = Order::factory()->create(['tenant_id' => $this->tenant->id, 'currency_id' => $this->currency->id]);
        $item = OrderItem::factory()->create([
            'order_id' => $different->id, 'tenant_id' => $this->tenant->id, 'vendor_id' => $this->vendor->id,
        ]);
        $refund = $this->makeRefund($order, $item, '15.00');

        try {
            $this->reverseAction->execute($refund);
            self::fail('A refund cannot use the commission rules of a different order item.');
        } catch (\DomainException) {
            $this->assertDatabaseCount('commission_adjustments', 0);
        }
    }

    public function test_reversal_without_a_snapshot_for_the_same_order_uses_the_current_percentage_once(): void
    {
        $order = Order::factory()->create(['tenant_id' => $this->tenant->id, 'currency_id' => $this->currency->id]);
        $item = OrderItem::factory()->create([
            'order_id' => $order->id, 'tenant_id' => $this->tenant->id, 'vendor_id' => $this->vendor->id,
        ]);
        $refund = $this->makeRefund($order, $item, '15.00');

        [$reversal] = $this->reverseAction->execute($refund);

        self::assertSame('-1.50', $reversal->amount);
        self::assertSame($this->vendor->id, $reversal->vendor_id);
        self::assertTrue($reversal->metadata['computed_from_current_rule']);
        self::assertSame([], $this->reverseAction->execute($refund));
        $this->assertDatabaseCount('commission_adjustments', 1);
    }

    public function test_reversal_without_a_snapshot_must_match_the_order_currency(): void
    {
        $order = Order::factory()->create(['tenant_id' => $this->tenant->id, 'currency_id' => $this->currency->id]);
        $item = OrderItem::factory()->create([
            'order_id' => $order->id, 'tenant_id' => $this->tenant->id, 'vendor_id' => $this->vendor->id,
        ]);
        $refund = $this->makeRefund($order, $item, '15.00');
        $refund->currency_id = Currency::factory()->create()->id;

        try {
            $this->reverseAction->execute($refund);
            self::fail('A refund must use the order currency.');
        } catch (\DomainException) {
            $this->assertDatabaseCount('commission_adjustments', 0);
        }
    }

    public function test_reversal_rejected_by_a_saving_listener_aborts_posting(): void
    {
        [$order, $item, $commission] = $this->captureCommission();
        $refund = $this->makeRefund($order, $item, '100.00');
        CommissionAdjustment::saving(static fn (): bool => false);

        try {
            $this->reverseAction->execute($refund);
            self::fail('A rejected commission adjustment cannot complete the refund.');
        } catch (\RuntimeException $exception) {
            self::assertSame('Commission adjustment persistence was cancelled.', $exception->getMessage());
        }

        $this->assertDatabaseCount('commission_adjustments', 0);
        self::assertSame($commission->status, $commission->fresh()->status);
    }

    public function test_full_refund_reverses_100_percent(): void
    {
        [$order, $item, $commission] = $this->captureCommission('100.00');
        $refund = $this->makeRefund($order, $item, '100.00');

        $this->reverseAction->execute($refund);

        $adjustment = CommissionAdjustment::where('refund_id', $refund->id)->first();
        $this->assertNotNull($adjustment);
        $this->assertSame('-10.00', (string) $adjustment->amount);
        $this->assertSame(CommissionAdjustmentType::REFUND, $adjustment->type);

        $commission->refresh();
        $this->assertSame(CommissionStatus::REVERSED, $commission->status);
    }

    public function test_partial_refund_reverses_proportionally(): void
    {
        [$order, $item, $commission] = $this->captureCommission('100.00');
        $refund = $this->makeRefund($order, $item, '50.00');

        $this->reverseAction->execute($refund);

        $adjustment = CommissionAdjustment::where('refund_id', $refund->id)->first();
        $this->assertNotNull($adjustment);
        // 10.00 × (50 ÷ 100) = 5.00
        $this->assertSame('-5.00', (string) $adjustment->amount);
    }

    public function test_refunds_reverse_the_frozen_combined_fee_including_the_final_cent(): void
    {
        $rule = CommissionRule::create([
            'tenant_id' => $this->tenant->id, 'currency_id' => $this->currency->id, 'type' => 'percentage',
            'value' => '4.01', 'fixed_amount' => '2.00', 'priority' => 80, 'status' => 'active',
        ]);
        [$order, $item, $commission] = $this->captureCommission('100.00');
        $this->assertSame('6.01', $commission->commission_amount);
        $rule->update(['value' => '15.00']);

        $first = $this->makeRefund($order, $item, '50.00');
        $second = $this->makeRefund($order, $item, '50.00');
        $this->reverseAction->execute($second);
        $this->reverseAction->execute($first);
        $this->reverseAction->execute($second);

        $this->assertSame('-3.01', CommissionAdjustment::where('refund_id', $first->id)->firstOrFail()->amount);
        $this->assertSame('-3.00', CommissionAdjustment::where('refund_id', $second->id)->firstOrFail()->amount);
        $this->assertSame('6.01', $commission->fresh()->commission_amount);
        $this->assertSame('4.01', $commission->fresh()->rateSnapshot()['value']);
        $this->assertDatabaseCount('commission_adjustments', 2);
    }

    public function test_multiple_partial_refunds_accumulate_to_at_most_original(): void
    {
        [$order, $item, $commission] = $this->captureCommission('100.00');

        $refund1 = $this->makeRefund($order, $item, '60.00');
        $this->reverseAction->execute($refund1);

        $refund2 = $this->makeRefund($order, $item, '60.00'); // would exceed line
        $this->reverseAction->execute($refund2);

        $totalReversed = (string) CommissionAdjustment::where('order_item_commission_id', $commission->id)->sum('amount');
        // |totalReversed| must not exceed 10.00
        $this->assertLessThanOrEqual(10.0, abs((float) $totalReversed));
    }

    public function test_manual_adjustments_do_not_change_refund_reversal_cap(): void
    {
        [$order, $item, $commission] = $this->captureCommission('100.00');

        $this->app->make(CreateCommissionAdjustmentAction::class)->execute(new CommissionAdjustmentData(
            tenantId: $this->tenant->id,
            vendorId: $this->vendor->id,
            currencyId: $this->currency->id,
            amount: '5.00',
            type: CommissionAdjustmentType::MANUAL,
            reason: 'Authorized commercial correction',
            idempotencyKey: 'commercial-correction',
            orderItemCommissionId: $commission->id,
        ));

        $refund = $this->makeRefund($order, $item, '100.00');
        $this->reverseAction->execute($refund);

        // `SUM()` over a DECIMAL does not carry the column's scale on every
        // driver: MySQL answers '-10.00', SQLite answers '-10'. Normalise to
        // two places so the assertion pins the *value* rather than whichever
        // engine the suite happens to be running on.
        $totalReversed = bcadd((string) CommissionAdjustment::where('order_item_commission_id', $commission->id)
            ->whereIn('type', [CommissionAdjustmentType::REFUND->value, CommissionAdjustmentType::RETURN->value])
            ->sum('amount'), '0', 2);

        $this->assertSame('-10.00', $totalReversed);
    }

    public function test_duplicate_refund_event_is_idempotent(): void
    {
        [$order, $item, $commission] = $this->captureCommission('100.00');
        $refund = $this->makeRefund($order, $item, '50.00');

        $this->reverseAction->execute($refund);
        $this->reverseAction->execute($refund); // replay

        $this->assertSame(1, CommissionAdjustment::where('refund_id', $refund->id)->count());
    }

    public function test_original_commission_row_is_unchanged(): void
    {
        [$order, $item, $commission] = $this->captureCommission('100.00');
        $originalAmount = $commission->commission_amount;
        $originalBase = $commission->commission_base_amount;

        $refund = $this->makeRefund($order, $item, '50.00');
        $this->reverseAction->execute($refund);

        $commission->refresh();
        $this->assertSame((string) $originalAmount, (string) $commission->commission_amount);
        $this->assertSame((string) $originalBase, (string) $commission->commission_base_amount);
    }

    public function test_rule_change_does_not_affect_reversal(): void
    {
        [$order, $item, $commission] = $this->captureCommission('100.00');

        // Change the contract rate after capture.
        \DB::table('tenant_vendors')
            ->where('tenant_id', $this->tenant->id)
            ->where('vendor_id', $this->vendor->id)
            ->update(['commission_percentage' => '50.00']);

        $refund = $this->makeRefund($order, $item, '50.00');
        $this->reverseAction->execute($refund);

        $adjustment = CommissionAdjustment::where('refund_id', $refund->id)->first();
        // Reversal is from the original 10.00 snapshot: 10.00 × (50/100) = 5.00
        $this->assertSame('-5.00', (string) $adjustment->amount);
    }

    public function test_clawback_port_handler_is_bound(): void
    {
        // The container key RefundService resolves must be bound.
        $this->assertTrue($this->app->bound('commission.refund-clawback'));
        $handler = $this->app->make('commission.refund-clawback');
        $this->assertInstanceOf(RefundClawbackHandler::class, $handler);
    }

    public function test_cumulative_full_monetary_refund_reverses_exact_remaining_fee_cent(): void
    {
        [$order, $item, $commission] = $this->captureCommission('100.00');
        foreach (['33.33', '33.33', '33.34'] as $amount) {
            $refund = $this->makeRefund($order, $item, $amount, '0.00', 0);
            $this->reverseAction->execute($refund);
        }
        $sum = bcadd((string) CommissionAdjustment::where('order_item_commission_id', $commission->id)->sum('amount'), '0', 2);
        $this->assertSame('-10.00', $sum);
        $this->assertSame(CommissionStatus::REVERSED, $commission->fresh()->status);
        $this->assertSame(['-3.33', '-3.34', '-3.33'], CommissionAdjustment::query()
            ->where('order_item_commission_id', $commission->id)->orderBy('id')->pluck('amount')->all());
    }

    public function test_later_refund_is_attributed_correctly_before_earlier_refund_publication(): void
    {
        [$order, $item, $commission] = $this->captureCommission();
        $this->freezeTime();
        // Create in reverse request order to prove that settlement time, not
        // refund ID or job delivery order, determines the prorating sequence.
        $later = $this->makeRefund($order, $item, '60.00');
        $this->travel(-1)->minutes();
        $earlier = $this->makeRefund($order, $item, '40.00');

        $this->reverseAction->execute($later);
        $this->reverseAction->execute($earlier);
        $this->reverseAction->execute($later);

        $amounts = CommissionAdjustment::query()->where('order_item_commission_id', $commission->id)->pluck('amount', 'refund_id');
        $this->assertSame('-4.00', $amounts[$earlier->id]);
        $this->assertSame('-6.00', $amounts[$later->id]);
        $this->assertCount(2, $amounts);
    }
}
