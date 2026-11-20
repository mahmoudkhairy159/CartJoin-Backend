<?php

declare(strict_types=1);

namespace Modules\Loyalty\Tests\Feature;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Enums\Tenancy\Origin;
use App\Enums\Tenancy\Surface;
use Illuminate\Contracts\Bus\Dispatcher;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Modules\Loyalty\App\Contracts\LoyaltyAccountServiceInterface;
use Modules\Loyalty\App\Contracts\LoyaltyCheckoutInterface;
use Modules\Loyalty\App\Contracts\LoyaltyEarningInterface;
use Modules\Loyalty\App\Contracts\OrderRewardReconciliationInterface;
use Modules\Loyalty\App\Contracts\OrderRewardRepositoryInterface;
use Modules\Loyalty\App\Enums\LoyaltyAccountStatus;
use Modules\Loyalty\App\Enums\LoyaltyTransactionType;
use Modules\Loyalty\App\Events\PointsEarned;
use Modules\Loyalty\App\Exceptions\LoyaltyIneligibleException;
use Modules\Loyalty\App\Exceptions\LoyaltyStateConflictException;
use Modules\Loyalty\App\Jobs\ReconcileOrderRewards;
use Modules\Loyalty\App\Jobs\ReconcileTenantOrderRewards;
use Modules\Loyalty\App\Models\LoyaltyAccount;
use Modules\Loyalty\App\Models\LoyaltyOrderReconciliation;
use Modules\Loyalty\App\Models\LoyaltyPointLot;
use Modules\Loyalty\App\Models\LoyaltyProgram;
use Modules\Loyalty\App\Models\LoyaltyProgramVersion;
use Modules\Loyalty\App\Models\LoyaltyRiskAlert;
use Modules\Loyalty\App\Models\LoyaltyTransaction;
use Modules\Loyalty\App\Services\LoyaltyLedgerService;
use Modules\Loyalty\App\Services\LoyaltyReconciliationService;
use Modules\Loyalty\App\Services\LoyaltyRedemptionService;
use Modules\Loyalty\Tests\CreatesLoyaltyFixtures;
use Modules\Order\App\Contracts\PhysicalHandoffReadInterface;
use Modules\Order\App\Enums\OrderStatus;
use Modules\Order\App\Enums\OrderStatusCode;
use Modules\Order\App\Enums\PaymentStatus;
use Modules\Order\App\Models\Order;
use Modules\Order\App\Models\OrderFulfillmentReceipt;
use Modules\Order\App\Models\OrderItem;
use Modules\Payment\App\Models\Payment;
use Modules\Refund\App\Enums\RefundStatus;
use Modules\Refund\App\Models\Refund;
use Modules\Refund\App\Models\RefundItem;
use Modules\Tenant\App\Models\Tenant;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\TenantAdmin\App\Models\TenantRole;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class OrderRewardReconciliationTest extends TestCase
{
    use CreatesLoyaltyFixtures, RefreshDatabase;

    private Tenant $tenant;

    private Order $order;

    private OrderItem $item;

    private LoyaltyAccount $account;

    protected function setUp(): void
    {
        parent::setUp();
        [$this->tenant, $currency, , , $user, $this->account] = $this->loyaltyFixture();
        Event::fake();
        Bus::fake();
        app(TenantContextInterface::class)->initialize($this->tenant, Surface::BACKGROUND_WORK, Origin::UNIT_OF_WORK);
        $this->order = Order::factory()->create(['tenant_id' => $this->tenant->id, 'user_id' => $user->id,
            'currency_id' => $currency->id, 'status' => OrderStatus::DELIVERED, 'grand_total' => '100.00',
            'shipping_total' => '0.00', 'coupon_discount' => '0.00',
            'payment_status' => PaymentStatus::AWAITING_CONFIRMATION, 'is_guest_checkout' => 0]);
        $this->item = OrderItem::factory()->create(['tenant_id' => $this->tenant->id, 'order_id' => $this->order->id,
            'vendor_id' => null, 'product_id' => null, 'quantity' => 2, 'line_total' => '100.00',
            'unit_price' => '50.00', 'unit_discount' => '0.00', 'tax_amount' => '0.00']);
    }

    protected function tearDown(): void
    {
        app(TenantContextInterface::class)->end();
        parent::tearDown();
    }

    private function runRewards(bool $test = false): void
    {
        $rewards = app(OrderRewardReconciliationInterface::class);
        $rewards->request($this->tenant->id, $this->order->id, $test);
        $rewards->reconcile($this->tenant->id, $this->order->id);
    }

    private function paid(PaymentStatus $status = PaymentStatus::PAID): void
    {
        $this->order->forceFill(['payment_status' => $status, 'settlement_completed_at' => now()])->save();
    }

    private function refund(string $amount = '50.00', int $quantity = 1): Refund
    {
        $refund = Refund::factory()->create(['tenant_id' => $this->tenant->id, 'order_id' => $this->order->id,
            'currency_id' => $this->order->currency_id, 'status' => RefundStatus::SUCCEEDED, 'amount' => $amount]);
        RefundItem::create(['refund_id' => $refund->id, 'order_item_id' => $this->item->id,
            'quantity' => $quantity, 'amount' => $amount, 'tax_amount' => '0.00']);

        return $refund;
    }

    public function test_cod_delivery_waits_for_real_settlement_and_later_collection_awards_once(): void
    {
        $this->runRewards();
        self::assertSame(0, $this->account->fresh()->points_balance);
        self::assertNull(LoyaltyOrderReconciliation::firstOrFail()->earning_completed_at);
        $this->paid();
        $this->runRewards();
        $this->runRewards();
        self::assertSame(100, $this->account->fresh()->points_balance);
        self::assertNotNull(LoyaltyOrderReconciliation::firstOrFail()->earning_completed_at);
        self::assertSame(OrderStatus::DELIVERED, $this->order->fresh()->status);
    }

    public function test_refund_before_late_earning_is_compensated_in_the_same_transaction(): void
    {
        $this->refund();
        $this->runRewards();
        $this->paid(PaymentStatus::PARTIAL_REFUND);
        $this->runRewards();
        $this->runRewards();
        self::assertSame(50, $this->account->fresh()->points_balance);
    }

    public function test_refund_after_earning_reconciles_without_earning_again(): void
    {
        $this->paid();
        $this->runRewards();
        $this->refund();
        $this->order->update(['payment_status' => PaymentStatus::PARTIAL_REFUND]);
        $this->runRewards();
        $this->runRewards();
        self::assertSame(50, $this->account->fresh()->points_balance);
    }

    public function test_test_delivery_remains_excluded_when_a_later_payment_has_no_test_flag(): void
    {
        $this->runRewards(true);
        $this->paid();
        $this->runRewards();
        self::assertSame(0, $this->account->fresh()->points_balance);
        self::assertTrue(LoyaltyOrderReconciliation::firstOrFail()->test_delivery_seen);
    }

    public function test_settlement_review_and_undelivered_orders_do_not_award(): void
    {
        $this->paid();
        $this->order->forceFill(['settlement_review_at' => now()])->save();
        $this->runRewards();
        self::assertSame(0, $this->account->fresh()->points_balance);
        $this->order->forceFill(['settlement_review_at' => null, 'status' => OrderStatus::SHIPPED])->save();
        $this->runRewards();
        self::assertSame(0, $this->account->fresh()->points_balance);
    }

    public function test_full_refund_before_qualification_cannot_create_a_first_purchase_reward(): void
    {
        $this->refund('100.00', 2);
        $this->paid(PaymentStatus::REFUNDED);
        $this->runRewards();
        self::assertSame(0, $this->account->fresh()->points_balance);
    }

    public function test_failure_retries_and_duplicate_events_do_not_reset_the_attention_budget(): void
    {
        $this->paid();
        $this->mock(LoyaltyEarningInterface::class)->shouldReceive('awardDeliveredItems')->times(5)
            ->andThrow(new \RuntimeException('PRIVATE provider detail'));
        for ($i = 0; $i < 6; $i++) {
            $this->runRewards();
            $this->travel(61)->minutes();
        }
        $work = LoyaltyOrderReconciliation::firstOrFail();
        self::assertSame(5, $work->attempts);
        self::assertSame(\RuntimeException::class, $work->last_error_class);
        self::assertNull($work->earning_completed_at);
        self::assertSame(0, $this->account->fresh()->points_balance);
    }

    public function test_wrong_tenant_context_is_not_found(): void
    {
        $other = Tenant::factory()->create();
        $this->expectException(ModelNotFoundException::class);
        app(OrderRewardReconciliationInterface::class)->request($other->id, $this->order->id);
    }

    public function test_missing_event_work_is_recovered_from_actual_delivered_order_facts(): void
    {
        $this->paid();
        (new ReconcileTenantOrderRewards($this->tenant->id))->handle(app(OrderRewardRepositoryInterface::class),
            app(OrderRewardReconciliationInterface::class));
        self::assertSame(1, LoyaltyOrderReconciliation::count());
        app(OrderRewardReconciliationInterface::class)->reconcile($this->tenant->id, $this->order->id);
        self::assertSame(100, $this->account->fresh()->points_balance);
    }

    public function test_an_earlier_redemption_restoration_does_not_hide_a_later_earn_clawback(): void
    {
        app(LoyaltyLedgerService::class)->post($this->tenant->id, $this->account->id,
            LoyaltyTransactionType::MIGRATION_CREDIT, 1000, 'fixture-credit', 'fixture-credit',
            context: ['expires_at' => now()->addYear()]);
        $this->item->update(['line_total' => '110.00', 'unit_price' => '55.00']);
        $this->order->update(['loyalty_discount_total' => '10.00']);
        $checkout = app(LoyaltyCheckoutInterface::class);
        $preview = $checkout->preview($this->tenant->id, $this->order->user_id, 77, $this->order->currency_id, 1000, '110.00');
        $checkout->reserve($this->tenant->id, $this->order->user_id, 77, $this->order->currency_id, 1000, '110.00',
            'fixture-reserve', $preview->policyChecksum);
        $checkout->attachOrder($this->tenant->id, 77, $this->order->id);
        $checkout->consume($this->tenant->id, $this->order->id, 'fixture-consume', [['order_item_id' => $this->item->id,
            'vendor_id' => null, 'line_total' => '110.00', 'quantity' => 2]]);
        self::assertSame(0, $this->account->fresh()->points_balance);
        $this->refund();
        $this->runRewards();
        self::assertSame(500, $this->account->fresh()->points_balance);
        $this->paid(PaymentStatus::PARTIAL_REFUND);
        $this->runRewards();
        $this->runRewards();
        self::assertSame(550, $this->account->fresh()->points_balance);
    }

    public function test_zero_point_restoration_is_recorded_and_never_replayed(): void
    {
        app(LoyaltyLedgerService::class)->post($this->tenant->id, $this->account->id,
            LoyaltyTransactionType::MIGRATION_CREDIT, 1, 'single-point', 'single-point');
        $this->item->update(['quantity' => 3]);
        $checkout = app(LoyaltyCheckoutInterface::class);
        $preview = $checkout->preview($this->tenant->id, $this->order->user_id, 77, $this->order->currency_id, 1, '100.00');
        $checkout->reserve($this->tenant->id, $this->order->user_id, 77, $this->order->currency_id, 1, '100.00', 'hold', $preview->policyChecksum);
        $checkout->attachOrder($this->tenant->id, 77, $this->order->id);
        $checkout->consume($this->tenant->id, $this->order->id, 'consume', [['order_item_id' => $this->item->id,
            'vendor_id' => null, 'line_total' => '100.00', 'quantity' => 3]]);
        $refund = $this->refund('1.00', 1);
        $this->runRewards();
        $this->order->update(['grand_total' => '101.00']);
        $this->runRewards();
        $this->order->update(['grand_total' => '102.00']);
        $this->runRewards();

        $this->assertDatabaseHas('loyalty_redemption_restorations', ['tenant_id' => $this->tenant->id,
            'source_key' => 'refund:'.$refund->id, 'points' => 0]);
        $this->assertDatabaseHas('order_loyalty_redemption_allocations', ['order_item_id' => $this->item->id, 'restored_quantity' => 1]);
        self::assertSame(0, $this->account->fresh()->points_balance);
    }

    public function test_full_refund_after_earning_reverses_first_order_bonus_once(): void
    {
        $version = LoyaltyProgramVersion::where('tenant_id', $this->tenant->id)->firstOrFail();
        // Configure the fixture before its first decision without altering a published version.
        $copy = $version->replicate();
        $copy->forceFill(['public_id' => (string) Str::uuid(), 'version_number' => 2,
            'first_order_bonus_enabled' => 1, 'first_order_bonus_points' => 25])->save();
        LoyaltyProgram::where('tenant_id', $this->tenant->id)
            ->update(['current_rule_version_id' => $copy->id]);
        $this->paid();
        $this->runRewards();
        self::assertSame(125, $this->account->fresh()->points_balance);
        $this->refund('100.00', 2);
        $this->paid(PaymentStatus::REFUNDED);
        $this->runRewards();
        $this->runRewards();
        self::assertSame(0, $this->account->fresh()->points_balance);
        self::assertSame(1, LoyaltyTransaction::where('tenant_id', $this->tenant->id)
            ->where('source_event_key', 'refund:first-order-bonus:order:'.$this->order->id.':0')
            ->where('points', -25)->count());
    }

    public function test_small_monetary_refunds_recompute_original_floor_instead_of_rounding_each_clawback(): void
    {
        $this->order->update(['grand_total' => '1.01']);
        $this->item->update(['line_total' => '1.01', 'unit_price' => '1.01', 'quantity' => 1]);
        $this->paid();
        $this->runRewards();
        self::assertSame(1, $this->account->fresh()->points_balance);
        $this->refund('0.01', 0);
        $this->runRewards();
        self::assertSame(1, $this->account->fresh()->points_balance);
        $this->refund('0.01', 0);
        $this->runRewards();
        $this->runRewards();
        self::assertSame(0, $this->account->fresh()->points_balance);
        self::assertNull(LoyaltyOrderReconciliation::firstOrFail()->last_error_class);
        self::assertSame(99, $this->account->fresh()->qualifying_spend_minor);
        self::assertSame(0, $this->account->fresh()->qualifying_points);
    }

    public function test_split_refund_rails_sum_money_without_turning_one_returned_unit_into_two(): void
    {
        $this->paid();
        $this->runRewards();
        $this->refund('20.00', 0);
        $this->runRewards();
        self::assertSame(80, $this->account->fresh()->points_balance);
        $this->refund('30.00', 1);
        $this->runRewards();
        self::assertSame(50, $this->account->fresh()->points_balance);
        self::assertSame(5000, $this->account->fresh()->qualifying_spend_minor);
    }

    public function test_clawback_releases_only_holds_that_would_lose_their_lot_backing(): void
    {
        $this->paid();
        $this->runRewards();
        $checkout = app(LoyaltyCheckoutInterface::class);
        $preview = $checkout->preview($this->tenant->id, $this->order->user_id, 88, $this->order->currency_id, 80, '10.00');
        $checkout->reserve($this->tenant->id, $this->order->user_id, 88, $this->order->currency_id, 80, '10.00', 'held-reward', $preview->policyChecksum);
        self::assertSame(80, $this->account->fresh()->reserved_points);
        $this->refund();
        $this->runRewards();
        self::assertSame(50, $this->account->fresh()->points_balance);
        self::assertSame(0, $this->account->fresh()->reserved_points);
        self::assertSame(50, (int) LoyaltyPointLot::where('tenant_id', $this->tenant->id)->sum('remaining_points'));
        self::assertSame(1, LoyaltyRiskAlert::where('tenant_id', $this->tenant->id)->where('order_id', $this->order->id)->count());
        self::assertSame(0, app(LoyaltyReconciliationService::class)->reconcileTenant($this->tenant->id)['mismatches']);
    }

    public function test_future_credits_offset_negative_debt_before_creating_spendable_lots(): void
    {
        $ledger = app(LoyaltyLedgerService::class);
        $type = LoyaltyTransactionType::class;
        $ledger->post($this->tenant->id, $this->account->id, $type::MANUAL_DEBIT, -50, 'negative-fixture', 'negative-fixture');
        $ledger->post($this->tenant->id, $this->account->id, $type::PURCHASE_EARN, 20, 'new-earning-1', 'new-earning-1');
        self::assertSame(-30, $this->account->fresh()->points_balance);
        self::assertSame(0, (int) LoyaltyPointLot::where('tenant_id', $this->tenant->id)->sum('remaining_points'));
        $ledger->post($this->tenant->id, $this->account->id, $type::PURCHASE_EARN, 40, 'new-earning-2', 'new-earning-2');
        self::assertSame(10, $this->account->fresh()->points_balance);
        self::assertSame(10, (int) LoyaltyPointLot::where('tenant_id', $this->tenant->id)->sum('remaining_points'));
        self::assertSame(0, app(LoyaltyReconciliationService::class)->reconcileTenant($this->tenant->id)['mismatches']);
    }

    public function test_refund_after_spend_obeys_negative_floor_and_retains_a_restricted_risk_signal(): void
    {
        $version = LoyaltyProgramVersion::where('tenant_id', $this->tenant->id)->firstOrFail();
        $copy = $version->replicate();
        $copy->forceFill(['public_id' => (string) Str::uuid(), 'version_number' => 2, 'negative_floor' => -50])->save();
        LoyaltyProgram::where('tenant_id', $this->tenant->id)->update(['current_rule_version_id' => $copy->id]);
        $this->paid();
        $this->runRewards();
        $checkout = app(LoyaltyCheckoutInterface::class);
        $preview = $checkout->preview($this->tenant->id, $this->order->user_id, 89, $this->order->currency_id, 100, '10.00');
        $checkout->reserve($this->tenant->id, $this->order->user_id, 89, $this->order->currency_id, 100, '10.00', 'spent-reward', $preview->policyChecksum);
        $next = Order::factory()->create(['tenant_id' => $this->tenant->id, 'user_id' => $this->order->user_id,
            'currency_id' => $this->order->currency_id, 'grand_total' => '1.00']);
        $line = OrderItem::factory()->create(['tenant_id' => $this->tenant->id, 'order_id' => $next->id, 'line_total' => '1.00', 'quantity' => 1]);
        $checkout->attachOrder($this->tenant->id, 89, $next->id);
        $checkout->consume($this->tenant->id, $next->id, 'spent-reward-consume', [['order_item_id' => $line->id,
            'vendor_id' => null, 'line_total' => '1.00', 'quantity' => 1]]);
        $this->refund('100.00', 2);
        $this->paid(PaymentStatus::REFUNDED);
        $this->runRewards();
        $this->runRewards();
        self::assertSame(-50, $this->account->fresh()->points_balance);
        self::assertSame(0, $this->account->fresh()->availablePoints());
        $alert = LoyaltyRiskAlert::where('tenant_id', $this->tenant->id)->where('order_id', $this->order->id)->firstOrFail();
        self::assertTrue($alert->evidence['capped_at_floor']);
        self::assertSame(100, $alert->evidence['requested_points']);
        self::assertSame(50, $alert->evidence['applied_points']);
        self::assertSame(0, app(LoyaltyReconciliationService::class)->reconcileTenant($this->tenant->id)['mismatches']);
    }

    public function test_a_smaller_hold_that_remains_fully_backed_is_preserved(): void
    {
        $this->paid();
        $this->runRewards();
        $checkout = app(LoyaltyCheckoutInterface::class);
        $preview = $checkout->preview($this->tenant->id, $this->order->user_id, 90, $this->order->currency_id, 10, '10.00');
        $checkout->reserve($this->tenant->id, $this->order->user_id, 90, $this->order->currency_id, 10, '10.00', 'safe-hold', $preview->policyChecksum);
        $this->refund('20.00', 0);
        $this->runRewards();
        self::assertSame(80, $this->account->fresh()->points_balance);
        self::assertSame(10, $this->account->fresh()->reserved_points);
        self::assertSame(0, LoyaltyRiskAlert::where('tenant_id', $this->tenant->id)->where('order_id', $this->order->id)->count());
        self::assertSame(0, app(LoyaltyReconciliationService::class)->reconcileTenant($this->tenant->id)['mismatches']);
    }

    public function test_a_bonus_only_first_purchase_cannot_grant_the_bonus_on_a_second_purchase(): void
    {
        $version = LoyaltyProgramVersion::where('tenant_id', $this->tenant->id)->firstOrFail();
        $copy = $version->replicate();
        $copy->forceFill(['public_id' => (string) Str::uuid(), 'version_number' => 2,
            'earn_denominator' => 1000, 'first_order_bonus_enabled' => 1, 'first_order_bonus_points' => 25])->save();
        LoyaltyProgram::where('tenant_id', $this->tenant->id)->update(['current_rule_version_id' => $copy->id]);
        $this->paid();
        $this->runRewards();
        self::assertSame(25, $this->account->fresh()->points_balance);
        $second = $this->order->replicate();
        $second->forceFill(['order_number' => 'BONUS-'.Str::uuid()])->save();
        $line = $this->item->replicate();
        $line->order_id = $second->id;
        $line->save();
        app(OrderRewardReconciliationInterface::class)->request($this->tenant->id, $second->id);
        app(OrderRewardReconciliationInterface::class)->reconcile($this->tenant->id, $second->id);
        self::assertSame(25, $this->account->fresh()->points_balance);
    }

    public function test_background_request_restores_the_absence_of_tenant_context(): void
    {
        app(TenantContextInterface::class)->end();
        app(OrderRewardReconciliationInterface::class)->request($this->tenant->id, $this->order->id);
        self::assertFalse(app(TenantContextInterface::class)->check());
        self::assertSame(1, LoyaltyOrderReconciliation::withoutGlobalScopes()->where('tenant_id', $this->tenant->id)->count());
    }

    public function test_request_in_rolled_back_source_transaction_leaves_no_work_or_job(): void
    {
        DB::beginTransaction();
        app(OrderRewardReconciliationInterface::class)->request($this->tenant->id, $this->order->id);
        DB::rollBack();
        self::assertSame(0, LoyaltyOrderReconciliation::count());
        Bus::assertNotDispatched(ReconcileOrderRewards::class);
    }

    public function test_queue_transport_failure_retains_retryable_work_without_awarding_in_the_source_request(): void
    {
        Bus::swap(\Mockery::mock(Dispatcher::class, function ($mock): void {
            $mock->shouldReceive('dispatch')->once()->andThrow(new \RuntimeException('PRIVATE transport detail'));
        }));
        $this->paid();
        app(OrderRewardReconciliationInterface::class)->request($this->tenant->id, $this->order->id);
        self::assertSame(0, $this->account->fresh()->points_balance);
        self::assertSame(0, LoyaltyOrderReconciliation::firstOrFail()->attempts);
        app(OrderRewardReconciliationInterface::class)->reconcile($this->tenant->id, $this->order->id);
        self::assertSame(100, $this->account->fresh()->points_balance);
    }

    public function test_operator_retry_is_audited_and_does_not_clear_test_evidence_or_award_synchronously(): void
    {
        $this->runRewards(true);
        $work = LoyaltyOrderReconciliation::firstOrFail();
        $work->update(['attempts' => 5, 'last_error_class' => \RuntimeException::class,
            'source_hash' => str_repeat('b', 64), 'processed_hash' => null]);
        $rewards = app(OrderRewardReconciliationInterface::class);
        $list = $rewards->attention($this->tenant->id);
        self::assertTrue($list[0]['needs_attention']);
        self::assertArrayNotHasKey('last_error_class', $list[0]);
        $rewards->retry($this->tenant->id, $this->order->id, 991, 'Underlying integration repaired.');
        self::assertSame(0, $work->fresh()->attempts);
        self::assertTrue($work->fresh()->test_delivery_seen);
        self::assertSame(0, $this->account->fresh()->points_balance);
        self::assertDatabaseHas('loyalty_audit_events', ['tenant_id' => $this->tenant->id,
            'actor_id' => 991, 'action' => 'order-rewards.retry', 'reason' => 'Underlying integration repaired.']);
        $this->expectException(LoyaltyStateConflictException::class);
        $rewards->retry($this->tenant->id, $this->order->id, 991, 'Duplicate request rejected.');
    }

    public function test_a_central_customer_earns_in_the_purchasing_store_without_moving_signup_attribution(): void
    {
        $originalTenant = $this->order->user->tenant_id;
        $other = Tenant::factory()->create();
        // User tenant_id remains first-signup attribution; it is never the active loyalty workspace.
        $user = $this->order->user;
        DB::table('users')->where('id', $user->id)->update(['tenant_id' => $other->id]);
        $this->paid();
        $this->runRewards();
        self::assertSame(100, $this->account->fresh()->points_balance);
        self::assertSame($this->tenant->id, $this->account->fresh()->tenant_id);
        self::assertSame($other->id, $user->fresh()->tenant_id);
        self::assertNotSame($originalTenant, $other->id);
    }

    public function test_operator_endpoints_require_auth_permission_valid_reason_and_same_store(): void
    {
        $this->getJson('/api/tenant/v1/loyalty/order-rewards')->assertUnauthorized();
        $role = TenantRole::create(['tenant_id' => $this->tenant->id, 'permission_type' => 2]);
        $operator = TenantAdmin::factory()->create(['tenant_id' => $this->tenant->id, 'role_id' => $role->id]);
        $this->actingAs($operator, 'tenant-api');
        $this->getJson('/api/tenant/v1/loyalty/order-rewards')->assertForbidden();
        $role->permission_type = 1;
        $role->save();
        $operator->unsetRelation('role');
        $this->getJson('/api/tenant/v1/loyalty/order-rewards')->assertOk();
        $url = '/api/tenant/v1/loyalty/order-rewards/'.$this->order->id.'/retry';
        $this->postJson($url, ['reason' => 'short'])->assertUnprocessable();
        $this->postJson($url, ['reason' => 'Checked a specific issue.', 'tenant_id' => 99])->assertUnprocessable();
        $foreign = Tenant::factory()->create();
        app(TenantContextInterface::class)->end();
        $otherOrder = Order::factory()->create(['tenant_id' => $foreign->id]);
        $this->postJson('/api/tenant/v1/loyalty/order-rewards/'.$otherOrder->id.'/retry', ['reason' => 'Checked a specific issue.'])->assertNotFound();
    }

    public static function ineligibleBuyerStates(): array
    {
        return [[['is_active' => 0]], [['blocked' => 1]], [['deleted_by_user_at' => '2026-11-01 00:00:00']]];
    }

    #[DataProvider('ineligibleBuyerStates')]
    public function test_ineligible_central_customer_cannot_earn_real_points(array $state): void
    {
        DB::table('users')->where('id', $this->order->user_id)->update($state);
        $this->paid();
        $this->runRewards();
        self::assertSame(0, $this->account->fresh()->points_balance);
    }

    public function test_a_completed_no_program_decision_is_not_reawarded_after_program_activation(): void
    {
        LoyaltyProgram::where('tenant_id', $this->tenant->id)->update(['status' => 6]);
        $this->paid();
        $this->runRewards();
        self::assertNotNull(LoyaltyOrderReconciliation::firstOrFail()->earning_completed_at);
        LoyaltyProgram::where('tenant_id', $this->tenant->id)->update(['status' => 3]);
        $this->order->update(['coupon_discount' => '1.00']);
        $this->runRewards();
        self::assertSame(0, $this->account->fresh()->points_balance);
    }

    public function test_immutable_test_receipt_prevents_credit_without_relying_on_event_metadata(): void
    {
        OrderFulfillmentReceipt::create([
            'tenant_id' => $this->tenant->id, 'order_id' => $this->order->id,
            'target_status' => OrderStatusCode::DELIVERED,
            'manifest_reference' => (string) Str::uuid(), 'manifest_revision' => 1,
            'proof_hash' => str_repeat('a', 64), 'items_hash' => str_repeat('b', 64),
            'quantity_snapshot' => [], 'event_snapshot' => [], 'is_test' => 1, 'recorded_at' => now(),
        ]);
        $this->paid();
        $this->runRewards();
        self::assertSame(0, $this->account->fresh()->points_balance);
    }

    public function test_refund_keeps_original_earn_ratio_after_a_new_rule_version(): void
    {
        $this->paid();
        $this->runRewards();
        $version = LoyaltyProgramVersion::where('tenant_id', $this->tenant->id)->firstOrFail();
        $copy = $version->replicate();
        $copy->forceFill(['public_id' => (string) Str::uuid(), 'version_number' => 2, 'earn_numerator' => 9])->save();
        LoyaltyProgram::where('tenant_id', $this->tenant->id)->update(['current_rule_version_id' => $copy->id]);
        $this->refund();
        $this->runRewards();
        self::assertSame(50, $this->account->fresh()->points_balance);
    }

    public function test_tax_bearing_monetary_refund_reduces_gross_paid_basis_even_without_returned_units(): void
    {
        $this->order->update(['grand_total' => '114.00']);
        $this->item->update(['line_total' => '114.00', 'unit_price' => '50.00', 'tax_amount' => '7.00']);
        $this->paid();
        $this->runRewards();
        self::assertSame(100, $this->account->fresh()->points_balance);
        $refund = $this->refund('57.00', 0);
        RefundItem::where('refund_id', $refund->id)->update(['amount' => '50.00', 'tax_amount' => '7.00']);
        $this->runRewards();
        self::assertSame(50, $this->account->fresh()->points_balance);
        self::assertSame(5000, $this->account->fresh()->qualifying_spend_minor);
        self::assertSame(0, app(LoyaltyReconciliationService::class)->reconcileTenant($this->tenant->id)['mismatches']);
    }

    public function test_observed_test_payment_is_sticky_before_late_settlement_and_a_new_real_payment(): void
    {
        $paymentClass = Payment::class;
        $test = $paymentClass::factory()->paid()->create(['tenant_id' => $this->tenant->id, 'order_id' => $this->order->id,
            'currency_id' => $this->order->currency_id, 'metadata' => ['is_test' => true]]);
        $this->order->update(['payment_status' => PaymentStatus::PAID, 'settlement_completed_at' => null]);
        $this->runRewards();
        self::assertTrue(LoyaltyOrderReconciliation::firstOrFail()->test_delivery_seen);
        $paymentClass::factory()->paid()->create(['tenant_id' => $this->tenant->id, 'order_id' => $this->order->id,
            'currency_id' => $this->order->currency_id, 'metadata' => ['is_test' => false]]);
        $this->paid();
        $this->runRewards();
        self::assertSame(0, $this->account->fresh()->points_balance);
        self::assertTrue(LoyaltyOrderReconciliation::firstOrFail()->test_delivery_seen);
    }

    public function test_checkout_versioned_tax_snapshot_earns_net_goods_value_and_refunds_gross_money(): void
    {
        $this->order->update(['pricing_snapshot_version' => 2, 'subtotal' => '100.00', 'tax_total' => '14.00',
            'grand_total' => '114.00', 'loyalty_discount_total' => '0.00']);
        $this->item->update(['line_total' => '100.00', 'unit_price' => '50.00', 'tax_amount' => '7.00']);
        $this->paid();
        $this->runRewards();
        self::assertSame(100, $this->account->fresh()->points_balance);
        $refund = $this->refund('57.00', 0);
        RefundItem::where('refund_id', $refund->id)->update(['amount' => '50.00', 'tax_amount' => '7.00']);
        $this->runRewards();
        self::assertSame(50, $this->account->fresh()->points_balance);
    }

    public function test_cash_only_adjustment_after_loyalty_discount_cannot_leave_discount_funded_points(): void
    {
        $ledger = app(LoyaltyLedgerService::class);
        $ledger->post($this->tenant->id, $this->account->id, LoyaltyTransactionType::MANUAL_CREDIT, 2000, 'cash-basis-opening', 'cash-basis-opening');
        $checkout = app(LoyaltyCheckoutInterface::class);
        $preview = $checkout->preview($this->tenant->id, $this->order->user_id, 555, $this->order->currency_id, 2000, '100.00');
        $checkout->reserve($this->tenant->id, $this->order->user_id, 555, $this->order->currency_id, 2000, '100.00', 'cash-basis-reserve', $preview->policyChecksum);
        $this->order->update(['pricing_snapshot_version' => 2, 'subtotal' => '100.00', 'tax_total' => '0.00',
            'grand_total' => '80.00', 'loyalty_discount_total' => '20.00', 'discount_total' => '20.00']);
        $checkout->attachOrder($this->tenant->id, 555, $this->order->id);
        $checkout->consume($this->tenant->id, $this->order->id, 'cash-basis-consume', [['order_item_id' => $this->item->id,
            'vendor_id' => null, 'line_total' => '100.00', 'quantity' => 2]]);
        $this->paid();
        $this->runRewards();
        self::assertSame(80, $this->account->fresh()->points_balance);
        $this->refund('40.00', 0);
        $this->runRewards();
        self::assertSame(40, $this->account->fresh()->points_balance);
        self::assertSame(4000, $this->account->fresh()->qualifying_spend_minor);
        self::assertSame(0, app(LoyaltyReconciliationService::class)->reconcileTenant($this->tenant->id)['mismatches']);
    }

    public function test_zero_point_purchase_retains_and_reverses_spend_without_a_spendable_lot_or_earned_notification(): void
    {
        $this->order->update(['grand_total' => '0.99']);
        $this->item->update(['line_total' => '0.99', 'unit_price' => '0.99', 'quantity' => 1]);
        $this->paid();
        $this->runRewards();
        self::assertSame(0, $this->account->fresh()->points_balance);
        self::assertNull(LoyaltyOrderReconciliation::firstOrFail()->last_error_class);
        self::assertSame(99, $this->account->fresh()->qualifying_spend_minor);
        self::assertSame(0, LoyaltyPointLot::where('tenant_id', $this->tenant->id)->count());
        Event::assertNotDispatched(PointsEarned::class);
        $this->refund('0.50', 0);
        $this->runRewards();
        self::assertSame(0, $this->account->fresh()->points_balance);
        self::assertSame(49, $this->account->fresh()->qualifying_spend_minor);
        self::assertSame(0, app(LoyaltyReconciliationService::class)->reconcileTenant($this->tenant->id)['mismatches']);
    }

    public function test_clawback_preserves_funding_already_attached_to_another_purchase(): void
    {
        $this->paid();
        $this->runRewards();
        $checkout = app(LoyaltyCheckoutInterface::class);
        $preview = $checkout->preview($this->tenant->id, $this->order->user_id, 778, $this->order->currency_id, 80, '1.00');
        $checkout->reserve($this->tenant->id, $this->order->user_id, 778, $this->order->currency_id, 80, '1.00', 'attached-protected', $preview->policyChecksum);
        $other = Order::factory()->create(['tenant_id' => $this->tenant->id, 'user_id' => $this->order->user_id, 'grand_total' => '1.00']);
        $checkout->attachOrder($this->tenant->id, 778, $other->id);
        $this->refund();
        $this->runRewards();
        self::assertSame(80, $this->account->fresh()->points_balance);
        self::assertSame(80, $this->account->fresh()->reserved_points);
        self::assertSame(0, $this->account->fresh()->availablePoints());
        self::assertSame(0, app(LoyaltyReconciliationService::class)->reconcileTenant($this->tenant->id)['mismatches']);
        $alert = LoyaltyRiskAlert::where('tenant_id', $this->tenant->id)->where('order_id', $this->order->id)->firstOrFail();
        self::assertSame(20, $alert->evidence['applied_points']);
        self::assertTrue($alert->evidence['capped_at_floor']);
        self::assertSame(LoyaltyAccountStatus::SUSPENDED, $this->account->fresh()->status);
        $checkout->releaseOrder($this->tenant->id, $other->id, 'cancel-other-after-refund');
        self::assertSame(0, $this->account->fresh()->reserved_points);
        self::assertSame(0, app(LoyaltyAccountServiceInterface::class)->ownAccount($this->tenant->id, $this->order->user_id)['available_points']);
        self::assertDatabaseHas('loyalty_audit_events', ['tenant_id' => $this->tenant->id, 'action' => 'account.suspended-for-clawback']);
        $this->expectException(LoyaltyIneligibleException::class);
        $checkout->preview($this->tenant->id, $this->order->user_id, 780, $this->order->currency_id, 30, '1.00');
    }

    public function test_partial_physical_obligation_retains_expired_points_without_resurrecting_capture_authorization(): void
    {
        app(LoyaltyLedgerService::class)->post($this->tenant->id, $this->account->id, LoyaltyTransactionType::MANUAL_CREDIT,
            500, 'physical-protected-opening', 'physical-protected-opening');
        $checkout = app(LoyaltyCheckoutInterface::class);
        $preview = $checkout->preview($this->tenant->id, $this->order->user_id, 779, $this->order->currency_id, 500, '100.00');
        $checkout->reserve($this->tenant->id, $this->order->user_id, 779, $this->order->currency_id, 500, '100.00', 'physical-protected', $preview->policyChecksum);
        $checkout->attachOrder($this->tenant->id, 779, $this->order->id);
        $this->mock(PhysicalHandoffReadInterface::class)->shouldReceive('hasForOrder')
            ->with($this->tenant->id, $this->order->id)->andReturn(true);
        $this->travel(31)->minutes();
        app(LoyaltyRedemptionService::class)->expireStaleReservations($this->tenant->id);
        self::assertSame(500, $this->account->fresh()->reserved_points);
        try {
            $checkout->releaseOrder($this->tenant->id, $this->order->id, 'physical-release');
            self::fail('Physical purchase funding must not be released.');
        } catch (LoyaltyStateConflictException) {
        }
        try {
            $checkout->consume($this->tenant->id, $this->order->id, 'physical-expired-consume');
            self::fail('Expired authorization requires review, even with physical evidence.');
        } catch (LoyaltyStateConflictException) {
        }
        self::assertSame(500, $this->account->fresh()->points_balance);
        self::assertSame(500, $this->account->fresh()->reserved_points);
    }
}
