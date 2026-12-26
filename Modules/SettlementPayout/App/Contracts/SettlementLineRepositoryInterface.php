<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Contracts;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\LazyCollection;
use Modules\Commission\App\DTOs\SettlementSourceSelection;
use Modules\SettlementPayout\App\Models\SettlementLine;

interface SettlementLineRepositoryInterface
{
    public function postedSourceSelection(int $tenantId, int $vendorId, int $currencyId): SettlementSourceSelection;

    public function unpostedShippingRefunds(int $tenantId, int $vendorId, int $currencyId, string $from, string $to): iterable;

    /** @return array<string, SettlementLine> */
    public function acceptedSources(int $tenantId, array $sourceKeys): array;

    public function carryConsumed(int $tenantId, int $settlementId): bool;

    public function listForSettlement(int $tenantId, int $vendorId, int $currencyId, int $settlementId, array $filters = [], int $perPage = 15): LengthAwarePaginator;

    public function amountsForSettlement(int $tenantId, int $settlementId): LazyCollection;

    public function persist(SettlementLine $line): void;
}
