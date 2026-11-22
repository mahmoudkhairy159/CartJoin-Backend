<?php

declare(strict_types=1);

namespace Modules\Order\App\Repositories;

use Illuminate\Database\Eloquent\Builder;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Core\App\Enums\ExportJobStatus;
use Modules\Order\App\Models\Order;
use Modules\Order\App\Models\OrderExportRequest;

final class OrderExportRepository extends CustomBaseRepository
{
    public function model(): string
    {
        return OrderExportRequest::class;
    }

    public function scoped(int $tenantId, int $actorId): Builder
    {
        return OrderExportRequest::query()->where('tenant_id', $tenantId)->where('actor_id', $actorId);
    }

    public function work(int $requestId): ?OrderExportRequest
    {
        return OrderExportRequest::query()->lockForUpdate()->find($requestId);
    }

    public function maximumOrderId(int $tenantId): int
    {
        return (int) Order::query()->where('tenant_id', $tenantId)->max('id');
    }

    public function orders(OrderExportRequest $request): Builder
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
            ->with('currency:id,code');
    }

    public function pending(): Builder
    {
        return OrderExportRequest::query()
            ->whereHas('job', function (Builder $query): void {
                $query->where('expires_at', '>', now())->where(function (Builder $job): void {
                    $job->where('status', ExportJobStatus::QUEUED->value)->orWhere(
                        fn (Builder $stale) => $stale->where('status', ExportJobStatus::PROCESSING->value)
                            ->where('updated_at', '<=', now()->subMinutes(20))
                    );
                });
            });
    }

    public function expired(): Builder
    {
        return OrderExportRequest::query()->whereHas('job', fn (Builder $job) => $job
            ->where('status', '<>', ExportJobStatus::EXPIRED->value)->where('expires_at', '<=', now()))
            ->with('job');
    }
}
