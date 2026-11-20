<?php

declare(strict_types=1);

namespace Modules\Loyalty\App\Repositories;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Loyalty\App\Enums\LoyaltyLotStatus;
use Modules\Loyalty\App\Models\LoyaltyPointLot;
use Modules\Loyalty\App\Models\LoyaltyTransaction;

final class LoyaltyLedgerRepository extends CustomBaseRepository
{
    public function model(): string
    {
        return LoyaltyTransaction::class;
    }

    public function transactionQueryForTenant(int $tenantId): Builder
    {
        return LoyaltyTransaction::query()->where('tenant_id', $tenantId);
    }

    public function findTransactionByIdempotencyKey(int $tenantId, string $key): ?LoyaltyTransaction
    {
        /** @var LoyaltyTransaction|null */
        return $this->transactionQueryForTenant($tenantId)->where('idempotency_key', $key)->first();
    }

    public function findTransactionBySourceEventKey(int $tenantId, string $key): ?LoyaltyTransaction
    {
        /** @var LoyaltyTransaction|null */
        return $this->transactionQueryForTenant($tenantId)->where('source_event_key', $key)->first();
    }

    public function lotQueryForTenant(int $tenantId): Builder
    {
        return LoyaltyPointLot::query()->where('tenant_id', $tenantId);
    }

    public function fifoAvailableLots(int $tenantId, int $accountId, bool $lock = false, bool $includeExpired = false): Collection
    {
        // Earliest expiry first, null-expiry last, then oldest creation, then id.
        $query = $this->lotQueryForTenant($tenantId)
            ->where('loyalty_account_id', $accountId)
            ->where('status', LoyaltyLotStatus::AVAILABLE->value)
            ->whereColumn('reserved_points', '<', 'remaining_points')
            ->when(! $includeExpired, fn ($query) => $query->where(fn ($expiry) => $expiry
                ->whereNull('expires_at')->orWhere('expires_at', '>', now())))
            ->orderByRaw('expires_at IS NULL, expires_at ASC')
            ->orderBy('created_at')
            ->orderBy('id');

        return ($lock ? $query->lockForUpdate() : $query)->get();
    }

    public function findLotByPublicId(int $tenantId, string $publicId, bool $lock = false): ?LoyaltyPointLot
    {
        $query = $this->lotQueryForTenant($tenantId)->where('public_id', $publicId);

        /** @var LoyaltyPointLot|null */
        return ($lock ? $query->lockForUpdate() : $query)->first();
    }

    public function lockLotById(int $tenantId, int $lotId): ?LoyaltyPointLot
    {
        /** @var LoyaltyPointLot|null */
        return $this->lotQueryForTenant($tenantId)
            ->whereKey($lotId)
            ->lockForUpdate()
            ->first();
    }
}
