<?php

declare(strict_types=1);

namespace Modules\Coupon\App\Repositories;

use Illuminate\Database\Eloquent\Builder;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Coupon\App\Models\CouponBatch;

class CouponBatchRepository extends CustomBaseRepository
{
    public function model(): string
    {
        return CouponBatch::class;
    }

    protected function fileFields(): array
    {
        return [];
    }

    public function tenantQuery(int $tenantId): Builder
    {
        return $this->model->newQuery()->where('tenant_id', $tenantId);
    }
}
