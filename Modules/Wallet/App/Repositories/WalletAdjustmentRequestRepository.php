<?php

declare(strict_types=1);

namespace Modules\Wallet\App\Repositories;

use Illuminate\Database\Eloquent\Builder;
use Modules\Wallet\App\Models\WalletAdjustmentRequest;
use Modules\Wallet\App\Repositories\Concerns\TenantScopedRepository;

/**
 * WalletAdjustmentRequest repository (T032).
 */
final class WalletAdjustmentRequestRepository extends TenantScopedRepository
{
    public function model(): string
    {
        return WalletAdjustmentRequest::class;
    }

    public function findByPublicId(int $tenantId, string $publicId, bool $lock = false): ?WalletAdjustmentRequest
    {
        $query = $this->queryForTenant($tenantId)->where('public_id', $publicId);

        /** @var WalletAdjustmentRequest|null $result */
        $result = ($lock ? $query->lockForUpdate() : $query)->first();

        return $result;
    }

    public function findByIdempotencyKey(int $tenantId, string $key): ?WalletAdjustmentRequest
    {
        /** @var WalletAdjustmentRequest|null $result */
        $result = $this->queryForTenant($tenantId)->where('idempotency_key', $key)->first();

        return $result;
    }

    public function adjustmentQueryForTenant(int $tenantId): Builder
    {
        return $this->queryForTenant($tenantId)->latest();
    }

    public function countPendingForAccount(int $tenantId, int $accountId): int
    {
        return (int) $this->queryForTenant($tenantId)
            ->where('wallet_account_id', $accountId)
            ->where('status', 1)
            ->count();
    }
}
