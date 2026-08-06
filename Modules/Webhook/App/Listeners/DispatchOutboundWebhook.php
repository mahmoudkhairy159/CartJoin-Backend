<?php

declare(strict_types=1);

namespace Modules\Webhook\App\Listeners;

use Illuminate\Contracts\Queue\ShouldQueue;
use Modules\Webhook\App\Contracts\WebhookDispatcherServiceInterface;
use Modules\Webhook\App\Support\WebhookEventSerializer;

final class DispatchOutboundWebhook implements ShouldQueue
{
    public bool $afterCommit = true;

    public string $queue = 'default';

    public function __construct(
        private readonly WebhookEventSerializer $serializer,
        private readonly WebhookDispatcherServiceInterface $dispatcher,
    ) {}

    public function handle(object $event): void
    {
        foreach ($this->serializer->serialize($event) as $serialized) {
            $this->dispatcher->dispatch(
                $serialized['event_type'],
                $serialized['data'],
                $serialized['tenant_id'],
                $serialized['event_key'],
                $serialized['occurred_at'],
            );
        }
    }
}
