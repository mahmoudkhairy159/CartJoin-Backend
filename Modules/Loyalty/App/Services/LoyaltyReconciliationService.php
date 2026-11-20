<?php

declare(strict_types=1);

namespace Modules\Loyalty\App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Loyalty\App\Enums\LoyaltyLotStatus;
use Modules\Loyalty\App\Enums\LoyaltyReservationStatus;
use Modules\Loyalty\App\Enums\LoyaltyRiskAlertStatus;
use Modules\Loyalty\App\Models\LoyaltyRedemptionReservation;
use Modules\Loyalty\App\Models\LoyaltyReservationAllocation;
use Modules\Loyalty\App\Models\LoyaltyRiskAlert;
use Modules\Loyalty\App\Models\LoyaltyProgramVersion;
use Modules\Loyalty\App\Repositories\LoyaltyAccountRepository;
use Modules\Loyalty\App\Repositories\LoyaltyLedgerRepository;

final class LoyaltyReconciliationService
{
    public function __construct(
        private LoyaltyAccountRepository $accounts,
        private LoyaltyLedgerRepository $ledger,
        private LoyaltyRiskDetectionService $risk,
    ) {}

    public function reconcileTenant(int $tenantId): array
    {
        $mismatches = 0;
        $batch = (int) config('loyalty.reconciliation_batch_size', 500);
        $this->accounts->queryForTenant($tenantId)->select('id')
            ->chunkById($batch, function ($accounts) use ($tenantId, &$mismatches): void {
                foreach ($accounts as $account) {
                    $mismatches += (int) $this->checkAccount($tenantId, (int) $account->id);
                }
            });

        return ['tenant_id' => $tenantId, 'mismatches' => $mismatches];
    }

    private function checkAccount(int $tenantId, int $accountId): bool
    {
        return DB::transaction(function () use ($tenantId, $accountId): bool {
            $account = $this->accounts->lockById($tenantId, $accountId);
            if ($account === null) {
                return false;
            }

            $this->risk->evaluate($tenantId, $accountId);
            $cached = (int) $account->points_balance;
            $version = LoyaltyProgramVersion::where('tenant_id', $tenantId)->where('loyalty_program_id', $account->loyalty_program_id)
                ->where('status', \Modules\Loyalty\App\Enums\LoyaltyProgramVersionStatus::ACTIVE->value)->latest('version_number')->first();
            $floor = (int) ($version?->negative_floor ?? $cached);
            $cachedReserved = (int) $account->reserved_points;
            $ledgerSum = (int) $this->ledger->transactionQueryForTenant($tenantId)
                ->where('loyalty_account_id', $accountId)->sum('points');
            $lots = $this->ledger->lotQueryForTenant($tenantId)->where('loyalty_account_id', $accountId)
                ->whereIn('status', [LoyaltyLotStatus::AVAILABLE->value, LoyaltyLotStatus::RESERVED->value])
                ->get(['id', 'remaining_points', 'reserved_points'])->keyBy('id');
            $lotSum = (int) $lots->sum('remaining_points');
            $holds = LoyaltyRedemptionReservation::where('tenant_id', $tenantId)->where('loyalty_account_id', $accountId)
                ->where('status', LoyaltyReservationStatus::ACTIVE->value)->get(['id', 'reserved_points']);
            $reservedSum = (int) $holds->sum('reserved_points');
            $allocations = LoyaltyReservationAllocation::where('tenant_id', $tenantId)
                ->whereIn('reservation_id', $holds->modelKeys())->get(['reservation_id', 'point_lot_id', 'points']);
            $perHold = $allocations->groupBy('reservation_id')->map(fn ($rows) => (int) $rows->sum('points'));
            $perLot = $allocations->groupBy('point_lot_id')->map(fn ($rows) => (int) $rows->sum('points'));
            $unbacked = $holds->contains(fn ($hold) => $perHold->get($hold->id, 0) !== (int) $hold->reserved_points)
                || $perLot->keys()->diff($lots->keys())->isNotEmpty()
                || $lots->contains(fn ($lot) => $perLot->get($lot->id, 0) !== (int) $lot->reserved_points
                    || $lot->reserved_points > $lot->remaining_points);

            $alerts = LoyaltyRiskAlert::where('tenant_id', $tenantId)->where('loyalty_account_id', $accountId)
                ->where('type', 1)->whereNull('order_id')->whereNull('refund_id')
                ->whereNull('adjustment_request_id')
                ->whereIn('status', [LoyaltyRiskAlertStatus::OPEN->value, LoyaltyRiskAlertStatus::INVESTIGATING->value]);
            if ($ledgerSum === $cached && $lotSum === max(0, $cached) && $reservedSum === $cachedReserved
                && $cachedReserved <= max(0, $cached) && $cached >= $floor && ! $unbacked) {
                $alerts->update([
                    'status' => LoyaltyRiskAlertStatus::RESOLVED->value,
                    'resolved_at' => now(),
                    'resolution_note' => 'Account, ledger, lots and holds reconcile.',
                ]);

                return false;
            }

            $evidence = [
                'cached_balance' => $cached,
                'ledger_sum' => $ledgerSum,
                'difference' => $cached - $ledgerSum,
                'lot_remaining_sum' => $lotSum,
                'lot_difference' => max(0, $cached) - $lotSum,
                'cached_reserved' => $cachedReserved,
                'active_reservation_sum' => $reservedSum,
                'reserved_difference' => $cachedReserved - $reservedSum,
                'unbacked_allocations' => $unbacked,
                'configured_negative_floor' => $floor,
            ];
            $alert = $alerts->lockForUpdate()->first();
            if ($alert !== null) {
                $alert->update(['evidence' => $evidence]);
            } else {
                LoyaltyRiskAlert::create([
                    'tenant_id' => $tenantId,
                    'public_id' => (string) Str::uuid(),
                    'loyalty_account_id' => $accountId,
                    'type' => 1,
                    'severity' => 2,
                    'status' => LoyaltyRiskAlertStatus::OPEN,
                    'evidence' => $evidence,
                ]);
            }

            return true;
        }, 3);
    }
}
