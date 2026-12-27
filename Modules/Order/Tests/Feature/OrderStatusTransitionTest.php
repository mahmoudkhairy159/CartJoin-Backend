<?php

declare(strict_types=1);

namespace Modules\Order\Tests\Feature;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Enums\Tenancy\Origin;
use App\Enums\Tenancy\Surface;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Modules\Admin\App\Models\Admin;
use Modules\GiftCard\App\Exceptions\GiftCardCaptureException;
use Modules\Inventory\App\Contracts\InventoryServiceInterface;
use Modules\Inventory\App\Exceptions\InsufficientStockException;
use Modules\Order\App\Contracts\CohortPurchaseIdentityRepositoryInterface;
use Modules\Order\App\Contracts\OrderExportRepositoryInterface;
use Modules\Order\App\Contracts\OrderExportServiceInterface;
use Modules\Order\App\Contracts\OrderItemRepositoryInterface;
use Modules\Order\App\Contracts\OrderQuantityReductionRepositoryInterface;
use Modules\Order\App\Contracts\OrderQuantityReductionServiceInterface;
use Modules\Order\App\Contracts\OrderReplacementRepositoryInterface;
use Modules\Order\App\Contracts\OrderServiceInterface;
use Modules\Order\App\Contracts\PaidOrderItemBasisRepositoryInterface;
use Modules\Order\App\Contracts\PhysicalHandoffReadInterface;
use Modules\Order\App\Enums\OrderStatus;
use Modules\Order\App\Enums\PaymentStatus;
use Modules\Order\App\Enums\ShippingStatus;
use Modules\Order\App\Exceptions\InvalidOrderStatusTransitionException;
use Modules\Order\App\Jobs\ExportOrders;
use Modules\Order\App\Jobs\NotifyOrderSettlementReview;
use Modules\Order\App\Jobs\RefundCancelledOrders;
use Modules\Order\App\Jobs\RetryOrderSettlements;
use Modules\Order\App\Models\Order;
use Modules\Order\App\Models\OrderExportRequest;
use Modules\Order\App\Models\OrderItem;
use Modules\Order\App\Models\OrderNote;
use Modules\Order\App\Models\OrderStatusHistory;
use Modules\Order\App\Repositories\CohortPurchaseIdentityRepository;
use Modules\Order\App\Repositories\OrderExportRepository;
use Modules\Order\App\Repositories\OrderItemRepository;
use Modules\Order\App\Repositories\OrderQuantityReductionRepository;
use Modules\Order\App\Repositories\OrderReplacementRepository;
use Modules\Order\App\Repositories\PaidOrderItemBasisRepository;
use Modules\Payment\App\Models\Payment;
use Modules\Refund\App\Contracts\RefundServiceInterface;
use Modules\Refund\App\Enums\RefundStatus;
use Modules\Refund\App\Models\Refund;
use Modules\Tenant\App\Models\Tenant;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\TenantAdmin\App\Models\TenantRole;
use Modules\User\App\Models\User;
use Modules\Vendor\App\Models\Vendor;
use Modules\VendorAdmin\App\Models\VendorAdmin;
use Modules\Wallet\App\Models\WalletAccount;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Tests\TestCase;

class OrderStatusTransitionTest extends TestCase
{
    use RefreshDatabase;

    protected Order $order;

    protected Tenant $tenant;

    protected User $user;

    protected TenantAdmin $tenantAdmin;

    protected Admin $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenant = Tenant::factory()->create();
        app(TenantContextInterface::class)->initialize($this->tenant, Surface::BACKGROUND_WORK, Origin::UNIT_OF_WORK);

        $this->user = User::factory()->create();
        $this->tenantAdmin = TenantAdmin::factory()->create(['tenant_id' => $this->tenant->id]);
        $this->admin = Admin::factory()->create();

