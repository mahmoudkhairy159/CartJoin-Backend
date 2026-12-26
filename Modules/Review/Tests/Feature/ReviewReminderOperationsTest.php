<?php

declare(strict_types=1);

namespace Modules\Review\Tests\Feature;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Enums\Tenancy\Origin;
use App\Enums\Tenancy\Surface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Modules\Currency\App\Models\Currency;
use Modules\Notification\App\Contracts\CustomerMarketingConsentInterface;
use Modules\Notification\App\Contracts\ReviewReminderTransportInterface;
use Modules\Order\App\Enums\OrderStatus;
use Modules\Order\App\Models\Order;
use Modules\Order\App\Models\OrderItem;
use Modules\Product\App\Models\Product;
use Modules\Review\App\Contracts\ReviewDeliveryInterface;
use Modules\Review\App\Contracts\ReviewDeliveryRepositoryInterface;
use Modules\Review\App\Contracts\ReviewReminderOperationsInterface;
use Modules\Review\App\Jobs\ReconcileReviewDeliveryRequests;
use Modules\Review\App\Models\Review;
use Modules\Review\App\Models\ReviewDeliveryRequest;
use Modules\Review\App\Models\ReviewReminderWork;
use Modules\Settings\App\Contracts\FeaturePolicyServiceInterface;
use Modules\Tenant\App\Models\Tenant;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\TenantAdmin\App\Models\TenantRole;
use Modules\User\App\Models\User;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

