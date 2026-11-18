<?php

declare(strict_types=1);

namespace Modules\Loyalty\App\Services;

use Illuminate\Support\Str;
use Modules\Loyalty\App\Enums\LoyaltyLotStatus;
use Modules\Loyalty\App\Enums\LoyaltyReservationStatus;
use Modules\Loyalty\App\Enums\LoyaltyRiskAlertStatus;
use Modules\Loyalty\App\Models\LoyaltyRedemptionReservation;
use Modules\Loyalty\App\Models\LoyaltyRiskAlert;
use Modules\Loyalty\App\Repositories\LoyaltyAccountRepository;
use Modules\Loyalty\App\Repositories\LoyaltyLedgerRepository;

/**
 * Account/ledger/lot reconciliation. Records mismatch alerts without mutating
 * financial history. Projection drift is surfaced, never auto-rewritten.
 */
final class LoyaltyReconciliationService
{
    public function __construct(
        private LoyaltyAccountRepository $accounts,
        private LoyaltyLedgerRepository $ledger,
    ) {}

    public function reconcileTenant(int $tenantId): array
    {
        $mismatches = 0;
        $batch = (int) config('loyalty.reconciliation_batch_size', 500);
        $this->accounts->queryForTenant($tenantId)
            ->select(['id', 'points_balance', 'reserved_points'])
            ->chunkById($batch, function ($accounts) use ($tenantId, &$mismatches): void {
                foreach ($accounts as $account) {
                    $ledgerSum = (int) $this->ledger->transactionQueryForTenant($tenantId)
                        ->where('loyalty_account_id', $account->id)
                        ->sum('points');
                    $lotSum = (int) $this->ledger->lotQueryForTenant($tenantId)
                        ->where('loyalty_account_id', $account->id)
                        ->whereIn('status', [
                            LoyaltyLotStatus::AVAILABLE->value,
                            LoyaltyLotStatus::RESERVED->value,
                        ])
                        ->sum('remaining_points');
                    $reservedSum = (int) $this->reservationsHeld($tenantId, (int) $account->id);

                    // A positive balance must be fully backed by live lots, and
                    // the account's reserved projection must equal the points
                    // actually held by active reservations (BR-LY-018).
                    $lotDrift = max(0, (int) $account->points_balance) !== $lotSum;
                    $reservedDrift = (int) $account->reserved_points !== $reservedSum;

                    if ($ledgerSum !== (int) $account->points_balance || $lotDrift || $reservedDrift) {
                        $this->recordMismatch(
                            $tenantId,
                            $account->id,
                            (int) $account->points_balance,
                            $ledgerSum,
                            $lotSum,
                            (int) $account->reserved_points,
                            $reservedSum,
                        );
                        $mismatches++;
                    } else {
                        LoyaltyRiskAlert::query()
                            ->where('tenant_id', $tenantId)
                            ->where('loyalty_account_id', $account->id)
                            ->where('type', 1)
                            ->whereIn('status', [LoyaltyRiskAlertStatus::OPEN->value, LoyaltyRiskAlertStatus::INVESTIGATING->value])
                            ->update(['status' => LoyaltyRiskAlertStatus::RESOLVED->value, 'resolved_at' => now()]);
                    }
                }
            });

        return ['tenant_id' => $tenantId, 'mismatches' => $mismatches];
    }

    /**
     * Points currently held by active, unexpired reservations for the account.
     */
    private function reservationsHeld(int $tenantId, int $accountId): int
    {
        return (int) LoyaltyRedemptionReservation::query()
            ->where('tenant_id', $tenantId)
            ->where('loyalty_account_id', $accountId)
            ->where('status', LoyaltyReservationStatus::ACTIVE->value)
            ->sum('reserved_points');
    }

    private function recordMismatch(
        int $tenantId,
        int $accountId,
        int $cached,
        int $ledgerSum,
        int $lotSum = 0,
        int $cachedReserved = 0,
        int $reservedSum = 0,
    ): void {
        $alert = LoyaltyRiskAlert::query()
            ->where('tenant_id', $tenantId)
            ->where('loyalty_account_id', $accountId)
            ->where('type', 1)
            ->whereNull('order_id')->whereNull('refund_id')
            ->whereIn('status', [LoyaltyRiskAlertStatus::OPEN->value, LoyaltyRiskAlertStatus::INVESTIGATING->value])
            ->first();
        $payload = [
            'severity' => 2,
            'status' => LoyaltyRiskAlertStatus::OPEN->value,
            'evidence' => [
                'cached_balance' => $cached,
                'ledger_sum' => $ledgerSum,
                'difference' => $cached - $ledgerSum,
                'lot_remaining_sum' => $lotSum,
                'lot_difference' => max(0, $cached) - $lotSum,
                'cached_reserved' => $cachedReserved,
                'active_reservation_sum' => $reservedSum,
                'reserved_difference' => $cachedReserved - $reservedSum,
            ],
        ];
        if ($alert !== null) {
            $alert->update($payload);

            return;
        }

        LoyaltyRiskAlert::query()->create(array_merge($payload, [
            'tenant_id' => $tenantId,
            'public_id' => (string) Str::uuid(),
            'loyalty_account_id' => $accountId,
            'type' => 1,
        ]));
    }
}
