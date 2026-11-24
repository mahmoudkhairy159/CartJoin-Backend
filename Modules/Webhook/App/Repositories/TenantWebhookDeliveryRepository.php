<?php

declare(strict_types=1);

namespace Modules\Webhook\App\Repositories;

use DateTimeInterface;
use Illuminate\Database\Eloquent\Builder;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Webhook\App\Enums\TenantWebhookDeliveryStatus;
use Modules\Webhook\App\Models\TenantWebhookDelivery;
use Modules\Webhook\App\Models\TenantWebhookDeliveryAttempt;
use Modules\Webhook\App\Support\WebhookEventCatalog;

final class TenantWebhookDeliveryRepository extends CustomBaseRepository
{
    public function model(): string
    {
        return TenantWebhookDelivery::class;
    }

    public function queryForTenant(int $tenantId, int $webhookId, array $filters = []): Builder
    {
        unset($filters['tenant_id'], $filters['tenant_webhook_id']);

        return $this->model->newQuery()
            ->with('webhook:id,tenant_id,destination_generation,is_active,blocked_at,removed_at,verification_required,verified_generation')
            ->where('tenant_id', $tenantId)
            ->where('tenant_webhook_id', $webhookId)
            ->filter($filters)
            ->latest();
    }

    public function findForTenant(int $tenantId, int $webhookId, int|string $id): ?TenantWebhookDelivery
    {
        return $this->model->newQuery()
            ->with(['attempts', 'latestReplayRequest', 'webhook:id,tenant_id,destination_generation,is_active,blocked_at,removed_at,verification_required,verified_generation'])
            ->where('tenant_id', $tenantId)
            ->where('tenant_webhook_id', $webhookId)
            ->where(function (Builder $query) use ($id): void {
                if (is_int($id) || ctype_digit($id)) {
                    $query->whereKey((int) $id);

                    return;
                }

                $query->where('public_id', $id);
            })->first();
    }

    public function queryForAdmin(array $filters = []): Builder
    {
        return $this->model->newQuery()->with(['webhook', 'webhook.tenant'])->filter($filters)->latest();
    }

    public function reconciliationForTenant(int $tenantId): Builder
    {
        return $this->model->newQuery()->where('tenant_id', $tenantId)
            ->with(['webhook' => fn ($query) => $query->where('tenant_id', $tenantId)])
            ->where('event_type', '!=', 'webhook.test')
            ->whereIn('status', [
                TenantWebhookDeliveryStatus::FAILED->value,
                TenantWebhookDeliveryStatus::EXHAUSTED->value,
                TenantWebhookDeliveryStatus::CANCELLED->value,
            ])->latest()->orderByDesc('id');
    }

    public function metrics(?int $tenantId, ?int $webhookId = null): array
    {
        $deliveries = $this->model->newQuery()
            ->when($tenantId !== null, fn (Builder $query) => $query->where('tenant_id', $tenantId))
            ->when($webhookId !== null, fn (Builder $query) => $query->where('tenant_webhook_id', $webhookId));
        $sample = TenantWebhookDeliveryAttempt::query()
            ->whereIn('tenant_webhook_delivery_id', (clone $deliveries)->select('id'))
            ->when($tenantId !== null, fn (Builder $query) => $query->where('tenant_id', $tenantId))
            ->where('completed_at', '>=', now()->subDay())
            ->toBase()
            ->selectRaw('COUNT(*) AS total, SUM(CASE WHEN http_status_code BETWEEN 200 AND 299 THEN 1 ELSE 0 END) AS succeeded, AVG(duration_ms) AS average_ms')
            ->first();
        $total = (int) $sample->total;
        $backlog = (clone $deliveries)->whereIn('status', [TenantWebhookDeliveryStatus::PENDING->value, TenantWebhookDeliveryStatus::FAILED->value])
            ->whereNotNull('next_retry_at');

        return [
            'attempts_24h' => $total,
            'success_rate_24h' => $total > 0 ? round(100 * (int) $sample->succeeded / $total, 1) : null,
            'average_duration_ms_24h' => $sample->average_ms !== null ? (int) round((float) $sample->average_ms) : null,
            'backlog' => (clone $backlog)->count(),
            'overdue' => $backlog->where('next_retry_at', '<', now()->subMinutes(5))->count(),
        ];
    }

