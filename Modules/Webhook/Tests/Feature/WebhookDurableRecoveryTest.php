<?php

declare(strict_types=1);

namespace Modules\Webhook\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Modules\Notification\App\Enums\NotificationDeliveryStatus;
use Modules\Notification\App\Jobs\SendNotificationJob;
use Modules\Notification\App\Models\NotificationDelivery;
use Modules\Notification\App\Services\NotificationDeliveryService;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\TenantAdmin\App\Models\TenantRole;
use Modules\User\App\Events\UserRegistered;
use Modules\User\App\Models\User;
use Modules\Webhook\App\Contracts\WebhookRetentionRepositoryInterface;
use Modules\Webhook\App\Enums\TenantWebhookDeliveryStatus;
use Modules\Webhook\App\Enums\WebhookAttemptTrigger;
use Modules\Webhook\App\Http\Resources\Tenant\Webhook\TenantWebhookDeliveryResource;
use Modules\Webhook\App\Http\Resources\Tenant\Webhook\WebhookReconciliationResource;
use Modules\Webhook\App\Jobs\DeliverWebhookJob;
use Modules\Webhook\App\Jobs\PublishWebhookEventJob;
use Modules\Webhook\App\Jobs\RetryFailedWebhookDeliveriesJob;
use Modules\Webhook\App\Models\TenantWebhook;
use Modules\Webhook\App\Models\TenantWebhookDelivery;
use Modules\Webhook\App\Models\TenantWebhookEvent;
use Modules\Webhook\App\Models\TenantWebhookReplayRequest;
use Modules\Webhook\App\Services\SubscriberUrlValidator;
use Modules\Webhook\App\Services\WebhookDispatcherService;
use Modules\Webhook\App\Services\WebhookPublicationService;
use Modules\Webhook\App\Services\WebhookRecoveryService;
use Modules\Webhook\App\Services\WebhookService;
use Modules\Webhook\App\Support\WebhookEventCatalog;
use Modules\Webhook\App\Support\WebhookSignatures;
use Modules\Webhook\Tests\Feature\Concerns\BuildsWebhookFixtures;
use Modules\Webhook\Tests\Feature\Concerns\RunsUntransactedDatabase;
use Modules\Webhook\Tests\Unit\FakeDnsValidator;
use Tests\TestCase;

/**
 * Durable outbound delivery acceptance suite.
 *
 * Every test runs against a real committed database (no outer test
 * transaction) so DB::afterCommit callbacks actually fire — the enqueue path
 * under verification lives entirely inside afterCommit.
 *
 * Queue-transport failure is simulated at its boundary by registering a queue
 * connection whose push throws, never by faking final delivery statuses.
 */
final class WebhookDurableRecoveryTest extends TestCase
{
    use BuildsWebhookFixtures;
    use RefreshDatabase;
    use RunsUntransactedDatabase {
        RunsUntransactedDatabase::refreshDatabase insteadof RefreshDatabase;
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->app->instance(SubscriberUrlValidator::class, new FakeDnsValidator(['93.184.216.34']));
    }

    protected function tearDown(): void
    {
        $this->cleanWebhookTables();
        Config::set('queue.default', 'sync');
        parent::tearDown();
    }

    public function test_committed_webhook_fixtures_never_share_the_transactional_suite_database(): void
    {
        self::assertSame(0, DB::connection()->transactionLevel());
        self::assertNotContains(DB::connection()->getPdo(), RefreshDatabaseState::$inMemoryConnections);
    }

    public function test_initial_dispatch_executes_after_commit_with_tenant_and_automatic_trigger(): void
    {
        Http::fake(['*' => Http::response('ok', 200)]);
        $tenant = $this->webhookTenant();
        $webhook = $this->webhookFor($tenant);

        $this->dispatcher()->dispatch('order.placed', ['order_id' => 42], (int) $tenant->getKey(), 'order:1');

        $delivery = TenantWebhookDelivery::query()->sole();
        $this->assertSame(TenantWebhookDeliveryStatus::DELIVERED, $delivery->status);
        $this->assertSame((int) $tenant->getKey(), (int) $delivery->tenant_id);
        $this->assertNull($delivery->next_retry_at);

        $attempt = $delivery->attempts()->sole();
        $this->assertSame(WebhookAttemptTrigger::AUTOMATIC, $attempt->trigger);
        $this->assertSame(1, (int) $delivery->attempt_count);
        $this->assertSame(200, $attempt->http_status_code);
        Http::assertSentCount(1);
    }

    public function test_changed_destination_cancels_queued_delivery_without_sending(): void
    {
        Http::fake();
        $tenant = $this->webhookTenant();
        $webhook = $this->webhookFor($tenant);
        $delivery = $this->deliveryFor($webhook);
        $webhook->update([
            'url' => 'https://new-receiver.example.test/hook',
            'destination_generation' => $webhook->destination_generation + 1,
        ]);

        DeliverWebhookJob::dispatch((int) $delivery->id, (int) $tenant->getKey());

        self::assertSame(TenantWebhookDeliveryStatus::CANCELLED, $delivery->refresh()->status);
        self::assertSame('destination_changed', $delivery->cancellation_reason);
        self::assertSame(0, $delivery->attempts()->count());
        Http::assertNothingSent();
    }

