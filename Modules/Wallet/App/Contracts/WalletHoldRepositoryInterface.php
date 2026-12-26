<?php

declare(strict_types=1);

namespace Modules\Wallet\App\Contracts;

use Modules\Wallet\App\Models\WalletHold;

interface WalletHoldRepositoryInterface
{
    public function findByPublicId(int $tenantId, string $publicId, bool $lock = false): ?WalletHold;

    public function findByIdempotencyKey(int $tenantId, string $key, bool $lock = false): ?WalletHold;

    public function findCustomerReservation(int $tenantId, int $userId, string $key): ?WalletHold;

    public function findBySourceEventKey(int $tenantId, string $key, bool $lock = false): ?WalletHold;

    public function findActiveForCart(int $tenantId, int $cartId, bool $lock = false): ?WalletHold;

    public function latestCartGeneration(int $tenantId, int $cartId, bool $lock = false): ?WalletHold;

    public function findForOrder(int $tenantId, int $orderId): ?WalletHold;

    public function sumActiveHoldsForAccount(int $tenantId, int $accountId): string;

    public function lockById(int $tenantId, int $holdId): ?WalletHold;

    public function reserve(int $tenantId, array $attributes): WalletHold;

    public function updateHold(WalletHold $record, array $changes): void;

    public function expiringHolds(int $tenantId, int $batch): iterable;
}