    public function findForAdmin(int $webhookId, int|string $id): ?TenantWebhookDelivery
    {
        return $this->model->newQuery()
            ->with(['webhook', 'webhook.tenant', 'attempts', 'latestReplayRequest'])
            ->where('tenant_webhook_id', $webhookId)
            ->where(function (Builder $query) use ($id): void {
                if (is_int($id) || ctype_digit($id)) {
                    $query->whereKey((int) $id);

                    return;
                }

                $query->where('public_id', $id);
            })->first();
    }

    /**
     * Deliveries whose queued dispatch is due: an initial enqueue that was
     * lost, or a retry whose sweeper enqueue was lost. Excludes open reserved
     * attempts (a live worker lease) and fire-and-forget test deliveries.
     */
    public function endpointForJob(int $tenantId, int $id): ?int
    {
        $endpoint = $this->model->newQuery()->where('tenant_id', $tenantId)
            ->whereKey($id)->value('tenant_webhook_id');

        return $endpoint === null ? null : (int) $endpoint;
    }

    public function queryDueForDispatch(int $tenantId): Builder
    {
        return $this->model->newQuery()
            ->where('tenant_id', $tenantId)
            ->whereIn('status', [TenantWebhookDeliveryStatus::PENDING->value, TenantWebhookDeliveryStatus::FAILED->value])
            ->where('attempt_count', '<', WebhookEventCatalog::MAX_AUTOMATIC_ATTEMPTS)
            ->whereNotNull('next_retry_at')
            ->where('next_retry_at', '<=', now())
            ->whereDoesntHave('attempts', fn (Builder $query) => $query->whereNull('completed_at'))
            ->orderBy('id');
    }

    /**
     * Deliveries holding a reserved attempt that outlived its lease, i.e. a
     * worker died after the reservation transaction committed but before the
     * attempt was completed.
     */
    public function queryAbandonedLeases(int $tenantId, DateTimeInterface $leaseBoundary): Builder
    {
        return $this->model->newQuery()
            ->where('tenant_id', $tenantId)
            ->whereHas('attempts', fn (Builder $query) => $query
                ->whereNull('completed_at')
                ->where('started_at', '<=', $leaseBoundary))
            ->orderBy('id');
    }

    public function findLockedForRecovery(int $tenantId, int $id): ?TenantWebhookDelivery
    {
        return $this->model->newQuery()->where('tenant_id', $tenantId)->whereKey($id)->lockForUpdate()->first();
    }

    public function hasOpenAttempt(int $tenantId, int $deliveryId): bool
    {
        return TenantWebhookDeliveryAttempt::query()->where('tenant_id', $tenantId)
            ->where('tenant_webhook_delivery_id', $deliveryId)->whereNull('completed_at')->exists();
    }

    public function makeEnqueueFailureDue(int $tenantId, int $id, ?DateTimeInterface $lease): void
    {
        $query = $this->model->newQuery()->where('tenant_id', $tenantId)->whereKey($id)
            ->where('status', TenantWebhookDeliveryStatus::PENDING->value)
            ->whereDoesntHave('attempts', fn (Builder $query) => $query->whereNull('completed_at'));
        $query->where('next_retry_at', $lease)->update(['next_retry_at' => now()]);
    }

    /** @return array{TenantWebhookDelivery, TenantWebhookDeliveryAttempt}|null */
    public function lockCurrentAttemptForCompletion(int $tenantId, int $deliveryId, int $attemptId): ?array
    {
        $delivery = $this->model->newQuery()->where('tenant_id', $tenantId)->whereKey($deliveryId)->lockForUpdate()->first();
        if ($delivery === null) {
            return null;
        }
        $attempt = $delivery->attempts()->where('tenant_id', $tenantId)->whereKey($attemptId)->lockForUpdate()->first();
        if ($attempt === null || $attempt->completed_at !== null || $delivery->attempts()->where('id', '>', $attemptId)->exists()) {
            return null;
        }

        return [$delivery, $attempt];
    }
}
