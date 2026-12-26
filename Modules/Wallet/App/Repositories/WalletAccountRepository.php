<?php

declare(strict_types=1);

namespace Modules\Wallet\App\Repositories;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Wallet\App\Contracts\WalletAccountRepositoryInterface;
use Modules\Wallet\App\Enums\OrderWalletPaymentStatus;
use Modules\Wallet\App\Enums\WalletAccountStatus;
use Modules\Wallet\App\Enums\WalletHoldStatus;
use Modules\Wallet\App\Models\OrderWalletPayment;
use Modules\Wallet\App\Models\WalletAccount;
use Modules\Wallet\App\Queries\WalletCustomerScope;
use Modules\Wallet\App\Repositories\Concerns\TenantScopedRepository;

/**
 * WalletAccount repository (T031). Centralizes tenant predicates.
 */
final class WalletAccountRepository extends TenantScopedRepository implements WalletAccountRepositoryInterface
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

    public function platformTenant(string $publicId): ?int
    {
        $tenantId = DB::table('wallet_accounts')->where('public_id', $publicId)->value('tenant_id');

        return $tenantId === null ? null : (int) $tenantId;
    }

    public function openAccount(int $tenantId, int $userId, int $currencyId): int
    {
        return (int) WalletAccount::query()->create([
            'public_id' => (string) Str::uuid(),
            'tenant_id' => $tenantId,
            'user_id' => $userId,
            'currency_id' => $currencyId,
            'balance' => '0.00',
            'held_balance' => '0.00',
            'status' => WalletAccountStatus::ACTIVE->value,
            'lock_version' => 0,
            'last_activity_at' => now(),
        ])->id;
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

    public function customerPage(int $tenantId, int $userId, array $filters, int $perPage, int $page): LengthAwarePaginator
    {
        return $this->queryForTenant($tenantId)
            ->where('user_id', $userId)
            ->filter(array_filter([
                'search' => $filters['search'] ?? null,
                'status' => $filters['status'] ?? null,
            ], static fn ($value) => $value !== null && $value !== ''))
            ->when($filters['currency_id'] ?? null, fn ($q, $c) => $q->where('currency_id', (int) $c))
            ->with('currency')
            ->orderByRaw('CASE WHEN status = ? THEN 0 ELSE 1 END', [WalletAccountStatus::ACTIVE->value])
            ->latest('last_activity_at')
            ->orderBy('id')
            ->paginate($perPage, ['*'], 'page', $page);
    }

    public function tenantPage(int $tenantId, array $filters, int $perPage, int $page): LengthAwarePaginator
    {
        return $this->queryForTenant($tenantId)
            ->when($filters['currency_id'] ?? null, fn ($q, $c) => $q->where('currency_id', (int) $c))
            ->when($filters['status'] ?? null, fn ($q, $s) => $q->where('status', (int) $s))
            ->when(isset($filters['search']) && $filters['search'] !== '', function ($q) use ($filters): void {
                $q->whereHas('user', WalletCustomerScope::matchingAccount((string) $filters['search']));
            })
            ->with(['user' => WalletCustomerScope::forTenant($tenantId), 'currency'])
            ->latest('last_activity_at')->orderByDesc('id')
            ->paginate($perPage, ['*'], 'page', $page);
    }

    public function eachAccountBatch(int $tenantId, int $size, callable $process): void
    {
        $this->queryForTenant($tenantId)->select('id')->chunkById($size, $process);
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
