<?php

declare(strict_types=1);

namespace Modules\Loyalty\App\Services;

use Illuminate\Support\Str;
use Modules\Loyalty\App\Contracts\LoyaltyLedgerRepositoryInterface;
use Modules\Loyalty\App\Contracts\LoyaltyOperationsRepositoryInterface;
use Modules\Loyalty\App\Enums\LoyaltyRiskAlertStatus;
use Modules\Loyalty\App\Enums\LoyaltyTransactionType;

/** Called inside the account lock used by balance reconciliation. */
final class LoyaltyRiskDetectionService
{
    public function __construct(
        private readonly LoyaltyOperationsRepositoryInterface $operations,
        private readonly LoyaltyLedgerRepositoryInterface $ledger) {}

    public function evaluate(int $tenantId, int $accountId): void
    {
        $ledger = $this->ledger->transactionQueryForTenant($tenantId)->where('loyalty_account_id', $accountId);
        $velocityThreshold = (int) config('loyalty.risk.earning_points_24h', 5000);
        $earned = (int) (clone $ledger)->where('effective_at', '>=', now()->subDay())
            ->whereIn('type', [LoyaltyTransactionType::PURCHASE_EARN->value, LoyaltyTransactionType::FIRST_ORDER_BONUS->value])
            ->sum('points');
        if ($velocityThreshold > 0 && $earned >= $velocityThreshold) {
            $this->record($tenantId, $accountId, 3, ['points_in_24h' => $earned, 'threshold' => $velocityThreshold]);
        }

        $refundThreshold = (int) config('loyalty.risk.refunded_awards_30d', 3);
        $reversals = (clone $ledger)->where('effective_at', '>=', now()->subDays(30))
            ->where('type', LoyaltyTransactionType::EARN_REVERSAL->value)->get(['calculation_snapshot']);
        $refunds = $reversals->flatMap(fn ($row) => $row->calculation_snapshot['covered_refund_ids']
            ?? [$row->calculation_snapshot['refund_id'] ?? null])->filter()->unique()->count();
        if ($refundThreshold > 0 && $refunds >= $refundThreshold) {
            $this->record($tenantId, $accountId, 2, ['reward_related_refunds_in_30d' => $refunds, 'threshold' => $refundThreshold]);
        }
    }

    public function manualAdjustment(int $tenantId, int $accountId, int $adjustmentId, int $points): void
    {
        $threshold = (int) config('loyalty.risk.manual_adjustment_points', 1000);
        if ($threshold > 0 && abs($points) >= $threshold) {
            $this->record($tenantId, $accountId, 4, ['adjustment_points' => $points, 'threshold' => $threshold], $adjustmentId);
        }
    }

    private function record(int $tenantId, int $accountId, int $type, array $evidence, ?int $adjustmentId = null): void
    {
        $recent = $this->operations->riskAlertQueryForTenant($tenantId)->where('loyalty_account_id', $accountId)
            ->where('type', $type)->where('adjustment_request_id', $adjustmentId)
            ->where(fn ($query) => $query->whereIn('status', [LoyaltyRiskAlertStatus::OPEN, LoyaltyRiskAlertStatus::INVESTIGATING])
                ->orWhere('created_at', '>=', now()->subDay()))
            ->first();
        if ($recent !== null) {
            return;
        }

        $this->operations->createRiskAlert([
            'public_id' => (string) Str::uuid(), 'tenant_id' => $tenantId, 'loyalty_account_id' => $accountId,
            'type' => $type, 'severity' => 2, 'status' => LoyaltyRiskAlertStatus::OPEN,
            'adjustment_request_id' => $adjustmentId, 'evidence' => $evidence,
        ]);
    }
}
