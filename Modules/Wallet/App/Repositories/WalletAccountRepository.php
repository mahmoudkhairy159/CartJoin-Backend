<?php

declare(strict_types=1);

namespace Modules\Wallet\App\Repositories;

use Modules\Wallet\App\Enums\WalletHoldStatus;
use Modules\Wallet\App\Enums\OrderWalletPaymentStatus;
use Modules\Wallet\App\Models\OrderWalletPayment;
use Illuminate\Database\Eloquent\Builder;
use Modules\Wallet\App\Models\WalletAccount;
use Modules\Wallet\App\Repositories\Concerns\TenantScopedRepository;

/**
 * WalletAccount repository (T031). Centralizes tenant predicates.
 */
final class WalletAccountRepository extends TenantScopedRepository
{
    public function hasReservedCheckoutDebit(int $tenantId, int $accountId, int $orderId, int $currencyId, string $amount): bool
    {
        return OrderWalletPayment::query()
            ->where('tenant_id', $tenantId)->where('wallet_account_id', $accountId)->where('order_id', $orderId)
            ->where('currency_id', $currencyId)->where('wallet_amount', $amount)
            ->where('status', OrderWalletPaymentStatus::RESERVED->value)
            ->whereHas('walletHold', fn ($hold) => $hold->where('tenant_id', $tenantId)->where('wallet_account_id', $accountId)
                ->where('order_id', $orderId)->where('currency_id', $currencyId)->where('amount', $amount)
                ->where('status', WalletHoldStatus::ACTIVE->value)->where('expires_at', '>', now()))
            ->lockForUpdate()->first(['id']) !== null;
    }

    public function model(): string
    {
        return WalletAccount::class;
    }

    public function findByPublicId(int $tenantId, string $publicId, bool $lock = false): ?WalletAccount
    {
        $query = $this->queryForTenant($tenantId)->where('public_id', $publicId);

        /** @var WalletAccount|null $result */
        $result = ($lock ? $query->lockForUpdate() : $query)->first();

        return $result;
    }

    public function findForUser(int $tenantId, int $userId, string $publicId, bool $lock = false): ?WalletAccount
    {
        $query = $this->queryForTenant($tenantId)
            ->where('user_id', $userId)
            ->where('public_id', $publicId);

        /** @var WalletAccount|null $result */
        $result = ($lock ? $query->lockForUpdate() : $query)->first();

        return $result;
    }

    public function findForUserCurrency(int $tenantId, int $userId, int $currencyId, bool $lock = false): ?WalletAccount
    {
        $query = $this->queryForTenant($tenantId)
            ->where('user_id', $userId)
            ->where('currency_id', $currencyId);

        /** @var WalletAccount|null $result */
        $result = ($lock ? $query->lockForUpdate() : $query)->first();

        return $result;
    }

    public function lockById(int $tenantId, int $accountId): ?WalletAccount
    {
        /** @var WalletAccount|null $result */
        $result = $this->queryForTenant($tenantId)->whereKey($accountId)->lockForUpdate()->first();

        return $result;
    }

    public function accountQueryForTenant(int $tenantId): Builder
    {
        return $this->queryForTenant($tenantId);
    }

    public function sumPostedBalanceForTenant(int $tenantId, int $currencyId): string
    {
        $sum = (string) $this->queryForTenant($tenantId)
            ->where('currency_id', $currencyId)
            ->sum('balance');

        return bcadd($sum, '0', 2);
    }

    public function sumHeldBalanceForTenant(int $tenantId, int $currencyId): string
    {
        $sum = (string) $this->queryForTenant($tenantId)
            ->where('currency_id', $currencyId)
            ->sum('held_balance');

        return bcadd($sum, '0', 2);
    }
}