    public function test_auto_disable_records_one_bilingual_shared_inbox_notice_for_eligible_staff(): void
    {
        Http::fake();
        Bus::fake([SendNotificationJob::class]);
        $tenant = $this->webhookTenant();
        $otherTenant = $this->webhookTenant();
        $role = TenantRole::query()->create(['tenant_id' => $tenant->id,
            'permission_type' => TenantRole::PERMISSION_TYPE_CUSTOM, 'permissions' => ['webhooks.show']]);
        $owner = TenantAdmin::factory()->forTenant($tenant->id)->owner()->create(['role_id' => $role->id]);
        $revocable = TenantAdmin::factory()->forTenant($tenant->id)->create(['role_id' => $role->id]);
        $unprivileged = TenantAdmin::factory()->forTenant($tenant->id)->create();
        $otherOwner = TenantAdmin::factory()->forTenant($otherTenant->id)->owner()->create();
        $failures = ['failure_started_at' => now()->subDays(4), 'last_triggered_at' => now()->subHour(),
            'consecutive_failures' => 2];
        $webhook = $this->webhookFor($tenant, $failures);
        $otherWebhook = $this->webhookFor($otherTenant, $failures);

        RetryFailedWebhookDeliveriesJob::dispatchSync($tenant->id);
        RetryFailedWebhookDeliveriesJob::dispatchSync($tenant->id);

        $this->assertNotNull($webhook->refresh()->disabled_at);
        $this->assertNull($otherWebhook->refresh()->disabled_at);
        $deliveries = NotificationDelivery::query()->where('tenant_id', $tenant->id)->get()->keyBy('recipient_id');
        $this->assertCount(2, $deliveries);
        $revocable->update(['role_id' => null]);
        $deliveryService = app(NotificationDeliveryService::class);
        $deliveryService->deliver($deliveries[$revocable->id]->id);
        $this->assertSame(NotificationDeliveryStatus::SUPPRESSED, $deliveries[$revocable->id]->refresh()->status);
        $deliveryService->deliver($deliveries[$owner->id]->id);
        $this->actingAs($owner, 'tenant-api')->getJson('/api/tenant/v1/notifications', ['Accept-Language' => 'ar'])
            ->assertOk()->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.title', trans('notification::commerce.webhook_disabled.title', [], 'ar'))
            ->assertJsonPath('data.items.0.action_url', '/webhooks/'.$webhook->id)
            ->assertDontSee($webhook->url, false);
        $this->actingAs($unprivileged, 'tenant-api')->getJson('/api/tenant/v1/notifications')
            ->assertOk()->assertJsonCount(0, 'data.items');
        $this->actingAs($otherOwner, 'tenant-api')->getJson('/api/tenant/v1/notifications')
            ->assertOk()->assertJsonCount(0, 'data.items');
        Http::assertNothingSent();
    }

    public function test_test_delivery_dispatches_with_test_trigger(): void
    {
        Http::fake(['*' => Http::response('ok', 200)]);
        $tenant = $this->webhookTenant();
        $webhook = $this->webhookFor($tenant);

        $delivery = $this->dispatcher()->dispatchToWebhook(
            (int) $webhook->id,
            'webhook.test',
            ['message' => 'Webhook test delivery.'],
            (int) $tenant->getKey(),
            'test:abc',
        );

        $this->assertNotNull($delivery);
        $delivery = $delivery->refresh();
        $attempt = $delivery->attempts()->sole();
        $this->assertSame(WebhookAttemptTrigger::TEST, $attempt->trigger);
        $this->assertSame(0, (int) $delivery->manual_replay_count);
        $this->assertSame(0, (int) $delivery->attempt_count);
        $this->assertSame('webhook.test', $delivery->event_type);
        Http::assertSentCount(1);
    }

    public function test_pushed_job_carries_stored_delivery_tenant_and_trigger(): void
    {
        Bus::fake();
        $tenant = $this->webhookTenant();
        $webhook = $this->webhookFor($tenant);

        $this->dispatcher()->dispatch('order.placed', ['order_id' => 42], (int) $tenant->getKey(), 'order:1');

        $delivery = TenantWebhookDelivery::query()->sole();
        Bus::assertDispatched(DeliverWebhookJob::class, function (DeliverWebhookJob $job) use ($delivery): bool {
            $tenantId = (new \ReflectionProperty($job, 'tenantId'))->getValue($job);
            $trigger = (new \ReflectionProperty($job, 'trigger'))->getValue($job);
            $deliveryId = (new \ReflectionProperty($job, 'deliveryId'))->getValue($job);

            return $tenantId === (int) $delivery->tenant_id
                && $trigger === WebhookAttemptTrigger::AUTOMATIC->value
                && $deliveryId === (int) $delivery->id;
        });
    }

