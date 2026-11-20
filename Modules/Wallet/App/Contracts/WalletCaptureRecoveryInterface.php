<?php

declare(strict_types=1);

namespace Modules\Wallet\App\Contracts;

interface WalletCaptureRecoveryInterface
{
    public function recordFailedCapture(int $tenantId, int $orderId, ?int $userId, int $currencyId, string $code): void;
}
