<?php

declare(strict_types=1);

namespace Modules\Coupon\App\Repositories;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Coupon\App\Contracts\CouponRedemptionHistoryRepositoryInterface;
use Modules\Coupon\App\Enums\CouponRedemptionStatus;
use Modules\Coupon\App\Models\CouponRedemption;
use Modules\Order\App\Enums\PaymentStatusCode;

class CouponRedemptionRepository extends CustomBaseRepository implements CouponRedemptionHistoryRepositoryInterface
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
    public function countConsumingForUser(int $couponId, int $userId, ?int $tenantId = null, bool $lock = false): int
    {
        $query = CouponRedemption::query()
            ->where('coupon_id', $couponId)
            ->where('user_id', $userId)
            ->when($tenantId !== null, fn (Builder $query) => $query->where('tenant_id', $tenantId))
            ->whereIn('status', CouponRedemptionStatus::consumingValues());

        return $lock ? $query->lockForUpdate()->pluck('id')->count() : $query->count();
    }

    public function findForOrder(int $tenantId, int $couponId, int $orderId): ?CouponRedemption
    {
        return CouponRedemption::query()
            ->where('tenant_id', $tenantId)
            ->where('coupon_id', $couponId)
            ->where('order_id', $orderId)
            ->lockForUpdate()
            ->first();
    }

    public function hasFirstOrderReservation(int $tenantId, int $userId, bool $lock = false): bool
    {
        $query = CouponRedemption::query()
            ->where('tenant_id', $tenantId)
            ->where('user_id', $userId)
            ->where('status', CouponRedemptionStatus::PENDING->value)
            ->where('first_order_only', true);

        return $lock ? $query->lockForUpdate()->first(['id']) !== null : $query->exists();
    }

    public function hasPaidPurchase(int $tenantId, int $userId): bool
    {
        return DB::table('orders')->where('tenant_id', $tenantId)->where('user_id', $userId)
            ->where(fn (QueryBuilder $query) => $query->whereNotNull('paid_at')->orWhereIn('payment_status', [
                PaymentStatusCode::PAID->value, PaymentStatusCode::PARTIAL_REFUND->value, PaymentStatusCode::REFUNDED->value,
            ]))->exists();
    }

    public function benefitingOrders(int $tenantId, int $invoiceId, int $couponId, int $currencyId): QueryBuilder
    {
        return DB::table('orders')->where('tenant_id', $tenantId)->where('invoice_id', $invoiceId)
            ->where('coupon_id', $couponId)->where('currency_id', $currencyId)
            ->where(fn (QueryBuilder $query) => $query->where('coupon_discount', '>', '0.00')
                ->orWhere('coupon_shipping_discount', '>', '0.00'));
    }

    public function forInvoice(int $tenantId, int $invoiceId): Builder
    {
        return CouponRedemption::query()
            ->where('tenant_id', $tenantId)
            ->where(function (Builder $query) use ($tenantId, $invoiceId): void {
                $query->where('invoice_id', $invoiceId)
                    ->orWhere(function (Builder $legacy) use ($tenantId, $invoiceId): void {
                        $legacy->whereNull('invoice_id')
                            ->whereIn('order_id', fn (QueryBuilder $orders) => $orders
                                ->select('id')
                                ->from('orders')
                                ->where('tenant_id', $tenantId)
                                ->where('invoice_id', $invoiceId));
                    });
            });
    }

    public function history(int $couponId, ?int $tenantId, array $filters, int $perPage): LengthAwarePaginator
    {
        $query = CouponRedemption::filter($filters)
            ->where('coupon_id', $couponId)
            ->with('currency:id,code')
            ->orderByDesc('created_at');

        if ($tenantId === null) {
            return $query->with(['user', 'order'])->paginate($perPage);
        }

        return $query->where('tenant_id', $tenantId)
            ->with([
                'user:id,name',
                'order' => fn ($order) => $order->where('tenant_id', $tenantId)->select('id', 'order_number'),
            ])->paginate($perPage);
    }
}
