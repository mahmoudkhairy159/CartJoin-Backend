<?php

declare(strict_types=1);

namespace Modules\Commission\Tests\Feature;

use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Modules\Admin\App\Models\Admin;
use Modules\Commission\App\Actions\CreateOrderItemCommissionAction;
use Modules\Commission\App\Contracts\CommissionAvailabilityInterface;
use Modules\Commission\App\Contracts\CommissionClawbackPortInterface;
use Modules\Commission\App\Contracts\CommissionServiceInterface;
use Modules\Commission\App\DTOs\CommissionAdjustmentData;
use Modules\Commission\App\Enums\CommissionAdjustmentType;
use Modules\Commission\App\Enums\CommissionStatus;
use Modules\Commission\App\Models\CommissionAdjustment;
use Modules\Commission\App\Models\OrderItemCommission;
use Modules\Commission\App\Queries\CommissionSettlementQuery;
use Modules\Currency\App\Models\Currency;
use Modules\Order\App\Contracts\OrderOperationsReadInterface;
use Modules\Order\App\Models\Order;
use Modules\Order\App\Models\OrderItem;
use Modules\Payment\App\Contracts\MerchantFundingReadInterface;
use Modules\Product\App\Models\Product;
use Modules\Refund\App\Models\Refund;
use Modules\Refund\App\Models\RefundItem;
use Modules\Tenant\App\Models\Tenant;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\TenantAdmin\App\Models\TenantRole;
use Modules\Vendor\App\Models\Vendor;
use Modules\VendorAdmin\App\Models\VendorAdmin;
use Tests\TestCase;

