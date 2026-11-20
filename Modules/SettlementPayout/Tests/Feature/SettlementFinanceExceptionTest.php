<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\Tests\Feature;

use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Modules\Commission\App\Enums\CommissionAdjustmentType;
use Modules\Commission\App\Enums\CommissionRuleType;
use Modules\Commission\App\Enums\CommissionStatus;
use Modules\Commission\App\Models\OrderItemCommission;
use Modules\Currency\App\Models\Currency;
use Modules\Order\App\Contracts\OrderOperationsReadInterface;
use Modules\Order\App\Models\Order;
use Modules\Order\App\Models\OrderItem;
use Modules\Payment\App\Contracts\MerchantFundingReadInterface;
use Modules\Refund\App\Enums\RefundStatus;
use Modules\Refund\App\Models\Refund;
use Modules\Refund\App\Models\RefundItem;
use Modules\SettlementPayout\App\Jobs\DiscoverSubsidyFinanceExceptionsJob;
use Modules\Tenant\App\Models\Tenant;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\TenantAdmin\App\Models\TenantRole;
use Modules\Vendor\App\Models\Vendor;
use Tests\TestCase;

final class SettlementFinanceExceptionTest extends TestCase
{
    use RefreshDatabase;

    private const URL = '/api/tenant/v1/settlement-exceptions';

    private Tenant $tenant;

    private Vendor $vendor;

    private Currency $currency;

