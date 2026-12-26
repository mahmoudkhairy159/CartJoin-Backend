<?php

declare(strict_types=1);

namespace Modules\Wallet\App\Repositories;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Modules\Wallet\App\Contracts\WalletAdjustmentRequestRepositoryInterface;
use Modules\Wallet\App\Enums\WalletAdjustmentStatus;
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
        $request = new WalletAdjustmentRequest($attributes);
        if (! $request->save()) {
            throw new \RuntimeException('Wallet adjustment request was not recorded.');
        }

        return $request;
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

    public function updateRequest(WalletAdjustmentRequest $record, array $changes): void
    {
        $this->updateOwned($record, $changes);
    }

    public function compensationEvidence(int $tenantId, int $accountId, string $key): ?object
    {
        return DB::table('wallet_reconciliation_case_events as e')->join('wallet_reconciliation_cases as c', 'c.id', '=', 'e.case_id')
            ->where('c.tenant_id', $tenantId)->where('e.tenant_id', $tenantId)->where('e.action', 'compensation-request')
            ->where('e.request_key', $key)->where('c.wallet_account_id', $accountId)
            ->first(['e.evidence as request_evidence', 'c.evidence as case_evidence', 'c.status']);
    }

    public function expirePending(int $tenantId, ?int $accountId = null): void
    {
        $this->queryForTenant($tenantId)->when($accountId !== null, fn ($query) => $query->where('wallet_account_id', $accountId))
            ->where('status', WalletAdjustmentStatus::PENDING->value)->where('expires_at', '<=', now())
            ->update(['status' => WalletAdjustmentStatus::EXPIRED->value, 'decided_at' => now(), 'updated_at' => now()]);
    }
}
