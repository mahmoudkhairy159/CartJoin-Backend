<?php

declare(strict_types=1);

namespace Modules\Coupon\App\Contracts;

use Illuminate\Support\Collection;
use Modules\Coupon\App\Models\CouponRedemption;
use stdClass;

interface CouponRedemptionRepositoryInterface
{
    public function countConsumingForUser(int $couponId, int $userId, int $tenantId, bool $lock = false): int;

    public function findForOrder(int $tenantId, int $couponId, int $orderId): ?CouponRedemption;

    public function hasFirstOrderReservation(int $tenantId, int $userId, bool $lock = false): bool;

    public function hasPaidPurchase(int $tenantId, int $userId): bool;

    public function lockedInvoice(int $tenantId, int $invoiceId, ?int $userId = null, ?int $currencyId = null): ?stdClass;

    public function invoiceReservation(int $tenantId, int $invoiceId): ?CouponRedemption;

    public function pendingForInvoice(int $tenantId, int $invoiceId): Collection;

    public function hasCapture(int $tenantId, int $invoiceId): bool;

    public function hasOpenAttempt(int $tenantId, int $invoiceId): bool;

    public function hasPaidBeneficiary(CouponRedemption $receipt): bool;

    public function allBeneficiariesCancelled(CouponRedemption $receipt): bool;

    public function recordPending(int $tenantId, int $couponId, array $attributes): CouponRedemption;

    public function confirmPending(CouponRedemption $receipt): void;

    public function releasePending(CouponRedemption $receipt): bool;

    public function refreshed(CouponRedemption $receipt): CouponRedemption;
}
