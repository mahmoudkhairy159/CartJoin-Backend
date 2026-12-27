<?php

declare(strict_types=1);

namespace Modules\Order\Tests\Feature;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Enums\Tenancy\Origin;
use App\Enums\Tenancy\Surface;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Events\Dispatcher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Mockery\MockInterface;
use Modules\Currency\App\Models\Currency;
use Modules\Order\App\Contracts\FulfillmentPublicationInterface;
use Modules\Order\App\Contracts\FulfillmentPublicationRepositoryInterface;
use Modules\Order\App\Contracts\OrderFulfillmentInterface;
use Modules\Order\App\Contracts\OrderServiceInterface;
use Modules\Order\App\DTOs\PhysicalFulfillmentData;
use Modules\Order\App\Enums\OrderStatus;
use Modules\Order\App\Enums\OrderStatusCode;
use Modules\Order\App\Enums\PaymentStatus;
use Modules\Order\App\Events\OrderDelivered;
use Modules\Order\App\Events\OrderStatusChanged;
use Modules\Order\App\Jobs\PublishFulfillmentReceipt;
use Modules\Order\App\Jobs\PublishPendingFulfillmentReceipts;
use Modules\Order\App\Models\Order;
use Modules\Order\App\Models\OrderFulfillmentReceipt;
use Modules\Order\App\Models\OrderItem;
use Modules\Order\App\Models\OrderStatusHistory;
use Modules\Order\App\Services\FulfillmentPublicationService;
use Modules\Payment\App\Enums\PaymentGatewayProvider;
use Modules\Payment\App\Models\Payment;
use Modules\Tenant\App\Models\Tenant;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

