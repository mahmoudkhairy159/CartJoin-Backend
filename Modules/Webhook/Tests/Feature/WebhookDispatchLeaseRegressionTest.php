<?php

declare(strict_types=1);

namespace Modules\Webhook\Tests\Feature;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Enums\Tenancy\Origin;
use App\Enums\Tenancy\Surface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;
use Modules\Tenant\App\Models\Tenant;
use Modules\Webhook\App\Enums\TenantWebhookDeliveryStatus;
use Modules\Webhook\App\Enums\WebhookAttemptTrigger;
use Modules\Webhook\App\Jobs\DeliverWebhookJob;
use Modules\Webhook\App\Models\TenantWebhookDelivery;
use Modules\Webhook\App\Repositories\TenantWebhookDeliveryRepository;
use Modules\Webhook\App\Services\SubscriberUrlValidator;
use Modules\Webhook\App\Services\WebhookDeliveryService;
use Modules\Webhook\App\Services\WebhookDispatcherService;
use Modules\Webhook\App\Services\WebhookRecoveryService;
use Modules\Webhook\App\Support\WebhookEventCatalog;
use Modules\Webhook\Tests\Feature\Concerns\BuildsWebhookFixtures;
use Modules\Webhook\Tests\Feature\Concerns\RunsUntransactedDatabase;
use Modules\Webhook\Tests\Unit\FakeDnsValidator;
use Tests\TestCase;

