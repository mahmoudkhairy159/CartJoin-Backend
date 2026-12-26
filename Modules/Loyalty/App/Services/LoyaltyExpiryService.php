<?php

declare(strict_types=1);

namespace Modules\Loyalty\App\Services;

use Illuminate\Support\Facades\DB;
use Modules\Loyalty\App\Contracts\LoyaltyAccountRepositoryInterface;
use Modules\Loyalty\App\Contracts\LoyaltyLedgerRepositoryInterface;
use Modules\Loyalty\App\Contracts\LoyaltyProgramRepositoryInterface;
use Modules\Loyalty\App\Enums\LoyaltyLotStatus;
use Modules\Loyalty\App\Enums\LoyaltyOutstandingPointsDisposition;
use Modules\Loyalty\App\Enums\LoyaltyProgramStatus;
use Modules\Loyalty\App\Enums\LoyaltyTransactionType;

/**
 * Idempotent tenant-timezone lot expiry. Reserved points are protected from
 * expiry; only the unreserved portion of a due lot is expired.
 */
final class LoyaltyExpiryService
{
    public function __construct(
        private readonly LoyaltyProgramRepositoryInterface $programs,

        private LoyaltyAccountRepositoryInterface $accounts,
        private LoyaltyLedgerRepositoryInterface $ledger,
        private LoyaltyLedgerService $ledgerService,
    ) {}

    public function applyWindDownDeadlines(int $tenantId): void
    {
        $programs = $this->programs->queryForTenant($tenantId)->where('status', LoyaltyProgramStatus::WINDING_DOWN->value)
            ->where('wind_down_ends_at', '<=', now())->get();
        foreach ($programs as $program) {
            if ((int) ($program->metadata['outstanding_points_disposition'] ?? 0)
                !== LoyaltyOutstandingPointsDisposition::EXPIRE_AT_PUBLISHED_DEADLINE->value) {
                continue;
            }
            $deadline = $program->wind_down_ends_at;
            $accounts = $this->accounts->queryForTenant($tenantId)->where('loyalty_program_id', $program->id)->select('id');
            $this->ledger->lotQueryForTenant($tenantId)->whereIn('loyalty_account_id', $accounts)
                ->where('status', LoyaltyLotStatus::AVAILABLE->value)
                ->where(fn ($query) => $query->whereNull('expires_at')->orWhere('expires_at', '>', $deadline))
                ->update(['expires_at' => $deadline]);
        }
    }

    public function expireDueLots(int $tenantId, int $accountId): void
    {
        $lots = $this->ledger->lotQueryForTenant($tenantId)
            ->where('loyalty_account_id', $accountId)
            ->where('status', LoyaltyLotStatus::AVAILABLE->value)
            ->whereColumn('reserved_points', '<', 'remaining_points')
            ->whereNotNull('expires_at')
            ->where('expires_at', '<=', now())
            ->get();

        foreach ($lots as $candidate) {
            DB::transaction(function () use ($tenantId, $accountId, $candidate): void {
                // Maintain the global lock order: account first, then lot.
                $this->accounts->lockById($tenantId, $accountId)
                    ?? throw new \RuntimeException('Loyalty account not found.');
                $lot = $this->ledger->lockLotById($tenantId, (int) $candidate->id);
                if ($lot === null || $lot->status !== LoyaltyLotStatus::AVAILABLE) {
                    return;
                }

                $expirable = (int) $lot->remaining_points - (int) $lot->reserved_points;
                if ($expirable <= 0 || $lot->expires_at === null || $lot->expires_at->isFuture()) {
                    return;
                }

                // The key carries the remaining balance the debit is computed
                // against, so a retry of the same pass is deduped while a later
                // pass over a residual left behind by a then-active reservation
                // is still able to expire (a bare `expire:lot:{id}` key made
                // those released points immortal).
                $sourceKey = 'expire:lot:'.$lot->id.':'.$lot->remaining_points;
                if ($this->ledger->findTransactionBySourceEventKey($tenantId, $sourceKey) !== null) {
                    return;
                }

                $this->ledgerService->post(
                    tenantId: $tenantId,
                    accountId: $accountId,
                    type: LoyaltyTransactionType::EXPIRY_DEBIT,
                    signedPoints: -$expirable,
                    idempotencyKey: $sourceKey,
                    sourceEventKey: $sourceKey,
                    programVersionId: $lot->program_version_id,
                    context: [
                        'reference_type' => 'loyalty_point_lot',
                        'reference_id' => $lot->id,
                    ],
                );
                $this->ledger->updatePointLot($lot, [
                    'remaining_points' => (int) $lot->remaining_points - $expirable,
                    'status' => (int) $lot->remaining_points - $expirable <= 0
                        ? LoyaltyLotStatus::EXPIRED->value
                        : LoyaltyLotStatus::AVAILABLE->value,
                    'lock_version' => (int) $lot->lock_version + 1,
                ]);
            }, 3);
        }
    }
}
