<?php

declare(strict_types=1);

namespace Modules\Loyalty\App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Loyalty\App\Contracts\LoyaltyAccountServiceInterface;
use Modules\Loyalty\App\Enums\LoyaltyAccountStatus;
use Modules\Loyalty\App\Enums\LoyaltyLotStatus;
use Modules\Loyalty\App\Exceptions\LoyaltyIneligibleException;
use Modules\Loyalty\App\Exceptions\LoyaltyStateConflictException;
use Modules\Loyalty\App\Models\LoyaltyAccount;
use Modules\Loyalty\App\Repositories\LoyaltyAccountRepository;
use Modules\Loyalty\App\Repositories\LoyaltyLedgerRepository;
use Modules\Loyalty\App\Repositories\LoyaltyProgramRepository;

/**
 * Account access, lazy enrollment, status controls, and projection reads.
 * Financial writes are delegated to LoyaltyLedgerService.
 */
final class LoyaltyAccountService implements LoyaltyAccountServiceInterface
{
    public function __construct(
        private LoyaltyAccountRepository $accounts,
        private LoyaltyProgramRepository $programs,
        private LoyaltyLedgerRepository $ledger,
        private LoyaltyAuditService $audit,
    ) {}

    /**
     * Resolve or lazily create the user's own default-program account.
     *
     * @internal used by earning/redemption services.
     */
    public function ensureAccount(int $tenantId, int $userId): LoyaltyAccount
    {
        $program = $this->programs->findActiveForTenant($tenantId)
            ?? $this->programs->findDefaultForTenant($tenantId);
        if ($program === null) {
            throw LoyaltyIneligibleException::for('feature_unavailable');
        }

        return DB::transaction(function () use ($tenantId, $userId, $program): LoyaltyAccount {
            // Serialize lazy enrollment on the tenant-owned program row. This
            // closes the first-event race without relying on a caught unique
            // constraint exception.
            $program->newQuery()
                ->where('tenant_id', $tenantId)
                ->whereKey($program->id)
                ->lockForUpdate()
                ->firstOrFail();

            return $this->accounts->findForUserProgram($tenantId, $userId, $program->id)
                ?? LoyaltyAccount::query()->create([
                    'tenant_id' => $tenantId,
                    'public_id' => (string) Str::uuid(),
                    'user_id' => $userId,
                    'loyalty_program_id' => $program->id,
                    'tier_id' => null,
                    'status' => LoyaltyAccountStatus::ACTIVE->value,
                    'points_balance' => 0,
                    'reserved_points' => 0,
                    'lifetime_points_earned' => 0,
                    'qualifying_points' => 0,
                    'qualifying_spend_minor' => 0,
                    'tier_qualified_at' => null,
                    'tier_expires_at' => null,
                    'lock_version' => 0,
                    'last_activity_at' => now(),
                ]);
        }, 3);
    }

    public function ownAccount(int $tenantId, int $userId): array
    {
        $account = $this->ensureAccount($tenantId, $userId);
        $account->load(['loyaltyProgram.translations', 'tier.translations']);

        return [
            'public_id' => $account->public_id,
            'status' => $account->status?->key(),
            'status_id' => $account->status?->value,
            'program' => [
                'public_id' => $account->loyaltyProgram?->public_id,
                'code' => $account->loyaltyProgram?->code,
            ],
            'points_balance' => $account->points_balance,
            'reserved_points' => $account->reserved_points,
            'available_points' => $account->status === LoyaltyAccountStatus::ACTIVE ? $account->availablePoints() : 0,
            'lifetime_points_earned' => $account->lifetime_points_earned,
            'qualifying_points' => $account->qualifying_points,
            'tier' => $account->tier_id ? [
                'public_id' => $account->tier?->public_id,
            ] : null,
        ];
    }

