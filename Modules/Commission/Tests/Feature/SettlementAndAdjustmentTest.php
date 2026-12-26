<?php

declare(strict_types=1);

namespace Modules\Commission\Tests\Feature;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Enums\Tenancy\Origin;
use App\Enums\Tenancy\Surface;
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
use Modules\Currency\App\Models\Currency;
use Modules\Order\App\Models\Order;
use Modules\Order\App\Models\OrderItem;
use Modules\Tenant\App\Models\Tenant;
use Modules\Vendor\App\Models\Vendor;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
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
    }

    public function test_manual_adjustment_with_valid_data_persists(): void
    {
        $action = $this->app->make(CreateCommissionAdjustmentAction::class);

        $adjustment = $action->execute(new CommissionAdjustmentData(
            tenantId: $this->tenant->id,
            vendorId: $this->vendor->id,
            currencyId: $this->currency->id,
            amount: '-5.00',
            type: CommissionAdjustmentType::GOODWILL,
            idempotencyKey: 'goodwill',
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
            currencyId: $this->currency->id,
            amount: '0.00',
            type: CommissionAdjustmentType::MANUAL,
            idempotencyKey: 'zero',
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
            currencyId: $this->currency->id,
            amount: '-5.00',
            type: CommissionAdjustmentType::CORRECTION,
            idempotencyKey: 'missing-reason',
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
            currencyId: $this->currency->id,
            amount: '-5.00',
            type: CommissionAdjustmentType::MANUAL,
            idempotencyKey: 'unapproved-vendor',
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

        $this->expectException(NotFoundHttpException::class);

        $this->app->make(CreateCommissionAdjustmentAction::class)->execute(new CommissionAdjustmentData(
            tenantId: $this->tenant->id,
            vendorId: $this->vendor->id,
            currencyId: $this->currency->id,
            amount: '-5.00',
            type: CommissionAdjustmentType::MANUAL,
            reason: 'invalid link',
            idempotencyKey: 'foreign-commission',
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
            currencyId: $this->currency->id,
            amount: '-3.00',
            type: CommissionAdjustmentType::MANUAL,
            idempotencyKey: 'correction',
            reason: 'correction',
        ));

        $totals = $query->totals(
            $this->tenant->id,
            $this->vendor->id,
            $this->currency->id,
            now()->subDay()->toDateTimeString(),
            now()->addDay()->toDateTimeString(),
        );

        // Platform fees remain 20.00; the signed -3.00 vendor adjustment is a separate unit.
        $this->assertSame('20.00', $totals['gross_commission']);
        $this->assertSame('0.00', $totals['adjustments']);
        $this->assertSame('-3.00', $totals['manual_vendor_adjustments']);
        $this->assertSame('20.00', $totals['net_commission']);
    }

    public function test_settlement_query_is_repeatable(): void
    {
        $captureAction = $this->app->make(CreateOrderItemCommissionAction::class);
        $query = $this->app->make(CommissionSettlementQuery::class);
        $this->captureTwoCommissions($captureAction);

        $a = $query->totals($this->tenant->id, $this->vendor->id, $this->currency->id, '2000-01-01', '2100-01-01');
        $b = $query->totals($this->tenant->id, $this->vendor->id, $this->currency->id, '2000-01-01', '2100-01-01');

        $this->assertSame($a, $b);
    }

    public function test_settlement_reads_and_writes_reject_another_store_context(): void
    {
        [$commission] = $this->captureTwoCommissions(app(CreateOrderItemCommissionAction::class));
        $query = app(CommissionSettlementQuery::class);

        app(TenantContextInterface::class)->run(Tenant::factory()->create(), Surface::BACKGROUND_WORK, Origin::UNIT_OF_WORK, function () use ($query, $commission): void {
            $scope = [$this->tenant->id, $this->vendor->id, $this->currency->id];
            $window = [...$scope, '2000-01-01', '2100-01-01'];
            foreach ([
                fn () => $query->totals(...$window),
                fn () => $query->sources(...$window),
                fn () => $query->markSettled(...[...$scope, [$commission->id]]),
            ] as $operation) {
                try {
                    $operation();
                    self::fail('Commission settlement must reject a mismatched store.');
                } catch (NotFoundHttpException $error) {
                    self::assertSame(404, $error->getStatusCode());
                }
            }
        });
        self::assertSame(CommissionStatus::AVAILABLE, $commission->fresh()->status);
    }

    public function test_pending_commissions_are_not_settlement_sources(): void
    {
        $query = $this->app->make(CommissionSettlementQuery::class);
        [$commission] = $this->captureTwoCommissions($this->app->make(CreateOrderItemCommissionAction::class), CommissionStatus::PENDING);

        $totals = $query->totals($this->tenant->id, $this->vendor->id, $this->currency->id, '2000-01-01', '2100-01-01');
        $sources = $query->sources($this->tenant->id, $this->vendor->id, $this->currency->id, '2000-01-01', '2100-01-01');
        $settled = $query->markSettled($this->tenant->id, $this->vendor->id, $this->currency->id, [$commission->id]);

        $this->assertSame('0.00', $totals['gross_commission']);
        $this->assertSame([], $sources);
        $this->assertSame(0, $settled);
    }

    public function test_mark_settled_transitions_status_and_is_idempotent(): void
    {
        $captureAction = $this->app->make(CreateOrderItemCommissionAction::class);
        [$commission1, $commission2] = $this->captureTwoCommissions($captureAction);
        $query = $this->app->make(CommissionSettlementQuery::class);

        $count1 = $query->markSettled($this->tenant->id, $this->vendor->id, $this->currency->id, [$commission1->id]);
        $count2 = $query->markSettled($this->tenant->id, $this->vendor->id, $this->currency->id, [$commission1->id]);

        $this->assertSame(1, $count1);
        $this->assertSame(0, $count2); // idempotent — already settled
        $this->assertSame(CommissionStatus::AVAILABLE, $commission2->fresh()->status);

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

    public function test_settled_row_rejects_rewriting_the_original_settlement_clock(): void
    {
        $captureAction = $this->app->make(CreateOrderItemCommissionAction::class);
        [$commission1] = $this->captureTwoCommissions($captureAction);

        $commission1->update(['status' => CommissionStatus::SETTLED->value, 'settled_at' => now()]);
        $commission1->refresh();

        $this->expectException(SettledCommissionMutationException::class);
        $commission1->update(['settled_at' => now()->addMinute()]);
    }

    public function test_stale_pending_model_cannot_rewrite_a_raw_sql_settled_snapshot(): void
    {
        [$stale] = $this->captureTwoCommissions(app(CreateOrderItemCommissionAction::class), CommissionStatus::PENDING);
        app(CommissionSettlementQuery::class)->markSettled($this->tenant->id, $this->vendor->id, $this->currency->id, [$stale->id]);
        // Actual settlement only admits recognized AVAILABLE records; emulate a
        // concurrently promoted and then settled source through its owned SQL path.
        \DB::table('order_item_commissions')->where('id', $stale->id)->update(['status' => CommissionStatus::AVAILABLE->value]);
        app(CommissionSettlementQuery::class)->markSettled($this->tenant->id, $this->vendor->id, $this->currency->id, [$stale->id]);
        $this->assertSame(CommissionStatus::PENDING, $stale->status);
        try {
            $stale->update(['commission_amount' => '999.00']);
            $this->fail('Stale state must not bypass finality.');
        } catch (SettledCommissionMutationException) {
            $this->assertSame('10.00', (string) $stale->fresh()->commission_amount);
        }
    }

    public function test_settled_snapshot_cannot_reopen_delete_or_change_recognition_proof(): void
    {
        [$commission] = $this->captureTwoCommissions(app(CreateOrderItemCommissionAction::class));
        app(CommissionSettlementQuery::class)->markSettled($this->tenant->id, $this->vendor->id, $this->currency->id, [$commission->id]);
        foreach ([['status' => CommissionStatus::AVAILABLE, 'settled_at' => null],
            ['available_at' => now()], ['funding_occurred_at' => now()], ['funding_recorded_at' => now()],
            ['vendor_id' => Vendor::factory()->create()->id]] as $change) {
            try {
                $commission->fresh()->update($change);
                $this->fail('Settled source mutation must fail.');
            } catch (SettledCommissionMutationException) {
                $this->assertSame(CommissionStatus::SETTLED, $commission->fresh()->status);
            }
        }
        try {
            $commission->delete();
            $this->fail('A settled source cannot be deleted.');
        } catch (SettledCommissionMutationException) {
            $this->assertDatabaseHas('order_item_commissions', ['id' => $commission->id]);
        }
    }

    public function test_original_scope_is_checked_before_stale_mutation_or_delete(): void
    {
        [$commission] = $this->captureTwoCommissions(app(CreateOrderItemCommissionAction::class));
        $other = Tenant::factory()->create();
        app(TenantContextInterface::class)->run($other, Surface::CONSOLE, Origin::UNIT_OF_WORK, function () use ($commission): void {
            foreach (['save', 'delete'] as $action) {
                try {
                    if ($action === 'save') {
                        $commission->commission_amount = '999.00';
                    }
                    $commission->{$action}();
                    $this->fail('Wrong scope must fail.');
                } catch (HttpException $e) {
                    $this->assertSame(404, $e->getStatusCode());
                }
            }
        });
        $this->assertSame('10.00', (string) $commission->fresh()->commission_amount);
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
            'user_id' => null,
            'currency_id' => $this->currency->id,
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
