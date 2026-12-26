<?php

declare(strict_types=1);

namespace Modules\Wallet\App\Repositories;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Order\App\Enums\OrderStatusCode;
use Modules\Order\App\Models\Order;
use Modules\OrderReturn\App\Enums\ReturnRefundMethod;
use Modules\OrderReturn\App\Enums\ReturnStatus;
use Modules\Refund\App\Enums\RefundDestination;
use Modules\Refund\App\Enums\RefundFundingRail;
use Modules\Refund\App\Enums\RefundStatus;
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
        $account = new WalletAccount([
            'public_id' => (string) Str::uuid(),
            'tenant_id' => $tenantId,
            'user_id' => $userId,
            'currency_id' => $currencyId,
            'balance' => '0.00',
            'held_balance' => '0.00',
            'status' => WalletAccountStatus::ACTIVE->value,
            'lock_version' => 0,
            'last_activity_at' => now(),
        ]);
        if (! $account->save()) {
            throw new \RuntimeException('Wallet account was not recorded.');
        }

        return (int) $account->id;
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

    public function projectBalance(int $tenantId, int $accountId, string $balance): void
    {
        $updated = $this->queryForTenant($tenantId)->whereKey($accountId)->update([
            'balance' => $balance, 'lock_version' => DB::raw('lock_version + 1'), 'last_activity_at' => now(),
        ]);
        if ($updated !== 1) {
            throw new \RuntimeException('Wallet balance projection was not recorded.');
        }
    }

    public function projectHeldBalance(WalletAccount $account, string $balance): void
    {
        $this->queryForTenant((int) $account->tenant_id)->whereKey((int) $account->id)
            ->update(['held_balance' => $balance, 'last_activity_at' => now()]);
    }

    public function hasOutstandingObligations(WalletAccount $account): bool
    {
        $tenant = (int) $account->tenant_id;
        $orders = Order::query()->where('tenant_id', $tenant)
            ->where('user_id', $account->user_id)->where('currency_id', $account->currency_id);
        $walletOrders = (clone $orders)->where('wallet_total', '>', 0);
        $walletOrderIds = (clone $walletOrders)->select('id');
        $orderIds = (clone $orders)->select('id');
        $refunds = DB::table('refunds')->where('tenant_id', $tenant)->where('currency_id', $account->currency_id)
            ->whereIn('order_id', $orderIds)->whereIn('status', [
                RefundStatus::PENDING->value,
                RefundStatus::MANUAL_PENDING->value,
            ])->where(fn ($q) => $q->where('destination', RefundDestination::WALLET->value)
            ->orWhere('funding_rail', RefundFundingRail::WALLET->value)
            ->orWhere(fn ($legacy) => $legacy->whereNull('funding_rail')->whereIn('order_id', $walletOrderIds)));
        $returns = DB::table('return_requests')->where('tenant_id', $tenant)->where('user_id', $account->user_id)
            ->whereIn('order_id', $orderIds)->whereIn('status', [
                ReturnStatus::PENDING->value, ReturnStatus::APPROVED->value,
                ReturnStatus::RECEIVED->value, ReturnStatus::RESTOCKED->value,
            ])->where(fn ($q) => $q->where('requested_refund_method', ReturnRefundMethod::STORE_CREDIT->value)
            ->orWhere('refund_method', ReturnRefundMethod::STORE_CREDIT->value)->orWhereIn('order_id', $walletOrderIds));
        if ($refunds->exists() || $returns->exists()) {
            return true;
        }
        $tenders = DB::table('order_wallet_payments')->where('tenant_id', $tenant)->where('wallet_account_id', $account->id);
        if ((clone $tenders)->whereIn('status', [OrderWalletPaymentStatus::RESERVED->value,
            OrderWalletPaymentStatus::RECOVERY_REQUIRED->value])->exists()) {
            return true;
        }
        $terminalStatuses = [OrderStatusCode::CANCELLED->value, OrderStatusCode::REFUNDED->value];
        if ((clone $walletOrders)->whereNotIn('status', $terminalStatuses)->where(fn ($q) => $q->whereNull('settlement_completed_at')
            ->orWhereNotNull('settlement_review_at')->orWhereNotNull('wallet_settlement_blocked_at'))->exists()) {
            return true;
        }

        return false;
    }

    public function capturedOrders(WalletAccount $account): iterable
    {
        $captured = DB::table('order_wallet_payments')->where('tenant_id', $account->tenant_id)->where('wallet_account_id', $account->id)
            ->where('status', OrderWalletPaymentStatus::CAPTURED->value)
            ->whereColumn('captured_amount', '>', 'restored_amount')->select('order_id');

        return Order::query()->where('tenant_id', $account->tenant_id)
            ->where('user_id', $account->user_id)->where('currency_id', $account->currency_id)
            ->where('wallet_total', '>', 0)->whereIn('id', $captured)->lazyById(100);
    }

    public function updateStatus(WalletAccount $record, array $changes): void
    {
        $this->updateOwned($record, $changes);
    }

    public function accountById(int $tenantId, int $id): ?WalletAccount
    {
        return $this->queryForTenant($tenantId)->whereKey($id)->first();
    }

    public function reloadAccount(WalletAccount $account): WalletAccount
    {
        return $this->queryForTenant((int) $account->tenant_id)->findOrFail($account->id);
    }

    public function accountDetails(int $tenantId, string $publicId, ?int $userId = null): ?WalletAccount
    {
        $query = $this->queryForTenant($tenantId)->where('public_id', $publicId)->with('currency');
        if ($userId !== null) {
            $query->where('user_id', $userId);
        } else {
            $query->with(['user' => WalletCustomerScope::forTenant($tenantId)]);
        }

        return $query->first();
    }
}
