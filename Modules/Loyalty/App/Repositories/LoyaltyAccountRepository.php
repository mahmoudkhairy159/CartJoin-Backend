<?php

declare(strict_types=1);

namespace Modules\Loyalty\App\Repositories;

use Illuminate\Support\Facades\DB;
use Modules\Loyalty\App\Contracts\LoyaltyAccountRepositoryInterface;
use Modules\Loyalty\App\Enums\LoyaltyAccountStatus;
use Modules\Loyalty\App\Exceptions\LoyaltyStateConflictException;
use Modules\Loyalty\App\Models\LoyaltyAccount;
use Modules\Loyalty\App\Repositories\Concerns\PersistsLoyaltyRecords;
use Modules\Loyalty\App\Repositories\Concerns\TenantScopedRepository;

final class LoyaltyAccountRepository extends TenantScopedRepository implements LoyaltyAccountRepositoryInterface
{
    use PersistsLoyaltyRecords;

    public function model(): string
    {
        return LoyaltyAccount::class;
    }

    public function findByPublicId(int $tenantId, string $publicId, bool $lock = false): ?LoyaltyAccount
    {
        $query = $this->queryForTenant($tenantId)->where('public_id', $publicId);

        /** @var LoyaltyAccount|null $result */
        $result = ($lock ? $query->lockForUpdate() : $query)->first();

        return $result;
    }

    public function findForUserProgram(int $tenantId, int $userId, int $programId, bool $lock = false): ?LoyaltyAccount
    {
        $query = $this->queryForTenant($tenantId)
            ->where('user_id', $userId)
            ->where('loyalty_program_id', $programId);

        /** @var LoyaltyAccount|null $result */
        $result = ($lock ? $query->lockForUpdate() : $query)->first();

        return $result;
    }

    public function lockById(int $tenantId, int $accountId): ?LoyaltyAccount
    {
        /** @var LoyaltyAccount|null $result */
        $result = $this->queryForTenant($tenantId)
            ->whereKey($accountId)
            ->lockForUpdate()
            ->first();

        return $result;
    }

    /** @return array{reserved_points:int,negative_points:int} */
    public function liabilityTotals(int $tenantId): array
    {
        $row = $this->queryForTenant($tenantId)->toBase()
            ->selectRaw('SUM(reserved_points) AS held, SUM(CASE WHEN points_balance < 0 THEN points_balance ELSE 0 END) AS deficit')
            ->first();

        return ['reserved_points' => (int) $row->held, 'negative_points' => (int) $row->deficit];
    }

    /** @return array{active_accounts:int,lifetime_earned:int} */
    public function engagementTotals(int $tenantId): array
    {
        $row = $this->queryForTenant($tenantId)->toBase()
            ->selectRaw('SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) AS active_count, SUM(lifetime_points_earned) AS earned',
                [LoyaltyAccountStatus::ACTIVE->value])->first();

        return ['active_accounts' => (int) $row->active_count, 'lifetime_earned' => (int) $row->earned];
    }

    public function changeReserved(int $tenantId, int $accountId, int $delta): void
    {
        $query = $this->queryForTenant($tenantId)->whereKey($accountId);
        if ($delta < 0) {
            $query->where('reserved_points', '>=', -$delta);
        } else {
            $query->whereRaw('points_balance >= reserved_points + ?', [$delta]);
        }
        $changes = ['lock_version' => DB::raw('lock_version + 1')];
        if ($delta > 0) {
            $changes['last_activity_at'] = now();
        }
        if ($query->increment('reserved_points', $delta, $changes) !== 1) {
            throw LoyaltyStateConflictException::for('reservation_not_active');
        }
    }

    public function updateProjection(int $tenantId, int $accountId, array $values): void
    {
        if ($this->queryForTenant($tenantId)->whereKey($accountId)->update($values) !== 1) {
            throw new \RuntimeException('Loyalty account projection could not be updated.');
        }
    }

    public function createAccount(array $attributes): LoyaltyAccount
    {
        $record = new LoyaltyAccount($attributes);
        $this->persist($record);

        return $record;
    }

    public function updateAccount(LoyaltyAccount $record, array $values): void
    {
        $this->persist($record->fill($values));
    }
}