    public function test_duplicate_logical_event_publication_is_idempotent(): void
    {
        Http::fake(['*' => Http::response('ok', 200)]);
        $tenant = $this->webhookTenant();
        $this->webhookFor($tenant);

        $this->dispatcher()->dispatch('order.placed', ['order_id' => 42], (int) $tenant->getKey(), 'order:1');
        $this->assertSame(1, TenantWebhookDelivery::query()->count(), 'first publication must create exactly one delivery');

        $this->dispatcher()->dispatch('order.placed', ['order_id' => 42], (int) $tenant->getKey(), 'order:1');

        $this->assertSame(1, TenantWebhookDelivery::query()->count());
        Http::assertSentCount(1);
    }

    public function test_failed_attempt_schedules_jittered_retry_and_records_failure(): void
    {
        Http::fake(['*' => Http::response('server-error', 500)]);
        $tenant = $this->webhookTenant();
        $webhook = $this->webhookFor($tenant);

        $this->dispatcher()->dispatch('order.placed', ['order_id' => 42], (int) $tenant->getKey(), 'order:1');

        $delivery = TenantWebhookDelivery::query()->sole()->refresh();
        $this->assertSame(TenantWebhookDeliveryStatus::FAILED, $delivery->status);
        $this->assertSame(1, (int) $delivery->attempt_count);
        $this->assertSame(500, $delivery->http_status_code);
        $this->assertNotNull($delivery->next_retry_at);

        $delay = $delivery->next_retry_at->getTimestamp() - time();
        $this->assertGreaterThanOrEqual(54, $delay);
        $this->assertLessThanOrEqual(66, $delay);

        $attempt = $delivery->attempts()->sole();
        $this->assertSame(1, $attempt->attempt_number);
        $this->assertSame(500, $attempt->http_status_code);
        $this->assertNotNull($attempt->completed_at);

        $webhook = $webhook->refresh();
        $this->assertSame(1, (int) $webhook->consecutive_failures);
        $this->assertNotNull($webhook->failure_started_at);
    }

    public function test_blocked_or_disabled_subscription_is_rechecked_before_network(): void
    {
        Http::fake(['*' => Http::response('ok', 200)]);
        $tenant = $this->webhookTenant();
        $webhook = $this->webhookFor($tenant);
        $blockedDelivery = $this->deliveryFor($webhook, ['event_key' => hash('sha256', 'order:blocked')]);
        $disabledDelivery = $this->deliveryFor($webhook, ['event_key' => hash('sha256', 'order:disabled')]);

        $webhook->update(['blocked_at' => now(), 'is_active' => 0, 'disabled_at' => now()]);

        DeliverWebhookJob::dispatch(deliveryId: (int) $blockedDelivery->id, tenantId: (int) $tenant->getKey());
        DeliverWebhookJob::dispatch(deliveryId: (int) $disabledDelivery->id, tenantId: (int) $tenant->getKey());

        Http::assertNothingSent();

        $blockedDelivery = $blockedDelivery->refresh();
        $disabledDelivery = $disabledDelivery->refresh();
        $this->assertSame(TenantWebhookDeliveryStatus::CANCELLED, $blockedDelivery->status);
        $this->assertSame(TenantWebhookDeliveryStatus::CANCELLED, $disabledDelivery->status);
        $this->assertSame(0, $blockedDelivery->attempts()->count());
        $this->assertSame(0, $disabledDelivery->attempts()->count());
        $this->assertNull($blockedDelivery->next_retry_at);
        $this->assertNull($disabledDelivery->next_retry_at);
    }

    public function test_due_retry_enqueue_failure_does_not_consume_an_attempt(): void
    {
        $tenant = $this->webhookTenant();
        $webhook = $this->webhookFor($tenant);
        $delivery = $this->deliveryFor($webhook, [
            'status' => TenantWebhookDeliveryStatus::FAILED,
            'attempt_count' => 1,
            'next_retry_at' => now()->subSeconds(30),
        ]);
        $this->attemptFor($delivery, 1, ['completed_at' => now()->subSeconds(35), 'http_status_code' => 500]);

        Config::set('queue.connections.throwing', ['driver' => 'throwing']);
        Queue::extend('throwing', fn () => new class
        {
            public function connect(array $config): ThrowingQueueConnection
            {
                return new ThrowingQueueConnection;
            }
        });
        Config::set('queue.default', 'throwing');

        $this->recovery()->dispatchDueDeliveries((int) $tenant->getKey());

        $delivery = $delivery->refresh();
        $this->assertSame(1, (int) $delivery->attempt_count, 'a lost enqueue must not consume a network attempt');
        $this->assertSame(1, $delivery->attempts()->count(), 'no phantom attempt row may appear');
        $this->assertNotNull($delivery->next_retry_at, 'row must stay due for the next sweep');
        $this->assertSame(TenantWebhookDeliveryStatus::PENDING, $delivery->status);

        Config::set('queue.default', 'sync');
        Http::fake(['*' => Http::response('ok', 200)]);
        $this->recovery()->dispatchDueDeliveries((int) $tenant->getKey());

        $delivery = $delivery->refresh();
        $this->assertSame(TenantWebhookDeliveryStatus::DELIVERED, $delivery->status);
        $this->assertSame(2, (int) $delivery->attempt_count);
        $this->assertSame(2, $delivery->attempts()->count());
        Http::assertSentCount(1);
    }

