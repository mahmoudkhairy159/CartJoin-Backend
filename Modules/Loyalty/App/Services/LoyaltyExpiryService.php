<?php

declare(strict_types=1);

namespace Modules\Loyalty\App\Services;

use Modules\Loyalty\App\Contracts\LoyaltyAccountRepositoryInterface;
use Modules\Loyalty\App\Contracts\LoyaltyLedgerRepositoryInterface;
use Modules\Loyalty\App\Enums\LoyaltyLotStatus;
use Modules\Loyalty\App\Enums\LoyaltyTransactionType;
use Modules\Loyalty\App\Models\LoyaltyAccount;
use Modules\Loyalty\App\Models\LoyaltyPointLot;

/**
 * Idempotent tenant-timezone lot expiry. Reserved points are protected from
 * expiry; only the unreserved portion of a due lot is expired.
 */
final class LoyaltyExpiryService
{
    public function __construct(
        private LoyaltyAccountRepositoryInterface $accounts,
        private LoyaltyLedgerRepositoryInterface $ledger,
        private LoyaltyLedgerService $ledgerService,
    ) {}

    public function expireDueLots(int $tenantId, int $accountId): void
    {
        $lots = $this->ledger->lotQueryForTenant($tenantId)
            ->where('loyalty_account_id', $accountId)
            ->where('status', LoyaltyLotStatus::AVAILABLE->value)
            ->whereColumn('reserved_points', '<', 'remaining_points')
            ->whereNotNull('expires_at')
            ->where('expires_at', '<=', now())
            ->get();

        foreach ($lots as $lot) {
            $expirable = $lot->remaining_points - $lot->reserved_points;
            if ($expirable <= 0) {
                continue;
            }
            // Post an expiry debit for the unprotected portion.
            $this->ledgerService->post(
                tenantId: $tenantId,
                accountId: $accountId,
                type: LoyaltyTransactionType::EXPIRY_DEBIT,
                signedPoints: -$expirable,
                idempotencyKey: 'expire:lot:'.$lot->id,
                sourceEventKey: 'expire:lot:'.$lot->id,
                programVersionId: $lot->program_version_id,
                context: [
                    'reference_type' => 'loyalty_point_lot',
                    'reference_id' => $lot->id,
                ],
            );
            LoyaltyPointLot::query()
                ->where('tenant_id', $tenantId)
                ->whereKey($lot->id)
                ->update([
                    'remaining_points' => DB::raw('remaining_points - '.$expirable),
                    'lock_version' => DB::raw('lock_version + 1'),
                ]);
            // Flip status if fully consumed.
            LoyaltyPointLot::query()
                ->where('tenant_id', $tenantId)
                ->whereKey($lot->id)
                ->whereColumn('remaining_points', '<=', 0)
                ->update(['status' => LoyaltyLotStatus::EXPIRED->value]);
        }
    }
}
