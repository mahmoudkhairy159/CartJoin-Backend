<?php

declare(strict_types=1);

namespace Modules\Loyalty\App\Services;

use App\Support\ApiPagination;
use App\Support\ListDateRange;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Loyalty\App\Contracts\LoyaltyAccountRepositoryInterface;
use Modules\Loyalty\App\Contracts\LoyaltyAccountServiceInterface;
use Modules\Loyalty\App\Contracts\LoyaltyLedgerRepositoryInterface;
use Modules\Loyalty\App\Contracts\LoyaltyOperationsRepositoryInterface;
use Modules\Loyalty\App\Contracts\LoyaltyProgramRepositoryInterface;
use Modules\Loyalty\App\Enums\LoyaltyAccountStatus;
use Modules\Loyalty\App\Enums\LoyaltyLotStatus;
use Modules\Loyalty\App\Enums\LoyaltyRiskAlertStatus;
use Modules\Loyalty\App\Enums\LoyaltyTierStatus;
use Modules\Loyalty\App\Exceptions\LoyaltyIneligibleException;
use Modules\Loyalty\App\Exceptions\LoyaltyStateConflictException;
use Modules\Loyalty\App\Models\LoyaltyAccount;
use Modules\Loyalty\App\Models\LoyaltyTier;
use Modules\Loyalty\App\Queries\LoyaltyRelations;

/**
 * Account access, lazy enrollment, status controls, and projection reads.
 * Financial writes are delegated to LoyaltyLedgerService.
 */
final class LoyaltyAccountService implements LoyaltyAccountServiceInterface
{
    public function __construct(
        private readonly LoyaltyOperationsRepositoryInterface $operations,

        private LoyaltyAccountRepositoryInterface $accounts,
        private LoyaltyProgramRepositoryInterface $programs,
        private LoyaltyLedgerRepositoryInterface $ledger,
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
            ?? $this->programs->queryForTenant($tenantId)->where('is_default', 1)->latest('id')->first();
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

            $existing = $this->accounts->findForUserProgram($tenantId, $userId, $program->id);
            if ($existing !== null) {
                return $existing;
            }
            $account = $this->accounts->createAccount([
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
            $this->audit->record($tenantId, 'loyalty.account.enrolled', 'loyalty_account', $account->public_id,
                actorType: 'user', actorId: $userId);

            return $account;
        }, 3);
    }

