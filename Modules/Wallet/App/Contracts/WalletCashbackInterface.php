<?php

declare(strict_types=1);

namespace Modules\Wallet\App\Contracts;

interface WalletCashbackInterface
{
    public function policy(int $tenantId, int $currencyId): array;

    public function configure(int $tenantId, int $currencyId, int $basisPoints, int $actorId): array;

    public function activity(int $tenantId, int $userId, int $page): array;

    public function reconcile(int $tenantId, int $orderId): void;
}
