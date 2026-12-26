<?php

declare(strict_types=1);

namespace Modules\Wallet\App\Contracts;

use Modules\Wallet\App\Models\OrderWalletPayment;

interface WalletOrderAllocationServiceInterface
{
    public function allocate(OrderWalletPayment $payment, array $items): array;

    public function calculateShares(string $total, array $items): array;
}