    public function test_lost_initial_enqueue_is_recovered_by_sweeper_without_network_attempt(): void
    {
        $tenant = $this->webhookTenant();
        $webhook = $this->webhookFor($tenant);

        Config::set('queue.connections.throwing', ['driver' => 'throwing']);
        Queue::extend('throwing', fn () => new class
        {
            public function connect(array $config): ThrowingQueueConnection
            {
                return new ThrowingQueueConnection;
            }
        });
        Config::set('queue.default', 'throwing');
        Http::fake(['*' => Http::response('ok', 200)]);

        $this->dispatcher()->dispatch('order.placed', ['order_id' => 42], (int) $tenant->getKey(), 'order:1');

        $delivery = TenantWebhookDelivery::query()->sole()->refresh();
        $this->assertSame(TenantWebhookDeliveryStatus::PENDING, $delivery->status);
        $this->assertSame(0, (int) $delivery->attempt_count);
        $this->assertSame(0, $delivery->attempts()->count());
        $this->assertNotNull($delivery->next_retry_at, 'initial row must be durably due');
        Http::assertNothingSent();

        Config::set('queue.default', 'sync');
        (new RetryFailedWebhookDeliveriesJob((int) $tenant->getKey()))->handle($this->recovery(), app(WebhookPublicationService::class));

        $delivery = $delivery->refresh();
        $this->assertSame(TenantWebhookDeliveryStatus::DELIVERED, $delivery->status);
        $this->assertSame(1, (int) $delivery->attempt_count);
        $this->assertSame(1, $delivery->attempts()->count());
        Http::assertSentCount(1);
    }

    public function test_abandoned_worker_lease_is_repaired_and_recovered_within_six_attempts(): void
    {
        Http::fake(['*' => Http::response('ok', 200)]);
        $tenant = $this->webhookTenant();
        $webhook = $this->webhookFor($tenant);
        $delivery = $this->deliveryFor($webhook, [
            'attempt_count' => 5,
            'first_attempted_at' => now()->subHours(3),
        ]);
        foreach (range(1, 4) as $number) {
            $this->attemptFor($delivery, $number, ['started_at' => now()->subHours(3)->addMinutes($number * 30), 'completed_at' => now()->subHours(2), 'http_status_code' => 500]);
        }
        $this->attemptFor($delivery, 5, ['started_at' => now()->subMinutes(20)]);

        (new RetryFailedWebhookDeliveriesJob((int) $tenant->getKey()))->handle($this->recovery(), app(WebhookPublicationService::class));

        $delivery = $delivery->refresh();
        $this->assertSame(TenantWebhookDeliveryStatus::DELIVERED, $delivery->status, 'recovery must re-drive the interrupted attempt');
        $this->assertSame(6, (int) $delivery->attempt_count);
        $this->assertSame(6, $delivery->attempts()->count());
        $this->assertSame(6, $delivery->attempts()->max('attempt_number'));

        $repaired = $delivery->attempts()->where('attempt_number', 5)->first();
        $this->assertNotNull($repaired->completed_at);
        $this->assertStringContainsString('Abandoned', (string) $repaired->error);
    }

    public function test_abandoned_sixth_attempt_exhausts_without_new_dispatch(): void
    {
        Bus::fake();
        $tenant = $this->webhookTenant();
        $webhook = $this->webhookFor($tenant);
        $delivery = $this->deliveryFor($webhook, [
            'attempt_count' => WebhookEventCatalog::MAX_AUTOMATIC_ATTEMPTS,
            'first_attempted_at' => now()->subHours(6),
        ]);
        foreach (range(1, 5) as $number) {
            $this->attemptFor($delivery, $number, ['started_at' => now()->subHours(6)->addMinutes($number * 60), 'completed_at' => now()->subHours(1), 'http_status_code' => 500]);
        }
        $this->attemptFor($delivery, 6, ['started_at' => now()->subMinutes(30)]);

        $this->recovery()->recover((int) $tenant->getKey());

        $delivery = $delivery->refresh();
        $this->assertSame(TenantWebhookDeliveryStatus::EXHAUSTED, $delivery->status, 'bounded exhaustion replaces a seventh attempt');
        $this->assertNotNull($delivery->exhausted_at);
        $this->assertNull($delivery->next_retry_at);
        $this->assertSame(6, $delivery->attempts()->count());
        Bus::assertNothingDispatched();

        $this->recovery()->recover((int) $tenant->getKey());
        Bus::assertNothingDispatched();
        $this->assertSame(TenantWebhookDeliveryStatus::EXHAUSTED, $delivery->refresh()->status);
    }

