<?php

declare(strict_types=1);

namespace Modules\Wallet\App\Contracts;

interface WalletSourceOwnershipRepositoryInterface
{
    public function limits(int $tenant): array;

    public function missing(string $table, int $tenant, int $cursor, int $limit): array;

    public function repairedAccount(string $table, int $tenant, int $row): ?int;

    public function sourceTables(): array;
}
