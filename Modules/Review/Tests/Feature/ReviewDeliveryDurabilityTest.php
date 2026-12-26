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
use Modules\Notification\App\Contracts\CustomerMarketingConsentInterface;
use Modules\Notification\App\Contracts\NotificationServiceInterface;
use Modules\Notification\App\Contracts\ReviewReminderTransportInterface;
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
use Modules\User\App\Repositories\TenantCustomerRepository;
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
        config(['review.reminders_enabled' => true, 'notification.review_reminder_test_enabled' => true]);
        Bus::fake();
        $this->freezeTime();
        $this->tenant = Tenant::factory()->create();
        app(TenantContextInterface::class)->initialize($this->tenant, Surface::BACKGROUND_WORK, Origin::UNIT_OF_WORK);
        $user = User::factory()->create(['tenant_id' => null, 'preferable_language' => 'ar', 'is_guest' => 0,
            'phone' => '+12025550187', 'phone_verified_at' => now()]);
        app(TenantCustomerRepository::class)->ensureRelationship((int) $this->tenant->id, (int) $user->id);
        app(CustomerMarketingConsentInterface::class)->set((int) $user->id, 'purchase_feedback', 'sms', true);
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
        $job = new ReconcileReviewDeliveryRequests($this->tenant->id);
        $job->handle(app(ReviewDeliveryRepositoryInterface::class), app(ReviewDeliveryInterface::class));
        $this->delivery->deliver($this->tenant->id, $this->order->id);
        self::assertSame(1, DB::table('system_notifications')->count());
        self::assertSame(2, DB::table('marketing_test_acceptances')->count());
        self::assertSame(trans('review::app.notifications.review-request-title', [], 'ar'), DB::table('system_notification_translations')->value('title'));
        self::assertNull($request->fresh()->sent_at); // Never reinterpret producer acknowledgement as provider delivery.
        self::assertSame('en', app()->getLocale());
    }

    public function test_notification_failure_rolls_back_ack_and_retries_with_bounded_attention(): void
    {
        $request = $this->schedule();
        $this->travel(3)->days();
        $mock = $this->mock(ReviewReminderTransportInterface::class);
        $mock->shouldReceive('available')->andReturn(true);
        $failure = function (): void {
            DB::table('review_delivery_requests')->where('id', 1)->update(['last_error_class' => 'must rollback']);
            throw new \RuntimeException('PRIVATE error must not be retained');
        };
        $mock->shouldReceive('acceptInbox')->andReturnUsing($failure);
        $mock->shouldReceive('acceptSmsTest')->andReturnUsing($failure);
        for ($i = 0; $i < 5; $i++) {
            app(ReviewDeliveryInterface::class)->deliver($this->tenant->id, $this->order->id);
            $this->travel(61)->minutes();
        }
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
        $this->schedule();
        $migration = require module_path('Order', 'Database/migrations/2026_11_18_235100_create_review_delivery_requests_table.php');
        $operationsMigration = require module_path('Order', 'Database/migrations/2026_11_19_050000_create_review_reminder_operations.php');
        $operationsMigration->down();
        $migration->down();
        self::assertSame(1, Order::count());
        self::assertSame(1, OrderItem::count());
        $migration->up();
        $operationsMigration->up();
        $other = Tenant::factory()->create();
        $this->expectException(QueryException::class);
        DB::table('review_delivery_requests')->insert(['tenant_id' => $other->id, 'order_id' => $this->order->id,
            'due_at' => now(), 'available_at' => now()]);
    }

    public function test_notification_records_and_acknowledgement_rollback_and_retry_together(): void
    {
        $request = $this->schedule();
        $this->travel(3)->days();
        $real = app(ReviewReminderTransportInterface::class);
        $before = DB::table('system_notifications')->count();
        $mock = $this->mock(ReviewReminderTransportInterface::class);
        $mock->shouldReceive('available')->andReturn(true);
        $mock->shouldReceive('acceptInbox')->once()->andReturnUsing(function (...$args) use ($real): bool {
            $real->acceptInbox(...$args);
            throw new \RuntimeException('Simulated failure after notification writes');
        });
        $mock->shouldReceive('acceptSmsTest')->once()->andReturnUsing(fn (...$args) => $real->acceptSmsTest(...$args));
        app(ReviewDeliveryInterface::class)->deliver($this->tenant->id, $this->order->id);
        self::assertSame($before, DB::table('system_notifications')->count());
        self::assertNull($request->fresh()->sent_at);
        $this->app->instance(ReviewReminderTransportInterface::class, $real);
        $this->travel(5)->minutes();
        $this->delivery->deliver($this->tenant->id, $this->order->id);
        $this->delivery->deliver($this->tenant->id, $this->order->id);
        self::assertSame($before + 1, DB::table('system_notifications')->count());
        self::assertSame(2, DB::table('marketing_test_acceptances')->count());
        self::assertNull($request->fresh()->sent_at);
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

    public function test_expired_test_payload_still_prevents_duplicate_review_inbox_delivery(): void
    {
        $transport = app(ReviewReminderTransportInterface::class);
        $tenant = (int) $this->tenant->id;
        $user = (int) $this->order->user_id;
        $key = hash('sha256', 'durable-review-receipt');
        $accept = fn () => $transport->acceptInbox($tenant, $user, $key, 'Review', 'Review your purchase', ['language' => 'en']);
        $notices = DB::table('system_notifications')->where('tenant_id', $tenant)->where('user_id', $user);
        $before = $notices->count();
        self::assertTrue($accept());
        self::assertSame(1, DB::table('marketing_test_acceptances')
            ->where(['tenant_id' => $tenant, 'delivery_key' => $key, 'channel' => 3])
            ->update(['encrypted_payload' => null]));
        self::assertTrue($accept());
        self::assertSame($before + 1, $notices->count());
    }
}
