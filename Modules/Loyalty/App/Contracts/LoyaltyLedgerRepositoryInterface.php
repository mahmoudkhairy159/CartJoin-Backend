<?php

declare(strict_types=1);

namespace Modules\Loyalty\App\Contracts;

use Illuminate\Database\Eloquent\Builder;
use Modules\Loyalty\App\Models\LoyaltyPointLot;
use Modules\Loyalty\App\Models\LoyaltyTransaction;

interface LoyaltyLedgerRepositoryInterface
{
    public function transactionQueryForTenant(int $tenantId): Builder;

    public function findTransactionByIdempotencyKey(int $tenantId, string $key): ?LoyaltyTransaction;

    public function findTransactionBySourceEventKey(int $tenantId, string $key): ?LoyaltyTransaction;

    public function lotQueryForTenant(int $tenantId): Builder;

    /**
     * Select available lots for an account in deterministic FIFO order
     * (earliest expiry first, null-expiry last, then oldest), optionally locked.
     *
     * @return \Illuminate\Support\Collection<int, LoyaltyPointLot>
     */
    public function fifoAvailableLots(int $tenantId, int $accountId, bool $lock = false): \Illuminate\Support\Collection;

    public function findLotByPublicId(int $tenantId, string $publicId, bool $lock = false): ?LoyaltyPointLot;

    public function lockLotById(int $tenantId, int $lotId): ?LoyaltyPointLot;
}
