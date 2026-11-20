<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Contracts;

use Modules\SettlementPayout\App\Models\Settlement;

interface SellerBalanceServiceInterface
{
    public function show(int $tenantId, int $vendorId, int $currencyId): array;

    /** Caller holds the tenant finance lock. */
    public function assertPayable(Settlement $statement): void;
}
