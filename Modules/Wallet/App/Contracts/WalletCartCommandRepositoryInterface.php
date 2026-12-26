<?php

declare(strict_types=1);

namespace Modules\Wallet\App\Contracts;

use Modules\Wallet\App\Models\WalletCartCommand;

interface WalletCartCommandRepositoryInterface
{
    public function lockForCustomer(int $tenantId, int $userId, string $key): ?WalletCartCommand;

    public function record(int $tenantId, int $userId, string $key, string $hash, array $response): void;
}