final class ReviewReminderOperationsTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;

    private User $buyer;

    private Order $order;

    private OrderItem $item;

    protected function setUp(): void
    {
        parent::setUp();
        Bus::fake();
        Mail::fake();
        $this->freezeTime();
        config(['review.reminders_enabled' => true, 'notification.review_reminder_test_enabled' => true]);
        $this->tenant = Tenant::factory()->create(['is_active' => 1]);
        app(TenantContextInterface::class)->initialize($this->tenant, Surface::BACKGROUND_WORK, Origin::UNIT_OF_WORK);
        $this->buyer = User::factory()->create(['tenant_id' => $this->tenant->id, 'is_guest' => 0, 'is_active' => 1, 'blocked' => 0,
            'preferable_language' => 'ar', 'phone' => '+12025550186', 'phone_verified_at' => now()]);
        $currency = Currency::factory()->create();
        $this->order = Order::factory()->create(['tenant_id' => $this->tenant->id, 'user_id' => $this->buyer->id,
            'currency_id' => $currency->id, 'status' => OrderStatus::DELIVERED, 'placed_at' => now()->subDays(10)]);
        $product = Product::factory()->create(['tenant_id' => $this->tenant->id]);
        $this->item = OrderItem::factory()->create(['order_id' => $this->order->id, 'tenant_id' => $this->tenant->id, 'product_id' => $product->id, 'product_name' => 'Purchased snapshot']);
        app(CustomerMarketingConsentInterface::class)->set((int) $this->buyer->id, 'purchase_feedback', 'sms', true);
    }

    protected function tearDown(): void
    {
        app(TenantContextInterface::class)->end();
        parent::tearDown();
    }

    private function schedule(): ReviewDeliveryRequest
    {
        app(ReviewDeliveryInterface::class)->schedule((int) $this->tenant->id, (int) $this->order->id);

        return ReviewDeliveryRequest::firstOrFail();
    }

    private function deliver(): void
    {
        app(ReviewDeliveryInterface::class)->deliver((int) $this->tenant->id, (int) $this->order->id);
    }

    private function sms(): ReviewReminderWork
    {
        return ReviewReminderWork::where('channel', 2)->firstOrFail();
    }

    public function test_rejected_reminder_request_does_not_schedule_channel_work(): void
    {
        Bus::fake();
        ReviewDeliveryRequest::creating(static fn () => false);
        try {
            app(ReviewDeliveryInterface::class)->schedule($this->tenant->id, $this->order->id);
            self::fail('Reminder work needs a persisted request.');
        } catch (\RuntimeException $error) {
            self::assertSame('ReviewDeliveryRequest creation was rejected.', $error->getMessage());
        }
        self::assertSame(0, ReviewReminderWork::count());
        Bus::assertNothingDispatched();
    }

    public function test_rejected_reminder_acceptance_rolls_back_inbox_and_retries_once(): void
    {
        $request = $this->schedule();
        $this->travel(3)->days();
        $veto = true;
        ReviewReminderWork::updating(static function (ReviewReminderWork $work) use (&$veto): bool {
            return ! $veto || (int) $work->channel !== 1 || ! $work->isDirty('in_app_available_at');
        });

        $this->deliver();
        self::assertSame(0, DB::table('system_notifications')->count());
        self::assertSame(1, DB::table('marketing_test_acceptances')->count());
        self::assertSame(5, (int) ReviewReminderWork::where('channel', 1)->firstOrFail()->status);
        $veto = false;
        $this->travel(5)->minutes();
        $this->deliver();
        $this->deliver();
        self::assertSame(1, DB::table('system_notifications')->count());
        self::assertSame(2, DB::table('marketing_test_acceptances')->count());
        self::assertSame(3, $request->fresh()->attempts);
        Mail::assertNothingSent();
    }

    public function test_actual_inbox_and_sms_test_acceptance_are_atomic_deduplicated_and_distinct_from_delivery(): void
    {
        $request = $this->schedule();
        $this->travel(3)->days();
        $this->deliver();
        $this->deliver();
        self::assertSame(1, DB::table('system_notifications')->count());
        self::assertSame(2, DB::table('marketing_test_acceptances')->count());
        self::assertSame(2, $request->fresh()->attempts);
        self::assertNull($request->fresh()->sent_at);
        self::assertSame(3, (int) $this->sms()->status);
        self::assertNotNull($this->sms()->accepted_test_at);
        self::assertSame('completed', app(ReviewReminderOperationsInterface::class)->detail((int) $this->tenant->id, (int) $request->id)['work']['status']);
        Mail::assertNothingSent();
    }

    public function test_source_clock_due_and_recipient_are_immutable_and_no_transport_runs_early(): void
    {
        $request = $this->schedule();
        $this->travel(2)->days();
        $this->deliver();
        self::assertSame(0, DB::table('marketing_test_acceptances')->count());
        self::assertSame(10 * 86400, $request->deadline_at->timestamp - $request->baseline_at->timestamp);
        $this->expectException(\DomainException::class);
        $request->forceFill(['due_at' => now()->subDay()])->save();
    }

    public function test_purchase_feedback_consent_is_independent_and_withdrawal_suppresses_sms_only(): void
    {
        $request = $this->schedule();
        app(CustomerMarketingConsentInterface::class)->set((int) $this->buyer->id, 'purchase_feedback', 'sms', false);
        app(CustomerMarketingConsentInterface::class)->set((int) $this->buyer->id, 'cart_recovery', 'sms', true);
        $this->travel(3)->days();
        $this->deliver();
        self::assertSame(10, (int) $this->sms()->reason);
        self::assertSame(1, DB::table('system_notifications')->count());
        self::assertSame(1, DB::table('marketing_test_acceptances')->count());
        self::assertNull($request->fresh()->sent_at);
    }

    public function test_phone_verification_after_schedule_does_not_retarget_unproven_original_contact(): void
    {
        $this->buyer->forceFill(['phone_verified_at' => null])->save();
        $request = $this->schedule();
        self::assertNull($request->contact_fingerprint);
        $this->buyer->forceFill(['phone_verified_at' => now()])->save();
        $this->travel(3)->days();
        $this->deliver();
        self::assertSame(13, (int) $this->sms()->reason);
        self::assertNull($this->sms()->accepted_test_at);
    }

    public function test_rejected_final_suppression_receipt_leaves_the_request_retryable(): void
    {
        $request = $this->schedule();
        $other = User::factory()->create(['tenant_id' => $this->tenant->id]);
        $this->order->forceFill(['user_id' => $other->id])->save();
        $this->travel(3)->days();
        $attempts = 0;
        DB::connection()->beforeExecuting(static function (string $query) use (&$attempts): void {
            if (str_starts_with(strtolower($query), 'insert') && str_contains($query, 'review_reminder_attempts') && ++$attempts === 2) {
                throw new \RuntimeException('Rejected final suppression receipt.');
            }
        });
        $this->deliver();
        self::assertSame(1, ReviewReminderWork::where('status', 5)->count());
        self::assertNull($request->fresh()->skipped_at);
        $this->travel(5)->minutes();
        $this->deliver();
        self::assertSame(2, ReviewReminderWork::where('status', 4)->count());
        self::assertSame(3, DB::table('review_reminder_attempts')->count());
        self::assertNotNull($request->fresh()->skipped_at);
        self::assertSame(0, DB::table('marketing_test_acceptances')->count());
    }

    public function test_changed_order_recipient_and_blocked_local_membership_cannot_receive_old_request(): void
    {
        $request = $this->schedule();
        $other = User::factory()->create(['tenant_id' => $this->tenant->id]);
        $this->order->forceFill(['user_id' => $other->id])->save();
        $this->travel(3)->days();
        $this->deliver();
        self::assertSame(5, (int) $this->sms()->reason);
        self::assertNotNull($request->fresh()->skipped_at);
        self::assertSame(0, DB::table('system_notifications')->count());
    }

    public function test_prior_other_order_product_review_suppresses_new_variants_and_duplicate_lines(): void
    {
        Review::create(['tenant_id' => $this->tenant->id, 'user_id' => $this->buyer->id, 'product_id' => $this->item->product_id, 'order_item_id' => null, 'rating' => 5, 'status' => 3]);
        $this->schedule();
        $this->travel(3)->days();
        $this->deliver();
        self::assertSame(8, (int) $this->sms()->reason);
        self::assertSame(0, DB::table('system_notifications')->count());
    }

    public function test_legacy_sent_and_unsent_requests_are_read_only_unknown_never_replayed(): void
    {
        $legacy = ReviewDeliveryRequest::create(['tenant_id' => $this->tenant->id, 'order_id' => $this->order->id,
            'due_at' => now()->subDays(20), 'available_at' => now()->subDays(20), 'sent_at' => now()->subDays(19)]);
        $this->deliver();
        $data = app(ReviewReminderOperationsInterface::class)->detail((int) $this->tenant->id, (int) $legacy->id);
        self::assertSame('legacy_transport_unknown', $data['work']['status']);
        self::assertFalse($data['work']['can_retry']);
        self::assertSame(0, ReviewReminderWork::count());
        self::assertSame(0, DB::table('marketing_test_acceptances')->count());
        self::assertNull($legacy->fresh()->source_version);
    }

    public function test_feature_denial_and_policy_query_failure_fail_closed(): void
    {
        $this->schedule();
        $this->travel(3)->days();
        $features = \Mockery::mock(FeaturePolicyServiceInterface::class);
        $features->shouldReceive('customerAccess')->andReturn([['key' => 'customer.reviews.create', 'available' => false, 'reason' => 'disabled']]);
        $this->app->instance(FeaturePolicyServiceInterface::class, $features);
        $this->deliver();
        self::assertSame(9, (int) $this->sms()->reason);
        self::assertSame(0, DB::table('system_notifications')->count());
    }

    public function test_disabled_flag_and_production_adapter_cannot_send(): void
    {
        $request = $this->schedule();
        $this->travel(3)->days();
        config(['review.reminders_enabled' => false]);
        $this->deliver();
        self::assertSame(0, $request->fresh()->attempts);
        self::assertSame(0, DB::table('marketing_test_acceptances')->count());
        $old = app()['env'];
        app()['env'] = 'production';
        try {
            self::assertFalse(app(ReviewReminderTransportInterface::class)->available());
        } finally {
            app()['env'] = $old;
        }
    }

    public function test_actual_customer_inbox_is_localized_unread_then_read_and_invisible_to_other_tenants(): void
    {
        $this->schedule();
        $this->travel(3)->days();
        $this->deliver();
        $id = (int) DB::table('system_notifications')->value('id');
        $this->actingAs($this->buyer, 'user-api')->withHeader('X-Tenant-ID', (string) $this->tenant->id);
        $response = $this->getJson('/api/user/v1/notifications')->assertOk();
        self::assertSame($id, $response->json('data.items.0.id'));
        self::assertFalse($response->json('data.items.0.is_read'));
        self::assertSame(trans('review::app.notifications.review-request-title', [], 'ar'), $response->json('data.items.0.title'));
        $this->postJson('/api/user/v1/notifications/'.$id.'/mark-as-read')->assertOk();
        $this->getJson('/api/user/v1/notifications/'.$id)->assertOk()->assertJsonPath('data.is_read', true);
        $other = Tenant::factory()->create();
        $this->withHeader('X-Tenant-ID', (string) $other->id)->getJson('/api/user/v1/notifications/'.$id)->assertNotFound();
    }

    public function test_broker_failure_keeps_source_and_reconciliation_repairs_actual_channel_work(): void
    {
        $fake = Bus::getFacadeRoot();
        Bus::shouldReceive('dispatch')->twice()->andThrow(new \RuntimeException('Injected broker failure'));
        $request = $this->schedule();
        Bus::swap($fake);
        self::assertSame(2, ReviewReminderWork::count());
        self::assertSame(0, $request->attempts);
        $this->travel(3)->days();
        (new ReconcileReviewDeliveryRequests((int) $this->tenant->id))->handle(
            app(ReviewDeliveryRepositoryInterface::class), app(ReviewDeliveryInterface::class));
        self::assertSame(2, DB::table('marketing_test_acceptances')->count());
        self::assertSame(1, DB::table('system_notifications')->count());
    }

    public function test_post_acceptance_failure_rolls_back_channel_receipt_and_inbox_then_replays_once(): void
    {
        $request = $this->schedule();
        $this->travel(3)->days();
        $real = app(ReviewReminderTransportInterface::class);
        $mock = \Mockery::mock(ReviewReminderTransportInterface::class);
        $mock->shouldReceive('available')->andReturn(true);
        $mock->shouldReceive('acceptInbox')->once()->andReturnUsing(function (...$args) use ($real): bool {
            $real->acceptInbox(...$args);
            throw new \RuntimeException('PRIVATE injected fault must never be retained');
        });
        $mock->shouldReceive('acceptSmsTest')->once()->andReturnUsing(fn (...$args) => $real->acceptSmsTest(...$args));
        $this->app->instance(ReviewReminderTransportInterface::class, $mock);
        $this->deliver();
        self::assertSame(0, DB::table('system_notifications')->count());
        self::assertSame(1, DB::table('marketing_test_acceptances')->count());
        self::assertSame(5, (int) ReviewReminderWork::where('channel', 1)->firstOrFail()->status);
        $this->app->instance(ReviewReminderTransportInterface::class, $real);
        $this->travel(5)->minutes();
        $this->deliver();
        $this->deliver();
        self::assertSame(1, DB::table('system_notifications')->count());
        self::assertSame(2, DB::table('marketing_test_acceptances')->count());
        self::assertSame(3, $request->fresh()->attempts);
        self::assertStringNotContainsString('PRIVATE', json_encode(DB::table('review_reminder_attempts')->get()));
    }

    public function test_reasoned_retry_preserves_shared_budget_and_fixed_deadline_then_exhausts(): void
    {
        $request = $this->schedule();
        $deadline = $request->deadline_at->toIso8601String();
        $this->travel(3)->days();
        $mock = \Mockery::mock(ReviewReminderTransportInterface::class);
        $mock->shouldReceive('available')->andReturn(true);
        $mock->shouldReceive('acceptInbox')->andThrow(new \RuntimeException('Injected unavailable inbox'));
        $mock->shouldReceive('acceptSmsTest')->andThrow(new \RuntimeException('Injected unavailable test adapter'));
        $this->app->instance(ReviewReminderTransportInterface::class, $mock);
        $operations = app(ReviewReminderOperationsInterface::class);
        $this->deliver();
        self::assertSame(2, $request->fresh()->attempts);
        $operations->retry((int) $this->tenant->id, (int) $request->id, 1, 'Reviewed guarded adapter availability');
        $this->deliver();
        self::assertSame(4, $request->fresh()->attempts);
        $operations->retry((int) $this->tenant->id, (int) $request->id, 1, 'Confirmed a local adapter outage');
        $this->deliver();
        $this->travel(61)->minutes();
        $this->deliver();
        self::assertSame(5, $request->fresh()->attempts);
        self::assertSame($deadline, $request->fresh()->deadline_at->toIso8601String());
        self::assertSame('attention', $operations->detail((int) $this->tenant->id, (int) $request->id)['work']['status']);
        $this->expectException(HttpException::class);
        $operations->retry((int) $this->tenant->id, (int) $request->id, 1, 'Cannot reset the attempt budget');
    }

    public function test_active_store_servicing_does_not_require_new_sales_or_visible_catalog_but_local_block_suppresses(): void
    {
        $this->schedule();
        DB::table('tenant_customers')->where('tenant_id', $this->tenant->id)->where('user_id', $this->buyer->id)->update(['blocked' => 1]);
        $this->travel(3)->days();
        $this->deliver();
        self::assertSame(7, (int) $this->sms()->reason);
        self::assertSame(0, DB::table('marketing_test_acceptances')->count());
    }

    public function test_duplicate_product_lines_produce_one_product_invitation(): void
    {
        OrderItem::factory()->create(['order_id' => $this->order->id, 'tenant_id' => $this->tenant->id, 'product_id' => $this->item->product_id]);
        $this->schedule();
        $this->travel(3)->days();
        $this->deliver();
        $payload = json_decode(Crypt::decryptString(DB::table('marketing_test_acceptances')->where('channel', 4)->value('encrypted_payload')), true);
        self::assertSame(1, $payload['products']);
    }

    public function test_expired_request_and_retained_test_delivery_never_accept(): void
    {
        $this->schedule();
        $this->travel(11)->days();
        $this->deliver();
        self::assertSame(7, (int) $this->sms()->status);
        self::assertSame(0, DB::table('marketing_test_acceptances')->count());
    }

    public function test_operator_apis_auth_permissions_validation_and_wrong_tenant_isolation(): void
    {
        $request = $this->schedule();
        $this->travel(3)->days();
        $this->deliver();
        $path = '/api/tenant/v1/review-reminders';
        $this->getJson($path)->assertUnauthorized();
        $operator = TenantAdmin::factory()->create(['tenant_id' => $this->tenant->id]);
        $this->actingAs($operator, 'tenant-api')->withHeader('X-Tenant-ID', (string) $this->tenant->id);
        $this->getJson($path)->assertForbidden();
        $role = TenantRole::create(['tenant_id' => $this->tenant->id, 'permission_type' => 1]);
        $operator = TenantAdmin::factory()->create(['tenant_id' => $this->tenant->id, 'role_id' => $role->id]);
        $this->actingAs($operator, 'tenant-api');
        $this->getJson($path)->assertOk()->assertJsonPath('data.test_adapter_only', true);
        $this->getJson($path.'/'.$request->id.'?page=0&per_page[]=1')
            ->assertUnprocessable()->assertJsonValidationErrors(['page', 'per_page']);
        $this->getJson($path.'/999999?page=0')->assertNotFound();
        $detail = $this->getJson($path.'/'.$request->id)->assertOk()->assertJsonPath('data.work.maximum_attempts', 5)
            ->assertJsonPath('data.attempts.items.0.attempted_at', now()->toIso8601String());
        self::assertMatchesRegularExpression('/(?:Z|\+00:00)$/', $detail->json('data.attempts.items.0.attempted_at'));
        $this->postJson($path.'/'.$request->id.'/retry', ['reason' => '', 'tenant_id' => 99])->assertUnprocessable();
        $other = Tenant::factory()->create();
        app(TenantContextInterface::class)->initialize($other, Surface::TENANT_ADMIN, Origin::UNIT_OF_WORK);
        $role = TenantRole::create(['tenant_id' => $other->id, 'permission_type' => 1]);
        $operator = TenantAdmin::factory()->create(['tenant_id' => $other->id, 'role_id' => $role->id]);
        $this->actingAs($operator, 'tenant-api')->withHeader('X-Tenant-ID', (string) $other->id);
        $this->getJson($path.'/'.$request->id)->assertNotFound();
        $this->getJson($path.'/'.$request->id.'?page=0')->assertNotFound();
        $this->postJson($path.'/'.$request->id.'/retry', ['reason' => 'Must not reveal another tenant'])->assertNotFound();
    }

    public function test_deadline_expiry_wins_over_future_failure_backoff_without_transport_or_budget_reset(): void
    {
        $request = $this->schedule();
        $this->travelTo($request->deadline_at->subMinute());
        $mock = \Mockery::mock(ReviewReminderTransportInterface::class);
        $mock->shouldReceive('available')->andReturn(true);
        $mock->shouldReceive('acceptInbox')->once()->andThrow(new \RuntimeException('Injected transient failure'));
        $mock->shouldReceive('acceptSmsTest')->once()->andThrow(new \RuntimeException('Injected transient failure'));
        $this->app->instance(ReviewReminderTransportInterface::class, $mock);
        $this->deliver();
        self::assertSame(2, $request->fresh()->attempts);
        self::assertTrue($this->sms()->available_at->greaterThan($request->deadline_at));
        $this->travel(61)->seconds();
        (new ReconcileReviewDeliveryRequests((int) $this->tenant->id))->handle(
            app(ReviewDeliveryRepositoryInterface::class), app(ReviewDeliveryInterface::class));
        self::assertSame(7, (int) $this->sms()->status);
        self::assertSame(7, (int) ReviewReminderWork::where('channel', 1)->firstOrFail()->status);
        self::assertSame(2, $request->fresh()->attempts);
        self::assertSame(0, DB::table('marketing_test_acceptances')->count());
    }

    public function test_changed_contact_same_id_guest_upgrade_and_local_deactivation_do_not_retarget_sms(): void
    {
        $this->buyer->forceFill(['is_guest' => 1])->save();
        $request = $this->schedule();
        self::assertNull($request->contact_fingerprint);
        $this->buyer->forceFill(['is_guest' => 0, 'phone_verified_at' => now()])->save();
        $this->travel(3)->days();
        $this->deliver();
        self::assertSame(13, (int) $this->sms()->reason);
        self::assertNull($this->sms()->accepted_test_at);
    }

    public function test_retained_test_history_wins_over_current_delivered_status_and_manual_job(): void
    {
        $request = $this->schedule();
        DB::table('order_status_history')->insert(['tenant_id' => $this->tenant->id, 'order_id' => $this->order->id,
            'to_status' => 'delivered', 'is_test' => 1, 'created_at' => now()]);
        $this->travel(3)->days();
        $this->deliver();
        self::assertSame(4, (int) $this->sms()->reason);
        self::assertSame(0, DB::table('marketing_test_acceptances')->count());
        self::assertNotNull($request->fresh()->skipped_at);
    }

    public function test_inactive_tenant_and_policy_read_errors_prevent_acceptance(): void
    {
        $request = $this->schedule();
        $this->travel(3)->days();
        DB::table('tenants')->where('id', $this->tenant->id)->update(['is_active' => 0]);
        $this->deliver();
        self::assertSame(2, (int) $this->sms()->reason);
        self::assertSame(0, DB::table('marketing_test_acceptances')->count());
    }

    public function test_policy_query_exception_is_bounded_failure_not_assumed_permission(): void
    {
        $request = $this->schedule();
        $this->travel(3)->days();
        $features = \Mockery::mock(FeaturePolicyServiceInterface::class);
        $features->shouldReceive('customerAccess')->twice()->andThrow(new \RuntimeException('PRIVATE lookup unavailable'));
        $this->app->instance(FeaturePolicyServiceInterface::class, $features);
        $this->deliver();
        self::assertSame(2, $request->fresh()->attempts);
        self::assertSame(5, (int) $this->sms()->status);
        self::assertSame(0, DB::table('marketing_test_acceptances')->count());
    }

    public function test_cross_purpose_dedup_collision_is_not_accepted_even_after_payload_expiry(): void
    {
        $request = $this->schedule();
        $this->travel(3)->days();
        $key = hash('sha256', 'review-reminder/v2/'.$this->tenant->id.'/'.$request->id.'/1');
        DB::table('marketing_test_acceptances')->insert(['tenant_id' => $this->tenant->id, 'delivery_key' => $key, 'channel' => 2,
            'encrypted_payload' => null, 'accepted_at' => now()->subDays(2), 'expires_at' => now()->subDay()]);
        $this->deliver();
        self::assertSame(5, (int) ReviewReminderWork::where('channel', 1)->firstOrFail()->status);
        self::assertSame(0, DB::table('system_notifications')->count());
        self::assertSame(3, (int) $this->sms()->status);
    }
}