final class OrderFulfillmentTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;

    private Order $order;

    private OrderItem $item;

    private MockInterface $orders;

    protected function setUp(): void
    {
        parent::setUp();
        Event::fake([OrderDelivered::class, OrderStatusChanged::class]);
        $this->tenant = Tenant::factory()->create();
        app(TenantContextInterface::class)->initialize($this->tenant, Surface::BACKGROUND_WORK, Origin::UNIT_OF_WORK);
        $currency = Currency::factory()->create();
        $this->order = Order::factory()->confirmed()->create(['tenant_id' => $this->tenant->id, 'user_id' => null,
            'vendor_id' => null, 'currency_id' => $currency->id, 'payment_status' => PaymentStatus::PAID,
            'placed_at' => now()->subHour()]);
        $this->order->forceFill(['settlement_completed_at' => now()->subMinutes(30)])->save();
        $this->item = OrderItem::factory()->create(['tenant_id' => $this->tenant->id, 'order_id' => $this->order->id,
            'vendor_id' => null, 'product_id' => null, 'variant_id' => null, 'quantity' => 2]);
        $this->orders = \Mockery::mock(OrderServiceInterface::class);
        $this->app->instance(OrderServiceInterface::class, $this->orders);
    }

    protected function tearDown(): void
    {
        app(TenantContextInterface::class)->end();
        parent::tearDown();
    }

    private function proof(OrderStatusCode $target, bool $test = false, ?CarbonImmutable $time = null): PhysicalFulfillmentData
    {
        return new PhysicalFulfillmentData($this->tenant->id, $this->order->id, null, $target, 17, 4,
            str_repeat('a', 64), $test, $time ?? ($target === OrderStatusCode::SHIPPED ? null : CarbonImmutable::now()->subMinute()),
            [['id' => $this->item->id, 'vendor_id' => null, 'quantity' => 2, 'refunded_quantity' => 0, 'required_quantity' => 2]]);
    }

    private function apply(PhysicalFulfillmentData $proof): ?OrderFulfillmentReceipt
    {
        return DB::transaction(fn () => app(OrderFulfillmentInterface::class)->apply($proof));
    }

    public function test_each_qualified_stage_has_one_immutable_receipt_and_system_history(): void
    {
        $this->orders->shouldReceive('prepareForDispatch')->twice()->with($this->tenant->id, $this->order->id)->andReturnNull();
        foreach ([OrderStatusCode::PROCESSING, OrderStatusCode::SHIPPED, OrderStatusCode::DELIVERED] as $stage) {
            $proof = $this->proof($stage);
            $first = $this->apply($proof);
            self::assertNotNull($first);
            self::assertSame($first->id, $this->apply($proof)?->id);
        }
        self::assertSame(OrderStatus::DELIVERED, $this->order->fresh()->status);
        self::assertSame(PaymentStatus::PAID, $this->order->fresh()->payment_status);
        self::assertSame(3, OrderFulfillmentReceipt::count());
        $history = $this->order->statusHistory()->orderBy('id')->get();
        self::assertCount(3, $history);
        self::assertNull($history[1]->occurred_at); // Delivered-first does not manufacture dispatch timing.
        self::assertNull($history[1]->changed_by_id);
        self::assertNull($history[1]->changed_by_type);
        self::assertNotNull($history[1]->fulfillment_receipt_id);
        self::assertFalse($history[1]->is_test);
        Event::assertDispatchedTimes(OrderStatusChanged::class, 3);
        Event::assertDispatchedTimes(OrderDelivered::class, 1);
    }

    #[TestWith([Order::class, 'updating'])]
    #[TestWith([OrderStatusHistory::class, 'creating'])]
    #[TestWith([OrderFulfillmentReceipt::class, 'creating'])]
    public function test_refused_fulfillment_write_cannot_publish_or_block_replay(string $model, string $event): void
    {
        $blocked = true;
        $model::$event(static function () use (&$blocked): ?bool {
            return $blocked ? false : null;
        });
        $proof = $this->proof(OrderStatusCode::PROCESSING);
        $refused = false;
        try {
            $this->apply($proof);
        } catch (\RuntimeException) {
            $refused = true;
        }
        self::assertTrue($refused, 'A partial fulfillment was accepted.');
        self::assertSame(OrderStatus::CONFIRMED, $this->order->fresh()->status);
        self::assertSame(0, $this->order->statusHistory()->count());
        self::assertSame(0, OrderFulfillmentReceipt::count());
        self::assertDatabaseCount('order_fulfillment_publications', 0);
        Event::assertNotDispatched(OrderStatusChanged::class);
        $blocked = false;
        $receipt = $this->apply($proof);
        self::assertNotNull($receipt);
        self::assertSame($receipt->id, $this->apply($proof)?->id);
        self::assertSame(OrderStatus::PROCESSING, $this->order->fresh()->status);
        self::assertSame(1, $this->order->statusHistory()->count());
        self::assertDatabaseCount('order_fulfillment_publications', 1);
    }

    public function test_cancellation_and_pending_orders_are_never_resurrected(): void
    {
        foreach ([OrderStatus::PENDING, OrderStatus::CANCELLED, OrderStatus::REFUNDED, OrderStatus::REFUND_REQUESTED] as $status) {
            $this->order->forceFill(['status' => $status])->save();
            self::assertNull($this->apply($this->proof(OrderStatusCode::PROCESSING)));
            self::assertSame($status, $this->order->fresh()->status);
        }
        self::assertSame(0, OrderFulfillmentReceipt::count());
    }

    public function test_delivery_does_not_skip_processing_and_dispatch(): void
    {
        self::assertNull($this->apply($this->proof(OrderStatusCode::DELIVERED)));
        self::assertSame(OrderStatus::CONFIRMED, $this->order->fresh()->status);
    }

    public function test_payment_failure_refund_and_settlement_hold_block_release(): void
    {
        foreach ([PaymentStatus::FAILED, PaymentStatus::REFUNDED, PaymentStatus::PENDING_APPROVAL] as $status) {
            $this->order->forceFill(['payment_status' => $status])->save();
            self::assertNull($this->apply($this->proof(OrderStatusCode::PROCESSING)));
        }
        $this->order->forceFill(['payment_status' => PaymentStatus::PAID, 'settlement_review_at' => now()])->save();
        self::assertNull($this->apply($this->proof(OrderStatusCode::PROCESSING)));
        self::assertSame(0, OrderFulfillmentReceipt::count());
    }

    public function test_paid_mirror_without_completed_settlement_cannot_release(): void
    {
        $this->order->forceFill(['settlement_completed_at' => null])->save();
        self::assertNull($this->apply($this->proof(OrderStatusCode::PROCESSING)));
    }

    public function test_cash_on_delivery_can_complete_physically_while_remaining_unpaid(): void
    {
        $this->order->forceFill(['grand_total' => '100.00', 'payable_total' => '100.00', 'external_payment_due' => '100.00',
            'payment_status' => PaymentStatus::AWAITING_CONFIRMATION, 'settlement_completed_at' => null])->save();
        Payment::create(['tenant_id' => $this->tenant->id, 'order_id' => $this->order->id,
            'provider' => PaymentGatewayProvider::COD, 'status' => 'awaiting_confirmation',
            'amount' => $this->order->grand_total, 'currency_id' => $this->order->currency_id]);
        $this->orders->shouldReceive('prepareForDispatch')->twice()->andReturnNull();
        foreach ([OrderStatusCode::PROCESSING, OrderStatusCode::SHIPPED, OrderStatusCode::DELIVERED] as $stage) {
            self::assertNotNull($this->apply($this->proof($stage)));
        }
        self::assertSame(OrderStatus::DELIVERED, $this->order->fresh()->status);
        self::assertSame(PaymentStatus::AWAITING_CONFIRMATION, $this->order->fresh()->payment_status);
        self::assertNull($this->order->fresh()->paid_at);
    }

    public function test_unapproved_bank_transfer_is_not_cash_on_delivery(): void
    {
        $this->order->forceFill(['payment_status' => PaymentStatus::AWAITING_CONFIRMATION])->save();
        Payment::create(['tenant_id' => $this->tenant->id, 'order_id' => $this->order->id,
            'provider' => PaymentGatewayProvider::BANK_TRANSFER, 'status' => 'awaiting_confirmation',
            'amount' => $this->order->grand_total, 'currency_id' => $this->order->currency_id]);
        self::assertNull($this->apply($this->proof(OrderStatusCode::PROCESSING)));
    }

    public function test_changed_unit_refund_cannot_use_an_old_proof(): void
    {
        $proof = $this->proof(OrderStatusCode::PROCESSING);
        $this->item->forceFill(['refunded_qty' => 1])->save();
        $this->expectException(\DomainException::class);
        $this->apply($proof);
    }

    public function test_future_physical_time_cannot_change_the_order(): void
    {
        $this->expectException(\DomainException::class);
        $this->apply($this->proof(OrderStatusCode::PROCESSING, time: CarbonImmutable::now()->addHour()));
    }

    public function test_inventory_failure_rolls_back_receipt_history_and_transition(): void
    {
        $this->apply($this->proof(OrderStatusCode::PROCESSING));
        $this->orders->shouldReceive('prepareForDispatch')->once()->andThrow(new \DomainException('Inventory not available.'));
        try {
            $this->apply($this->proof(OrderStatusCode::SHIPPED));
            self::fail('Inventory failure must stop dispatch.');
        } catch (\DomainException $error) {
            self::assertSame('Inventory not available.', $error->getMessage());
        }
        self::assertSame(OrderStatus::PROCESSING, $this->order->fresh()->status);
        self::assertSame(1, OrderFulfillmentReceipt::count());
        self::assertSame(1, $this->order->statusHistory()->count());
    }

    public function test_test_proof_cannot_change_live_orders(): void
    {
        self::assertNull($this->apply($this->proof(OrderStatusCode::PROCESSING, test: true)));
        self::assertSame(OrderStatus::CONFIRMED, $this->order->fresh()->status);
        self::assertSame(0, $this->order->statusHistory()->count());
        self::assertSame(0, OrderFulfillmentReceipt::count());
    }

    public function test_receipt_cannot_be_rewritten(): void
    {
        $receipt = $this->apply($this->proof(OrderStatusCode::PROCESSING));
        $this->expectException(\DomainException::class);
        $receipt->update(['is_test' => true]);
    }

    public function test_wrong_tenant_context_returns_not_found(): void
    {
        $proof = $this->proof(OrderStatusCode::PROCESSING);
        app(TenantContextInterface::class)->end();
        $this->expectException(ModelNotFoundException::class);
        $this->apply($proof);
    }

    public function test_failed_enqueue_leaves_a_durable_publication_without_undoing_the_order(): void
    {
        $publisher = \Mockery::mock(FulfillmentPublicationInterface::class);
        $publisher->shouldReceive('publish')->once()->andThrow(new \RuntimeException('Synthetic queue failure.'));
        $this->app->instance(FulfillmentPublicationInterface::class, $publisher);
        $receipt = $this->apply($this->proof(OrderStatusCode::PROCESSING));
        self::assertNotNull($receipt);
        self::assertSame(OrderStatus::PROCESSING, $this->order->fresh()->status);
        $row = DB::table('order_fulfillment_publications')->where('receipt_id', $receipt->id)->first();
        self::assertNull($row->completed_at);
        self::assertSame(0, (int) $row->attempts);
        $this->app->bind(FulfillmentPublicationInterface::class,
            FulfillmentPublicationService::class);
        $this->app->make(FulfillmentPublicationInterface::class)->publish($this->tenant->id, $receipt->id);
        self::assertNotNull(DB::table('order_fulfillment_publications')->where('receipt_id', $receipt->id)->value('completed_at'));
        Event::assertDispatchedTimes(OrderStatusChanged::class, 1);
        self::assertSame(1, OrderFulfillmentReceipt::count());
    }

    public function test_a_committed_delivery_retries_only_its_unpublished_event(): void
    {
        Event::swap(new Dispatcher($this->app));
        $changes = 0;
        $deliveries = 0;
        Event::listen(OrderStatusChanged::class, function () use (&$changes): void {
            $changes++;
        });
        Event::listen(OrderDelivered::class, fn () => throw new \RuntimeException('Synthetic listener failure.'));
        $this->orders->shouldReceive('prepareForDispatch')->twice()->andReturnNull();
        foreach ([OrderStatusCode::PROCESSING, OrderStatusCode::SHIPPED, OrderStatusCode::DELIVERED] as $stage) {
            $receipt = $this->apply($this->proof($stage));
        }
        self::assertSame(3, $changes);
        self::assertSame(OrderStatus::DELIVERED, $this->order->fresh()->status);
        $row = DB::table('order_fulfillment_publications')->where('receipt_id', $receipt->id)->first();
        self::assertNotNull($row->status_published_at);
        self::assertNull($row->delivery_published_at);
        self::assertNull($row->completed_at);
        self::assertSame(1, (int) $row->attempts);
        self::assertSame(\RuntimeException::class, $row->last_error_class);
        Event::forget(OrderDelivered::class);
        Event::listen(OrderDelivered::class, function () use (&$deliveries): void {
            $deliveries++;
        });
        DB::table('order_fulfillment_publications')->where('id', $row->id)->update(['available_at' => now()->subMinute()]);
        app(FulfillmentPublicationInterface::class)->publish($this->tenant->id, $receipt->id);
        self::assertSame(3, $changes);
        self::assertSame(1, $deliveries);
        self::assertNotNull(DB::table('order_fulfillment_publications')->where('id', $row->id)->value('completed_at'));
        self::assertSame(3, OrderFulfillmentReceipt::count());
        self::assertSame(3, $this->order->statusHistory()->count());
    }

    public function test_publication_claims_exclude_competing_workers_and_reject_stale_tokens(): void
    {
        Bus::fake([PublishFulfillmentReceipt::class]);
        $receipt = $this->apply($this->proof(OrderStatusCode::PROCESSING));
        $repository = app(FulfillmentPublicationRepositoryInterface::class);
        $first = $repository->claim($this->tenant->id, $receipt->id);
        self::assertNotNull($first);
        self::assertNull($repository->claim($this->tenant->id, $receipt->id));
        DB::table('order_fulfillment_publications')->where('receipt_id', $receipt->id)->update(['lease_until' => now()->subMinute()]);
        $second = $repository->claim($this->tenant->id, $receipt->id);
        self::assertNotNull($second);
        self::assertNotSame($first['token'], $second['token']);
        self::assertFalse($repository->mark($this->tenant->id, $receipt->id, $first['token'], 'status_published_at'));
        self::assertTrue($repository->mark($this->tenant->id, $receipt->id, $second['token'], 'status_published_at'));
    }

    public function test_publication_failures_stop_automatic_retries_after_five_claims(): void
    {
        Bus::fake([PublishFulfillmentReceipt::class]);
        $receipt = $this->apply($this->proof(OrderStatusCode::PROCESSING));
        $repository = app(FulfillmentPublicationRepositoryInterface::class);
        for ($attempt = 1; $attempt <= 5; $attempt++) {
            $claim = $repository->claim($this->tenant->id, $receipt->id);
            self::assertNotNull($claim);
            $repository->fail($this->tenant->id, $receipt->id, $claim['token'], \RuntimeException::class);
            DB::table('order_fulfillment_publications')->where('receipt_id', $receipt->id)->update(['available_at' => now()->subMinute()]);
        }
        self::assertNull($repository->claim($this->tenant->id, $receipt->id));
        self::assertCount(0, $repository->due($this->tenant->id, 0));
        self::assertSame(1, OrderFulfillmentReceipt::count());
        self::assertSame(OrderStatus::PROCESSING, $this->order->fresh()->status);
    }

    public function test_scheduled_recovery_enqueues_a_committed_pending_publication(): void
    {
        Bus::fake([PublishFulfillmentReceipt::class]);
        $receipt = $this->apply($this->proof(OrderStatusCode::PROCESSING));
        $repository = app(FulfillmentPublicationRepositoryInterface::class);
        self::assertCount(1, $repository->due($this->tenant->id, 0));
        (new PublishPendingFulfillmentReceipts($this->tenant->id))->handle($repository);
        Bus::assertDispatchedTimes(PublishFulfillmentReceipt::class, 2);
        Bus::assertDispatched(PublishFulfillmentReceipt::class,
            fn ($job) => $job->tenantId === $this->tenant->id && $job->receiptId === $receipt->id);
        self::assertSame(1, OrderFulfillmentReceipt::count());
    }

    public function test_delayed_publication_retains_the_decision_snapshot_after_later_order_changes(): void
    {
        Bus::fake([PublishFulfillmentReceipt::class]);
        $receipt = $this->apply($this->proof(OrderStatusCode::PROCESSING));
        $this->order->forceFill(['status' => OrderStatus::CANCELLED, 'payment_status' => PaymentStatus::REFUNDED])->save();
        app(FulfillmentPublicationInterface::class)->publish($this->tenant->id, $receipt->id);
        Event::assertDispatched(OrderStatusChanged::class, fn ($event) => $event->order->status === OrderStatus::CANCELLED && $event->snapshot['status'] === 'processing'
            && $event->snapshot['payment_status'] === 'paid');
        self::assertArrayNotHasKey('event_snapshot', $receipt->toArray());
        self::assertSame(OrderStatus::CANCELLED, $this->order->fresh()->status);
    }
}
