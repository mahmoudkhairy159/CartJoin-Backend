<?php

declare(strict_types=1);

namespace Modules\Webhook\App\Repositories;

use DateTimeInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Review\App\Enums\ReviewStatus;
use Modules\Review\App\Models\Review;
use Modules\Webhook\App\Contracts\TenantWebhookDeliveryRepositoryInterface;
use Modules\Webhook\App\Enums\TenantWebhookDeliveryStatus;
use Modules\Webhook\App\Models\TenantWebhook;
use Modules\Webhook\App\Models\TenantWebhookDelivery;
use Modules\Webhook\App\Models\TenantWebhookDeliveryAttempt;
use Modules\Webhook\App\Support\WebhookEventCatalog;

final class TenantWebhookDeliveryRepository extends CustomBaseRepository implements TenantWebhookDeliveryRepositoryInterface
{
    public function lockForDispatch(int $deliveryId, ?int $tenantId): ?TenantWebhookDelivery
    {
        return $this->model->newQuery()->when($tenantId !== null, fn (Builder $query) => $query->where('tenant_id', $tenantId))
            ->lockForUpdate()->find($deliveryId);
    }

    public function lockEndpoint(TenantWebhookDelivery $delivery): ?TenantWebhook
    {
        return $delivery->webhook()->where('tenant_id', $delivery->tenant_id)->lockForUpdate()->first();
    }

    public function approvedRevision(int $tenantId, int $productId, int $reviewId): ?int
    {
        $review = Review::query()->where('tenant_id', $tenantId)->where('product_id', $productId)
            ->where('status', ReviewStatus::APPROVED->value)->find($reviewId, ['id', 'revision']);

        return $review ? (int) ($review->revision ?? 1) : null;
    }

    public function reserveAttempt(TenantWebhookDelivery $delivery, array $details): TenantWebhookDeliveryAttempt
    {
        if (! $delivery->save()) {
            throw new \RuntimeException('Could not reserve the webhook delivery.');
        }
        $attempt = $delivery->attempts()->create(['tenant_id' => $delivery->tenant_id] + $details);
        if (! $attempt->exists) {
            throw new \RuntimeException('Could not persist the webhook attempt.');
        }

        return $attempt;
    }

    public function nextAttemptNumber(TenantWebhookDelivery $delivery): int
    {
        // Unique per locked delivery, even if a historical row has the wrong tenant.
        // Only the counter uses this scope. History and replay reads also require ownership.
        return (int) $delivery->attempts()->max('attempt_number') + 1;
    }

    public function abandonedAttempts(TenantWebhookDelivery $delivery, DateTimeInterface $boundary): Collection
    {
        return $delivery->attempts()->where('tenant_id', $delivery->tenant_id)->whereNull('completed_at')
            ->where('started_at', '<=', $boundary)->orderBy('id')->get();
    }

    public function transition(TenantWebhookDelivery $delivery, array $attributes): void
    {
        if (! $delivery->update($attributes)) {
            throw new \RuntimeException('Could not update the webhook delivery.');
        }
    }

    public function completeAttempt(TenantWebhookDeliveryAttempt $attempt, array $attributes): void
    {
        if (! $attempt->update($attributes)) {
            throw new \RuntimeException('Could not complete the webhook attempt.');
        }
    }

    public function queueDelivery(array $attributes): TenantWebhookDelivery
    {
        $record = $this->create($attributes);
        if (! $record->exists) {
            throw new \RuntimeException('Could not persist the webhook record.');
        }

        return $record;
    }

    public function model(): string
    {
        return TenantWebhookDelivery::class;
    }

    public function queryForTenant(int $tenantId, int $webhookId, array $filters = []): Builder
    {
        unset($filters['tenant_id'], $filters['tenant_webhook_id']);

        return $this->model->newQuery()
            ->with(['webhook' => fn ($query) => $query->where('tenant_id', $tenantId)
                ->select(['id', 'tenant_id', 'destination_generation', 'is_active', 'blocked_at', 'removed_at', 'verification_required', 'verified_generation'])])
            ->where('tenant_id', $tenantId)
            ->where('tenant_webhook_id', $webhookId)
            ->filter($filters)
            ->latest();
    }

    public function findForTenant(int $tenantId, int $webhookId, int|string $id): ?TenantWebhookDelivery
    {
        return $this->model->newQuery()
            ->with([
                'attempts' => fn ($query) => $query->where('tenant_id', $tenantId),
                'latestReplayRequest' => fn ($query) => $query->where('tenant_webhook_replay_requests.tenant_id', $tenantId),
                'webhook' => fn ($query) => $query->where('tenant_id', $tenantId)
                    ->select(['id', 'tenant_id', 'destination_generation', 'is_active', 'blocked_at', 'removed_at', 'verification_required', 'verified_generation']),
            ])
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
            ->whereDoesntHave('attempts', fn (Builder $query) => $query->where('tenant_id', $tenantId)->whereNull('completed_at'))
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
                ->where('tenant_id', $tenantId)->whereNull('completed_at')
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
            ->whereDoesntHave('attempts', fn (Builder $query) => $query->where('tenant_id', $tenantId)->whereNull('completed_at'));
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
        if ($attempt === null || $attempt->completed_at !== null || $delivery->attempts()->where('tenant_id', $tenantId)->where('id', '>', $attemptId)->exists()) {
            return null;
        }

        return [$delivery, $attempt];
    }
}
