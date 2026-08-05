<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\DTOs;

/**
 * Input to settlement generation. Scope (tenant/vendor/currency) is derived
 * from resolved context; `scheduled` distinguishes scheduled due-period
 * generation (zero-activity produces a closed audit statement) from ad-hoc
 * generation (zero-activity returns a no-activity result without a statement).
 */
final readonly class SettlementGenerationData
{
    public function __construct(
        public int $tenantId,
        public int $vendorId,
        public int $currencyId,
        public SettlementPeriod $period,
        public bool $scheduled = false,
    ) {}
}
