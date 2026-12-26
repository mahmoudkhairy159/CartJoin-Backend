<?php

declare(strict_types=1);

namespace Modules\Loyalty\App\Contracts;

use DateTimeInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Modules\Loyalty\App\Models\LoyaltyPointLot;
use Modules\Loyalty\App\Models\LoyaltyRedemptionReservation;
use Modules\Loyalty\App\Models\LoyaltyTransaction;

interface LoyaltyLedgerRepositoryInterface
{
    public function transactionQueryForTenant(int $tenantId): Builder;

    public function findTransactionByIdempotencyKey(int $tenantId, string $key): ?LoyaltyTransaction;

    public function findTransactionBySourceEventKey(int $tenantId, string $key): ?LoyaltyTransaction;

    public function lotQueryForTenant(int $tenantId): Builder;

    public function fifoAvailableLots(int $tenantId, int $accountId, bool $lock = false, bool $includeExpired = false): Collection;

    public function lockLotById(int $tenantId, int $lotId): ?LoyaltyPointLot;

    public function expiringBalances(int $tenantId, DateTimeInterface $asOf, array $days): array;

    public function reserveLot(LoyaltyPointLot $lot, int $points): void;

    public function reverseLot(LoyaltyPointLot $lot, int $points): void;

    public function settleLot(LoyaltyRedemptionReservation $reservation, int $lotId, int $points, bool $consume): void;

    public function reminderLots(?int $tenantId): Builder;

    public function createPointLot(array $attributes): LoyaltyPointLot;

    public function createTransaction(array $attributes): LoyaltyTransaction;

    public function updatePointLot(LoyaltyPointLot $record, array $values): void;
}
