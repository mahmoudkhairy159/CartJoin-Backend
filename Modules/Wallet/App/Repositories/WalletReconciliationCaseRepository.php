<?php

declare(strict_types=1);

namespace Modules\Wallet\App\Repositories;

use Illuminate\Database\Eloquent\Builder;
use Modules\Wallet\App\Models\WalletReconciliationCase;
use Modules\Wallet\App\Repositories\Concerns\TenantScopedRepository;

/**
 * WalletReconciliationCase repository (T032).
 */
final class WalletReconciliationCaseRepository extends TenantScopedRepository
{
    public function model(): string
    {
        return WalletReconciliationCase::class;
    }

    public function findByPublicId(int $tenantId, string $publicId, bool $lock = false): ?WalletReconciliationCase
    {
        $query = $this->queryForTenant($tenantId)->where('public_id', $publicId);

        /** @var WalletReconciliationCase|null $result */
        $result = ($lock ? $query->lockForUpdate() : $query)->first();

        return $result;
    }

    public function findByDeduplicationKey(int $tenantId, string $key, bool $lock = false): ?WalletReconciliationCase
    {
        $query = $this->queryForTenant($tenantId)->where('deduplication_key', $key);
        /** @var WalletReconciliationCase|null $result */
        $result = ($lock ? $query->lockForUpdate() : $query)->first();

        return $result;
    }

    public function caseQueryForTenant(int $tenantId): Builder
    {
        return $this->queryForTenant($tenantId)->latest();
    }

    public function countBlockingForAccount(int $tenantId, int $accountId): int
    {
        return (int) $this->queryForTenant($tenantId)
            ->where('wallet_account_id', $accountId)
            ->whereIn('status', [1, 2]) // OPEN, INVESTIGATING
            ->count();
    }
}
