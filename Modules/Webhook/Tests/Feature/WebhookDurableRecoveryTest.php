<?php

declare(strict_types=1);

namespace Modules\Webhook\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Modules\Webhook\App\Enums\TenantWebhookDeliveryStatus;
use Modules\Webhook\App\Enums\WebhookAttemptTrigger;
use Modules\Webhook\App\Jobs\DeliverWebhookJob;
use Modules\Webhook\App\Jobs\RetryFailedWebhookDeliveriesJob;
use Modules\Webhook\App\Models\TenantWebhookDelivery;
use Modules\Webhook\App\Services\SubscriberUrlValidator;
use Modules\Webhook\App\Services\WebhookDispatcherService;
use Modules\Webhook\App\Services\WebhookRecoveryService;
use Modules\Webhook\App\Services\WebhookService;
use Modules\Webhook\App\Support\WebhookEventCatalog;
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
        RunsUntransactedDatabase::beginDatabaseTransaction insteadof RefreshDatabase;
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
        $this->assertSame(1, (int) $delivery->manual_replay_count);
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
        (new RetryFailedWebhookDeliveriesJob((int) $tenant->getKey()))->handle($this->recovery());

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

        (new RetryFailedWebhookDeliveriesJob((int) $tenant->getKey()))->handle($this->recovery());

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

    private function dispatcher(): WebhookDispatcherService
    {
        return app(WebhookDispatcherService::class);
    }

    private function recovery(): WebhookRecoveryService
    {
        return app(WebhookRecoveryService::class);
    }
}