final class WebhookDispatchLeaseRegressionTest extends TestCase
{
    use BuildsWebhookFixtures;
    use RefreshDatabase;
    use RunsUntransactedDatabase {
        RunsUntransactedDatabase::refreshDatabase insteadof RefreshDatabase;
    }

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        $this->app->instance(SubscriberUrlValidator::class, new FakeDnsValidator(['93.184.216.34']));
    }

    protected function tearDown(): void
    {
        $this->cleanWebhookTables();
        parent::tearDown();
    }

    private function owningTenant(): Tenant
    {
        $tenant = $this->webhookTenant();
        app(TenantContextInterface::class)->initialize($tenant, Surface::TENANT_ADMIN, Origin::UNIT_OF_WORK);

        return $tenant;
    }

    public function test_delivery_history_cannot_include_attempts_owned_by_another_tenant(): void
    {
        $tenant = $this->owningTenant();
        $endpoint = $this->webhookFor($tenant);
        $delivery = $this->deliveryFor($endpoint);
        $own = $this->attemptFor($delivery, 1, ['completed_at' => now()]);
        app(TenantContextInterface::class)->end();
        $other = $this->webhookTenant();
        $this->attemptFor($delivery, 2, ['tenant_id' => $other->id]);

        $history = app(TenantWebhookDeliveryRepository::class)->findForTenant($tenant->id, $endpoint->id, $delivery->id);
        self::assertSame([$own->id], $history->attempts->modelKeys());

        app(TenantContextInterface::class)->initialize($tenant, Surface::TENANT_ADMIN, Origin::UNIT_OF_WORK);
        Http::fake(['*' => Http::response('accepted', 200)]);
        app(WebhookDeliveryService::class)->deliver($delivery->id, tenantId: $tenant->id);
        Http::assertSentCount(1);
        $this->assertDatabaseHas('tenant_webhook_delivery_attempts', [
            'tenant_id' => $tenant->id, 'tenant_webhook_delivery_id' => $delivery->id, 'attempt_number' => 3,
        ]);
    }

    public function test_cancelled_delivery_write_does_not_dispatch_an_unreserved_attempt(): void
    {
        $tenant = $this->owningTenant();
        $delivery = $this->deliveryFor($this->webhookFor($tenant));
        Http::fake();
        TenantWebhookDelivery::saving(
            fn ($candidate): bool => $candidate->id !== $delivery->id
        );
        try {
            app(WebhookDeliveryService::class)->deliver($delivery->id);
            self::fail('A failed reservation must stop delivery.');
        } catch (\RuntimeException $failure) {
            self::assertSame('Could not reserve the webhook delivery.', $failure->getMessage());
        }
        Http::assertNothingSent();
        self::assertSame(0, $delivery->attempts()->count());
        self::assertSame(0, (int) $delivery->fresh()->attempt_count);
    }

    public function test_recovery_lock_requires_the_explicit_owning_tenant_even_without_context(): void
    {
        $tenant = $this->owningTenant();
        $delivery = $this->deliveryFor($this->webhookFor($tenant));
        app(TenantContextInterface::class)->end();
        $repository = app(TenantWebhookDeliveryRepository::class);

        $this->assertNull($repository->findLockedForRecovery((int) $tenant->id + 1000, (int) $delivery->id));
        $this->assertSame((int) $delivery->id, (int) $repository->findLockedForRecovery((int) $tenant->id, (int) $delivery->id)?->id);
    }

    public function test_acknowledged_but_lost_retry_enqueue_remains_recoverable(): void
    {
        Bus::fake([DeliverWebhookJob::class]);
        $tenant = $this->owningTenant();
        $delivery = $this->deliveryFor($this->webhookFor($tenant), [
            'status' => TenantWebhookDeliveryStatus::FAILED,
            'attempt_count' => 1,
            'next_retry_at' => now()->subMinute(),
        ]);
        $this->attemptFor($delivery, 1, ['completed_at' => now()->subMinute(), 'http_status_code' => 503]);
        $recovery = app(WebhookRecoveryService::class);
        $recovery->dispatchDueDeliveries((int) $tenant->id);
        Bus::assertDispatched(DeliverWebhookJob::class, 1);
        self::assertSame(1, (int) $delivery->fresh()->attempt_count);

        // The broker acknowledged the enqueue, but no worker ever reserved
        // an attempt. A later sweep must recover this silent loss as well.
        $this->travel(WebhookEventCatalog::ATTEMPT_LEASE_SECONDS + 1)->seconds();
        $recovery->recover((int) $tenant->id);
        Bus::assertDispatched(DeliverWebhookJob::class, 2);
        self::assertSame(1, (int) $delivery->fresh()->attempt_count);
        self::assertSame(1, $delivery->attempts()->count());
        Http::assertNothingSent();
    }

    public function test_initial_accepted_enqueue_is_not_duplicated_by_an_immediate_sweep(): void
    {
        Bus::fake([DeliverWebhookJob::class]);
        $tenant = $this->owningTenant();
        $this->webhookFor($tenant);
        app(WebhookDispatcherService::class)->dispatch('order.placed', ['order_id' => 42], (int) $tenant->id, 'lease:initial');
        Bus::assertDispatched(DeliverWebhookJob::class, 1);
        app(WebhookRecoveryService::class)->recover((int) $tenant->id);
        Bus::assertDispatched(DeliverWebhookJob::class, 1);
        Http::assertNothingSent();
    }

    public function test_duplicate_worker_cannot_reserve_a_second_live_attempt(): void
    {
        $tenant = $this->owningTenant();
        $delivery = $this->deliveryFor($this->webhookFor($tenant), ['attempt_count' => 1]);
        $this->attemptFor($delivery, 1);
        Http::fake(['*' => Http::response('accepted', 200)]);

        app(WebhookDeliveryService::class)->deliver((int) $delivery->id);

        Http::assertNothingSent();
        self::assertSame(1, $delivery->attempts()->count());
        self::assertSame(1, (int) $delivery->fresh()->attempt_count);
    }

    public function test_abandoned_test_attempt_becomes_failed_without_automatic_redelivery(): void
    {
        Bus::fake([DeliverWebhookJob::class]);
        $tenant = $this->owningTenant();
        $delivery = $this->deliveryFor($this->webhookFor($tenant), ['event_type' => 'webhook.test', 'manual_replay_count' => 1]);
        $attempt = $this->attemptFor($delivery, 1, ['trigger' => WebhookAttemptTrigger::TEST]);
        $this->travel(WebhookEventCatalog::ATTEMPT_LEASE_SECONDS + 1)->seconds();

        app(WebhookRecoveryService::class)->recover((int) $tenant->id);

        self::assertSame(TenantWebhookDeliveryStatus::FAILED, $delivery->fresh()->status);
        self::assertNull($delivery->fresh()->next_retry_at);
        self::assertNotNull($attempt->fresh()->completed_at);
        self::assertStringContainsString('Abandoned', (string) $delivery->fresh()->last_error);
        self::assertSame(0, (int) $delivery->fresh()->attempt_count);
        Bus::assertNotDispatched(DeliverWebhookJob::class);
        Http::assertNothingSent();
    }

    public function test_late_failed_worker_result_cannot_overwrite_a_newer_success(): void
    {
        $tenant = $this->owningTenant();
        $delivery = $this->deliveryFor($this->webhookFor($tenant));
        $sender = app(WebhookDeliveryService::class);
        $requests = 0;
        Http::fake(function () use (&$requests, $sender, $tenant, $delivery) {
            $requests++;
            if ($requests === 1) {
                // A paused worker resumes after its reservation was expired
                // and a replacement worker has completed the same delivery.
                $this->travel(WebhookEventCatalog::ATTEMPT_LEASE_SECONDS + 1)->seconds();
                app(WebhookRecoveryService::class)->repairAbandonedLeases((int) $tenant->id);
                $sender->deliver((int) $delivery->id);

                return Http::response('old worker failure', 503);
            }

            return Http::response('new worker accepted', 200);
        });
        $sender->deliver((int) $delivery->id);
        $delivery->refresh();
        self::assertSame(2, $requests);
        self::assertSame(TenantWebhookDeliveryStatus::DELIVERED, $delivery->status);
        self::assertSame(200, (int) $delivery->http_status_code);
        self::assertNull($delivery->next_retry_at);
        self::assertNull($delivery->last_error);
        self::assertSame(2, (int) $delivery->attempt_count);
        self::assertSame(0, (int) $delivery->webhook->consecutive_failures);
        self::assertStringContainsString('Abandoned', (string) $delivery->attempts()->where('attempt_number', 1)->firstOrFail()->error);
    }
}