    public function test_active_in_flight_lease_is_respected_by_sweeper(): void
    {
        Bus::fake();
        $tenant = $this->webhookTenant();
        $webhook = $this->webhookFor($tenant);
        $delivery = $this->deliveryFor($webhook, [
            'status' => TenantWebhookDeliveryStatus::FAILED,
            'attempt_count' => 1,
            'next_retry_at' => now()->subSeconds(30),
        ]);
        $this->attemptFor($delivery, 1, ['completed_at' => now()->subSeconds(35), 'http_status_code' => 500]);
        $this->attemptFor($delivery, 2, ['started_at' => now()->subSeconds(60)]);
        $dueAt = $delivery->next_retry_at;

        $this->recovery()->recover((int) $tenant->getKey());

        Bus::assertNothingDispatched();
        $delivery = $delivery->refresh();
        $this->assertSame(TenantWebhookDeliveryStatus::FAILED, $delivery->status);
        $this->assertSame(1, (int) $delivery->attempt_count);
        $this->assertSame($dueAt?->getTimestamp(), $delivery->next_retry_at?->getTimestamp());
        $this->assertNull($delivery->attempts()->where('attempt_number', 2)->first()->completed_at);
    }

    public function test_recovered_retries_keep_public_id_payload_bytes_and_signature_timestamp(): void
    {
        Http::fake(['*' => Http::sequence()
            ->push('server-error', 500)
            ->push('ok', 200)
            ->push('ok', 200)]);
        $tenant = $this->webhookTenant();
        $webhook = $this->webhookFor($tenant);
        $this->dispatcher()->dispatch('order.placed', ['order_id' => 42], (int) $tenant->getKey(), 'order:1');

        $delivery = TenantWebhookDelivery::query()->sole()->refresh();
        $identity = [(string) $delivery->public_id, (string) $delivery->payload_body, (int) $delivery->signature_timestamp];

        $delivery->update(['next_retry_at' => now()->subSeconds(1)]);
        $this->recovery()->dispatchDueDeliveries((int) $tenant->getKey());

        $delivery->refresh();
        $this->assertSame(TenantWebhookDeliveryStatus::DELIVERED, $delivery->status);
        $this->assertSame($identity, [(string) $delivery->public_id, (string) $delivery->payload_body, (int) $delivery->signature_timestamp]);

        DeliverWebhookJob::dispatch(
            deliveryId: (int) $delivery->id,
            tenantId: (int) $delivery->tenant_id,
            trigger: WebhookAttemptTrigger::MANUAL->value,
            actorType: 'tenant',
            actorId: (int) $tenant->getKey(),
        );

        $delivery->refresh();
        $this->assertSame(1, (int) $delivery->manual_replay_count);
        $this->assertSame(2, (int) $delivery->attempt_count);
        $this->assertSame($identity, [(string) $delivery->public_id, (string) $delivery->payload_body, (int) $delivery->signature_timestamp]);
        Http::assertSentCount(3);
    }

    public function test_foreign_tenant_delivery_is_404_invisible_and_not_recovered_cross_tenant(): void
    {
        Http::fake(['*' => Http::response('ok', 200)]);
        $tenant = $this->webhookTenant();
        $otherTenant = $this->webhookTenant();
        $webhook = $this->webhookFor($tenant);
        $delivery = $this->deliveryFor($webhook, [
            'status' => TenantWebhookDeliveryStatus::FAILED,
            'attempt_count' => 1,
            'next_retry_at' => now()->subSeconds(30),
        ]);
        $this->attemptFor($delivery, 1, ['completed_at' => now()->subSeconds(35), 'http_status_code' => 500]);

        $service = app(WebhookService::class);
        $this->assertNull($service->findDeliveryForTenant((int) $otherTenant->getKey(), (int) $webhook->id, (string) $delivery->public_id));

        $this->recovery()->recover((int) $otherTenant->getKey());
        $delivery = $delivery->refresh();
        $this->assertSame(TenantWebhookDeliveryStatus::FAILED, $delivery->status);
        $this->assertSame(1, $delivery->attempts()->count());
        $this->assertNotNull($delivery->next_retry_at);

        $this->recovery()->recover((int) $tenant->getKey());
        $this->assertSame(TenantWebhookDeliveryStatus::DELIVERED, $delivery->refresh()->status);
    }

    public function test_event_dispatch_scopes_strictly_to_owning_tenant(): void
    {
        Http::fake(['*' => Http::response('ok', 200)]);
        $tenant = $this->webhookTenant();
        $otherTenant = $this->webhookTenant();
        $this->webhookFor($tenant);

        $this->dispatcher()->dispatch('order.placed', ['order_id' => 42], (int) $otherTenant->getKey(), 'order:other');
        $this->assertSame(0, TenantWebhookDelivery::query()->count(), 'a tenant without subscribers must not gain deliveries');

        $this->dispatcher()->dispatch('order.placed', ['order_id' => 42], (int) $tenant->getKey(), 'order:1');
        $delivery = TenantWebhookDelivery::query()->sole();
        $this->assertSame((int) $tenant->getKey(), (int) $delivery->tenant_id);
        $this->assertSame(hash('sha256', 'order:1'), (string) $delivery->event_key);
    }

