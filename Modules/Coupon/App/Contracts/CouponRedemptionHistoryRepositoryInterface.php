<?php

declare(strict_types=1);

namespace Modules\Coupon\App\Contracts;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;

interface CouponRedemptionHistoryRepositoryInterface
{
    public function history(int $couponId, ?int $tenantId, array $filters, int $perPage): LengthAwarePaginator;
}
