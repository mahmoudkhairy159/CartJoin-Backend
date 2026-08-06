<?php

declare(strict_types=1);

namespace Modules\Webhook\App\Contracts;

use DateTimeInterface;
use Modules\Webhook\App\Models\TenantWebhookDelivery;

interface WebhookDispatcherServiceInterface
{
    public function dispatch(string $eventType, array $payload, int $tenantId, string $eventKey, ?DateTimeInterface $occurredAt = null): void;

    public function dispatchToWebhook(int $webhookId, string $eventType, array $payload, int $tenantId, string $eventKey, ?DateTimeInterface $occurredAt = null): ?TenantWebhookDelivery;
}
