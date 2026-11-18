<?php

declare(strict_types=1);

namespace Modules\Review\Tests\Feature;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Enums\Tenancy\Origin;
use App\Enums\Tenancy\Surface;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Modules\Currency\App\Models\Currency;
use Modules\Notification\App\Contracts\NotificationServiceInterface;
use Modules\Order\App\Enums\OrderStatus;
use Modules\Order\App\Enums\OrderStatusCode;
use Modules\Order\App\Events\OrderDelivered;
use Modules\Order\App\Models\Order;
use Modules\Order\App\Models\OrderFulfillmentReceipt;
use Modules\Order\App\Models\OrderItem;
use Modules\Product\App\Models\Product;
use Modules\Review\App\Contracts\ReviewDeliveryInterface;
use Modules\Review\App\Contracts\ReviewDeliveryRepositoryInterface;
use Modules\Review\App\Jobs\ReconcileReviewDeliveryRequests;
use Modules\Review\App\Jobs\SendReviewRequestJob;
use Modules\Review\App\Listeners\QueueReviewRequestListener;
use Modules\Review\App\Models\Review;
use Modules\Review\App\Models\ReviewDeliveryRequest;
use Modules\Review\App\Repositories\ReviewRepository;
use Modules\Tenant\App\Models\Tenant;
use Modules\User\App\Models\User;
use Tests\TestCase;

final class ReviewDeliveryDurabilityTest extends TestCase
{
    use RefreshDatabase { beginDatabaseTransaction as private beginOriginalDatabaseTransaction; }

    public function beginDatabaseTransaction(): void
    {
        $pdo = DB::connection()->getPdo();
        $pdo->exec('PRAGMA foreign_keys = ON');
        $this->beginOriginalDatabaseTransaction();
        $this->beforeApplicationDestroyed(fn () => $pdo->exec('PRAGMA foreign_keys = OFF'));
    }

    private Tenant $tenant;

    private Order $order;

    private OrderItem $item;

    private ReviewDeliveryInterface $delivery;

    protected function setUp(): void
    {
        parent::setUp();
        Bus::fake();
        $this->freezeTime();
        $this->tenant = Tenant::factory()->create();
        app(TenantContextInterface::class)->initialize($this->tenant, Surface::BACKGROUND_WORK, Origin::UNIT_OF_WORK);
        $user = User::factory()->create(['tenant_id' => null, 'preferable_language' => 'ar']);
        $currency = Currency::factory()->create();
        $this->order = Order::factory()->create(['tenant_id' => $this->tenant->id, 'user_id' => $user->id,
            'currency_id' => $currency->id, 'status' => OrderStatus::DELIVERED, 'placed_at' => now()->subDays(10)]);
        $product = Product::factory()->create(['tenant_id' => $this->tenant->id]);
        $this->item = OrderItem::factory()->create(['order_id' => $this->order->id, 'tenant_id' => $this->tenant->id,
            'product_id' => $product->id, 'product_name' => 'Purchased snapshot']);
        $this->delivery = app(ReviewDeliveryInterface::class);
    }

    protected function tearDown(): void
    {
        app(TenantContextInterface::class)->end();
        parent::tearDown();
    }

    private function schedule(): ReviewDeliveryRequest
    {
        $this->delivery->schedule($this->tenant->id, $this->order->id);

        return ReviewDeliveryRequest::firstOrFail();
    }

    private function seedTestReceipt(): void
    {
        OrderFulfillmentReceipt::create(['tenant_id' => $this->tenant->id, 'order_id' => $this->order->id,
            'target_status' => OrderStatusCode::DELIVERED, 'manifest_reference' => 1, 'manifest_revision' => 1,
            'proof_hash' => str_repeat('a', 64), 'items_hash' => str_repeat('b', 64), 'quantity_snapshot' => [],
            'is_test' => true, 'occurred_at' => now(), 'recorded_at' => now()]);
    }

