<?php

declare(strict_types=1);

namespace Modules\Wallet\App\Contracts;

use Modules\Wallet\App\DTOs\Refund\SuccessfulWalletRefundData;
use Modules\Wallet\App\DTOs\Refund\WalletRefundResult;

/**
 * Producer-owned Wallet refund contract (T039). Owned/bound by Wallet;
 * consumed by a queued after-commit Refund listener.
 *
 * Restores the original Wallet-funded share exactly once and separately
 * credits any explicitly-selected Wallet destination exactly once.
 */
interface WalletRefundInterface
{
    public function applySuccessfulRefund(SuccessfulWalletRefundData $data): WalletRefundResult;

    /** Remaining captured original tender by item and shipping, before pending Refund reservations. */
    public function refundableComponents(int $tenantId, int $orderId): array;

    public function canCreditCustomer(int $tenantId, int $userId, int $currencyId): bool;

    public function recordSettlementFailure(int $tenantId, int $userId, int $currencyId, int $orderId, int $refundId, string $error): void;

    public function settleAllocatedRefund(
        int $tenantId,
        int $orderId,
        int $userId,
        int $currencyId,
        int $refundId,
        string $amount,
        bool $restoreOriginal,
        array $lineAmounts = [],
        string $shippingAmount = '0.00',
    ): string;
}
