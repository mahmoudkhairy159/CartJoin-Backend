<?php

declare(strict_types=1);

namespace Modules\Webhook\App\Services;

use DateTimeImmutable;
use DateTimeInterface;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Webhook\App\Contracts\WebhookDispatcherServiceInterface;
use Modules\Webhook\App\Enums\TenantWebhookDeliveryStatus;
use Modules\Webhook\App\Enums\WebhookAttemptTrigger;
use Modules\Webhook\App\Jobs\DeliverWebhookJob;
use Modules\Webhook\App\Models\TenantWebhook;
use Modules\Webhook\App\Models\TenantWebhookDelivery;
use Modules\Webhook\App\Repositories\TenantWebhookDeliveryRepository;
use Modules\Webhook\App\Repositories\TenantWebhookRepository;
use Modules\Webhook\App\Support\WebhookEventCatalog;

final class WebhookDispatcherService implements WebhookDispatcherServiceInterface
{
    public function __construct(
        private readonly TenantWebhookRepository $webhooks,
        private readonly TenantWebhookDeliveryRepository $deliveries,
    ) {}

    public function dispatch(string $eventType, array $payload, int $tenantId, string $eventKey, ?DateTimeInterface $occurredAt = null): void
    {
        if (! WebhookEventCatalog::isSubscribable($eventType) || $tenantId < 1) {
            return;
        }

        $this->webhooks->activeForEvent($tenantId, $eventType)->each(
            fn (TenantWebhook $webhook) => $this->createDelivery($webhook, $eventType, $payload, $eventKey, $occurredAt),
        );
    }

    public function dispatchToWebhook(int $webhookId, string $eventType, array $payload, int $tenantId, string $eventKey, ?DateTimeInterface $occurredAt = null): ?TenantWebhookDelivery
    {
        $webhook = $this->webhooks->findForTenant($tenantId, $webhookId);

        return $webhook?->isDeliverable()
            ? $this->createDelivery($webhook, $eventType, $payload, $eventKey, $occurredAt)
            : null;
    }

    private function createDelivery(TenantWebhook $webhook, string $eventType, array $data, string $eventKey, ?DateTimeInterface $occurredAt): ?TenantWebhookDelivery
    {
        try {
            return DB::transaction(function () use ($webhook, $eventType, $data, $eventKey, $occurredAt): TenantWebhookDelivery {
                $publicId = (string) Str::uuid();
                $occurredAt ??= new DateTimeImmutable;
                $payload = [
                    'id' => $publicId,
                    'event' => $eventType,
                    'schema_version' => WebhookEventCatalog::SCHEMA_VERSION,
                    'occurred_at' => $occurredAt->format(DateTimeInterface::ATOM),
                    'data' => $data,
                ];
                $payloadBody = json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

                /** @var TenantWebhookDelivery $delivery */
                $delivery = $this->deliveries->create([
                    'public_id' => $publicId,
                    'tenant_id' => (int) $webhook->tenant_id,
                    'tenant_webhook_id' => (int) $webhook->id,
                    'event_key' => hash('sha256', $eventKey),
                    'event_type' => $eventType,
                    'schema_version' => WebhookEventCatalog::SCHEMA_VERSION,
                    'occurred_at' => $occurredAt,
                    'payload' => $data,
                    'payload_body' => $payloadBody,
                    'signature_timestamp' => $occurredAt->getTimestamp(),
                    'status' => TenantWebhookDeliveryStatus::PENDING,
                ]);

                DB::afterCommit(fn () => DeliverWebhookJob::dispatch(
                    (int) $delivery->id,
                    $eventType === 'webhook.test' ? WebhookAttemptTrigger::TEST->value : WebhookAttemptTrigger::AUTOMATIC->value,
                    tenantId: $tenantId,
                )->onQueue('default'));

                return $delivery;
            });
        } catch (UniqueConstraintViolationException) {
            return null;
        }
    }
}