final class CommissionPayableSourceTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;

    private Vendor $vendor;

    private Currency $currency;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-11-20T12:00:00.123456Z'));
        Queue::fake();
        $this->tenant = Tenant::factory()->create();
        $this->vendor = Vendor::factory()->create();
        $this->currency = Currency::factory()->create();
        DB::table('tenant_vendors')->insert(['tenant_id' => $this->tenant->id, 'vendor_id' => $this->vendor->id, 'status' => 2, 'commission_percentage' => '10.00', 'created_at' => now(), 'updated_at' => now()]);
    }

    private function capture(bool $canonical = false, bool $catalogOwnerChanged = false, bool $storeFunded = false, bool $zeroBuyerPaid = false, ?string $contractFunding = null): OrderItemCommission
    {
        $tax = $canonical && ! $zeroBuyerPaid ? '20.00' : '0.00';
        $coupon = $zeroBuyerPaid ? '100.00' : ($canonical ? '10.00' : '0.00');
        $grand = bcadd(bcsub('100.00', $coupon, 2), $tax, 2);
        $product = Product::factory()->create(['tenant_id' => $this->tenant->id, 'vendor_id' => $this->vendor->id]);
        $order = Order::factory()->create(['user_id' => null, 'tenant_id' => $this->tenant->id, 'vendor_id' => $this->vendor->id, 'currency_id' => $this->currency->id,
            'pricing_snapshot_version' => $storeFunded ? 3 : ($canonical ? 2 : null), 'subtotal' => '100.00', 'tax_total' => $tax,
            'coupon_shipping_discount' => $storeFunded ? '0.00' : null,
            'coupon_discount' => $coupon, 'discount_total' => $coupon, 'shipping_total' => '0.00', 'loyalty_discount_total' => '0.00', 'grand_total' => $grand]);
        $item = OrderItem::factory()->create(['tenant_id' => $this->tenant->id, 'order_id' => $order->id, 'product_id' => $product->id,
            'vendor_id' => $this->vendor->id, 'unit_price' => '100.00', 'unit_discount' => '0.00', 'quantity' => 1,
            'line_total' => $storeFunded ? $grand : '100.00', 'tax_amount' => $tax,
            'checkout_base_total' => $storeFunded ? '100.00' : null,
            'checkout_line_discount' => $storeFunded ? '0.00' : null,
            'checkout_tax_total' => $storeFunded ? $tax : null,
            'coupon_discount' => $storeFunded ? $coupon : null,
            'tenant_coupon_funding' => $storeFunded ? $coupon : null,
            'tenant_price_list_funding' => $contractFunding,
            'price_list_snapshot' => $contractFunding === null ? null : ['vendor_agreement' => [
                'vendor_id' => $this->vendor->id, 'tenant_funding_per_unit' => $contractFunding, 'funding_owner' => 2,
            ]]]);
        if ($catalogOwnerChanged) {
            DB::table('products')->where('id', $product->id)->update(['vendor_id' => Vendor::factory()->create()->id]);
            $item->unsetRelation('product');
        }

        return app(CreateOrderItemCommissionAction::class)->execute($item);
    }

    private function funded(string $state = 'observed'): void
    {
        $this->mock(MerchantFundingReadInterface::class)->shouldReceive('forOrders')->andReturnUsing(fn ($tenant, $ids) => array_fill_keys($ids,
            ['state' => $state, 'occurred_at' => '2026-11-05T10:00:00.000000Z', 'recorded_at' => '2026-11-05T10:00:01.000000Z']));
        $this->mock(OrderOperationsReadInterface::class)->shouldReceive('forOrders')->andReturnUsing(fn ($tenant, $ids) => array_fill_keys($ids,
            ['vendor_id' => $this->vendor->id, 'is_test' => false, 'provenance_known' => true, 'coverage' => ['owner_proven' => true, 'placement_proven' => true]]));
    }

    public function test_canonical_tax_coupon_basis_uses_paid_gross_once_and_frozen_vendor(): void
    {
        $record = $this->capture(true, true);
        self::assertSame('110.00', $record->gross_amount);
        self::assertSame('90.00', $record->commission_base_amount);
        self::assertSame('9.00', $record->commission_amount);
        self::assertSame('10.00', $record->base_components['coupon_discount']);
        self::assertSame(2, $record->base_components['pricing_snapshot_version']);
        self::assertSame($this->vendor->id, $record->vendor_id);
    }

    public function test_late_snapshot_and_delayed_repair_recognize_now_not_old_cash_period(): void
    {
        $record = $this->capture();
        $this->funded();
        $availability = app(CommissionAvailabilityInterface::class);
        self::assertSame(1, $availability->refreshOrder($this->tenant->id, $record->order_id));
        $fresh = $record->fresh();
        self::assertSame('2026-11-20T12:00:00.123456+00:00', $fresh->available_at->format('Y-m-d\TH:i:s.uP'));
        self::assertSame('2026-11-05T10:00:00.000000+00:00', $fresh->funding_occurred_at->format('Y-m-d\TH:i:s.uP'));
        $query = app(CommissionSettlementQuery::class);
        self::assertSame([], $query->sources($this->tenant->id, $this->vendor->id, $this->currency->id, '2026-11-01T00:00:00Z', '2026-11-10T00:00:00Z'));
        $sources = $query->sources($this->tenant->id, $this->vendor->id, $this->currency->id, '2026-11-20T00:00:00Z', '2026-11-21T00:00:00Z');
        self::assertSame(['sale', 'commission'], array_column($sources, 'kind'));
        self::assertSame('90.00', bcadd($sources[0]['amount'], $sources[1]['amount'], 2));
        self::assertSame(0, $availability->refreshOrder($this->tenant->id, $record->order_id));
    }

    public function test_store_coupon_funding_and_refunds_are_separate_settlement_effects(): void
    {
        $record = $this->capture(canonical: true, storeFunded: true);
        self::assertSame('110.00', $record->gross_amount);
        self::assertSame('10.00', $record->commission_amount);
        self::assertSame('10.00', $record->base_components['tenant_coupon_funding']);
        $record->update(['status' => CommissionStatus::AVAILABLE, 'available_at' => now()]);
        $refund = Refund::factory()->create(['tenant_id' => $this->tenant->id, 'order_id' => $record->order_id,
            'currency_id' => $this->currency->id, 'amount' => '55.00', 'status' => 3, 'settled_at' => now()]);
        RefundItem::create(['refund_id' => $refund->id, 'order_item_id' => $record->order_item_id,
            'quantity' => 0, 'amount' => '45.00', 'tax_amount' => '10.00']);
        app(CommissionClawbackPortInterface::class)->handle($refund);

        $sources = collect(app(CommissionSettlementQuery::class)->sources(
            $this->tenant->id, $this->vendor->id, $this->currency->id, '2026-11-20T00:00:00Z', '2026-11-21T00:00:00Z',
        ))->keyBy('kind');

        self::assertSame('110.00', $sources['sale']['amount']);
        self::assertSame('10.00', $sources['coupon_funding']['amount']);
        self::assertSame('-55.00', $sources['refund']['amount']);
        self::assertSame('-5.00', $sources['coupon_funding_reversal']['amount']);
        self::assertSame('5.00', $sources['commission_reversal']['amount']);
    }

    public function test_test_or_unknown_funding_cannot_make_pending_snapshot_payable(): void
    {
        $record = $this->capture();
        $this->funded('test');
        self::assertSame(0, app(CommissionAvailabilityInterface::class)->refreshOrder($this->tenant->id, $record->order_id));
        self::assertSame(CommissionStatus::PENDING, $record->fresh()->status);
        self::assertNull($record->fresh()->available_at);
    }

    public function test_contract_funding_is_separate_and_partial_refunds_return_all_funding_cents(): void
    {
        $record = $this->capture(canonical: true, catalogOwnerChanged: true, storeFunded: true, contractFunding: '7.01');
        self::assertSame('110.00', $record->gross_amount);
        self::assertSame('107.01', $record->commission_base_amount);
        self::assertSame('7.01', $record->base_components['tenant_price_list_funding']);
        $record->update(['status' => CommissionStatus::AVAILABLE, 'available_at' => now()]);

        foreach (['36.66', '73.34'] as $paid) {
            $refund = Refund::factory()->create(['tenant_id' => $this->tenant->id, 'order_id' => $record->order_id,
                'currency_id' => $this->currency->id, 'amount' => $paid, 'status' => 3, 'settled_at' => now()]);
            RefundItem::create(['refund_id' => $refund->id, 'order_item_id' => $record->order_item_id,
                'quantity' => 0, 'amount' => $paid, 'tax_amount' => '0.00']);
            app(CommissionClawbackPortInterface::class)->handle($refund);
        }

        $sources = collect(app(CommissionSettlementQuery::class)->sources(
            $this->tenant->id, $this->vendor->id, $this->currency->id, '2026-11-20T00:00:00Z', '2026-11-21T00:00:00Z',
        ))->groupBy('kind');
        self::assertSame(['7.01'], $sources['price_list_funding']->pluck('amount')->all());
        self::assertSame(['-2.33', '-4.68'], $sources['price_list_funding_reversal']->pluck('amount')->all());
        self::assertSame(['10.00'], $sources['coupon_funding']->pluck('amount')->all());
    }

    public function test_verified_zero_charge_coupon_funding_stays_on_targeted_review(): void
    {
        $record = $this->capture(canonical: true, storeFunded: true, zeroBuyerPaid: true);
        self::assertSame('100.00', $record->base_components['tenant_coupon_funding']);
        self::assertTrue($record->base_components['coupon_funding_review_required']);
        $this->funded('not_observed');
        app(MerchantFundingReadInterface::class)->shouldReceive('zeroChargeCouponProof')->once()
            ->andReturn(['occurred_at' => '2026-11-20 10:00:00', 'recorded_at' => '2026-11-20 10:00:01']);

        self::assertSame(0, app(CommissionAvailabilityInterface::class)->refreshOrder($this->tenant->id, $record->order_id));
        $record->refresh();
        self::assertSame(CommissionStatus::PENDING, $record->status);
        self::assertNull($record->available_at);
        self::assertNotNull($record->funding_recorded_at);
        self::assertSame([], app(CommissionSettlementQuery::class)->sources(
            $this->tenant->id, $this->vendor->id, $this->currency->id, '2026-11-20T00:00:00Z', '2026-11-21T00:00:00Z',
        ));
    }

    public function test_exact_iso_start_end_and_microsecond_edges_are_half_open(): void
    {
        $record = $this->capture();
        $record->update(['status' => CommissionStatus::AVAILABLE, 'available_at' => '2026-11-20 00:00:00.000000']);
        $query = app(CommissionSettlementQuery::class);
        self::assertCount(2, $query->sources($this->tenant->id, $this->vendor->id, $this->currency->id, '2026-11-20T00:00:00Z', '2026-11-21T00:00:00Z'));
        self::assertSame([], $query->sources($this->tenant->id, $this->vendor->id, $this->currency->id, '2026-11-19T00:00:00Z', '2026-11-20T00:00:00Z'));
        self::assertSame([], $query->sources($this->tenant->id, $this->vendor->id, $this->currency->id, '2026-11-20T00:00:00.000001Z', '2026-11-21T00:00:00Z'));
    }

    public function test_public_manual_api_cannot_forge_system_refund_or_return_adjustment_types(): void
    {
        $role = TenantRole::create(['tenant_id' => $this->tenant->id, 'permission_type' => 1]);
        $actor = TenantAdmin::factory()->create(['tenant_id' => $this->tenant->id, 'role_id' => $role->id]);
        $this->actingAs($actor, 'tenant-api')->withHeader('X-Tenant-ID', (string) $this->tenant->id);
        foreach ([1, 2] as $type) {
            $this->postJson('/api/tenant/v1/commission-adjustments', ['vendor_id' => $this->vendor->id, 'currency_id' => $this->currency->id, 'amount' => '-10.00', 'type' => $type, 'reason' => 'Forged system reversal', 'idempotency_key' => 'system-type-'.$type])->assertUnprocessable()->assertJsonValidationErrors('type');
        }
        self::assertSame(0, DB::table('commission_adjustments')->count());
    }

    public function test_refund_before_delayed_availability_is_picked_up_with_original_sale_not_lost_in_closed_window(): void
    {
        $record = $this->capture();
        $refund = Refund::factory()->create(['tenant_id' => $this->tenant->id, 'order_id' => $record->order_id,
            'currency_id' => $this->currency->id, 'amount' => '100.00', 'status' => 3, 'settled_at' => now()]);
        RefundItem::create(['refund_id' => $refund->id, 'order_item_id' => $record->order_item_id, 'quantity' => 0, 'amount' => '100.00', 'tax_amount' => '0.00']);
        app(CommissionClawbackPortInterface::class)->handle($refund);
        self::assertSame(CommissionStatus::REVERSED, $record->fresh()->status);
        $this->travelTo(CarbonImmutable::parse('2026-11-21T12:00:00.123456Z'));
        $this->funded();
        self::assertSame(1, app(CommissionAvailabilityInterface::class)->refreshOrder($this->tenant->id, $record->order_id));
        self::assertSame(CommissionStatus::REVERSED, $record->fresh()->status);
        $query = app(CommissionSettlementQuery::class);
        self::assertSame([], $query->sources($this->tenant->id, $this->vendor->id, $this->currency->id, '2026-11-20T00:00:00Z', '2026-11-21T00:00:00Z'));
        $sources = $query->sources($this->tenant->id, $this->vendor->id, $this->currency->id, '2026-11-21T00:00:00Z', '2026-11-22T00:00:00Z');
        $total = '0.00';
        foreach ($sources as $row) {
            $total = bcadd($total, $row['amount'], 2);
        }
        self::assertSame('0.00', $total);
        self::assertSame(['sale', 'commission', 'commission_reversal', 'refund'], array_column($sources, 'kind'));
        self::assertSame(1, DB::table('commission_adjustments')->count());
    }

    public function test_vendor_ledger_loads_all_currency_names_in_one_query_per_page(): void
    {
        $operator = VendorAdmin::factory()->forVendor($this->vendor->id)->create();
        $this->actingAs($operator, 'vendor-api')->withHeader('X-Tenant-ID', (string) $this->tenant->id);
        $currencies = [$this->currency, Currency::factory()->create()];
        foreach ($currencies as $currency) {
            $currency->translations()->create(['locale' => 'en', 'name' => 'Money '.$currency->code]);
            $this->currency = $currency;
            $entry = $this->capture();
            CommissionAdjustment::factory()->create([
                'tenant_id' => $entry->tenant_id, 'vendor_id' => $entry->vendor_id, 'currency_id' => $currency->id,
                'order_item_commission_id' => $entry->id,
            ]);
        }

        $translationReads = 0;
        DB::listen(function ($event) use (&$translationReads): void {
            if (str_contains($event->sql, 'currency_translations')) {
                $translationReads++;
            }
        });
        foreach (['commissions', 'commission-adjustments'] as $endpoint) {
            $translationReads = 0;
            $rows = $this->getJson('/api/vendor/v1/'.$endpoint, ['Accept-Language' => 'en'])
                ->assertOk()->assertJsonCount(2, 'data.data')->json('data.data');
            self::assertSame(1, $translationReads);
            foreach ($rows as $row) {
                self::assertSame('Money '.$row['currency']['code'], $row['currency']['name']);
            }
        }
    }

    public function test_vendor_ledger_enforces_scope_on_filters_and_linked_orders(): void
    {
        $record = $this->capture();
        $operator = VendorAdmin::factory()->forVendor($this->vendor->id)->create();
        $this->actingAs($operator, 'vendor-api')->withHeader('X-Tenant-ID', (string) $this->tenant->id);
        $url = '/api/vendor/v1/commissions';
        $this->getJson($url.'?order_id='.$record->order_id)->assertOk()
            ->assertJsonPath('data.data.0.id', $record->id)
            ->assertJsonPath('data.data.0.order.id', $record->order_id)
            ->assertJsonPath('data.data.0.net_after_adjustments', '10.00');
        $other = Vendor::factory()->create();
        $this->getJson($url.'?vendor_id='.$other->id)->assertOk()->assertJsonCount(0, 'data.data');
        $this->getJson($url.'?status[]=3')->assertUnprocessable()->assertJsonValidationErrors('status');
        $this->getJson('/api/vendor/v1/commission-adjustments?type=700')
            ->assertUnprocessable()->assertJsonValidationErrors('type');
        DB::table('orders')->where('id', $record->order_id)->update(['vendor_id' => $other->id]);
        DB::table('order_items')->where('id', $record->order_item_id)->update(['vendor_id' => $other->id]);
        $this->getJson($url.'/'.$record->id)->assertOk()
            ->assertJsonPath('data.order', null)
            ->assertJsonPath('data.product_name', null);
    }

    public function test_manual_adjustments_reject_non_scalar_reasons_and_zero_variants_for_both_guards(): void
    {
        $base = ['vendor_id' => $this->vendor->id, 'currency_id' => $this->currency->id,
            'type' => CommissionAdjustmentType::MANUAL->value, 'idempotency_key' => 'bad-reason'];
        $role = TenantRole::create(['tenant_id' => $this->tenant->id, 'permission_type' => TenantRole::PERMISSION_TYPE_ALL]);
        $tenantActor = TenantAdmin::factory()->forTenant($this->tenant->id)->create(['role_id' => $role->id]);
        $admin = Admin::factory()->withPermissions(['commission.adjust'])->create();
        foreach (['tenant' => $tenantActor, 'admin' => $admin] as $guard => $actor) {
            $this->actingAs($actor, $guard.'-api');
            $payload = $guard === 'admin' ? $base + ['tenant_id' => $this->tenant->id] : $base;
            $url = "/api/{$guard}/v1/commission-adjustments";
            $this->postJson($url, $payload + ['reason' => ['bad'], 'amount' => '12.50'])
                ->assertUnprocessable()->assertJsonValidationErrors('reason');
            $this->postJson($url, $payload + ['reason' => 'Correction', 'amount' => '-00.0'])
                ->assertUnprocessable()->assertJsonValidationErrors('amount');
        }
        self::assertSame(0, DB::table('commission_adjustments')->count());
    }

    public function test_vendor_fee_card_does_not_turn_signed_manual_vendor_credit_into_platform_fee(): void
    {
        $record = $this->capture();
        app(CommissionServiceInterface::class)->recordAdjustment(new CommissionAdjustmentData(
            tenantId: $this->tenant->id, vendorId: $this->vendor->id, currencyId: $this->currency->id, amount: '20.00',
            type: CommissionAdjustmentType::MANUAL, idempotencyKey: 'vendor-credit',
            reason: 'Explicit vendor credit', orderItemCommissionId: $record->id));
        $operator = VendorAdmin::factory()->forVendor($this->vendor->id)->create();
        $this->actingAs($operator, 'vendor-api')->withHeader('X-Tenant-ID', (string) $this->tenant->id)
            ->getJson('/api/vendor/v1/commissions/'.$record->id)->assertOk()
            ->assertJsonPath('data.net_after_adjustments', '10.00')->assertJsonPath('data.manual_vendor_adjustments', '20.00')->assertJsonPath('data.fee_summary_complete', true);
        self::assertSame('20.00', bcadd((string) DB::table('commission_adjustments')->value('amount'), '0', 2));
    }

    private function zeroFeeRefund(bool $frozenOwner, string $gross = '40.00'): OrderItemCommission
    {
        $record = $this->capture();
        $record->update(['commission_amount' => '0.00', 'status' => CommissionStatus::AVAILABLE]);
        if (! $frozenOwner) {
            DB::table('order_items')->where('id', $record->order_item_id)->update(['vendor_id' => null]);
        }
        $refund = Refund::factory()->create(['tenant_id' => $this->tenant->id, 'order_id' => $record->order_id,
            'currency_id' => $this->currency->id, 'amount' => $gross, 'status' => 3, 'settled_at' => now()]);
        RefundItem::create(['refund_id' => $refund->id, 'order_item_id' => $record->order_item_id, 'quantity' => 0, 'amount' => $gross, 'tax_amount' => '0.00']);
        app(CommissionClawbackPortInterface::class)->handle($refund);

        return $record;
    }

    public function test_legacy_null_frozen_owner_zero_fee_refund_blocks_false_vendor_credit(): void
    {
        foreach (['40.00', '100.00'] as $gross) {
            $record = $this->zeroFeeRefund(false, $gross);
            try {
                app(CommissionSettlementQuery::class)->sources($this->tenant->id, $this->vendor->id, $this->currency->id, '2026-11-20', '2026-11-21');
                self::fail('A matched succeeded refund with unknown frozen owner must not yield full sale credit.');
            } catch (\DomainException $e) {
                self::assertStringContainsString('frozen vendor ownership', $e->getMessage());
                self::assertSame('0.00', $record->fresh()->commission_amount);
            }
        }
        self::assertSame(0, DB::table('commission_adjustments')->count());
    }

    public function test_proven_frozen_owner_zero_fee_refund_is_still_a_real_vendor_debit(): void
    {
        $record = $this->zeroFeeRefund(true);
        $sources = app(CommissionSettlementQuery::class)->sources($this->tenant->id, $this->vendor->id, $this->currency->id, '2026-11-20', '2026-11-21');
        self::assertSame(['sale', 'commission', 'refund'], array_column($sources, 'kind'));
        self::assertSame('-40.00', $sources[2]['amount']);
        self::assertSame('60.00', array_reduce($sources, fn ($sum, $row) => bcadd($sum, $row['amount'], 2), '0.00'));
        self::assertSame('0.00', $record->fresh()->commission_amount);
    }

    public function test_unrelated_vendor_null_owner_refund_cannot_block_selected_vendor_sources(): void
    {
        $unrelated = $this->zeroFeeRefund(false);
        $unrelated->update(['vendor_id' => Vendor::factory()->create()->id]);
        $selected = $this->capture();
        $selected->update(['status' => CommissionStatus::AVAILABLE]);
        $sources = app(CommissionSettlementQuery::class)->sources($this->tenant->id, $this->vendor->id, $this->currency->id, '2026-11-20', '2026-11-21');
        self::assertSame(['sale', 'commission'], array_column($sources, 'kind'));
        self::assertSame('90.00', array_reduce($sources, fn ($sum, $row) => bcadd($sum, $row['amount'], 2), '0.00'));
    }

    public function test_different_nonnull_frozen_item_owner_zero_fee_refund_also_blocks_false_credit(): void
    {
        $record = $this->zeroFeeRefund(false);
        DB::table('order_items')->where('id', $record->order_item_id)->update(['vendor_id' => Vendor::factory()->create()->id]);
        $this->expectException(\DomainException::class);
        app(CommissionSettlementQuery::class)->sources($this->tenant->id, $this->vendor->id, $this->currency->id, '2026-11-20', '2026-11-21');
    }

    public function test_unselected_different_owner_original_does_not_block_other_vendor(): void
    {
        $unrelated = $this->zeroFeeRefund(false);
        $other = Vendor::factory()->create();
        DB::table('order_items')->where('id', $unrelated->order_item_id)->update(['vendor_id' => $this->vendor->id]);
        $unrelated->update(['vendor_id' => $other->id]);
        $selected = $this->capture();
        $selected->update(['status' => CommissionStatus::AVAILABLE]);
        $sources = app(CommissionSettlementQuery::class)->sources($this->tenant->id, $this->vendor->id, $this->currency->id, '2026-11-20', '2026-11-21');
        self::assertSame(['sale', 'commission'], array_column($sources, 'kind'));
    }

    public function test_tenant_manual_references_require_own_vendor_currency_parent_even_without_commission_id(): void
    {
        $role = TenantRole::create(['tenant_id' => $this->tenant->id, 'permission_type' => 1]);
        $actor = TenantAdmin::factory()->create(['tenant_id' => $this->tenant->id, 'role_id' => $role->id]);
        $own = $this->capture();
        $ownTwo = $this->capture();
        $foreignTenant = Tenant::factory()->create();
        $foreignOrder = Order::factory()->create(['user_id' => null, 'tenant_id' => $foreignTenant->id, 'vendor_id' => $this->vendor->id, 'currency_id' => $this->currency->id]);
        $foreignItem = OrderItem::factory()->create(['tenant_id' => $foreignTenant->id, 'order_id' => $foreignOrder->id, 'vendor_id' => $this->vendor->id]);
        DB::table('tenant_vendors')->insert(['tenant_id' => $foreignTenant->id, 'vendor_id' => $this->vendor->id, 'status' => 2, 'commission_percentage' => '10.00', 'created_at' => now(), 'updated_at' => now()]);
        $foreignCommission = app(CreateOrderItemCommissionAction::class)->execute($foreignItem);
        self::assertNotNull($foreignCommission);
        $otherVendor = Vendor::factory()->create();
        $differentVendorOrder = Order::factory()->create(['user_id' => null, 'tenant_id' => $this->tenant->id, 'vendor_id' => $otherVendor->id, 'currency_id' => $this->currency->id]);
        $differentVendorItem = OrderItem::factory()->create(['tenant_id' => $this->tenant->id, 'order_id' => $differentVendorOrder->id, 'vendor_id' => $otherVendor->id]);
        $differentCurrency = Currency::factory()->create();
        $differentCurrencyOrder = Order::factory()->create(['user_id' => null, 'tenant_id' => $this->tenant->id, 'vendor_id' => $this->vendor->id, 'currency_id' => $differentCurrency->id]);
        $differentCurrencyItem = OrderItem::factory()->create(['tenant_id' => $this->tenant->id, 'order_id' => $differentCurrencyOrder->id, 'vendor_id' => $this->vendor->id]);
        $this->actingAs($actor, 'tenant-api')->withHeader('X-Tenant-ID', (string) $this->tenant->id);
        $base = ['vendor_id' => $this->vendor->id, 'currency_id' => $this->currency->id, 'amount' => '5.00', 'type' => CommissionAdjustmentType::MANUAL->value, 'reason' => 'Scoped manual vendor effect'];
        foreach ([['order_id' => $foreignOrder->id], ['order_item_id' => $foreignItem->id],
            ['order_id' => $differentVendorOrder->id], ['order_item_id' => $differentVendorItem->id],
            ['order_id' => $differentCurrencyOrder->id], ['order_item_id' => $differentCurrencyItem->id],
            ['order_id' => $own->order_id, 'order_item_id' => $ownTwo->order_item_id],
            ['order_item_commission_id' => $foreignCommission->id]] as $invalid) {
            $this->postJson('/api/tenant/v1/commission-adjustments', $base + $invalid + ['idempotency_key' => 'invalid-link'])->assertNotFound();
        }
        self::assertSame(0, DB::table('commission_adjustments')->count());
        foreach ([[], ['order_id' => $own->order_id], ['order_item_id' => $own->order_item_id],
            ['order_id' => $own->order_id, 'order_item_id' => $own->order_item_id], ['order_item_commission_id' => $own->id]] as $index => $valid) {
            $this->postJson('/api/tenant/v1/commission-adjustments', $base + $valid + ['idempotency_key' => 'valid-link-'.$index])->assertCreated();
        }
        self::assertSame(5, DB::table('commission_adjustments')->count());
    }

    public function test_tenant_adjustment_replays_the_same_command_and_rejects_key_reuse_for_a_changed_amount(): void
    {
        $role = TenantRole::create(['tenant_id' => $this->tenant->id, 'permission_type' => 1]);
        $actor = TenantAdmin::factory()->create(['tenant_id' => $this->tenant->id, 'role_id' => $role->id]);
        $this->actingAs($actor, 'tenant-api')->withHeader('X-Tenant-ID', (string) $this->tenant->id);
        $url = '/api/tenant/v1/commission-adjustments';
        $payload = ['vendor_id' => $this->vendor->id, 'currency_id' => $this->currency->id, 'amount' => '5.00',
            'type' => CommissionAdjustmentType::MANUAL->value, 'reason' => 'Vendor correction'];

        $this->postJson($url, $payload)->assertUnprocessable()->assertJsonValidationErrors('idempotency_key');
        $payload['idempotency_key'] = 'vendor-correction';
        $payload['metadata'] = ['details' => ['credit' => true, 'tags' => ['a', 'b']]];
        $created = $this->postJson($url, $payload)->assertCreated()->json('data.id');
        $payload['amount'] = '5.0';
        $payload['metadata']['details'] = ['tags' => ['a', 'b'], 'credit' => true];
        $this->postJson($url, $payload)->assertOk()->assertJsonPath('data.id', $created);
        $this->postJson($url, array_replace($payload, ['amount' => '6.00']))->assertConflict();
        $this->assertDatabaseCount('commission_adjustments', 1);
    }

    public function test_manual_adjustment_endpoints_reject_unknown_currency_ids(): void
    {
        $missingCurrency = (int) Currency::query()->max('id') + 1;
        $payload = [
            'vendor_id' => $this->vendor->id,
            'currency_id' => $missingCurrency,
            'amount' => '5.00',
            'type' => CommissionAdjustmentType::MANUAL->value,
            'reason' => 'Manual seller correction',
            'idempotency_key' => 'missing-currency',
        ];

        $role = TenantRole::create(['tenant_id' => $this->tenant->id, 'permission_type' => TenantRole::PERMISSION_TYPE_ALL]);
        $tenantActor = TenantAdmin::factory()->forTenant($this->tenant->id)->create(['role_id' => $role->id]);
        $this->actingAs($tenantActor, 'tenant-api')
            ->postJson('/api/tenant/v1/commission-adjustments', $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('currency_id');

        $this->actingAs(Admin::factory()->withPermissions(['commission.adjust'])->create(), 'admin-api')
            ->postJson('/api/admin/v1/commission-adjustments', $payload + ['tenant_id' => $this->tenant->id])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('currency_id');

        $this->assertDatabaseCount('commission_adjustments', 0);
    }

    public function test_admin_can_replay_a_legacy_metadata_key_without_creating_another_adjustment(): void
    {
        $actor = Admin::factory()->withPermissions(['commission.adjust'])->create();
        $this->actingAs($actor, 'admin-api');
        $id = DB::table('commission_adjustments')->insertGetId([
            'tenant_id' => $this->tenant->id, 'vendor_id' => $this->vendor->id, 'currency_id' => $this->currency->id,
            'amount' => '5.00', 'type' => CommissionAdjustmentType::MANUAL->value, 'reason' => 'Legacy correction',
            'actor_id' => $actor->id, 'actor_type' => $actor::class,
            'metadata' => json_encode(['idempotency_key' => 'legacy-key'], JSON_THROW_ON_ERROR),
        ]);
        $payload = ['tenant_id' => $this->tenant->id, 'vendor_id' => $this->vendor->id, 'currency_id' => $this->currency->id,
            'amount' => '5.00', 'type' => CommissionAdjustmentType::MANUAL->value, 'reason' => 'Legacy correction',
            'metadata' => ['idempotency_key' => 'legacy-key']];
        $url = '/api/admin/v1/commission-adjustments';

        $this->postJson($url, $payload)->assertOk()->assertJsonPath('data.id', $id);
        $this->postJson($url, array_replace($payload, ['reason' => 'Different correction']))->assertConflict();
        $this->assertDatabaseCount('commission_adjustments', 1);
    }
}