    public function ownHistory(int $tenantId, int $userId, array $filters = [], int $perPage = 15): array
    {
        $account = $this->ensureAccount($tenantId, $userId);

        $paginator = $this->ledger->transactionQueryForTenant($tenantId)
            ->where('loyalty_account_id', $account->id)
            ->when($filters['type'] ?? null, fn ($q, $type) => $q->where('type', (int) $type))
            ->when($filters['from'] ?? null, fn ($q, $from) => $q->where('effective_at', '>=', $from))
            ->when($filters['to'] ?? null, fn ($q, $to) => $q->where('effective_at', '<=', $to))
            ->latest('effective_at')
            ->paginate($perPage);

        return [
            'items' => $paginator->items(),
            'pagination' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'total' => $paginator->total(),
            ],
        ];
    }

    public function ownExpiringPoints(int $tenantId, int $userId): array
    {
        $account = $this->ensureAccount($tenantId, $userId);
        $offsets = array_map('intval', (array) config('loyalty.reminder_offset_days', [7, 30, 60]));

        $buckets = [];
        foreach ($offsets as $days) {
            $cutoff = now()->addDays($days);
            $points = $this->ledger->lotQueryForTenant($tenantId)
                ->where('loyalty_account_id', $account->id)
                ->where('status', LoyaltyLotStatus::AVAILABLE->value)
                ->whereColumn('reserved_points', '<', 'remaining_points')
                ->whereNotNull('expires_at')
                ->where('expires_at', '<=', $cutoff)
                ->selectRaw('COALESCE(SUM(remaining_points - reserved_points), 0) as pts')
                ->value('pts');
            $buckets[] = [
                'days' => $days,
                'points' => (int) $points,
                'expires_at' => $cutoff->toIso8601String(),
            ];
        }

        return ['buckets' => $buckets];
    }

    public function listAccounts(int $tenantId, array $filters = [], int $perPage = 15): array
    {
        $paginator = $this->accounts->queryForTenant($tenantId)
            ->when($filters['status'] ?? null, fn ($q, $status) => $q->where('status', (int) $status))
            ->when($filters['tier_id'] ?? null, fn ($q, $tier) => $q->where('tier_id', (int) $tier))
            ->with(['user', 'loyaltyProgram', 'tier'])
            ->latest()->paginate($perPage);

        return [
            'items' => $paginator->items(),
            'pagination' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'total' => $paginator->total(),
            ],
        ];
    }

    public function showAccount(int $tenantId, string $accountPublicId): array
    {
        $account = $this->accounts->findByPublicId($tenantId, $accountPublicId);
        if ($account === null) {
            return [];
        }
        $account->load(['user:id,name', 'tier:id,public_id,code']);

        return [
            'public_id' => $account->public_id,
            'status' => $account->status?->key(),
            'status_id' => $account->status?->value,
            'points_balance' => $account->points_balance,
            'reserved_points' => $account->reserved_points,
            'available_points' => $account->status === LoyaltyAccountStatus::ACTIVE ? $account->availablePoints() : 0,
            'lifetime_points_earned' => $account->lifetime_points_earned,
            'qualifying_points' => $account->qualifying_points,
            'user' => $account->user ? [
                'id' => $account->user->id,
                'name' => $account->user->name,
            ] : null,
            'tier' => $account->tier ? [
                'public_id' => $account->tier->public_id,
                'code' => $account->tier->code,
            ] : null,
            'tier_qualified_at' => $account->tier_qualified_at?->toIso8601String(),
            'tier_expires_at' => $account->tier_expires_at?->toIso8601String(),
        ];
    }

    public function suspendAccount(int $tenantId, int $actorId, string $accountPublicId, string $reason): array
    {
        return DB::transaction(function () use ($tenantId, $actorId, $accountPublicId, $reason): array {
            $account = $this->accounts->findByPublicId($tenantId, $accountPublicId, lock: true);
            if ($account === null) {
                throw LoyaltyIneligibleException::for('account_not_found');
            }
            if ($account->status !== LoyaltyAccountStatus::ACTIVE) {
                throw LoyaltyStateConflictException::for('invalid_state_transition');
            }
            $account->update(['status' => LoyaltyAccountStatus::SUSPENDED->value]);
            $this->audit->record(
                $tenantId,
                'loyalty.account.suspended',
                'loyalty_account',
                $account->public_id,
                'tenant-api',
                'tenant_admin',
                $actorId,
                reason: $reason,
            );

            return ['public_id' => $account->public_id, 'status' => LoyaltyAccountStatus::SUSPENDED->key()];
        }, 3);
    }

    public function resumeAccount(int $tenantId, int $actorId, string $accountPublicId): array
    {
        return DB::transaction(function () use ($tenantId, $actorId, $accountPublicId): array {
            $account = $this->accounts->findByPublicId($tenantId, $accountPublicId, lock: true);
            if ($account === null) {
                throw LoyaltyIneligibleException::for('account_not_found');
            }
            if ($account->status !== LoyaltyAccountStatus::SUSPENDED) {
                throw LoyaltyStateConflictException::for('invalid_state_transition');
            }
            $account->update(['status' => LoyaltyAccountStatus::ACTIVE->value]);
            $this->audit->record(
                $tenantId,
                'loyalty.account.resumed',
                'loyalty_account',
                $account->public_id,
                'tenant-api',
                'tenant_admin',
                $actorId,
            );

            return ['public_id' => $account->public_id, 'status' => LoyaltyAccountStatus::ACTIVE->key()];
        }, 3);
    }
}
