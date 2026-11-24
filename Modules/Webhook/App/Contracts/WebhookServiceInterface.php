<?php

declare(strict_types=1);

namespace Modules\Webhook\App\Contracts;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Modules\Webhook\App\Models\TenantWebhook;
use Modules\Webhook\App\Models\TenantWebhookDelivery;

interface WebhookServiceInterface
{
    public function listForTenant(int $tenantId, array $filters = [], int $perPage = 15): LengthAwarePaginator;

    public function createForTenant(int $tenantId, array $data): array;

    public function findForTenant(int $tenantId, int|string $id): ?TenantWebhook;

    public function updateForTenant(int $tenantId, int|string $id, array $data): ?TenantWebhook;

    public function deleteForTenant(int $tenantId, int|string $id): bool;

    public function rotateSecretForTenant(int $tenantId, int|string $id, int $overlapHours = 0): ?array;

    public function revokePreviousSecretForTenant(int $tenantId, int|string $id): ?TenantWebhook;

    public function sendTestForTenant(int $tenantId, int|string $id, ?string $event = null): ?TenantWebhookDelivery;

    public function listDeliveriesForTenant(int $tenantId, int $webhookId, array $filters = [], int $perPage = 15): LengthAwarePaginator;

    public function findDeliveryForTenant(int $tenantId, int $webhookId, int|string $id): ?TenantWebhookDelivery;

    public function retryForTenant(int $tenantId, int $webhookId, int|string $id, object $actor, ?string $idempotencyKey = null): ?TenantWebhookDelivery;

    public function listForAdmin(array $filters = [], int $perPage = 15): LengthAwarePaginator;

    public function eventCatalog(): array;

    public function reconcileForTenant(int $tenantId, int $perPage): LengthAwarePaginator;

    public function metricsForTenant(int $tenantId, int $webhookId): array;

    public function metricsForAdmin(?int $tenantId): array;

    public function listDeliveriesForAdmin(array $filters = [], int $perPage = 15): LengthAwarePaginator;

    public function findDeliveryForAdmin(int $webhookId, int|string $id): ?TenantWebhookDelivery;

    public function blockForAdmin(int|string $id, object $actor, string $reason): ?TenantWebhook;

    public function unblockForAdmin(int|string $id): ?TenantWebhook;
}
