<?php

declare(strict_types=1);

namespace Modules\Webhook\App\Jobs;

use App\Jobs\Middleware\InitializeTenancyForJob;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;
use Modules\Webhook\App\Contracts\TenantWebhookDeliveryRepositoryInterface;
use Modules\Webhook\App\Enums\WebhookAttemptTrigger;
use Modules\Webhook\App\Services\WebhookDeliveryService;
use Modules\Webhook\App\Support\WebhookEventCatalog;

final class DeliverWebhookJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public int $timeout = 30;

    public function __construct(
        private readonly int $deliveryId,
        public readonly int $tenantId,
        private readonly int $trigger = WebhookAttemptTrigger::AUTOMATIC->value,
        private readonly ?string $actorType = null,
        private readonly ?int $actorId = null,
        private readonly ?int $replayRequestId = null,
    ) {
        $this->onQueue((string) config('webhook.queue', 'webhooks'));
    }

    public function handle(WebhookDeliveryService $service, TenantWebhookDeliveryRepositoryInterface $deliveries): void
    {
        $endpoint = $deliveries->endpointForJob($this->tenantId, $this->deliveryId);
        if ($endpoint === null) {
            return;
        }

        $endpointLock = Cache::lock("webhook:endpoint:{$this->tenantId}:{$endpoint}", 60);
        if (! $endpointLock->get()) {
            return;
        }
        try {
            for ($slot = 0; $slot < WebhookEventCatalog::TENANT_CONCURRENCY; $slot++) {
                $tenantLock = Cache::lock("webhook:tenant:{$this->tenantId}:{$slot}", 60);
                if (! $tenantLock->get()) {
                    continue;
                }
                try {
                    $service->deliver($this->deliveryId, WebhookAttemptTrigger::from($this->trigger), $this->actorType, $this->actorId, $this->replayRequestId ?? null, $this->tenantId);
                } finally {
                    $tenantLock->release();
                }

                return;
            }
        } finally {
            $endpointLock->release();
        }
    }

    public function middleware(): array
    {
        return [
            new InitializeTenancyForJob($this->tenantId),
            (new WithoutOverlapping('outbound-webhook-delivery:'.$this->deliveryId))->dontRelease()->expireAfter(60),
        ];
    }
}