    public function test_outbox_rolls_back_and_preserves_committed_payload_and_destinations(): void
    {
        Bus::fake([PublishWebhookEventJob::class]);
        Http::fake(['*' => Http::response('ok', 200)]);
        $tenant = $this->webhookTenant();
        $endpoint = $this->webhookFor($tenant, ['events' => ['user.registered']]);
        $user = (new User)->forceFill(['id' => 42, 'tenant_id' => $tenant->id, 'name' => 'Original']);
        $publication = app(WebhookPublicationService::class);

        DB::beginTransaction();
        try {
            $publication->record(new UserRegistered($user));
            self::assertSame(1, TenantWebhookEvent::query()->count());
        } finally {
            DB::rollBack();
        }
        self::assertSame(0, TenantWebhookEvent::query()->count());
        Bus::assertNotDispatched(PublishWebhookEventJob::class);

        DB::transaction(fn () => $publication->record(new UserRegistered($user)));
        $user->name = 'Updated';
        $this->webhookFor($tenant, ['events' => ['user.registered']]);
        $publication->publishPending((int) $tenant->id);
        $publication->publishPending((int) $tenant->id);

        $delivery = TenantWebhookDelivery::query()->sole();
        self::assertSame((int) $endpoint->id, (int) $delivery->tenant_webhook_id);
        self::assertSame('Original', $delivery->payload['name']);
        Http::assertSentCount(1);
    }

    public function test_replay_is_deduplicated_and_recovered_without_overwriting_automatic_retry(): void
    {
        Bus::fake([DeliverWebhookJob::class]);
        Http::fake(['*' => Http::response('failed replay', 503)]);
        $tenant = $this->webhookTenant();
        $webhook = $this->webhookFor($tenant);
        $delivery = $this->deliveryFor($webhook, [
            'status' => TenantWebhookDeliveryStatus::FAILED,
            'attempt_count' => 1,
            'next_retry_at' => now()->addHour(),
        ]);
        $automaticRetryAt = $delivery->next_retry_at->getTimestamp();
        $actor = (new TenantAdmin)->forceFill(['id' => 41]);
        $service = app(WebhookService::class);

        $first = $service->retryForTenant((int) $tenant->id, (int) $webhook->id, $delivery->public_id, $actor, 'same-request');
        $repeated = $service->retryForTenant((int) $tenant->id, (int) $webhook->id, $delivery->public_id, $actor, 'same-request');
        self::assertSame($first->latestReplayRequest->public_id, $repeated->latestReplayRequest->public_id);
        Bus::assertDispatchedTimes(DeliverWebhookJob::class);

        // An accepted queue handoff is lost; the durable command is still due after the lease.
        $request = TenantWebhookReplayRequest::query()->sole();
        $request->update(['next_dispatch_at' => now()->subSecond()]);
        Bus::fake()->except([DeliverWebhookJob::class]);
        $this->recovery()->recover((int) $tenant->id);

        self::assertSame(TenantWebhookDeliveryStatus::FAILED, $request->refresh()->status);
        self::assertSame(TenantWebhookDeliveryStatus::FAILED, $delivery->refresh()->status);
        self::assertSame($automaticRetryAt, $delivery->next_retry_at->getTimestamp());
        self::assertSame(1, (int) $delivery->attempt_count);
        self::assertSame(WebhookAttemptTrigger::MANUAL, $delivery->attempts()->sole()->trigger);
        Http::assertSentCount(1);
    }

    public function test_auto_disable_requires_repeated_recent_failures(): void
    {
        $tenant = $this->webhookTenant();
        $recentFailure = ['failure_started_at' => now()->subDays(4), 'last_triggered_at' => now()->subHour()];
        $eligible = $this->webhookFor($tenant, $recentFailure + ['consecutive_failures' => 2]);
        $singleFailure = $this->webhookFor($tenant, $recentFailure + ['consecutive_failures' => 1]);
        $quiet = $this->webhookFor($tenant, [
            'failure_started_at' => now()->subDays(4),
            'last_triggered_at' => now()->subDays(2),
            'consecutive_failures' => 3,
        ]);
        $job = new RetryFailedWebhookDeliveriesJob((int) $tenant->id);
        $publication = app(WebhookPublicationService::class);
        $job->handle($this->recovery(), $publication);
        $job->handle($this->recovery(), $publication);

        $eligible->refresh();
        self::assertSame(0, $eligible->is_active);
        self::assertSame(2, $eligible->destination_generation);
        self::assertNotNull($eligible->disabled_at);
        self::assertSame(1, $singleFailure->refresh()->is_active);
        self::assertSame(1, $quiet->refresh()->is_active);
    }

