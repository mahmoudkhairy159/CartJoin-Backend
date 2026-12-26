<?php

declare(strict_types=1);

namespace Modules\Wallet\App\Contracts;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Modules\Wallet\App\Models\WalletAccount;

interface WalletAccountRepositoryInterface
{
    public function hasReservedCheckoutDebit(int $tenantId, int $accountId, int $orderId, int $currencyId, string $amount): bool;

    public function platformTenant(string $publicId): ?int;

    public function openAccount(int $tenantId, int $userId, int $currencyId): int;

    public function findByPublicId(int $tenantId, string $publicId, bool $lock = false): ?WalletAccount;

    public function findForUser(int $tenantId, int $userId, string $publicId, bool $lock = false): ?WalletAccount;

    public function findForUserCurrency(int $tenantId, int $userId, int $currencyId, bool $lock = false): ?WalletAccount;

    public function lockById(int $tenantId, int $accountId): ?WalletAccount;

    public function customerPage(int $tenantId, int $userId, array $filters, int $perPage, int $page): LengthAwarePaginator;

    public function tenantPage(int $tenantId, array $filters, int $perPage, int $page): LengthAwarePaginator;

    public function eachAccountBatch(int $tenantId, int $size, callable $process): void;

    public function sumPostedBalanceForTenant(int $tenantId, int $currencyId): string;

    public function sumHeldBalanceForTenant(int $tenantId, int $currencyId): string;

    public function projectBalance(int $tenantId, int $accountId, string $balance): void;

    public function projectHeldBalance(WalletAccount $account, string $balance): void;

    public function hasOutstandingObligations(WalletAccount $account): bool;

    public function capturedOrders(WalletAccount $account): iterable;

    public function updateStatus(WalletAccount $record, array $changes): void;

    public function accountById(int $tenantId, int $id): ?WalletAccount;

    public function reloadAccount(WalletAccount $account): WalletAccount;

    public function accountDetails(int $tenantId, string $publicId, ?int $userId = null): ?WalletAccount;
}
