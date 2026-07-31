<?php

declare(strict_types=1);

namespace Modules\Coupon\App\Contracts;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Modules\BaseModule\App\Contracts\BaseServiceInterface;

interface CouponServiceInterface extends BaseServiceInterface
{
    /**
     * Paginated redemption history for one coupon (REQ-042-001's
     * "view redemption history" capability).
     */
    public function getRedemptions(int $couponId, array $filters = [], int $perPage = 15): LengthAwarePaginator;
}
