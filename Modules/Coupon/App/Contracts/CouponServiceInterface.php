<?php

declare(strict_types=1);

namespace Modules\Coupon\App\Contracts;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Modules\BaseModule\App\Contracts\BaseServiceInterface;
use Modules\Coupon\App\Models\CouponBatch;

interface CouponServiceInterface extends BaseServiceInterface
{
    public function createBatch(array $data): CouponBatch;

    public function listBatches(int $perPage): LengthAwarePaginator;

    /** @return list<string> */
    public function batchCodes(int $batchId): array;

    /**
     * Paginated redemption history for one coupon (REQ-042-001's
     * "view redemption history" capability).
     */
    public function getRedemptions(int $couponId, array $filters = [], int $perPage = 15): LengthAwarePaginator;

    public function getTenantRedemptions(int $tenantId, int $couponId, array $filters = [], int $perPage = 15): LengthAwarePaginator;
}
