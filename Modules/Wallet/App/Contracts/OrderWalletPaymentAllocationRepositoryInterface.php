<?php

declare(strict_types=1);

namespace Modules\Wallet\App\Contracts;

use Illuminate\Support\Collection;
use Modules\Wallet\App\Models\OrderWalletPaymentAllocation;

interface OrderWalletPaymentAllocationRepositoryInterface
{
    public function recordAllocation(int $tenantId, array $attributes): OrderWalletPaymentAllocation;

    public function updateAllocation(OrderWalletPaymentAllocation $record, array $changes): void;

    public function paymentLines(int $tenantId, int $paymentId, bool $lock = false): Collection;

    public function lockLine(int $tenantId, int $paymentId, int $itemId): ?OrderWalletPaymentAllocation;
}
