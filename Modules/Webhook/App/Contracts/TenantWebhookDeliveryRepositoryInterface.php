<?php

declare(strict_types=1);

namespace Modules\Webhook\App\Contracts;

use DateTimeInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Modules\Webhook\App\Models\TenantWebhook;
use Modules\Webhook\App\Models\TenantWebhookDelivery;
use Modules\Webhook\App\Models\TenantWebhookDeliveryAttempt;

interface TenantWebhookDeliveryRepositoryInterface
{
    public function lockForDispatch(int $deliveryId, ?int $tenantId): ?TenantWebhookDelivery;

    public function lockEndpoint(TenantWebhookDelivery $delivery): ?TenantWebhook;

    public function approvedRevision(int $tenantId, int $productId, int $reviewId): ?int;

    public function reserveAttempt(TenantWebhookDelivery $delivery, array $details): TenantWebhookDeliveryAttempt;

    public function nextAttemptNumber(TenantWebhookDelivery $delivery): int;

    public function abandonedAttempts(TenantWebhookDelivery $delivery, DateTimeInterface $boundary): Collection;

    public function transition(TenantWebhookDelivery $delivery, array $attributes): void;

    public function completeAttempt(TenantWebhookDeliveryAttempt $attempt, array $attributes): void;

    public function queueDelivery(array $attributes): TenantWebhookDelivery;

    public function queryForTenant(int $tenantId, int $webhookId, array $filters = []): Builder;

    public function findForTenant(int $tenantId, int $webhookId, int|string $id): ?TenantWebhookDelivery;

    public function queryForAdmin(array $filters = []): Builder;

    public function reconciliationForTenant(int $tenantId): Builder;

    public function metrics(?int $tenantId, ?int $webhookId = null): array;

    public function findForAdmin(int $webhookId, int|string $id): ?TenantWebhookDelivery;

    public function queryDueForDispatch(int $tenantId): Builder;

    public function queryAbandonedLeases(int $tenantId, DateTimeInterface $leaseBoundary): Builder;

    public function findLockedForRecovery(int $tenantId, int $id): ?TenantWebhookDelivery;

    public function hasOpenAttempt(int $tenantId, int $deliveryId): bool;

    public function makeEnqueueFailureDue(int $tenantId, int $id, ?DateTimeInterface $lease): void;

    public function lockCurrentAttemptForCompletion(int $tenantId, int $deliveryId, int $attemptId): ?array;

    public function endpointForJob(int $tenantId, int $id): ?int;
}
