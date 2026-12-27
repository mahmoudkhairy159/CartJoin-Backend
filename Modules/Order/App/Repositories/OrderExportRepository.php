<?php

declare(strict_types=1);

namespace Modules\Order\App\Repositories;

use DateTimeInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Core\App\Enums\ExportJobStatus;
use Modules\Core\App\Models\ExportJob;
use Modules\Order\App\Contracts\OrderExportRepositoryInterface;
use Modules\Order\App\Models\Order;
use Modules\Order\App\Models\OrderExportRequest;
use Modules\Tenant\App\Models\Tenant;
use Modules\TenantAdmin\App\Models\TenantAdmin;

final class OrderExportRepository extends CustomBaseRepository implements OrderExportRepositoryInterface
{
    public function model(): string
    {
        return OrderExportRequest::class;
    }

    public function tenant(int $tenantId, bool $lock = false): Tenant
    {
        return Tenant::query()->when($lock, fn (Builder $query) => $query->lockForUpdate())->findOrFail($tenantId);
    }

    public function enqueue(TenantAdmin $actor, string $publicId, string $key, string $hash, array $filters, ?array $branchIds, DateTimeInterface $expiresAt): OrderExportRequest
    {
        $tenantId = (int) $actor->tenant_id;
        $job = $this->requireStored(ExportJob::create([
            'tenant_id' => $tenantId,
            'actor_id' => $actor->id,
            'actor_type' => $actor->getMorphClass(),
            'module' => 'Order',
            // Keep the in-memory cast identical to a reloaded job for immediate dispatch.
            'status' => ExportJobStatus::QUEUED->wireName(),
            'expires_at' => $expiresAt,
        ]));

        return $this->requireStored(OrderExportRequest::create([
            'tenant_id' => $tenantId,
            'export_job_id' => $job->id,
            'actor_id' => $actor->id,
            'public_id' => $publicId,
            'request_key' => $key,
            'request_hash' => $hash,
            'filters' => $filters,
            'branch_ids' => $branchIds,
            'max_order_id' => $this->maximumOrderId($tenantId),
        ]))->setRelation('job', $job);
    }

    public function byKey(int $tenantId, int $actorId, string $key): ?OrderExportRequest
    {
        return $this->scoped($tenantId, $actorId)->where('request_key', $key)->first();
    }

    public function forActor(int $tenantId, int $actorId, string $publicId): OrderExportRequest
    {
        return $this->scoped($tenantId, $actorId)->where('public_id', $publicId)->firstOrFail();
    }

    public function claim(OrderExportRequest $work, string $lease): void
    {
        $this->updateStoredModel($work, ['lease' => $lease]);
        $this->updateJob($work, ExportJobStatus::PROCESSING);
    }

    public function publish(OrderExportRequest $work, string $path): void
    {
        $this->updateJob($work, ExportJobStatus::COMPLETED, ['file_path' => $path]);
    }

    public function expire(OrderExportRequest $work): void
    {
        $this->updateJob($work, ExportJobStatus::EXPIRED, ['file_path' => null]);
    }

    public function markFailed(OrderExportRequest $work): void
    {
        $this->updateJob($work, ExportJobStatus::FAILED);
    }

    private function updateJob(OrderExportRequest $work, ExportJobStatus $status, array $changes = []): void
    {
        if (! $work->job->update(['status' => $status->wireName()] + $changes)) {
            throw new \RuntimeException('Required order export job update was rejected.');
        }
    }

    private function scoped(int $tenantId, int $actorId): Builder
    {
        return OrderExportRequest::query()->where('tenant_id', $tenantId)->where('actor_id', $actorId)->with('job');
    }

    public function work(int $requestId): ?OrderExportRequest
    {
        return OrderExportRequest::query()->with('job')->lockForUpdate()->find($requestId);
    }

    private function maximumOrderId(int $tenantId): int
    {
        return (int) Order::query()->where('tenant_id', $tenantId)->max('id');
    }

    public function orders(OrderExportRequest $request): iterable
    {
        $filters = $request->filters;
        $selected = $filters['selected_ids'] ?? [];
        unset($filters['selected_ids']);

        return Order::query()
            ->where('orders.tenant_id', $request->tenant_id)
            ->where('orders.id', '<=', $request->max_order_id)
            ->when($request->branch_ids !== null, fn (Builder $query) => $query->whereIn('orders.tenant_branch_id', $request->branch_ids))
            ->when($selected !== [], fn (Builder $query) => $query->whereIn('orders.id', $selected))
            ->filter($filters)
            ->with('currency:id,code')->lazyById(500, 'orders.id', 'id');
    }

    public function pendingIds(): array
    {
        return OrderExportRequest::query()
            ->whereHas('job', function (Builder $query): void {
                $query->where('expires_at', '>', now())->where(function (Builder $job): void {
                    $job->where('status', ExportJobStatus::QUEUED->value)->orWhere(
                        fn (Builder $stale) => $stale->where('status', ExportJobStatus::PROCESSING->value)
                            ->where('updated_at', '<=', now()->subMinutes(20))
                    );
                });
            })->orderBy('id')->limit(100)->pluck('id')->all();
    }

    public function expired(): Collection
    {
        return OrderExportRequest::query()->whereHas('job', fn (Builder $job) => $job
            ->where('status', '<>', ExportJobStatus::EXPIRED->value)->where('expires_at', '<=', now()))
            ->limit(100)->get();
    }
}