    public function test_duplicate_events_and_jobs_cannot_send_before_durable_due_date(): void
    {
        $request = $this->schedule();
        $this->travel(2)->days();
        (new QueueReviewRequestListener)->handle(new OrderDelivered($this->order));
        (new SendReviewRequestJob($this->order))->handle($this->delivery);
        $this->mock(NotificationServiceInterface::class)->shouldNotReceive('sendToUser');
        app(ReviewDeliveryInterface::class)->deliver($this->tenant->id, $this->order->id);
        self::assertSame(1, ReviewDeliveryRequest::count());
        self::assertTrue($request->due_at->eq($request->fresh()->due_at));
        self::assertNull($request->fresh()->sent_at);
        self::assertSame(now()->addDay()->timestamp, $request->due_at->timestamp);
    }

    public function test_due_reconciliation_sends_once_in_buyer_language_and_restores_locale(): void
    {
        $request = $this->schedule();
        $this->travel(3)->days();
        app()->setLocale('en');
        $notifications = $this->mock(NotificationServiceInterface::class);
        $notifications->shouldReceive('sendToUser')->once()->withArgs(function ($buyer, $title, $message, $channels, $data): bool {
            self::assertSame('ar', app()->getLocale());

            return $buyer->id === $this->order->user_id && $channels === ['email', 'database']
                && $data['_notification_tenant_id'] === $this->tenant->id;
        });
        $delivery = app(ReviewDeliveryInterface::class);
        $job = new ReconcileReviewDeliveryRequests($this->tenant->id);
        $job->handle(app(ReviewDeliveryRepositoryInterface::class), $delivery);
        $delivery->deliver($this->tenant->id, $this->order->id);
        self::assertNotNull($request->fresh()->sent_at);
        self::assertSame('en', app()->getLocale());
    }

    public function test_notification_failure_rolls_back_ack_and_retries_with_bounded_attention(): void
    {
        $request = $this->schedule();
        $this->travel(3)->days();
        $notifications = $this->mock(NotificationServiceInterface::class);
        $notifications->shouldReceive('sendToUser')->times(5)->andReturnUsing(function (): void {
            DB::table('review_delivery_requests')->where('id', 1)->update(['last_error_class' => 'must rollback']);
            throw new \RuntimeException('PRIVATE error must not be retained');
        });
        $delivery = app(ReviewDeliveryInterface::class);
        for ($i = 0; $i < 5; $i++) {
            $delivery->deliver($this->tenant->id, $this->order->id);
            $this->travel(61)->minutes();
        }
        $delivery->deliver($this->tenant->id, $this->order->id);
        self::assertSame(5, $request->fresh()->attempts);
        self::assertSame(\RuntimeException::class, $request->fresh()->last_error_class);
        self::assertNull($request->fresh()->sent_at);
        self::assertCount(0, app(ReviewDeliveryRepositoryInterface::class)->due($this->tenant->id, 0));
    }

    public function test_test_receipt_blocks_legacy_event_and_verified_purchase_badge(): void
    {
        $this->seedTestReceipt();
        (new QueueReviewRequestListener)->handle(new OrderDelivered($this->order));
        self::assertSame(0, ReviewDeliveryRequest::count());
        self::assertNull(app(ReviewRepository::class)->findDeliveredOrderItem($this->item->id,
            $this->order->user_id, $this->tenant->id, $this->item->product_id));
    }

    public function test_cancelled_or_refunded_order_is_rechecked_before_sending(): void
    {
        $request = $this->schedule();
        $this->order->update(['status' => OrderStatus::REFUNDED]);
        $this->travel(3)->days();
        $this->delivery->deliver($this->tenant->id, $this->order->id);
        self::assertNotNull($request->fresh()->skipped_at);
        self::assertNull($request->fresh()->sent_at);
    }

