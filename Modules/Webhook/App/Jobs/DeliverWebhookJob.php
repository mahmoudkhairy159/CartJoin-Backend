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
use Modules\Webhook\App\Enums\WebhookAttemptTrigger;
use Modules\Webhook\App\Services\WebhookDeliveryService;

final class DeliverWebhookJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public function __construct(
        private readonly int $deliveryId,
        public readonly int $tenantId,
        private readonly int $trigger = WebhookAttemptTrigger::AUTOMATIC->value,
        private readonly ?string $actorType = null,
        private readonly ?int $actorId = null,
    ) {
        $this->onQueue('default');
    }

    public function handle(WebhookDeliveryService $service): void
    {
        $service->deliver($this->deliveryId, WebhookAttemptTrigger::from($this->trigger), $this->actorType, $this->actorId);
    }

    public function middleware(): array
    {
        return [
            new InitializeTenancyForJob($this->tenantId),
            (new WithoutOverlapping('outbound-webhook-delivery:'.$this->deliveryId))->dontRelease()->expireAfter(60),
        ];
    }
}
