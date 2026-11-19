<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Contracts;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\LazyCollection;

interface SettlementLineRepositoryInterface
{
    public function carryConsumed(int $tenantId, int $settlementId): bool;

    public function listForSettlement(int $tenantId, int $vendorId, int $currencyId, int $settlementId, array $filters = [], int $perPage = 15): LengthAwarePaginator;

    public function amountsForSettlement(int $tenantId, int $settlementId): LazyCollection;
}
