<?php

declare(strict_types=1);

namespace Modules\Coupon\App\Repositories;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Coupon\App\Contracts\CouponBatchRepositoryInterface;
use Modules\Coupon\App\Models\CouponBatch;

class CouponBatchRepository extends CustomBaseRepository implements CouponBatchRepositoryInterface
{
    public function model(): string
    {
        return CouponBatch::class;
    }

    protected function fileFields(): array
    {
        return [];
    }

    public function byRequest(int $tenantId, string $requestId): ?CouponBatch
    {
        return $this->tenantQuery($tenantId)->where('request_id', $requestId)->first();
    }

    public function batches(int $tenantId, int $perPage): LengthAwarePaginator
    {
        return $this->tenantQuery($tenantId)->orderByDesc('id')->paginate($perPage);
    }

    public function requireBatch(int $tenantId, int $batchId): void
    {
        $this->tenantQuery($tenantId)->whereKey($batchId)->firstOrFail();
    }

    public function tenantQuery(int $tenantId): Builder
    {
        return $this->model->newQuery()->where('tenant_id', $tenantId);
    }
}