    public function test_retry_signatures_refresh_and_rotation_overlap_is_revocable(): void
    {
        Http::fake(['*' => Http::sequence()
            ->push('sensitive receiver content', 503, ['Retry-After' => '7200'])
            ->push('accepted', 200)]);
        $tenantId = (int) ($tenant = $this->webhookTenant())->id;
        $webhook = $this->webhookFor($tenant);
        $previous = $webhook->secret;
        $this->freezeSecond();
        $this->dispatcher()->dispatch('order.placed', ['order_id' => 42], $tenantId, 'order:signing');
        $delivery = TenantWebhookDelivery::query()->sole();
        self::assertSame(3600, (int) now()->diffInSeconds($delivery->next_retry_at));
        self::assertNull($delivery->attempts()->sole()->response_body);

        $service = app(WebhookService::class);
        $rotation = $service->rotateSecretForTenant($tenantId, (int) $webhook->id, 24);
        $current = $rotation['secret'];
        self::assertNotSame($previous, $current);
        self::assertNotSame($previous, $rotation['webhook']->getRawOriginal('previous_secret'));
        self::assertArrayNotHasKey('previous_secret', $rotation['webhook']->toArray());

        $this->travel(3601)->seconds();
        $this->recovery()->dispatchDueDeliveries($tenantId);
        $requests = Http::recorded()->pluck(0);
        $first = $requests[0];
        $second = $requests[1];
        $signedAt = $second->header('X-Webhook-Signed-At')[0];
        self::assertNotSame($first->header('X-Webhook-Signed-At')[0], $signedAt);
        self::assertSame($first->body(), $second->body());
        self::assertSame($first->header('X-Webhook-Delivery-ID'), $second->header('X-Webhook-Delivery-ID'));
        self::assertSame($first->header('X-Webhook-Signature'), $second->header('X-Webhook-Signature'));
        self::assertSame(
            '2='.hash_hmac('sha256', "v2.2.{$signedAt}.".$second->body(), $current)
            .',1='.hash_hmac('sha256', "v2.1.{$signedAt}.".$second->body(), $previous),
            $second->header('X-Webhook-Signature-V2')[0],
        );
        self::assertSame(2, $delivery->attempts()->latest('id')->first()->signing_key_version);

        $expires = $rotation['webhook']->previous_secret_expires_at;
        $expired = WebhookSignatures::headers($rotation['webhook'], $delivery, $expires);
        self::assertStringNotContainsString(',1=', $expired['X-Webhook-Signature-V2']);

        $revoked = $service->revokePreviousSecretForTenant($tenantId, (int) $webhook->id);
        $headers = WebhookSignatures::headers($revoked, $delivery, now());
        self::assertNull($revoked->previous_secret);
        self::assertStringNotContainsString(',1=', $headers['X-Webhook-Signature-V2']);
        self::assertSame(hash_hmac('sha256', $delivery->signature_timestamp.'.'.$delivery->payload_body, $current), $headers['X-Webhook-Signature']);
    }

    public function test_retention_clears_sensitive_data_without_pruning_live_work(): void
    {
        $tenantId = (int) ($tenant = $this->webhookTenant())->id;
        $webhook = $this->webhookFor($tenant);
        $expired = $this->deliveryFor($webhook, ['status' => TenantWebhookDeliveryStatus::DELIVERED]);
        $expired->forceFill(['created_at' => now()->subDays(31), 'response_body' => 'receiver-secret'])->save();
        $attempt = $this->attemptFor($expired, 1, [
            'completed_at' => now()->subDays(8), 'response_body' => 'receiver-secret', 'response_size' => 15,
        ]);
        $old = $this->deliveryFor($webhook, ['status' => TenantWebhookDeliveryStatus::EXHAUSTED, 'event_key' => hash('sha256', 'old')]);
        $old->forceFill(['created_at' => now()->subDays(91)])->save();
        $live = $this->deliveryFor($webhook, ['event_key' => hash('sha256', 'live'), 'next_retry_at' => now()->addMinute()]);
        $live->forceFill(['created_at' => now()->subDays(91)])->save();

        app(WebhookRetentionRepositoryInterface::class)->prune($tenantId);

        self::assertNull($expired->refresh()->payload);
        self::assertNull($expired->response_body);
        self::assertNotNull($expired->payload_purged_at);
        self::assertNull($attempt->refresh()->response_size);
        self::assertNull($attempt->response_body);
        self::assertNull($old->fresh());
        self::assertNotNull($live->refresh()->payload);

        $service = app(WebhookService::class);
        self::assertTrue($service->deleteForTenant($tenantId, (int) $webhook->id));
        self::assertNull($service->findForTenant($tenantId, $webhook->id));
        self::assertNotNull($expired->fresh());
        self::assertNotNull($webhook->refresh()->removed_at);
    }

    public function test_payload_diagnostics_require_permission_and_a_detail_response(): void
    {
        $tenant = $this->webhookTenant();
        $delivery = $this->deliveryFor($this->webhookFor($tenant));
        $request = Request::create('/webhooks');
        $request->setUserResolver(fn () => new class
        {
            public function hasPermission(string $permission): bool
            {
                return $permission === 'webhook-deliveries.diagnostics';
            }
        });

        self::assertArrayNotHasKey('payload', (new TenantWebhookDeliveryResource($delivery))->resolve($request));
        $delivery->load('attempts');
        self::assertSame($delivery->payload, (new TenantWebhookDeliveryResource($delivery))->resolve($request)['payload']);
        $request->setUserResolver(fn () => null);
        self::assertArrayNotHasKey('payload', (new TenantWebhookDeliveryResource($delivery))->resolve($request));
    }

