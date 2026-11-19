<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Contracts;

interface StatementLedgerRepositoryInterface
{
    public function currencyCode(int $currencyId): ?string;

    public function hasIncompleteSettlementEffects(int $tenantId, int $vendorId, int $currencyId, string $to): bool;

    public function settlementEffects(int $tenantId, int $vendorId, int $currencyId, string $from, string $to): iterable;

    /** @return array<string, array{settlement_id:int,line_id:int}> */
    public function commissionLinks(int $tenantId, int $vendorId, int $currencyId, array $sources, string $asOf): array;
}
