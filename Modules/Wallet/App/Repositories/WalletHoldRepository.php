<?php

declare(strict_types=1);

namespace Modules\Wallet\App\Repositories;

use Illuminate\Database\Eloquent\Builder;
use Modules\Wallet\App\Contracts\WalletHoldRepositoryInterface;
use Modules\Wallet\App\Enums\WalletHoldStatus;
use Modules\Wallet\App\Models\WalletHold;
use Modules\Wallet\App\Repositories\Concerns\TenantScopedRepository;

/**
 * WalletHold repository (T031).
 */
final class WalletHoldRepository extends TenantScopedRepository implements WalletHoldRepositoryInterface
{
    public function model(): string
    {
        return WalletHold::class;
    }

    public function findByPublicId(int $tenantId, string $publicId, bool $lock = false): ?WalletHold
    {
        $query = $this->queryForTenant($tenantId)->where('public_id', $publicId);

        /** @var WalletHold|null $result */
        $result = ($lock ? $query->lockForUpdate() : $query)->first();

        return $result;
    }

    public function findByIdempotencyKey(int $tenantId, string $key, bool $lock = false): ?WalletHold
    {
        /** @var WalletHold|null $result */
        $result = $this->queryForTenant($tenantId)->where('idempotency_key', $key)->when($lock, fn ($query) => $query->lockForUpdate())->first();

        return $result;
    }

    public function findCustomerReservation(int $tenantId, int $userId, string $key): ?WalletHold
    {
        return $this->queryForTenant($tenantId)->where('idempotency_key', $key)
            ->whereHas('walletAccount', fn ($query) => $query->where('tenant_id', $tenantId)->where('user_id', $userId))
            ->first();
    }

    public function findBySourceEventKey(int $tenantId, string $key, bool $lock = false): ?WalletHold
    {
        /** @var WalletHold|null $result */
        $result = $this->queryForTenant($tenantId)->where('source_event_key', $key)->when($lock, fn ($query) => $query->lockForUpdate())->first();

        return $result;
    }

    /**
     * The cart's not-yet-attached hold. Holds that already carry an
     * `order_id` — a single-order attach, or the per-order children of a
     * multi-vendor split (which inherit the parent's `cart_id`) — belong to
     * the order paths (`findForOrder`), never to the cart.
     */
    public function findActiveForCart(int $tenantId, int $cartId, bool $lock = false): ?WalletHold
    {
        /** @var WalletHold|null $result */
        $result = $this->queryForTenant($tenantId)
            ->where('cart_id', $cartId)
            ->whereNull('order_id')
            ->when($lock, fn ($query) => $query->lockForUpdate())
            ->where('status', WalletHoldStatus::ACTIVE->value)
            ->first();

        return $result;
    }

    public function latestCartGeneration(int $tenantId, int $cartId, bool $lock = false): ?WalletHold
    {
        return $this->queryForTenant($tenantId)->where('cart_id', $cartId)->whereNull('order_id')
            ->orderByDesc('id')->when($lock, fn ($query) => $query->lockForUpdate())->first(['public_id', 'status']);
    }

    public function findForOrder(int $tenantId, int $orderId): ?WalletHold
    {
        /** @var WalletHold|null $result */
        $result = $this->queryForTenant($tenantId)
            ->where('order_id', $orderId)
            ->latest('id')
            ->first();

        return $result;
    }

    public function sumActiveHoldsForAccount(int $tenantId, int $accountId): string
    {
        $sum = (string) $this->queryForTenant($tenantId)
            ->where('wallet_account_id', $accountId)
            ->where('status', WalletHoldStatus::ACTIVE->value)
            ->sum('amount');

        return bcadd($sum, '0', 2);
    }

    private function dueForExpiry(int $tenantId): Builder
    {
        return $this->queryForTenant($tenantId)
            ->where('status', WalletHoldStatus::ACTIVE->value)
            ->where('expires_at', '<=', now());
    }

    public function lockById(int $tenantId, int $holdId): ?WalletHold
    {
        /** @var WalletHold|null $result */
        $result = $this->queryForTenant($tenantId)->whereKey($holdId)->lockForUpdate()->first();

        return $result;
    }

    public function reserve(int $tenantId, array $attributes): WalletHold
    {
        $record = new WalletHold(['tenant_id' => $tenantId] + $attributes);
        if (! $record->save()) {
            throw new \RuntimeException('Wallet hold was not recorded.');
        }

        return $record;
    }

    public function updateHold(WalletHold $record, array $changes): void
    {
        $this->updateOwned($record, $changes);
    }

    public function expiringHolds(int $tenantId, int $batch): iterable
    {
        return $this->dueForExpiry($tenantId)->select(['id', 'tenant_id', 'public_id'])->lazyById(max(1, $batch));
    }
}