    public function test_metrics_and_catalog_use_tenant_data_and_current_schema(): void
    {
        $tenant = $this->webhookTenant();
        $endpoint = $this->webhookFor($tenant);
        $first = $this->deliveryFor($endpoint, ['status' => TenantWebhookDeliveryStatus::FAILED, 'next_retry_at' => now()->subMinutes(6)]);
        $this->attemptFor($first, 1, ['completed_at' => now(), 'http_status_code' => 503, 'duration_ms' => 100]);
        $this->attemptFor($first, 2, ['completed_at' => now(), 'http_status_code' => 200, 'duration_ms' => 300]);
        $other = $this->deliveryFor($this->webhookFor($this->webhookTenant()));
        $this->attemptFor($other, 1, ['completed_at' => now(), 'http_status_code' => 200, 'duration_ms' => 25]);

        $service = app(WebhookService::class);
        $metrics = $service->metricsForTenant((int) $tenant->id, (int) $endpoint->id);
        self::assertSame(2, $metrics['attempts_24h']);
        self::assertSame(50.0, $metrics['success_rate_24h']);
        self::assertSame(200, $metrics['average_duration_ms_24h']);
        self::assertSame(1, $metrics['overdue']);
        $catalog = $service->eventCatalog();
        self::assertCount(16, $catalog['events']);
        self::assertSame(2, collect($catalog['events'])->firstWhere('name', 'review.published')['schema_version']);
    }

    public function test_signed_synthetic_test_verifies_a_paused_endpoint_without_enabling_it(): void
    {
        Http::fake(['*' => Http::response('', 204)]);
        $tenant = $this->webhookTenant();
        $endpoint = $this->webhookFor($tenant, ['is_active' => 0, 'verification_required' => 1]);
        self::assertFalse($endpoint->canActivate());

        $delivery = $this->dispatcher()->dispatchToWebhook(
            (int) $endpoint->id,
            'webhook.test',
            WebhookEventCatalog::testData('review.published'),
            (int) $tenant->id,
            'verification-test',
        );

        self::assertSame(TenantWebhookDeliveryStatus::DELIVERED, $delivery->fresh()->status);
        $endpoint->refresh();
        self::assertNotNull($endpoint->verified_at);
        self::assertTrue($endpoint->canActivate());
        self::assertFalse((bool) $endpoint->is_active);
        Http::assertSent(function (\Illuminate\Http\Client\Request $request): bool {
            $body = json_decode($request->body(), true, flags: JSON_THROW_ON_ERROR);

            return $request->hasHeader('X-Webhook-Signature-V2')
                && $body['event'] === 'webhook.test'
                && $body['data']['synthetic'] === true
                && $body['data']['sample_event'] === 'review.published'
                && $body['data']['sample_schema_version'] === 2;
        });
    }

    public function test_reconciliation_returns_only_failed_production_deliveries_for_the_tenant(): void
    {
        $tenant = $this->webhookTenant();
        $endpoint = $this->webhookFor($tenant, ['name' => 'Orders']);
        $failed = $this->deliveryFor($endpoint, ['status' => TenantWebhookDeliveryStatus::FAILED]);
        $this->deliveryFor($endpoint, [
            'event_key' => hash('sha256', 'example-test'),
            'event_type' => 'webhook.test',
            'status' => TenantWebhookDeliveryStatus::FAILED,
        ]);
        $this->deliveryFor($this->webhookFor($this->webhookTenant()), [
            'status' => TenantWebhookDeliveryStatus::FAILED,
        ]);

        $page = app(WebhookService::class)->reconcileForTenant((int) $tenant->id, 15);
        self::assertSame(1, $page->total());
        $row = (new WebhookReconciliationResource($page->items()[0]))
            ->toArray(Request::create('/webhooks/reconciliation'));
        self::assertSame($failed->public_id, $row['id']);
        self::assertSame($failed->event_key, $row['event_id']);
        self::assertSame('Orders', $row['endpoint']);
        self::assertTrue($row['retry_eligible']);
        self::assertSame(['order_id' => 42, 'order_ids' => []], (array) $row['references']);
        self::assertArrayNotHasKey('payload', $row);
    }

    private function dispatcher(): WebhookDispatcherService
    {
        return app(WebhookDispatcherService::class);
    }

    private function recovery(): WebhookRecoveryService
    {
        return app(WebhookRecoveryService::class);
    }

    public function test_cancelled_endpoint_update_never_issues_an_unstored_secret(): void
    {
        $tenant = $this->webhookTenant();
        $webhook = $this->webhookFor($tenant);
        TenantWebhook::updating(fn () => false);
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Required record update was rejected.');
        app(WebhookService::class)->rotateSecretForTenant((int) $tenant->id, (int) $webhook->id, 24);
    }

    public function test_cancelled_outbox_insert_is_not_treated_as_an_existing_event(): void
    {
        $tenant = $this->webhookTenant();
        $user = (new User)->forceFill(['id' => 42, 'tenant_id' => $tenant->id, 'name' => 'Customer']);
        TenantWebhookEvent::creating(fn () => false);
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Unable to record the webhook event.');
        app(WebhookPublicationService::class)->record(new UserRegistered($user));
    }
}
