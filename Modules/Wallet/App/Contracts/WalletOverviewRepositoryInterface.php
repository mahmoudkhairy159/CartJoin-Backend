<?php

declare(strict_types=1);

namespace Modules\Wallet\App\Contracts;

interface WalletOverviewRepositoryInterface
{
    /** @return array{total_accounts: int, frozen_accounts: int, closed_accounts: int} */
    public function accountCounts(?int $tenantId, ?int $currencyId): array;

    public function openCases(?int $tenantId, ?int $currencyId): int;

    public function statuses(?int $tenantId, ?int $currencyId): array;

    public function cases(?int $tenantId, ?int $currencyId): array;

    public function holds(?int $tenantId, ?int $currencyId): array;

    public function volume(?int $tenantId, ?int $currencyId, int $days): array;

    public function currencies(?int $tenantId, ?int $currencyId): array;

    public function balances(?int $tenantId, ?int $currencyId, int $limit): array;
}
