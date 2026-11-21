<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Services;

use Modules\Settings\App\Contracts\TenantSettingServiceInterface;
use Modules\SettlementPayout\App\Contracts\PayoutHoldPolicyInterface;

/**
 * BE-4: resolves the payout hold from the tenant's own settings. The
 * fallback chain (explicit setting → return window → 14 days) is evaluated
 * at read time, never baked into the stored column, so a later return-window
 * change flows through until the tenant pins an explicit hold.
 */
final class TenantPayoutHoldPolicy implements PayoutHoldPolicyInterface
{
    private const DEFAULT_HOLD_DAYS = 14;

    public function __construct(
        private readonly TenantSettingServiceInterface $tenantSettings,
    ) {}

    public function holdDays(int $tenantId): int
    {
        $setting = $this->tenantSettings->findByTenantId($tenantId);

        $explicit = $setting?->payout_hold_days;
        if ($explicit !== null && (int) $explicit >= 0) {
            return (int) $explicit;
        }

        $returnWindow = $setting?->return_window_days;
        if ($returnWindow !== null && (int) $returnWindow >= 0) {
            return (int) $returnWindow;
        }

        return self::DEFAULT_HOLD_DAYS;
    }
}