    public function test_context_is_restored_for_trusted_background_scheduling(): void
    {
        app(TenantContextInterface::class)->end();
        $this->delivery->schedule($this->tenant->id, $this->order->id);
        self::assertNull(app(TenantContextInterface::class)->id());
        self::assertSame(1, ReviewDeliveryRequest::withoutGlobalScopes()->count());
    }

    public function test_conflicting_tenant_context_is_rejected_without_reading_another_shop(): void
    {
        $other = Tenant::factory()->create();
        $this->expectException(ModelNotFoundException::class);
        $this->delivery->schedule($other->id, $this->order->id);
    }

    public function test_invalid_future_delivery_time_cannot_create_a_reminder(): void
    {
        $this->expectException(\DomainException::class);
        $this->delivery->schedule($this->tenant->id, $this->order->id, CarbonImmutable::now()->addMinute());
    }

    public function test_schema_owner_key_rejects_cross_tenant_order_and_down_preserves_purchases(): void
    {
        $request = $this->schedule();
        $migration = require base_path('Modules/Review/Database/migrations/2026_11_18_235100_create_review_delivery_requests_table.php');
        $migration->down();
        self::assertSame(1, Order::count());
        self::assertSame(1, OrderItem::count());
        $migration->up();
        $other = Tenant::factory()->create();
        $this->expectException(QueryException::class);
        DB::table('review_delivery_requests')->insert(['tenant_id' => $other->id, 'order_id' => $this->order->id,
            'due_at' => now(), 'available_at' => now()]);
    }

    public function test_notification_records_and_acknowledgement_rollback_and_retry_together(): void
    {
        $request = $this->schedule();
        $this->travel(3)->days();
        $real = app(NotificationServiceInterface::class);
        $before = DB::table('system_notifications')->count();
        $mock = $this->mock(NotificationServiceInterface::class);
        $mock->shouldReceive('sendToUser')->once()->andReturnUsing(function (...$args) use ($real): void {
            $real->sendToUser(...$args);
            throw new \RuntimeException('Simulated failure after notification writes');
        });
        app(ReviewDeliveryInterface::class)->deliver($this->tenant->id, $this->order->id);
        self::assertSame($before, DB::table('system_notifications')->count());
        self::assertNull($request->fresh()->sent_at);
        $this->app->instance(NotificationServiceInterface::class, $real);
        $this->travel(5)->minutes();
        $delivery = app(ReviewDeliveryInterface::class);
        $delivery->deliver($this->tenant->id, $this->order->id);
        $delivery->deliver($this->tenant->id, $this->order->id);
        self::assertSame($before + 2, DB::table('system_notifications')->count());
        self::assertNotNull($request->fresh()->sent_at);
    }

    public function test_rolled_back_delivery_does_not_leave_a_reminder(): void
    {
        try {
            DB::transaction(function (): void {
                (new QueueReviewRequestListener)->handle(new OrderDelivered($this->order));
                throw new \RuntimeException('Rollback the delivery');
            });
        } catch (\RuntimeException) {
        }
        self::assertSame(0, ReviewDeliveryRequest::count());
    }

    public function test_completed_reviews_are_rechecked_at_delivery_time(): void
    {
        $request = $this->schedule();
        Review::create(['tenant_id' => $this->tenant->id,
            'user_id' => $this->order->user_id, 'product_id' => $this->item->product_id,
            'order_item_id' => $this->item->id, 'rating' => 5, 'status' => 1]);
        $this->travel(3)->days();
        $this->delivery->deliver($this->tenant->id, $this->order->id);
        self::assertNotNull($request->fresh()->skipped_at);
        self::assertNull($request->fresh()->sent_at);
    }

    public function test_blocked_global_buyer_does_not_receive_a_review_request(): void
    {
        $request = $this->schedule();
        User::whereKey($this->order->user_id)->update(['blocked' => 1]);
        $this->travel(3)->days();
        $this->delivery->deliver($this->tenant->id, $this->order->id);
        self::assertNotNull($request->fresh()->skipped_at);
        self::assertNull($request->fresh()->sent_at);
    }
}
