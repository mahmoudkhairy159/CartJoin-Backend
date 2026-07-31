<?php

declare(strict_types=1);

namespace Modules\Coupon\App\Repositories;

use Illuminate\Database\Eloquent\Builder;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Coupon\App\Enums\CouponRedemptionStatus;
use Modules\Coupon\App\Models\CouponRedemption;

class CouponRedemptionRepository extends CustomBaseRepository
{
    public function model(): string
    {
        return CouponRedemption::class;
    }

    /**
     * Redemptions carry no uploaded files.
     */
    protected function fileFields(): array
    {
        return [];
    }

    /**
     * How many usage slots this user currently holds on a coupon.
     *
     * Only `pending` and `confirmed` count — a `released` redemption gave its
     * slot back (REQ-042-004), which is exactly what makes a failed payment
     * not burn the customer's per-user allowance.
     */
    public function countConsumingForUser(int $couponId, int $userId): int
    {
        return CouponRedemption::query()
            ->where('coupon_id', $couponId)
            ->where('user_id', $userId)
            ->whereIn('status', CouponRedemptionStatus::consumingValues())
            ->count();
    }

    public function findForOrder(int $couponId, int $orderId): ?CouponRedemption
    {
        return CouponRedemption::query()
            ->where('coupon_id', $couponId)
            ->where('order_id', $orderId)
            ->first();
    }

    /**
     * Redemption history for one coupon, tenant-scoped by the caller.
     */
    public function historyQuery(int $couponId, array $filters = []): Builder
    {
        return CouponRedemption::filter($filters)
            ->where('coupon_id', $couponId)
            ->orderByDesc('created_at');
    }
}
