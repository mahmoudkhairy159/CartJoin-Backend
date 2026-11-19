<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Contracts;

use Carbon\CarbonImmutable;

interface MerchantLifecycleStatementReadInterface
{
    /**
     * Workspace reconciliation is not statement generation or money transfer.
     * Tenant-business rows use the separate workspace population for this fact.
     *
     * @return array{reconciled_statement:array{state:string,occurred_at:?string,recorded_at:?string,first_proven:bool,coverage_complete:bool},coverage:array}
     */
    public function forMerchant(int $tenantId, ?int $vendorId, CarbonImmutable $inceptionAt, CarbonImmutable $knowledgeAsOf): array;
}
