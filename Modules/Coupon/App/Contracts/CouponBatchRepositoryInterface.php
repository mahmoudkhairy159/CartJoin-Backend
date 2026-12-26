<?php

declare(strict_types=1);

namespace Modules\Coupon\App\Contracts;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Modules\BaseModule\App\Contracts\CrudRepositoryInterface;
use Modules\Coupon\App\Models\CouponBatch;

interface CouponBatchRepositoryInterface extends CrudRepositoryInterface
{
    public function byRequest(int $tenantId, string $requestId): ?CouponBatch;

    public function batches(int $tenantId, int $perPage): LengthAwarePaginator;

    public function requireBatch(int $tenantId, int $batchId): void;
}