    public function ownAccount(int $tenantId, int $userId): array
    {
        $account = $this->ensureAccount($tenantId, $userId);
        $scope = LoyaltyRelations::tenant($tenantId);
        $account->load(['loyaltyProgram' => $scope, 'loyaltyProgram.currentRuleVersion' => $scope,
            'tier' => $scope, 'tier.translations' => $scope]);
        $version = $account->loyaltyProgram?->currentRuleVersion;
        $tiers = $this->programs->tierQueryForTenant($tenantId)->where('loyalty_program_id', $account->loyalty_program_id)
            ->where('status', LoyaltyTierStatus::ACTIVE->value)
            ->where(fn ($query) => $query->whereNull('effective_from')->orWhere('effective_from', '<=', now()))
            ->where(fn ($query) => $query->whereNull('effective_to')->orWhere('effective_to', '>', now()))
            ->with(['translations' => LoyaltyRelations::tenant($tenantId)])->orderBy('threshold_value')->get();
        $next = $tiers->first(fn ($tier) => $tier->threshold_value > ($account->tier?->threshold_value ?? -1));
        $redeemable = (int) $this->ledger->fifoAvailableLots($tenantId, $account->id)
            ->sum(fn ($lot) => max(0, $lot->remaining_points - $lot->reserved_points));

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
            'available_points' => $account->status === LoyaltyAccountStatus::ACTIVE ? min($redeemable, $account->availablePoints()) : 0,
            'lifetime_points_earned' => $account->lifetime_points_earned,
            'qualifying_points' => $account->qualifying_points,
            'qualification_metric' => $version?->qualification_metric?->value,
            'redemption_increment' => (int) ($version?->redemption_increment ?? 1),
            'member_since' => $account->created_at?->toIso8601String(),
            'tier' => $account->tier ? $this->customerTier($account->tier) : null,
            'next_tier' => $next ? $this->customerTier($next) : null,
            'tiers' => $tiers->map(fn ($tier) => $this->customerTier($tier))->all(),
        ];
    }

    private function customerTier(LoyaltyTier $tier): array
    {
        return ['id' => (int) $tier->id, 'public_id' => $tier->public_id,
            'name' => $tier->translations->firstWhere('locale', app()->getLocale())?->name ?? $tier->name ?? $tier->code,
            'threshold_points' => (int) $tier->threshold_value,
            'multiplier' => bcdiv((string) $tier->earn_multiplier_numerator, (string) max(1, (int) $tier->earn_multiplier_denominator), 2),
            'perks' => $tier->benefit_codes ?? []];
    }

    public function ownHistory(int $tenantId, int $userId, array $filters = [], int $perPage = 15): array
    {
        $account = $this->ensureAccount($tenantId, $userId);

        $paginator = $this->ledger->transactionQueryForTenant($tenantId)
            ->where('loyalty_account_id', $account->id)
            ->when($filters['type'] ?? null, fn ($q, $type) => $q->where('type', (int) $type))
            ->when($filters['from'] ?? null, fn ($q, $from) => $q->where('effective_at', '>=', $from))
            ->when($filters['to'] ?? null, fn ($q, $to) => ListDateRange::through($q, $to, 'effective_at'))
            ->latest('effective_at')->latest('id')
            ->paginate(max(1, min($perPage, 100)));

        return [
            'items' => $paginator->getCollection()->map(fn ($transaction) => [
                'public_id' => $transaction->public_id, 'type' => $transaction->type?->key(),
                'type_id' => $transaction->type?->value, 'points' => (int) $transaction->points,
                'balance_after' => (int) $transaction->balance_after,
                'effective_at' => $transaction->effective_at?->toIso8601String(),
                'expires_at' => $transaction->expires_at?->toIso8601String(),
            ])->all(),
            'pagination' => ApiPagination::metadata($paginator),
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
                ->where('expires_at', '>', now())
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
            ->with(['user' => LoyaltyRelations::customer($tenantId), 'loyaltyProgram' => LoyaltyRelations::tenant($tenantId),
                'tier' => LoyaltyRelations::tenant($tenantId)])
            ->latest()->paginate(ApiPagination::limit($perPage));

        return [
            'items' => $paginator->items(),
            'pagination' => ApiPagination::metadata($paginator),
        ];
    }

    public function showAccount(int $tenantId, string $accountPublicId): array
    {
        $account = $this->accounts->findByPublicId($tenantId, $accountPublicId);
        if ($account === null) {
            return [];
        }
        $account->load(['user' => fn ($query) => LoyaltyRelations::customer($tenantId)($query)->select('id', 'name'),
            'tier' => fn ($query) => LoyaltyRelations::tenant($tenantId)($query)->select('id', 'public_id', 'code')]);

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
            $this->accounts->updateAccount($account, ['status' => LoyaltyAccountStatus::SUSPENDED->value]);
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
            $unreviewed = $this->operations->riskAlertQueryForTenant($tenantId)->where('loyalty_account_id', $account->id)
                ->where('type', 1)->whereNotNull('order_id')
                ->whereIn('status', [LoyaltyRiskAlertStatus::OPEN->value, LoyaltyRiskAlertStatus::INVESTIGATING->value])
                ->get(['evidence'])->contains(fn ($alert) => (bool) ($alert->evidence['capped_at_floor'] ?? false));
            if ($unreviewed) {
                throw LoyaltyStateConflictException::for('invalid_state_transition');
            }
            $this->accounts->updateAccount($account, ['status' => LoyaltyAccountStatus::ACTIVE->value]);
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
