<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Contracts;

interface SellerBalanceRepositoryInterface
{
    public function statementRows(int $tenantId, int $vendorId, int $currencyId): iterable;

    public function payoutRows(int $tenantId, int $vendorId, int $currencyId): iterable;

    public function payoutReturns(int $tenantId, int $vendorId, int $currencyId): iterable;

    public function postedKeys(int $tenantId, int $vendorId, int $currencyId, array $keys): array;
}
