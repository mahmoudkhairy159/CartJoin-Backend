<?php

declare(strict_types=1);

namespace Modules\Commission\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Commission\App\Actions\CreateCommissionAdjustmentAction;
use Modules\Commission\App\Actions\CreateOrderItemCommissionAction;
use Modules\Commission\App\DTOs\CommissionAdjustmentData;
use Modules\Commission\App\Enums\CommissionAdjustmentType;
use Modules\Commission\App\Enums\CommissionStatus;
use Modules\Commission\App\Exceptions\InvalidTenantRelationshipException;
use Modules\Commission\App\Exceptions\SettledCommissionMutationException;
use Modules\Commission\App\Models\OrderItemCommission;
use Modules\Commission\App\Queries\CommissionSettlementQuery;
use Modules\Order\App\Models\Order;
use Modules\Order\App\Models\OrderItem;
use Modules\Tenant\App\Models\Tenant;
use Modules\Vendor\App\Models\Vendor;
use Tests\TestCase;

/**
 * Backs spec US6 + US7 — manual adjustments, settlement aggregation, and
 * settled-row immutability.
 */
class SettlementAndAdjustmentTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;

    private Vendor $vendor;

    protected function setUp(): void
    {
        parent::setUp();
        $this->tenant = Tenant::factory()->create();
        $this->vendor = Vendor::factory()->create();

        \DB::table('tenant_vendors')->insert([
            'tenant_id' => $this->tenant->id,
            'vendor_id' => $this->vendor->id,
            'status' => 2,
            'commission_percentage' => '10.00',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_manual_adjustment_with_valid_data_persists(): void
    {
        $action = $this->app->make(CreateCommissionAdjustmentAction::class);

        $adjustment = $action->execute(new CommissionAdjustmentData(
            tenantId: $this->tenant->id,
            vendorId: $this->vendor->id,
            currencyId: 1,
            amount: '-5.00',
            type: CommissionAdjustmentType::GOODWILL,
            reason: 'Late delivery goodwill',
            actorId: 1,
            actorType: 'Modules\TenantAdmin\App\Models\TenantAdmin',
        ));

        $this->assertSame('-5.00', (string) $adjustment->amount);
        $this->assertSame('Late delivery goodwill', $adjustment->reason);
        $this->assertDatabaseCount('commission_adjustments', 1);
    }

    public function test_manual_adjustment_rejects_zero_amount(): void
    {
        $this->expectException(InvalidTenantRelationshipException::class);

        $action = $this->app->make(CreateCommissionAdjustmentAction::class);
        $action->execute(new CommissionAdjustmentData(
            tenantId: $this->tenant->id,
            vendorId: $this->vendor->id,
            currencyId: 1,
            amount: '0.00',
            type: CommissionAdjustmentType::MANUAL,
            reason: 'x',
        ));
    }

    public function test_manual_adjustment_rejects_missing_reason_for_correction(): void
    {
        $this->expectException(InvalidTenantRelationshipException::class);

        $action = $this->app->make(CreateCommissionAdjustmentAction::class);
        $action->execute(new CommissionAdjustmentData(
            tenantId: $this->tenant->id,
            vendorId: $this->vendor->id,
            currencyId: 1,
            amount: '-5.00',
            type: CommissionAdjustmentType::CORRECTION,
            reason: null,
        ));
    }

    public function test_manual_adjustment_rejects_unapproved_vendor(): void
    {
        $otherVendor = Vendor::factory()->create();
        // No tenant_vendors row for this vendor → unapproved.

        $this->expectException(InvalidTenantRelationshipException::class);

        $action = $this->app->make(CreateCommissionAdjustmentAction::class);
        $action->execute(new CommissionAdjustmentData(
            tenantId: $this->tenant->id,
            vendorId: $otherVendor->id,
            currencyId: 1,
            amount: '-5.00',
            type: CommissionAdjustmentType::MANUAL,
            reason: 'test',
        ));
    }

    public function test_manual_adjustment_rejects_cross_tenant_commission_link(): void
    {
        $otherTenant = Tenant::factory()->create();
        $otherVendor = Vendor::factory()->create();

        \DB::table('tenant_vendors')->insert([
            'tenant_id' => $otherTenant->id,
            'vendor_id' => $otherVendor->id,
            'status' => 2,
            'commission_percentage' => '10.00',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $otherCommission = $this->captureCommissionFor($otherTenant, $otherVendor);

        $this->expectException(InvalidTenantRelationshipException::class);

        $this->app->make(CreateCommissionAdjustmentAction::class)->execute(new CommissionAdjustmentData(
            tenantId: $this->tenant->id,
            vendorId: $this->vendor->id,
            currencyId: 1,
            amount: '-5.00',
            type: CommissionAdjustmentType::MANUAL,
            reason: 'invalid link',
            orderItemCommissionId: $otherCommission->id,
        ));
    }

    public function test_settlement_totals_aggregate_commissions_and_adjustments(): void
    {
        // Capture two commissions and one adjustment, then aggregate.
        $captureAction = $this->app->make(CreateOrderItemCommissionAction::class);
        $adjustmentAction = $this->app->make(CreateCommissionAdjustmentAction::class);
        $query = $this->app->make(CommissionSettlementQuery::class);

        [$commission1, $commission2] = $this->captureTwoCommissions($captureAction);

        $adjustmentAction->execute(new CommissionAdjustmentData(
            tenantId: $this->tenant->id,
            vendorId: $this->vendor->id,
            currencyId: 1,
            amount: '-3.00',
            type: CommissionAdjustmentType::MANUAL,
            reason: 'correction',
        ));

        $totals = $query->totals(
            $this->tenant->id,
            $this->vendor->id,
            1,
            now()->subDay()->toDateTimeString(),
            now()->addDay()->toDateTimeString(),
        );

        // 10.00 + 10.00 = 20.00 gross; -3.00 adjustment; 17.00 net.
        $this->assertSame('20.00', $totals['gross_commission']);
        $this->assertSame('-3.00', $totals['adjustments']);
        $this->assertSame('17.00', $totals['net_commission']);
    }

    public function test_settlement_query_is_repeatable(): void
    {
        $captureAction = $this->app->make(CreateOrderItemCommissionAction::class);
        $query = $this->app->make(CommissionSettlementQuery::class);
        $this->captureTwoCommissions($captureAction);

        $a = $query->totals($this->tenant->id, $this->vendor->id, 1, '2000-01-01', '2100-01-01');
        $b = $query->totals($this->tenant->id, $this->vendor->id, 1, '2000-01-01', '2100-01-01');

        $this->assertSame($a, $b);
    }

    public function test_pending_commissions_are_not_settlement_sources(): void
    {
        $query = $this->app->make(CommissionSettlementQuery::class);
        $this->captureTwoCommissions($this->app->make(CreateOrderItemCommissionAction::class), CommissionStatus::PENDING);

        $totals = $query->totals($this->tenant->id, $this->vendor->id, 1, '2000-01-01', '2100-01-01');
        $sources = $query->sources($this->tenant->id, $this->vendor->id, 1, '2000-01-01', '2100-01-01');
        $settled = $query->markSettled($this->tenant->id, $this->vendor->id, 1, '2000-01-01', '2100-01-01');

        $this->assertSame('0.00', $totals['gross_commission']);
        $this->assertSame([], $sources);
        $this->assertSame(0, $settled);
    }

    public function test_mark_settled_transitions_status_and_is_idempotent(): void
    {
        $captureAction = $this->app->make(CreateOrderItemCommissionAction::class);
        [$commission1] = $this->captureTwoCommissions($captureAction);
        $query = $this->app->make(CommissionSettlementQuery::class);

        $count1 = $query->markSettled($this->tenant->id, $this->vendor->id, 1, '2000-01-01', '2100-01-01');
        $count2 = $query->markSettled($this->tenant->id, $this->vendor->id, 1, '2000-01-01', '2100-01-01');

        $this->assertSame(2, $count1);
        $this->assertSame(0, $count2); // idempotent — already settled

        $commission1->refresh();
        $this->assertSame(CommissionStatus::SETTLED, $commission1->status);
        $this->assertNotNull($commission1->settled_at);
    }

    public function test_settled_row_rejects_mutation(): void
    {
        $captureAction = $this->app->make(CreateOrderItemCommissionAction::class);
        [$commission1] = $this->captureTwoCommissions($captureAction);

        $commission1->update(['status' => CommissionStatus::SETTLED->value, 'settled_at' => now()]);
        $commission1->refresh();

        $this->expectException(SettledCommissionMutationException::class);
        $commission1->guardNotSettled();
    }

    /**
     * The guard must be enforced by the model itself, not just available for
     * a caller to remember to invoke — a direct Eloquent update on a money
     * column of an already-settled row must throw.
     */
    public function test_settled_row_actually_rejects_a_real_mutation_attempt(): void
    {
        $captureAction = $this->app->make(CreateOrderItemCommissionAction::class);
        [$commission1] = $this->captureTwoCommissions($captureAction);

        $commission1->update(['status' => CommissionStatus::SETTLED->value, 'settled_at' => now()]);
        $commission1->refresh();

        $this->expectException(SettledCommissionMutationException::class);
        $commission1->update(['commission_amount' => '999.00']);
    }

    /**
     * Settlement itself must still be able to stamp status/settled_at on a
     * row transitioning INTO settled (that path uses a query-builder mass
     * update, which the model-level guard does not intercept — verified
     * separately by test_mark_settled_transitions_status_and_is_idempotent).
     * This confirms the guard does not block re-saving settlement's own
     * owned columns on an already-settled row.
     */
    public function test_settled_row_allows_settlement_owned_columns_to_be_rewritten(): void
    {
        $captureAction = $this->app->make(CreateOrderItemCommissionAction::class);
        [$commission1] = $this->captureTwoCommissions($captureAction);

        $commission1->update(['status' => CommissionStatus::SETTLED->value, 'settled_at' => now()]);
        $commission1->refresh();

        $commission1->update(['settled_at' => now()->addMinute()]);

        $this->assertTrue(true);
    }

    private function captureTwoCommissions(CreateOrderItemCommissionAction $action, CommissionStatus $status = CommissionStatus::AVAILABLE): array
    {
        $commissions = [];
        foreach (['100.00', '100.00'] as $lineTotal) {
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
                'currency_id' => 1,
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
            $commission = $action->execute($item);
            $commission->update(['status' => $status->value]);
            $commissions[] = $commission->refresh();
        }

        return $commissions;
    }

    private function captureCommissionFor(Tenant $tenant, Vendor $vendor): OrderItemCommission
    {
        $productId = \DB::table('products')->insertGetId([
            'tenant_id' => $tenant->id,
            'vendor_id' => $vendor->id,
            'type' => 1,
            'status' => 1,
            'sku' => 'SKU-'.uniqid(),
            'slug' => 'p-'.uniqid(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $order = Order::factory()->create([
            'tenant_id' => $tenant->id,
            'currency_id' => 1,
            'grand_total' => '100.00',
        ]);

        $item = OrderItem::factory()->create([
            'order_id' => $order->id,
            'tenant_id' => $tenant->id,
            'product_id' => $productId,
            'line_total' => '100.00',
            'tax_amount' => '0.00',
            'quantity' => 1,
        ]);

        return $this->app->make(CreateOrderItemCommissionAction::class)->execute($item);
    }
}