    private OrderItem $item;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-11-19T12:00:00Z'));
        $this->tenant = Tenant::factory()->create(['is_active' => 1]);
        $this->vendor = Vendor::factory()->create();
        $this->currency = Currency::factory()->create();
        DB::table('tenant_vendors')->insert(['tenant_id' => $this->tenant->id, 'vendor_id' => $this->vendor->id, 'status' => 2]);
        $order = Order::factory()->create(['tenant_id' => $this->tenant->id, 'vendor_id' => $this->vendor->id,
            'currency_id' => $this->currency->id, 'grand_total' => '100.00']);
        $this->item = OrderItem::factory()->create(['tenant_id' => $this->tenant->id, 'order_id' => $order->id, 'vendor_id' => $this->vendor->id]);
    }

    public function test_funded_capture_is_retained_once_and_can_only_clear_after_exact_capture_repair(): void
    {
        $failureId = DB::table('commission_capture_failures')->insertGetId([
            'tenant_id' => $this->tenant->id, 'vendor_id' => $this->vendor->id, 'order_id' => $this->item->order_id,
            'order_item_id' => $this->item->id, 'failure_class' => \DomainException::class, 'failure_reason' => 'Internal diagnostic',
            'created_at' => '2026-11-10 09:00:00',
        ]);
        $this->mock(MerchantFundingReadInterface::class)->shouldReceive('forOrders')->twice()
            ->andReturn([$this->item->order_id => ['state' => 'observed', 'occurred_at' => '2026-11-10T10:00:00Z']]);
        $actor = $this->tenantAdmin($this->tenant);
        $this->actingAs($actor, 'tenant-api');

        foreach (range(1, 2) as $attempt) {
            $this->generate()->assertConflict()->assertJsonStructure(['errors' => ['settlement-payout.unresolved-commission-capture']]);
        }
        $this->assertDatabaseCount('settlements', 0);
        $this->assertDatabaseCount('settlement_lines', 0);
        $this->assertDatabaseCount('settlement_finance_exceptions', 1);
        $caseId = $this->getJson(self::URL.'?status=open&vendor_id='.$this->vendor->id)->assertOk()
            ->assertJsonPath('data.meta.total', 1)
            ->assertJsonPath('data.data.0.reason', 'funded_capture')
            ->assertJsonPath('data.data.0.source_id', $failureId)
            ->assertJsonPath('data.data.0.order_item_id', $this->item->id)
            ->assertJsonPath('data.data.0.latest_review', null)
            ->json('data.data.0.id');
        $this->getJson(self::URL.'?vendor_id='.($this->vendor->id + 1))->assertOk()->assertJsonPath('data.meta.total', 0);
        $this->getJson(self::URL.'/'.$caseId)->assertOk()->assertDontSee('Internal diagnostic');

        $reviewUrl = self::URL.'/'.$caseId.'/review';
        $this->postJson($reviewUrl, ['action' => 'resolve'])->assertUnprocessable()
            ->assertJsonStructure(['errors' => ['action', 'note'], 'statusCode']);
        $this->postJson($reviewUrl, ['action' => 'recheck', 'note' => 'Waiting for the capture repair.'])->assertOk()
            ->assertJsonPath('data.status', 'acknowledged')
            ->assertJsonPath('data.latest_review.actor_id', $actor->id);
        $this->makeCommission();
        DB::table('commission_capture_failures')->where('id', $failureId)->delete();
        $this->postJson($reviewUrl, ['action' => 'recheck', 'note' => 'Capture repair recorded.'])->assertOk()
            ->assertJsonPath('data.status', 'resolved')
            ->assertJsonPath('data.review_history.0.resulting_status', 'resolved')
            ->assertJsonPath('data.review_history.1.resulting_status', 'acknowledged');
        $this->assertDatabaseCount('settlements', 0);
        $this->assertDatabaseCount('settlement_finance_exception_reviews', 2);
        $this->generate()->assertCreated();
    }

    public function test_refund_timing_hold_survives_rollback_and_clears_only_after_owner_evidence(): void
    {
        $commission = $this->makeCommission();
        $line = $this->makeRefundLine(timed: false);
        $this->actingAs($this->tenantAdmin($this->tenant), 'tenant-api');

        $this->generate()->assertConflict()->assertJsonStructure(['errors' => ['settlement-payout.finance-exception']]);
        $caseId = $this->getJson(self::URL)->assertOk()
            ->assertJsonPath('data.data.0.reason', 'unproven_refund_timing')
            ->assertJsonPath('data.data.0.source_id', $line->id)
            ->json('data.data.0.id');
        $this->assertSame(CommissionStatus::AVAILABLE, $commission->fresh()->status);
        $this->assertDatabaseCount('settlements', 0);

        $reviewUrl = self::URL.'/'.$caseId.'/review';
        $this->postJson($reviewUrl, ['action' => 'recheck', 'note' => 'Checking the original timestamp.'])
            ->assertOk()->assertJsonPath('data.status', 'acknowledged');
        // Represents genuinely repaired Refund-owned evidence.
        DB::table('refunds')->where('id', $line->refund_id)->update(['settled_at' => '2026-11-11 11:00:00']);
        $this->postJson($reviewUrl, ['action' => 'recheck', 'note' => 'Confirmed refund posting.'])
            ->assertOk()->assertJsonPath('data.status', 'resolved');
        $this->assertDatabaseCount('settlements', 0);
        $this->assertDatabaseCount('commission_adjustments', 0);
    }

    public function test_unproven_frozen_owner_cannot_be_released_by_acknowledging_it(): void
    {
        $this->makeCommission(['commission_amount' => '0.00']);
        $line = $this->makeRefundLine(timed: true);
        DB::table('order_items')->where('id', $this->item->id)->update(['vendor_id' => null]);
        $this->actingAs($this->tenantAdmin($this->tenant), 'tenant-api');

        $this->generate()->assertConflict();
        $caseId = $this->getJson(self::URL)->assertOk()
            ->assertJsonPath('data.data.0.reason', 'unproven_refund_ownership')
            ->assertJsonPath('data.data.0.source_id', $line->id)
            ->json('data.data.0.id');
        $this->postJson(self::URL.'/'.$caseId.'/review', ['action' => 'acknowledge', 'note' => 'Need original vendor proof.'])
            ->assertOk()->assertJsonPath('data.status', 'acknowledged');
        $this->generate()->assertConflict();
        $this->assertDatabaseCount('settlement_finance_exceptions', 1);
        $this->assertDatabaseCount('settlement_lines', 0);
    }

    public function test_automatic_fee_reversal_needs_original_succeeded_line_evidence(): void
    {
        $commission = $this->makeCommission();
        $refund = Refund::factory()->create([
            'tenant_id' => $this->tenant->id, 'order_id' => $this->item->order_id, 'currency_id' => $this->currency->id,
            'status' => RefundStatus::PENDING, 'amount' => '30.00', 'settled_at' => null,
        ]);
        $reversalId = DB::table('commission_adjustments')->insertGetId([
            'tenant_id' => $this->tenant->id, 'vendor_id' => $this->vendor->id, 'currency_id' => $this->currency->id,
            'order_id' => $this->item->order_id, 'order_item_id' => $this->item->id, 'refund_id' => $refund->id,
            'order_item_commission_id' => $commission->id, 'type' => CommissionAdjustmentType::REFUND->value,
            'amount' => '-3.00', 'created_at' => '2026-11-11 11:00:00',
        ]);
        $this->actingAs($this->tenantAdmin($this->tenant), 'tenant-api');

        $this->generate()->assertConflict();
        $caseId = $this->getJson(self::URL)->assertOk()
            ->assertJsonPath('data.data.0.reason', 'unproven_fee_reversal')
            ->assertJsonPath('data.data.0.source_id', $reversalId)
            ->json('data.data.0.id');
        $reviewUrl = self::URL.'/'.$caseId.'/review';
        $this->postJson($reviewUrl, ['action' => 'recheck', 'note' => 'Refund has no proven success.'])
            ->assertOk()->assertJsonPath('data.status', 'acknowledged');

        DB::table('refunds')->where('id', $refund->id)->update(['status' => RefundStatus::SUCCEEDED->value, 'settled_at' => '2026-11-19 11:00:00']);
        $this->postJson($reviewUrl, ['action' => 'recheck', 'note' => 'Refund is missing the original line.'])
            ->assertOk()->assertJsonPath('data.status', 'acknowledged');
        RefundItem::create(['refund_id' => $refund->id, 'order_item_id' => $this->item->id,
            'amount' => '30.00', 'tax_amount' => '0.00', 'quantity' => 1]);
        DB::table('commission_adjustments')->where('id', $reversalId)->update(['fee_effective_at' => '2026-11-19 11:00:00']);
        $this->postJson($reviewUrl, ['action' => 'recheck', 'note' => 'Original succeeded refund line is present.'])
            ->assertOk()->assertJsonPath('data.status', 'resolved');
        $this->assertDatabaseCount('commission_adjustments', 1);
        $this->assertDatabaseCount('settlements', 0);
    }

    public function test_invalid_refund_line_stays_on_hold_until_its_exact_scope_has_valid_evidence(): void
    {
        $this->makeCommission();
        $line = $this->makeRefundLine(timed: true);
        $line->update(['amount' => '0.00']);
        $this->actingAs($this->tenantAdmin($this->tenant), 'tenant-api');

        $this->generate()->assertConflict();
        $caseId = $this->getJson(self::URL)->assertOk()
            ->assertJsonPath('data.data.0.reason', 'invalid_refund_line')
            ->assertJsonPath('data.data.0.source_id', $line->id)
            ->json('data.data.0.id');
        $reviewUrl = self::URL.'/'.$caseId.'/review';
        $this->postJson($reviewUrl, ['action' => 'recheck', 'note' => 'Refund line still shows zero gross.'])
            ->assertOk()->assertJsonPath('data.status', 'acknowledged');
        $line->update(['amount' => '30.00']);
        $this->postJson($reviewUrl, ['action' => 'recheck', 'note' => 'Original refund line has been reconciled.'])
            ->assertOk()->assertJsonPath('data.status', 'resolved');
        $this->assertDatabaseCount('settlements', 0);
        $this->assertDatabaseCount('commission_adjustments', 0);
    }

    public function test_only_proven_zero_buyer_paid_subsidies_enter_the_review_queue_with_tenant_isolation(): void
    {
        $proven = false;
        $this->mock(OrderOperationsReadInterface::class)->shouldReceive('forOrders')->andReturnUsing(fn () => [$this->item->order_id => [
            'vendor_id' => $this->vendor->id, 'is_test' => false, 'provenance_known' => true,
            'coverage' => ['owner_proven' => true, 'placement_proven' => true],
        ]]);
        $funding = $this->mock(MerchantFundingReadInterface::class);
        $funding->shouldReceive('forOrders')->andReturn([]);
        $funding->shouldReceive('zeroChargeCouponProof')->andReturnUsing(static function () use (&$proven): ?array {
            return $proven ? ['occurred_at' => '2026-11-10T09:00:00Z', 'recorded_at' => '2026-11-10T09:00:01Z'] : null;
        });
        $record = $this->makeCommission([
            'gross_amount' => '0.00', 'available_at' => null, 'status' => CommissionStatus::PENDING,
            'base_components' => ['tenant_coupon_funding' => '100.00', 'coupon_funding_review_required' => true],
        ]);
        app()->call([new DiscoverSubsidyFinanceExceptionsJob, 'handle']);
        $this->assertDatabaseCount('settlement_finance_exceptions', 0);
        $record->update(['funding_occurred_at' => '2026-11-10 09:00:00', 'funding_recorded_at' => '2026-11-10 09:00:01']);
        app()->call([new DiscoverSubsidyFinanceExceptionsJob, 'handle']);
        app()->call([new DiscoverSubsidyFinanceExceptionsJob, 'handle']);
        $this->assertDatabaseCount('settlement_finance_exceptions', 1);
        $this->getJson(self::URL)->assertUnauthorized();

        $this->actingAs($this->tenantAdmin($this->tenant, ['settlement-exceptions.show']), 'tenant-api');
        $caseId = $this->getJson(self::URL)->assertOk()
            ->assertJsonPath('data.data.0.reason', 'zero_buyer_paid_subsidy')
            ->assertJsonPath('data.data.0.period_start', null)
            ->json('data.data.0.id');
        $details = self::URL.'/'.$caseId;
        $review = ['action' => 'recheck', 'note' => 'Confirming zero buyer-paid gross.'];
        $this->postJson($details.'/review', $review)->assertForbidden();

        $otherTenant = Tenant::factory()->create(['is_active' => 1]);
        $this->actingAs($this->tenantAdmin($otherTenant), 'tenant-api');
        $this->getJson(self::URL)->assertOk()->assertJsonPath('data.meta.total', 0);
        $this->getJson($details)->assertNotFound();
        $this->postJson($details.'/review', $review)->assertNotFound();

        $this->actingAs($this->tenantAdmin($this->tenant), 'tenant-api');
        $this->postJson($details.'/review', $review)->assertOk()->assertJsonPath('data.status', 'acknowledged');
        $this->assertSame(CommissionStatus::PENDING, $record->fresh()->status);
        $this->assertNull($record->fresh()->available_at);
        $this->generate()->assertOk();
        $this->assertDatabaseCount('settlements', 0);

        $confirmed = ['action' => 'approve_subsidy', 'note' => 'Verified retained zero-charge funding.'];
        $this->actingAs($this->tenantAdmin($this->tenant, ['settlement-exceptions.review']), 'tenant-api');
        $this->postJson($details.'/review', $confirmed)->assertForbidden();
        $this->actingAs($this->tenantAdmin($this->tenant), 'tenant-api');
        $this->postJson($details.'/review', $confirmed)->assertConflict();
        $proven = true;
        $this->postJson($details.'/review', $confirmed)->assertOk()->assertJsonPath('data.status', 'resolved');
        self::assertSame(CommissionStatus::AVAILABLE, $record->fresh()->status);
        self::assertTrue($record->fresh()->base_components['coupon_funding_review_required']);
        $this->travelTo(CarbonImmutable::parse('2026-11-20T12:00:00Z'));
        $this->postJson('/api/tenant/v1/settlements/generate', [
            'vendor_id' => $this->vendor->id, 'currency_id' => $this->currency->id,
            'from' => '2026-11-18T00:00:00Z', 'to' => '2026-11-20T12:00:00Z',
        ])->assertCreated()->assertJsonPath('data.net_amount', '90.00');
    }

    private function generate(): TestResponse
    {
        return $this->postJson('/api/tenant/v1/settlements/generate', [
            'vendor_id' => $this->vendor->id, 'currency_id' => $this->currency->id,
            'from' => '2026-11-08T00:00:00Z', 'to' => '2026-11-18T00:00:00Z',
        ]);
    }

    private function makeCommission(array $attributes = []): OrderItemCommission
    {
        return OrderItemCommission::create($attributes + [
            'tenant_id' => $this->tenant->id, 'vendor_id' => $this->vendor->id, 'currency_id' => $this->currency->id,
            'order_id' => $this->item->order_id, 'order_item_id' => $this->item->id, 'gross_amount' => '100.00',
            'commission_amount' => '10.00', 'commission_percentage' => '10.00', 'commission_type' => CommissionRuleType::PERCENTAGE,
            'commission_value' => '10.00', 'status' => CommissionStatus::AVAILABLE, 'available_at' => '2026-11-10 10:00:00',
        ]);
    }

    private function makeRefundLine(bool $timed): RefundItem
    {
        $refund = Refund::factory()->create([
            'tenant_id' => $this->tenant->id, 'order_id' => $this->item->order_id, 'currency_id' => $this->currency->id,
            'status' => RefundStatus::SUCCEEDED, 'amount' => '30.00', 'settled_at' => $timed ? '2026-11-11 11:00:00' : null,
        ]);

        return RefundItem::create(['refund_id' => $refund->id, 'order_item_id' => $this->item->id,
            'amount' => '30.00', 'tax_amount' => '0.00', 'quantity' => 1]);
    }

    private function tenantAdmin(Tenant $tenant, ?array $permissions = null): TenantAdmin
    {
        $role = TenantRole::create(['tenant_id' => $tenant->id,
            'permission_type' => $permissions === null ? TenantRole::PERMISSION_TYPE_ALL : TenantRole::PERMISSION_TYPE_CUSTOM,
            'permissions' => $permissions]);

        return TenantAdmin::factory()->create(['tenant_id' => $tenant->id, 'role_id' => $role->id, 'is_active' => 1]);
    }
}