        $this->order = Order::factory()->create([
            'tenant_id' => $this->tenant->id,
            'user_id' => $this->user->id,
            'order_number' => '001-202601-00001',
            'status' => OrderStatus::PENDING,
            'currency_id' => 1,
            'subtotal' => '100.00',
            'discount_total' => '0.00',
            'coupon_discount' => '0.00',
            'tax_total' => '10.00',
            'shipping_total' => '5.00',
            'grand_total' => '115.00',
            'payment_status' => PaymentStatus::PENDING,
            'shipping_status' => ShippingStatus::PENDING,
            'placed_at' => now(),
        ]);
    }

    public function test_order_persistence_contracts_resolve_the_existing_repositories(): void
    {
        foreach ([
            OrderExportRepositoryInterface::class => OrderExportRepository::class,
            OrderQuantityReductionRepositoryInterface::class => OrderQuantityReductionRepository::class,
            OrderReplacementRepositoryInterface::class => OrderReplacementRepository::class,
            CohortPurchaseIdentityRepositoryInterface::class => CohortPurchaseIdentityRepository::class,
            PaidOrderItemBasisRepositoryInterface::class => PaidOrderItemBasisRepository::class,
            OrderItemRepositoryInterface::class => OrderItemRepository::class,
        ] as $contract => $implementation) {
            self::assertInstanceOf($implementation, app($contract));
        }
    }

    public function test_order_lines_in_central_recovery_must_match_the_order_tenant(): void
    {
        $tenantId = (int) $this->tenant->id;
        $inventory = app(InventoryServiceInterface::class);
        $location = $inventory->getDefaultLocation($tenantId);
        $balance = $inventory->getOrCreateBalance(17, $location->id, $tenantId);
        $balance->update(['on_hand' => 10]);
        $line = $this->order->items()->create(['tenant_id' => $tenantId, 'variant_id' => 17, 'quantity' => 2, 'product_name' => 'Widget']);

        app(TenantContextInterface::class)->central(function () use ($tenantId, $line, $balance): void {
            $other = Tenant::factory()->create();
            $this->order->items()->create(['tenant_id' => $other->id, 'variant_id' => 17, 'quantity' => 3, 'product_name' => 'Foreign']);
            $history = app(OrderQuantityReductionServiceInterface::class)->history($tenantId, $this->order->id);
            self::assertSame([['order_item_id' => $line->id, 'remaining' => 2]], $history['lines']);
            app(OrderServiceInterface::class)->confirmOrder($this->order);
            self::assertSame(8, $balance->fresh()->on_hand);
            self::assertSame(0, $balance->fresh()->reserved);
        });
    }

    public function test_private_order_export_is_idempotent_and_rechecks_the_requesting_actor(): void
    {
        Bus::fake([ExportOrders::class]);
        Storage::fake('local');
        $tenantId = (int) $this->tenant->id;
        $role = TenantRole::create(['tenant_id' => $tenantId, 'permission_type' => TenantRole::PERMISSION_TYPE_ALL]);
        $actor = TenantAdmin::factory()->owner()->create(['tenant_id' => $tenantId, 'role_id' => $role->id]);
        $other = TenantAdmin::factory()->create(['tenant_id' => $tenantId, 'role_id' => $role->id]);
        $exports = app(OrderExportServiceInterface::class);
        $input = ['request_key' => (string) Str::uuid(), 'selected_ids' => [$this->order->id]];
        $id = $exports->request($tenantId, $actor->id, $input)['job_id'];
        self::assertSame($id, $exports->request($tenantId, $actor->id, $input)['job_id']);
        $work = OrderExportRequest::query()->sole();
        $exports->process($work->id);
        $exports->process($work->id);
        self::assertSame('COMPLETED', $exports->status($tenantId, $actor->id, $id)['status']);
        $file = $exports->download($tenantId, $actor->id, $id);
        self::assertStringContainsString($this->order->order_number, file_get_contents($file));
        try {
            $exports->download($tenantId, $other->id, $id);
            self::fail('A second staff member downloaded a private export.');
        } catch (ModelNotFoundException $error) {
            self::assertSame(OrderExportRequest::class, $error->getModel());
        }
        $actor->forceFill(['blocked' => 1])->save();
        try {
            $exports->download($tenantId, $actor->id, $id);
            self::fail('A blocked actor retained download access.');
        } catch (NotFoundHttpException $error) {
            self::assertSame(404, $error->getStatusCode());
        }
        $this->travel(2)->days();
        $exports->reconcile();
        self::assertFileDoesNotExist($file);
        self::assertNull($work->fresh()->job->file_path);
    }

    // -----------------------------------------------------------------
    // All allowed transitions
    // -----------------------------------------------------------------

    public function test_pending_to_confirmed(): void
    {
        $service = $this->app->make(OrderServiceInterface::class);
        $result = $service->updateStatus($this->order, OrderStatus::CONFIRMED, $this->tenantAdmin);

        $this->assertEquals(OrderStatus::CONFIRMED, $result->status);
        $this->assertStatusHistoryWritten(OrderStatus::PENDING, OrderStatus::CONFIRMED);
    }

    public function test_failed_payment_and_staff_cancellation_preserve_a_dispatched_order(): void
    {
        Payment::factory()->cod()->awaitingConfirmation()->create([
            'tenant_id' => $this->tenant->id, 'order_id' => $this->order->id,
            'currency_id' => $this->order->currency_id, 'amount' => $this->order->grand_total,
        ]);
        $orders = $this->app->make(OrderServiceInterface::class);
        $orders->prepareForDispatch($this->tenant->id, $this->order->id);
        $handoff = $this->createMock(PhysicalHandoffReadInterface::class);
        $handoff->method('hasForOrder')->willReturn(true);
        $this->app->instance(PhysicalHandoffReadInterface::class, $handoff);
        $orders->failOrder($this->order);

        $this->assertSame(ShippingStatus::PENDING, $this->order->refresh()->shipping_status);
        $this->assertSame(OrderStatus::PENDING, $this->order->status);
        $this->assertSame(PaymentStatus::FAILED, $this->order->payment_status);
        $this->expectException(InvalidOrderStatusTransitionException::class);
        $orders->updateStatus($this->order, OrderStatus::CANCELLED, $this->admin);
    }

    public function test_pending_to_cancelled(): void
    {
        $service = $this->app->make(OrderServiceInterface::class);
        $result = $service->updateStatus($this->order, OrderStatus::CANCELLED, $this->user, 'Changed mind');

        $this->assertEquals(OrderStatus::CANCELLED, $result->status);
        $this->assertStatusHistoryWritten(OrderStatus::PENDING, OrderStatus::CANCELLED, 'Changed mind');
    }

    public function test_confirmed_to_processing(): void
    {
        $this->order->update(['status' => OrderStatus::CONFIRMED]);
        $service = $this->app->make(OrderServiceInterface::class);
        $result = $service->updateStatus($this->order, OrderStatus::PROCESSING, $this->tenantAdmin);

        $this->assertEquals(OrderStatus::PROCESSING, $result->status);
    }

    public function test_confirmed_to_cancelled(): void
    {
        $this->order->update(['status' => OrderStatus::CONFIRMED]);
        $service = $this->app->make(OrderServiceInterface::class);
        $result = $service->updateStatus($this->order, OrderStatus::CANCELLED, $this->tenantAdmin);

        $this->assertEquals(OrderStatus::CANCELLED, $result->status);
    }

    public function test_generic_processing_to_shipped_requires_the_physical_receipt_port(): void
    {
        Payment::factory()->cod()->awaitingConfirmation()->create([
            'tenant_id' => $this->tenant->id, 'order_id' => $this->order->id,
            'currency_id' => $this->order->currency_id, 'amount' => $this->order->grand_total,
        ]);
        $this->order->update(['status' => OrderStatus::PROCESSING]);
        $service = $this->app->make(OrderServiceInterface::class);
        $this->expectException(InvalidOrderStatusTransitionException::class);
        $service->updateStatus($this->order, OrderStatus::SHIPPED, $this->tenantAdmin);
    }

    public function test_processing_to_cancelled_by_tenant_admin(): void
    {
        $this->order->update(['status' => OrderStatus::PROCESSING]);
        $service = $this->app->make(OrderServiceInterface::class);
        $result = $service->updateStatus($this->order, OrderStatus::CANCELLED, $this->tenantAdmin);

        $this->assertEquals(OrderStatus::CANCELLED, $result->status);
    }

    public function test_generic_shipped_to_delivered_requires_the_physical_receipt_port(): void
    {
        Payment::factory()->cod()->awaitingConfirmation()->create([
            'tenant_id' => $this->tenant->id, 'order_id' => $this->order->id,
            'currency_id' => $this->order->currency_id, 'amount' => $this->order->grand_total,
        ]);
        $this->order->update(['status' => OrderStatus::SHIPPED]);
        $service = $this->app->make(OrderServiceInterface::class);
        $this->expectException(InvalidOrderStatusTransitionException::class);
        $service->updateStatus($this->order, OrderStatus::DELIVERED, $this->tenantAdmin);
    }

    public function test_delivered_to_refund_requested(): void
    {
        $this->order->update(['status' => OrderStatus::DELIVERED]);
        $service = $this->app->make(OrderServiceInterface::class);
        $result = $service->updateStatus($this->order, OrderStatus::REFUND_REQUESTED, $this->user);

        $this->assertEquals(OrderStatus::REFUND_REQUESTED, $result->status);
    }

    public function test_refund_requested_to_refunded(): void
    {
        $this->order->forceFill(['status' => OrderStatus::REFUND_REQUESTED, 'payment_status' => PaymentStatus::REFUNDED, 'refunded_total' => '115.00'])->save();
        Refund::factory()->create([
            'order_id' => $this->order->id, 'tenant_id' => $this->tenant->id, 'amount' => '115.00',
            'status' => RefundStatus::SUCCEEDED,
        ]);
        $service = $this->app->make(OrderServiceInterface::class);
        $result = $service->updateStatus($this->order, OrderStatus::REFUNDED, $this->tenantAdmin);

        $this->assertEquals(OrderStatus::REFUNDED, $result->status);
    }

    public function test_refund_requested_to_confirmed(): void
    {
        $this->order->update(['status' => OrderStatus::REFUND_REQUESTED]);
        $service = $this->app->make(OrderServiceInterface::class);
        $result = $service->updateStatus($this->order, OrderStatus::CONFIRMED, $this->tenantAdmin);

        $this->assertEquals(OrderStatus::CONFIRMED, $result->status);
    }

    // -----------------------------------------------------------------
    // Disallowed transitions
    // -----------------------------------------------------------------

    public function test_expired_hold_is_replaced_once_on_payment_replay(): void
    {
        $tenantId = (int) $this->tenant->id;
        $inventory = app(InventoryServiceInterface::class);
        $location = $inventory->getDefaultLocation($tenantId);
        $balance = $inventory->getOrCreateBalance(17, $location->id, $tenantId);
        $balance->update(['on_hand' => 5]);
        $this->order->items()->create(['tenant_id' => $tenantId, 'variant_id' => 17, 'quantity' => 2, 'product_name' => 'Widget']);
        $hold = $inventory->reserve(17, 2, $this->order, $tenantId);
        $inventory->releaseReservation($hold);
        $orders = app(OrderServiceInterface::class);
        $orders->confirmOrder($this->order);
        $orders->confirmOrder($this->order);
        $this->assertSame(3, $balance->fresh()->on_hand);
        $this->assertSame(0, $balance->fresh()->reserved);
        $this->assertSame(1, $this->order->statusHistory()->count());
        $this->assertNotNull($this->order->fresh()->settlement_completed_at);
    }

    #[TestWith(['internal_tenders_committed_at'])]
    #[TestWith(['settlement_completed_at'])]
    #[TestWith(['status'])]
    public function test_refused_settlement_write_restores_stock_and_allows_one_retry(string $field): void
    {
        Bus::fake([NotifyOrderSettlementReview::class]);
        $tenantId = (int) $this->tenant->id;
        $inventory = app(InventoryServiceInterface::class);
        $balance = $inventory->getOrCreateBalance(17, $inventory->getDefaultLocation($tenantId)->id, $tenantId);
        $balance->update(['on_hand' => 5]);
        $this->order->items()->create(['tenant_id' => $tenantId, 'variant_id' => 17, 'quantity' => 2, 'product_name' => 'Widget']);
        $inventory->reserve(17, 2, $this->order, $tenantId);
        $this->order->update(['payment_status' => PaymentStatus::PAID]);
        $blocked = true;
        Order::updating(static function (Order $order) use ($field, &$blocked): ?bool {
            return $blocked && $order->isDirty($field) ? false : null;
        });

        $service = app(OrderServiceInterface::class);
        $refused = false;
        try {
            $service->confirmOrder($this->order);
        } catch (\RuntimeException) {
            $refused = true;
        }
        self::assertTrue($refused, 'Confirmation accepted a refused '.$field.' write.');
        $order = $this->order->fresh();
        self::assertSame(OrderStatus::PENDING, $order->status);
        self::assertNotNull($order->settlement_review_at);
        self::assertNull($order->internal_tenders_committed_at);
        self::assertNull($order->settlement_completed_at);
        self::assertSame(0, $order->statusHistory()->count());
        self::assertSame(5, $balance->fresh()->on_hand);
        self::assertSame(2, $balance->fresh()->reserved);
        $blocked = false;
        $service->confirmOrder($this->order, true);
        $result = $service->confirmOrder($this->order, true);
        self::assertSame(OrderStatus::CONFIRMED, $result->status);
        self::assertNull($result->settlement_review_at);
        self::assertNotNull($result->settlement_completed_at);
        self::assertSame(1, $result->statusHistory()->count());
        self::assertSame(3, $balance->fresh()->on_hand);
        self::assertSame(0, $balance->fresh()->reserved);
    }

    public function test_paid_cancellation_rolls_back_when_refund_work_is_refused(): void
    {
        Bus::fake([RefundCancelledOrders::class]);
        $this->order->update(['status' => OrderStatus::CONFIRMED, 'payment_status' => PaymentStatus::PAID]);
        Order::updating(static fn (Order $order): ?bool => $order->isDirty('cancellation_refund_requested_at') ? false : null);
        try {
            app(OrderServiceInterface::class)->updateStatus($this->order, OrderStatus::CANCELLED, $this->tenantAdmin);
        } catch (\RuntimeException) {
            self::assertSame(OrderStatus::CONFIRMED, $this->order->fresh()->status);
            self::assertSame(0, $this->order->statusHistory()->count());
            Bus::assertNotDispatched(RefundCancelledOrders::class);

            return;
        }
        self::fail('Cancellation committed without durable refund work.');
    }

    public function test_refused_note_preserves_wallet_review_and_blocks_retry(): void
    {
        Bus::fake([RetryOrderSettlements::class]);
        $this->order->forceFill(['payment_status' => PaymentStatus::PAID, 'wallet_total' => '5.00',
            'settlement_review_at' => now(), 'wallet_settlement_attempts' => 5, 'wallet_settlement_blocked_at' => now()])->save();
        OrderNote::creating(static fn (): bool => false);
        try {
            app(OrderServiceInterface::class)->retryWalletSettlement($this->tenant->id, $this->order->id, 5, 'Reviewed', $this->tenantAdmin);
        } catch (\RuntimeException) {
            self::assertNotNull($this->order->fresh()->wallet_settlement_blocked_at);
            self::assertNull($this->order->fresh()->wallet_settlement_retry_at);
            Bus::assertNotDispatched(RetryOrderSettlements::class);

            return;
        }
        self::fail('A wallet retry was accepted without its audit note.');
    }

    public function test_paid_order_without_stock_is_held_then_recovered_after_restock(): void
    {
        Bus::fake([NotifyOrderSettlementReview::class]);
        $tenantId = (int) $this->tenant->id;
        $this->order->items()->create(['tenant_id' => $tenantId, 'variant_id' => 29, 'quantity' => 1, 'product_name' => 'Widget']);
        try {
            app(OrderServiceInterface::class)->confirmOrder($this->order);
            $this->fail('Stock is unavailable.');
        } catch (InsufficientStockException) {
            $this->assertNotNull($this->order->fresh()->settlement_review_at);
            $this->assertSame(OrderStatus::PENDING, $this->order->fresh()->status);
        }
        Bus::assertDispatchedTimes(NotifyOrderSettlementReview::class, 1);
        $inventory = app(InventoryServiceInterface::class);
        $balance = $inventory->getOrCreateBalance(29, $inventory->getDefaultLocation($tenantId)->id, $tenantId);
        $balance->update(['on_hand' => 1]);
        (new RetryOrderSettlements($tenantId))->handle(app(OrderServiceInterface::class));
        $this->assertSame(0, $balance->fresh()->on_hand);
        $this->assertNull($this->order->fresh()->settlement_review_at);
        $this->assertSame(OrderStatus::CONFIRMED, $this->order->fresh()->status);
    }

    public function test_stock_recovery_stops_if_a_refund_arrives_while_the_order_is_on_hold(): void
    {
        $this->order->forceFill(['settlement_review_at' => now(), 'payment_status' => PaymentStatus::REFUNDED])->save();
        (new RetryOrderSettlements($this->tenant->id))->handle(app(OrderServiceInterface::class));
        $this->assertNull($this->order->fresh()->settlement_completed_at);
        $this->assertNotNull($this->order->fresh()->settlement_review_at);
        $this->expectException(\DomainException::class);
        app(OrderServiceInterface::class)->confirmOrder($this->order);
    }

    public function test_a_paid_wallet_order_with_a_lost_listener_is_discovered_and_terminal_failure_is_held(): void
    {
        Bus::fake([NotifyOrderSettlementReview::class]);
        $this->order->forceFill(['payment_status' => PaymentStatus::PAID, 'wallet_total' => '5.00',
            'pricing_snapshot_version' => 1, 'settlement_requested_at' => now()])->save();
        $account = WalletAccount::create([
            'tenant_id' => $this->tenant->id, 'user_id' => $this->user->id, 'currency_id' => $this->order->currency_id,
            'public_id' => (string) Str::uuid(), 'status' => 1, 'balance' => '5.00', 'held_balance' => '0.00',
        ]);
        $job = new RetryOrderSettlements((int) $this->tenant->id);
        $job->handle(app(OrderServiceInterface::class));
        $order = $this->order->fresh();
        self::assertNotNull($order->settlement_review_at);
        self::assertNotNull($order->wallet_settlement_blocked_at);
        self::assertSame('wallet-not-found', $order->wallet_settlement_error);
        self::assertSame(1, $order->wallet_settlement_attempts);
        $this->assertDatabaseHas('wallet_reconciliation_cases', ['tenant_id' => $this->tenant->id, 'wallet_account_id' => $account->id]);
        $job->handle(app(OrderServiceInterface::class));
        self::assertSame(1, $order->fresh()->wallet_settlement_attempts);
    }

    public function test_an_inflight_refund_blocks_a_wallet_settlement_retry_before_the_paid_status_changes(): void
    {
        Bus::fake([NotifyOrderSettlementReview::class]);
        $this->order->forceFill(['payment_status' => PaymentStatus::PAID, 'wallet_total' => '5.00',
            'settlement_requested_at' => now()])->save();
        $refunds = $this->createMock(RefundServiceInterface::class);
        $refunds->expects(self::once())->method('blocksWalletSettlement')->with($this->tenant->id, $this->order->id)->willReturn(true);
        $this->app->instance(RefundServiceInterface::class, $refunds);
        (new RetryOrderSettlements($this->tenant->id))->handle(app(OrderServiceInterface::class));
        self::assertSame('wallet-refund-in-progress', $this->order->fresh()->wallet_settlement_error);
        self::assertNull($this->order->fresh()->internal_tenders_committed_at);
        self::assertNull($this->order->fresh()->settlement_completed_at);
        self::assertSame(PaymentStatus::PAID, $this->order->fresh()->payment_status);
    }

    public function test_only_the_latest_blocked_attempt_can_queue_an_operator_retry(): void
    {
        Bus::fake([RetryOrderSettlements::class]);
        $this->order->forceFill(['payment_status' => PaymentStatus::PAID, 'wallet_total' => '5.00',
            'settlement_review_at' => now(), 'wallet_settlement_attempts' => 5, 'wallet_settlement_blocked_at' => now()])->save();
        $orders = app(OrderServiceInterface::class);
        $updated = $orders->retryWalletSettlement($this->tenant->id, $this->order->id, 5, 'Reviewed support evidence', $this->tenantAdmin);
        self::assertNull($updated->wallet_settlement_blocked_at);
        self::assertNotNull($updated->wallet_settlement_retry_at);
        self::assertSame(1, $updated->notes()->count());
        $this->expectException(HttpException::class);
        $orders->retryWalletSettlement($this->tenant->id, $this->order->id, 5, 'Duplicated request', $this->tenantAdmin);
    }

    public function test_missing_gift_card_hold_keeps_paid_order_in_review(): void
    {
        $this->order->update(['gift_card_total' => '5.00']);
        try {
            app(OrderServiceInterface::class)->confirmOrder($this->order);
            $this->fail('An uncollected tender must block confirmation.');
        } catch (GiftCardCaptureException $error) {
            $this->assertStringContainsString('Gift card', $error->getMessage());
            $this->assertNotNull($this->order->fresh()->settlement_review_at);
            $this->assertSame(OrderStatus::PENDING, $this->order->fresh()->status);
        }
    }

    public function test_stale_pending_order_cannot_confirm_after_cancellation(): void
    {
        $stale = $this->order->fresh();
        $service = app(OrderServiceInterface::class);
        $service->updateStatus($this->order, OrderStatus::CANCELLED, $this->user);
        $this->expectException(InvalidOrderStatusTransitionException::class);
        $service->updateStatus($stale, OrderStatus::CONFIRMED, $this->tenantAdmin);
    }

    public function test_refund_cache_cannot_close_order_without_settled_ledger_rows(): void
    {
        $this->order->forceFill(['status' => OrderStatus::REFUND_REQUESTED, 'payment_status' => PaymentStatus::REFUNDED, 'refunded_total' => '115.00'])->save();
        Refund::factory()->create([
            'order_id' => $this->order->id, 'tenant_id' => $this->tenant->id, 'amount' => '115.00',
            'status' => RefundStatus::PENDING,
        ]);
        $this->expectException(InvalidOrderStatusTransitionException::class);
        app(OrderServiceInterface::class)->updateStatus($this->order, OrderStatus::REFUNDED, $this->tenantAdmin);
    }

    public function test_partial_refund_cannot_close_an_order(): void
    {
        $this->order->forceFill(['status' => OrderStatus::REFUND_REQUESTED, 'payment_status' => PaymentStatus::PARTIAL_REFUND, 'refunded_total' => '114.99'])->save();
        $this->expectException(InvalidOrderStatusTransitionException::class);
        app(OrderServiceInterface::class)->updateStatus($this->order, OrderStatus::REFUNDED, $this->tenantAdmin);
    }

    private function owningVendorAdmin(): VendorAdmin
    {
        $owner = VendorAdmin::factory()->create(['vendor_id' => Vendor::factory()->create()->id]);
        $this->order->forceFill(['vendor_id' => $owner->vendor_id])->save();

        return $owner;
    }

    public function test_another_vendor_cannot_change_an_order_even_with_a_valid_transition(): void
    {
        $owner = $this->owningVendorAdmin();
        $other = VendorAdmin::factory()->create(['vendor_id' => Vendor::factory()->create()->id]);
        $this->assertNotSame($owner->vendor_id, $other->vendor_id);

        try {
            app(OrderServiceInterface::class)->updateStatus($this->order, OrderStatus::CANCELLED, $other);
            $this->fail('The order cannot be changed by a different seller.');
        } catch (ModelNotFoundException) {
            $this->assertSame(OrderStatus::PENDING, $this->order->fresh()->status);
        }
    }

    public function test_vendor_cannot_close_a_fully_refunded_order(): void
    {
        $this->order->forceFill(['status' => OrderStatus::REFUND_REQUESTED, 'payment_status' => PaymentStatus::REFUNDED, 'refunded_total' => '115.00'])->save();
        $vendor = $this->owningVendorAdmin();
        $this->expectException(InvalidOrderStatusTransitionException::class);
        app(OrderServiceInterface::class)->updateStatus($this->order, OrderStatus::REFUNDED, $vendor);
    }

    public function test_pending_to_shipped_is_rejected(): void
    {
        $service = $this->app->make(OrderServiceInterface::class);

        $this->expectException(InvalidOrderStatusTransitionException::class);
        $service->updateStatus($this->order, OrderStatus::SHIPPED, $this->tenantAdmin);
    }

    public function test_processing_to_delivered_is_rejected(): void
    {
        $this->order->update(['status' => OrderStatus::PROCESSING]);
        $service = $this->app->make(OrderServiceInterface::class);

        $this->expectException(InvalidOrderStatusTransitionException::class);
        $service->updateStatus($this->order, OrderStatus::DELIVERED, $this->tenantAdmin);
    }

    public function test_cancelled_to_confirmed_is_rejected(): void
    {
        $this->order->update(['status' => OrderStatus::CANCELLED]);
        $service = $this->app->make(OrderServiceInterface::class);

        $this->expectException(InvalidOrderStatusTransitionException::class);
        $service->updateStatus($this->order, OrderStatus::CONFIRMED, $this->tenantAdmin);
    }

    public function test_delivered_to_cancelled_is_rejected(): void
    {
        $this->order->update(['status' => OrderStatus::DELIVERED]);
        $service = $this->app->make(OrderServiceInterface::class);

        $this->expectException(InvalidOrderStatusTransitionException::class);
        $service->updateStatus($this->order, OrderStatus::CANCELLED, $this->tenantAdmin);
    }

    // -----------------------------------------------------------------
    // Actor restriction: Vendor Admin cannot cancel at processing
    // -----------------------------------------------------------------

    public function test_vendor_admin_cannot_cancel_at_processing(): void
    {
        $this->order->update(['status' => OrderStatus::PROCESSING]);

        $vendorAdmin = $this->owningVendorAdmin();
        $service = $this->app->make(OrderServiceInterface::class);

        $this->expectException(InvalidOrderStatusTransitionException::class);
        $this->expectExceptionMessage('Only a Tenant Admin may cancel an order in this status.');

        $service->updateStatus($this->order, OrderStatus::CANCELLED, $vendorAdmin);
    }

    public function test_vendor_admin_can_cancel_at_pending(): void
    {
        $vendorAdmin = $this->owningVendorAdmin();
        $service = $this->app->make(OrderServiceInterface::class);

        // Vendor Admin can cancel at pending (no admin restriction)
        $result = $service->updateStatus($this->order, OrderStatus::CANCELLED, $vendorAdmin);
        $this->assertEquals(OrderStatus::CANCELLED, $result->status);
    }

    public function test_vendor_admin_can_cancel_at_confirmed(): void
    {
        $this->order->update(['status' => OrderStatus::CONFIRMED]);

        $vendorAdmin = $this->owningVendorAdmin();
        $service = $this->app->make(OrderServiceInterface::class);

        $result = $service->updateStatus($this->order, OrderStatus::CANCELLED, $vendorAdmin);
        $this->assertEquals(OrderStatus::CANCELLED, $result->status);
    }

    // -----------------------------------------------------------------
    // Status history is written on every transition
    // -----------------------------------------------------------------

    public function test_status_history_written_on_every_transition(): void
    {
        $service = $this->app->make(OrderServiceInterface::class);

        $this->assertEquals(0, $this->order->statusHistory()->count());

        $service->updateStatus($this->order, OrderStatus::CONFIRMED, $this->tenantAdmin, 'Test comment');

        $this->assertEquals(1, $this->order->refresh()->statusHistory()->count());

        $history = $this->order->statusHistory()->first();
        $this->assertEquals('pending', $history->from_status);
        $this->assertEquals('confirmed', $history->to_status);
        $this->assertEquals('Test comment', $history->comment);
        $this->assertNotNull($history->changed_by_id);
        $this->assertNotNull($history->changed_by_type);
        $this->assertNotNull($history->created_at);
    }

    // -----------------------------------------------------------------
    // No total mutation through status transitions
    // -----------------------------------------------------------------

    public function test_update_status_does_not_change_totals(): void
    {
        $originalGrandTotal = (string) $this->order->grand_total;
        $originalSubtotal = (string) $this->order->subtotal;

        $service = $this->app->make(OrderServiceInterface::class);
        $service->updateStatus($this->order, OrderStatus::CONFIRMED, $this->tenantAdmin);

        $this->order->refresh();
        $this->assertEquals($originalGrandTotal, (string) $this->order->grand_total);
        $this->assertEquals($originalSubtotal, (string) $this->order->subtotal);
    }

    // -----------------------------------------------------------------
    // Automatic refund on cancellation of a paid order
    // -----------------------------------------------------------------

    public function test_cancelling_a_paid_order_initiates_an_automatic_refund_after_commit(): void
    {
        Bus::fake([RefundCancelledOrders::class]);
        $this->order->forceFill([
            'status' => OrderStatus::CONFIRMED,
            'payment_status' => PaymentStatus::PAID,
        ])->save();

        OrderItem::create([
            'order_id' => $this->order->id,
            'tenant_id' => $this->tenant->id,
            'product_name' => 'Widget',
            'sku' => 'WID-1',
            'unit_price' => '100.00',
            'quantity' => 1,
            'line_total' => '100.00',
        ]);

        $refunds = $this->createMock(RefundServiceInterface::class);
        $refunds->expects($this->once())
            ->method('refundForCancellation')
            ->with($this->callback(fn (Order $order): bool => (int) $order->id === (int) $this->order->id));
        $this->app->instance(RefundServiceInterface::class, $refunds);

        $service = $this->app->make(OrderServiceInterface::class);
        $result = $service->updateStatus($this->order, OrderStatus::CANCELLED, $this->tenantAdmin, 'Customer request');

        $this->assertEquals(OrderStatus::CANCELLED, $result->status);
        $this->assertNotNull($result->cancellation_refund_requested_at);
        $this->assertNull($result->cancellation_refund_allocated_at);
        (new RefundCancelledOrders((int) $this->tenant->id, (int) $this->order->id))->handle($refunds);
        $this->assertNotNull($result->fresh()->cancellation_refund_allocated_at);
        $this->assertStatusHistoryWritten(OrderStatus::CONFIRMED, OrderStatus::CANCELLED, 'Customer request');
    }

    public function test_cancelling_an_unpaid_order_does_not_initiate_a_refund(): void
    {
        OrderItem::create([
            'order_id' => $this->order->id,
            'tenant_id' => $this->tenant->id,
            'product_name' => 'Widget',
            'sku' => 'WID-1',
            'unit_price' => '100.00',
            'quantity' => 1,
            'line_total' => '100.00',
        ]);

        $refunds = $this->createMock(RefundServiceInterface::class);
        $refunds->expects($this->never())->method('initiate');
        $this->app->instance(RefundServiceInterface::class, $refunds);

        $service = $this->app->make(OrderServiceInterface::class);
        $result = $service->updateStatus($this->order, OrderStatus::CANCELLED, $this->tenantAdmin);

        $this->assertEquals(OrderStatus::CANCELLED, $result->status);
    }

    public function test_refund_failure_never_breaks_cancellation(): void
    {
        Bus::fake([RefundCancelledOrders::class]);
        $this->order->forceFill(['payment_status' => PaymentStatus::PAID])->save();

        OrderItem::create([
            'order_id' => $this->order->id,
            'tenant_id' => $this->tenant->id,
            'product_name' => 'Widget',
            'sku' => 'WID-1',
            'unit_price' => '100.00',
            'quantity' => 1,
            'line_total' => '100.00',
        ]);

        $refunds = $this->createMock(RefundServiceInterface::class);
        $refunds->expects($this->once())->method('refundForCancellation')
            ->willThrowException(new \RuntimeException('Gateway unreachable.'));
        $this->app->instance(RefundServiceInterface::class, $refunds);

        $service = $this->app->make(OrderServiceInterface::class);
        $result = $service->updateStatus($this->order, OrderStatus::CANCELLED, $this->tenantAdmin);

        $this->assertEquals(OrderStatus::CANCELLED, $result->status);
        (new RefundCancelledOrders((int) $this->tenant->id, (int) $this->order->id))->handle($refunds);
        $this->assertNull($result->fresh()->cancellation_refund_allocated_at);
        $this->assertNotNull($result->fresh()->cancellation_refund_retry_at);
        $this->assertEquals(OrderStatus::CANCELLED, $this->order->fresh()->status);
    }

    // -----------------------------------------------------------------
    // Helpers
    // -----------------------------------------------------------------

    protected function assertStatusHistoryWritten(
        OrderStatus $from,
        OrderStatus $to,
        ?string $comment = null,
    ): void {
        $history = OrderStatusHistory::where('order_id', $this->order->id)->first();
        $this->assertNotNull($history);
        $this->assertEquals($from->value, $history->from_status);
        $this->assertEquals($to->value, $history->to_status);
        if ($comment !== null) {
            $this->assertEquals($comment, $history->comment);
        }
    }
}
