<?php

declare(strict_types=1);

namespace Modules\Loyalty\App\Repositories;

use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Loyalty\App\Contracts\LoyaltyLedgerRepositoryInterface;
use Modules\Loyalty\App\Enums\LoyaltyLotStatus;
use Modules\Loyalty\App\Exceptions\LoyaltyStateConflictException;
use Modules\Loyalty\App\Models\LoyaltyPointLot;
use Modules\Loyalty\App\Models\LoyaltyRedemptionReservation;
use Modules\Loyalty\App\Models\LoyaltyTransaction;
use Modules\Loyalty\App\Repositories\Concerns\PersistsLoyaltyRecords;

final class LoyaltyLedgerRepository extends CustomBaseRepository implements LoyaltyLedgerRepositoryInterface
{
    use PersistsLoyaltyRecords;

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

    /** @param list<int> $days */
    public function expiringBalances(int $tenantId, DateTimeInterface $asOf, array $days): array
    {
        if ($days === []) {
            return [];
        }
        $query = $this->lotQueryForTenant($tenantId)->toBase()
            ->where('status', LoyaltyLotStatus::AVAILABLE->value)
            ->whereColumn('reserved_points', '<', 'remaining_points')
            ->where('expires_at', '<=', CarbonImmutable::instance($asOf)->addDays(max($days)));
        foreach (array_values($days) as $index => $offset) {
            $query->selectRaw("SUM(CASE WHEN expires_at <= ? THEN remaining_points - reserved_points ELSE 0 END) AS bucket_$index",
                [CarbonImmutable::instance($asOf)->addDays($offset)]);
        }

        return array_map('intval', array_values((array) $query->first()));
    }

    public function reserveLot(LoyaltyPointLot $lot, int $points): void
    {
        $changed = $this->lotQueryForTenant((int) $lot->tenant_id)->whereKey($lot->id)
            ->where('loyalty_account_id', $lot->loyalty_account_id)
            ->whereRaw('remaining_points >= reserved_points + ?', [$points])
            ->increment('reserved_points', $points, ['lock_version' => DB::raw('lock_version + 1')]);
        if ($changed !== 1) {
            throw LoyaltyStateConflictException::for('reservation_not_active');
        }
    }

    public function reverseLot(LoyaltyPointLot $lot, int $points): void
    {
        $changes = ['lock_version' => DB::raw('lock_version + 1')];
        if ((int) $lot->remaining_points === $points) {
            $changes['status'] = LoyaltyLotStatus::REVERSED->value;
        }
        $changed = $this->lotQueryForTenant((int) $lot->tenant_id)->whereKey($lot->id)
            ->where('loyalty_account_id', $lot->loyalty_account_id)
            ->where('remaining_points', $lot->remaining_points)
            ->whereRaw('remaining_points >= reserved_points + ?', [$points])
            ->decrement('remaining_points', $points, $changes);
        if ($changed !== 1) {
            throw LoyaltyStateConflictException::for('reservation_not_active');
        }
    }

    public function settleLot(LoyaltyRedemptionReservation $reservation, int $lotId, int $points, bool $consume): void
    {
        $changes = ['lock_version' => DB::raw('lock_version + 1')];
        if ($consume) {
            // Evaluate status before decrementing the balance on MySQL.
            $changes['status'] = DB::raw('CASE WHEN remaining_points = '.$points.' THEN '.LoyaltyLotStatus::CONSUMED->value.' ELSE status END');
            $changes['remaining_points'] = DB::raw('remaining_points - '.$points);
        }
        $changed = $this->lotQueryForTenant((int) $reservation->tenant_id)->whereKey($lotId)
            ->where('loyalty_account_id', $reservation->loyalty_account_id)
            ->where('reserved_points', '>=', $points)->whereColumn('remaining_points', '>=', 'reserved_points')
            ->decrement('reserved_points', $points, $changes);
        if ($changed !== 1) {
            throw LoyaltyStateConflictException::for('reservation_not_active');
        }
    }

    public function reminderLots(?int $tenantId): Builder
    {
        return LoyaltyPointLot::query()
            ->where('status', LoyaltyLotStatus::AVAILABLE->value)
            ->whereColumn('reserved_points', '<', 'remaining_points')
            ->where('expires_at', '>', now())
            ->when($tenantId !== null, fn ($q) => $q->where('tenant_id', $tenantId));
    }

    public function createPointLot(array $attributes): LoyaltyPointLot
    {
        $record = new LoyaltyPointLot($attributes);
        $this->persist($record);

        return $record;
    }

    public function createTransaction(array $attributes): LoyaltyTransaction
    {
        $record = new LoyaltyTransaction($attributes);
        $this->persist($record);

        return $record;
    }

    public function updatePointLot(LoyaltyPointLot $record, array $values): void
    {
        $this->persist($record->fill($values));
    }
}
