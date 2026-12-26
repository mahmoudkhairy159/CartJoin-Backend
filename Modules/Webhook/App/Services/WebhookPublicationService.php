<?php

declare(strict_types=1);

namespace Modules\Webhook\App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\Webhook\App\Contracts\TenantWebhookEventRepositoryInterface;
use Modules\Webhook\App\Contracts\TenantWebhookRepositoryInterface;
use Modules\Webhook\App\Contracts\WebhookPublicationInterface;
use Modules\Webhook\App\Jobs\PublishWebhookEventJob;
use Modules\Webhook\App\Support\WebhookEventSerializer;
use Throwable;

final class WebhookPublicationService implements WebhookPublicationInterface
{
    public function __construct(
        private readonly WebhookEventSerializer $serializer,
        private readonly TenantWebhookRepositoryInterface $webhooks,
        private readonly TenantWebhookEventRepositoryInterface $events,
        private readonly WebhookDispatcherService $dispatcher,
    ) {}

    public function publishAfterCommit(object $event): void
    {
        $this->record($event);
        DB::afterCommit(fn () => event($event));
    }

    public function record(object $event): void
    {
        foreach ($this->serializer->serialize($event) as $entry) {
            $tenantId = $entry['tenant_id'];
            if ($tenantId < 1) {
                continue;
            }
            $eventKey = hash('sha256', $entry['event_key']);
            $stored = $this->events->forTenant($tenantId)->firstOrCreate(
                ['event_key' => $eventKey],
                function () use ($entry, $tenantId): array {
                    $destinations = $this->webhooks->activeForEvent($tenantId, $entry['event_type'])
                        ->pluck('destination_generation', 'id')->all();

                    return [
                        'tenant_id' => $tenantId,
                        'event_type' => $entry['event_type'],
                        'occurred_at' => $entry['occurred_at'],
                        'snapshot' => $destinations === [] ? [] : ['data' => $entry['data'], 'destinations' => $destinations],
                        'snapshot_purged_at' => $destinations === [] ? now() : null,
                        'published_at' => $destinations === [] ? now() : null,
                    ];
                },
            );
            if (! $stored->wasRecentlyCreated || $stored->published_at !== null) {
                continue;
            }
            DB::afterCommit(function () use ($tenantId, $stored): void {
                try {
                    PublishWebhookEventJob::dispatch($tenantId, (int) $stored->id);
                } catch (Throwable $error) {
                    Log::warning('Webhook event enqueue failed.', [
                        'tenant_id' => $tenantId, 'event_id' => $stored->id, 'exception' => $error::class,
                    ]);
                }
            });
        }
    }

    public function publishPending(int $tenantId): void
    {
        foreach ($this->events->forTenant($tenantId)->whereNull('published_at')->select('id')->lazyById(100) as $event) {
            try {
                $this->publish($tenantId, (int) $event->id);
            } catch (Throwable $error) {
                Log::warning('Webhook event publication failed.', [
                    'tenant_id' => $tenantId, 'event_id' => $event->id, 'exception' => $error::class,
                ]);
            }
        }
    }

    public function publish(int $tenantId, int $eventId): void
    {
        DB::transaction(function () use ($tenantId, $eventId): void {
            $event = $this->events->forTenant($tenantId)->whereNull('published_at')->lockForUpdate()->find($eventId);
            if ($event === null) {
                return;
            }
            $this->dispatcher->dispatchSnapshot($event);
            $event->update(['published_at' => now(), 'snapshot' => [], 'snapshot_purged_at' => now()]);
        });
    }
}
