<?php

declare(strict_types=1);

namespace Modules\Coupon\App\Repositories;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Coupon\App\Contracts\CouponRedemptionHistoryRepositoryInterface;
use Modules\Coupon\App\Contracts\CouponRedemptionRepositoryInterface;
use Modules\Coupon\App\Enums\CouponRedemptionStatus;
use Modules\Coupon\App\Models\CouponRedemption;
use Modules\Order\App\Enums\OrderStatusCode;
use Modules\Order\App\Enums\PaymentStatusCode;
use Modules\Payment\App\Enums\PaymentIntentStatusCode;
use stdClass;

class CouponRedemptionRepository extends CustomBaseRepository implements CouponRedemptionRepositoryInterface, CouponRedemptionHistoryRepositoryInterface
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
    public function countConsumingForUser(int $couponId, int $userId, int $tenantId, bool $lock = false): int
    {
        $query = CouponRedemption::query()
            ->where('coupon_id', $couponId)
            ->where('user_id', $userId)
            ->where('tenant_id', $tenantId)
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

    public function lockedInvoice(int $tenantId, int $invoiceId, ?int $userId = null, ?int $currencyId = null): ?stdClass
    {
        return DB::table('invoices')->where('tenant_id', $tenantId)->where('id', $invoiceId)
            ->when($userId !== null, fn (QueryBuilder $query) => $query->where('user_id', $userId))
            ->when($currencyId !== null, fn (QueryBuilder $query) => $query->where('currency_id', $currencyId))
            ->lockForUpdate()->first();
    }

    public function invoiceReservation(int $tenantId, int $invoiceId): ?CouponRedemption
    {
        return $this->forInvoice($tenantId, $invoiceId)->first();
    }

    public function pendingForInvoice(int $tenantId, int $invoiceId): Collection
    {
        return $this->forInvoice($tenantId, $invoiceId)->where('status', CouponRedemptionStatus::PENDING->value)
            ->orderBy('coupon_id')->orderBy('id')->get();
    }

    private function invoiceAttempts(QueryBuilder $attempts, int $tenantId, int $invoiceId): QueryBuilder
    {
        $orders = DB::table('orders')->where('tenant_id', $tenantId)->where('invoice_id', $invoiceId)->select('id');

        return $attempts->where('tenant_id', $tenantId)
            ->where(fn (QueryBuilder $query) => $query->where('invoice_id', $invoiceId)
                ->orWhere(fn (QueryBuilder $legacy) => $legacy->whereNull('invoice_id')->whereIn('order_id', $orders)));
    }

    public function hasCapture(int $tenantId, int $invoiceId): bool
    {
        return $this->invoiceAttempts(DB::table('payments'), $tenantId, $invoiceId)->whereIn('status', [
            PaymentStatusCode::PAID->value, PaymentStatusCode::PARTIAL_REFUND->value, PaymentStatusCode::REFUNDED->value,
        ])->exists();
    }

    public function hasOpenAttempt(int $tenantId, int $invoiceId): bool
    {
        return $this->invoiceAttempts(DB::table('payments'), $tenantId, $invoiceId)->whereIn('status', [
            PaymentStatusCode::PENDING->value, PaymentStatusCode::AWAITING_CONFIRMATION->value, PaymentStatusCode::PENDING_APPROVAL->value,
        ])->exists() || $this->invoiceAttempts(DB::table('payment_intents'), $tenantId, $invoiceId)->whereIn('status', [
            PaymentIntentStatusCode::PENDING->value, PaymentIntentStatusCode::REQUIRES_ACTION->value, PaymentIntentStatusCode::PROCESSING->value,
        ])->exists();
    }

    public function hasPaidBeneficiary(CouponRedemption $receipt): bool
    {
        return $this->benefitingOrders($receipt)->where(fn (QueryBuilder $query) => $query
            ->whereNotNull('paid_at')->orWhereIn('payment_status', [
                PaymentStatusCode::PAID->value, PaymentStatusCode::PARTIAL_REFUND->value, PaymentStatusCode::REFUNDED->value,
            ]))->exists();
    }

    public function allBeneficiariesCancelled(CouponRedemption $receipt): bool
    {
        $benefiting = $this->benefitingOrders($receipt);

        return (clone $benefiting)->exists() && ! $benefiting->where('status', '!=', OrderStatusCode::CANCELLED->value)->exists();
    }

    public function recordPending(int $tenantId, int $couponId, array $attributes): CouponRedemption
    {
        return CouponRedemption::create([
            'tenant_id' => $tenantId, 'coupon_id' => $couponId, 'status' => CouponRedemptionStatus::PENDING->value,
        ] + $attributes);
    }

    private function identity(CouponRedemption $receipt): Builder
    {
        return CouponRedemption::query()->where('tenant_id', $receipt->tenant_id)
            ->where('coupon_id', $receipt->coupon_id)->whereKey($receipt->id);
    }

    public function confirmPending(CouponRedemption $receipt): void
    {
        $this->identity($receipt)->where('status', CouponRedemptionStatus::PENDING->value)
            ->update(['status' => CouponRedemptionStatus::CONFIRMED->value, 'confirmed_at' => now()]);
    }

    public function releasePending(CouponRedemption $receipt): bool
    {
        return $this->identity($receipt)->where('status', CouponRedemptionStatus::PENDING->value)
            ->update(['status' => CouponRedemptionStatus::RELEASED->value, 'released_at' => now()]) === 1;
    }

    public function refreshed(CouponRedemption $receipt): CouponRedemption
    {
        $current = $this->identity($receipt)->firstOrFail();
        $receipt->setRawAttributes($current->getAttributes(), true);

        return $receipt;
    }

    private function benefitingOrders(CouponRedemption $receipt): QueryBuilder
    {
        return DB::table('orders')->where('tenant_id', $receipt->tenant_id)->where('invoice_id', $receipt->invoice_id)
            ->where('coupon_id', $receipt->coupon_id)->where('currency_id', $receipt->currency_id)
            ->where(fn (QueryBuilder $query) => $query->where('coupon_discount', '>', '0.00')
                ->orWhere('coupon_shipping_discount', '>', '0.00'));
    }

    private function forInvoice(int $tenantId, int $invoiceId): Builder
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
