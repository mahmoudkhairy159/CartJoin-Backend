<?php

declare(strict_types=1);

namespace Modules\Wallet\App\Repositories;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Modules\Wallet\App\Contracts\WalletAdjustmentRequestRepositoryInterface;
use Modules\Wallet\App\Models\WalletAdjustmentRequest;
use Modules\Wallet\App\Queries\WalletCustomerScope;
use Modules\Wallet\App\Repositories\Concerns\TenantScopedRepository;

/**
 * WalletAdjustmentRequest repository (T032).
 */
final class WalletAdjustmentRequestRepository extends TenantScopedRepository implements WalletAdjustmentRequestRepositoryInterface
{
    public function model(): string
    {
        return WalletAdjustmentRequest::class;
    }

    public function lockTenant(int $tenantId): void
    {
        DB::table('tenants')->where('id', $tenantId)->lockForUpdate()->firstOrFail();
    }

    public function createPending(array $attributes): WalletAdjustmentRequest
    {
        return WalletAdjustmentRequest::query()->create($attributes);
    }

    public function findByPublicId(int $tenantId, string $publicId, bool $lock = false): ?WalletAdjustmentRequest
    {
        $query = $this->queryForTenant($tenantId)->where('public_id', $publicId)
            ->withExists(['walletAccount as account_in_scope' => fn ($account) => $account->where('tenant_id', $tenantId)]);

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

    public function tenantPage(int $tenantId, array $filters, int $perPage, int $page): LengthAwarePaginator
    {
        return $this->queryForTenant($tenantId)
            ->latest()->orderByDesc('id')
            ->filter(array_filter([
                'search' => $filters['search'] ?? null,
                'status' => $filters['status'] ?? null,
                'direction' => $filters['direction'] ?? null,
            ], static fn ($value) => $value !== null && $value !== ''))
            ->with(['walletAccount' => fn ($account) => $account->select(['id', 'public_id', 'user_id'])->where('tenant_id', $tenantId)
                ->with(['user' => WalletCustomerScope::forTenant($tenantId)])])
            ->paginate($perPage, ['*'], 'page', $page);
    }

    public function countPendingForAccount(int $tenantId, int $accountId): int
    {
        return (int) $this->queryForTenant($tenantId)
            ->where('wallet_account_id', $accountId)
            ->where('status', 1)
            ->count();
    }
}
