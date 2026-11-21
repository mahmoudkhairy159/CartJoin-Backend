<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Contracts;

/**
 * BE-4: the tenant's payout hold window. Settlement generation defers the
 * credits of orders whose delivered/completed date is still inside this
 * window, so refunds inside the return window are deducted before payout.
 */
interface PayoutHoldPolicyInterface
{
    /**
     * Effective hold days for a tenant: the explicit `payout_hold_days`
     * tenant setting when set, otherwise the tenant's return window,
     * otherwise 14.
     */
    public function holdDays(int $tenantId): int;
}
