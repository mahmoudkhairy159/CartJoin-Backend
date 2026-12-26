<?php

declare(strict_types=1);

namespace Modules\Loyalty\App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Loyalty\App\Contracts\LoyaltyAccountRepositoryInterface;
use Modules\Loyalty\App\Contracts\LoyaltyLedgerRepositoryInterface;
use Modules\Loyalty\App\Contracts\LoyaltyOperationsRepositoryInterface;
use Modules\Loyalty\App\Contracts\LoyaltyProgramRepositoryInterface;
use Modules\Loyalty\App\Enums\LoyaltyProgramVersionStatus;
use Modules\Loyalty\App\Enums\LoyaltyQualificationMetric;
use Modules\Loyalty\App\Enums\LoyaltyTierStatus;
use Modules\Loyalty\App\Enums\LoyaltyTransactionType;

/**
 * Versioned qualification evaluation + append-only tier history. Redeeming
 * points never causes a downgrade (qualification uses qualifying_points, not
 * spendable balance).
 */
final class LoyaltyTierEvaluationService
{
    public function __construct(
        private readonly LoyaltyOperationsRepositoryInterface $operations,

        private readonly LoyaltyLedgerRepositoryInterface $ledger,

        private LoyaltyAccountRepositoryInterface $accounts,
        private LoyaltyProgramRepositoryInterface $programs,
    ) {}

    public function evaluateForAccount(int $tenantId, int $accountId): void
    {
        DB::transaction(function () use ($tenantId, $accountId): void {
            $account = $this->accounts->lockById($tenantId, $accountId);
            if ($account === null) {
                return;
            }
            $version = $this->programs->versionQueryForTenant($tenantId)
                ->where('loyalty_program_id', $account->loyalty_program_id)
                ->where('status', LoyaltyProgramVersionStatus::ACTIVE->value)
                ->latest('version_number')->first();
            if ($version === null) {
                return;
            }

            $metric = $version->qualification_metric ?? LoyaltyQualificationMetric::ROLLING_POINTS;
            $windowEnd = now();
            $windowStart = $windowEnd->copy()->subDays(max(1, (int) $version->qualification_window_days));
            // Earn reversals are included so refunded/returned spend no longer
            // qualifies the account for a tier it did not really reach
            // (BR-LY-013.5). Points use the pre-multiplier base so a tier's own
            // multiplier cannot ratchet qualification upward.
            $qualifyingTransactions = $this->ledger->transactionQueryForTenant($tenantId)
                ->where('loyalty_account_id', $accountId)
                ->whereIn('type', [
                    LoyaltyTransactionType::PURCHASE_EARN->value,
                    LoyaltyTransactionType::EARN_REVERSAL->value,
                ])
                ->whereBetween('effective_at', [$windowStart, $windowEnd])
                ->get(['type', 'points', 'calculation_snapshot', 'reference_type']);
            $qualifyingValue = $metric === LoyaltyQualificationMetric::ROLLING_SPEND
                ? (int) $qualifyingTransactions->sum(
                    fn ($transaction): int => $transaction->type === LoyaltyTransactionType::EARN_REVERSAL
                        ? -(int) ($transaction->calculation_snapshot['qualifying_spend_minor_reversed'] ?? 0)
                        : (int) ($transaction->calculation_snapshot['qualifying_spend_minor'] ?? 0)
                )
                : (int) $qualifyingTransactions->sum(
                    fn ($transaction): int => $transaction->type === LoyaltyTransactionType::EARN_REVERSAL
                        ? ($transaction->reference_type === 'order_item'
                            ? -(int) ($transaction->calculation_snapshot['qualifying_base_points_reversed'] ?? abs($transaction->points))
                            : 0)
                        : (int) ($transaction->calculation_snapshot['base_points'] ?? $transaction->points)
                );
            $qualifyingValue = max(0, $qualifyingValue);

            // Find the highest tier whose threshold is met, in threshold order.
            $tier = $this->programs->tierQueryForTenant($tenantId)
                ->where('loyalty_program_id', $account->loyalty_program_id)
                ->where('status', LoyaltyTierStatus::ACTIVE->value)
                ->where(fn ($query) => $query->whereNull('effective_from')->orWhere('effective_from', '<=', $windowEnd))
                ->where(fn ($query) => $query->whereNull('effective_to')->orWhere('effective_to', '>', $windowEnd))
                ->where('threshold_value', '<=', $qualifyingValue)
                ->orderByDesc('threshold_value')
                ->first();

            $newTierId = $tier?->id;
            if ($newTierId === $account->tier_id) {
                // Re-qualified at the same tier: cancel any pending downgrade
                // grace deadline so it cannot fire later against stale data.
                if ($account->tier_expires_at !== null) {
                    $this->accounts->updateAccount($account, ['tier_expires_at' => null]);
                }

                return; // no change, no history row
            }

            $currentTier = $account->tier_id === null
                ? null
                : $this->programs->tierQueryForTenant($tenantId)->find($account->tier_id);
            $isDowngrade = $currentTier !== null
                && ($tier === null || (int) $tier->threshold_value < (int) $currentTier->threshold_value);

            if ($isDowngrade && (int) $currentTier->grace_period_days > 0) {
                if ($account->tier_expires_at === null) {
                    $this->accounts->updateAccount($account, [
                        'tier_expires_at' => now()->addDays((int) $currentTier->grace_period_days),
                    ]);

                    return;
                }

                if ($account->tier_expires_at->isFuture()) {
                    return;
                }
            }

            $this->operations->createTierHistory([
                'tenant_id' => $tenantId,
                'public_id' => (string) Str::uuid(),
                'loyalty_account_id' => $accountId,
                'prior_tier_id' => $account->tier_id,
                'new_tier_id' => $newTierId,
                'program_version_id' => $version->id,
                'qualification_metric' => $metric->value,
                'qualification_value' => $qualifyingValue,
                'window_start' => $windowStart,
                'window_end' => $windowEnd,
                'reason' => 'automatic_evaluation',
                'effective_from' => now(),
                'evaluation_snapshot' => [
                    'qualifying_points' => (int) $account->qualifying_points,
                    'qualifying_spend_minor' => (int) $account->qualifying_spend_minor,
                    'grace_period_days' => $isDowngrade ? (int) $currentTier?->grace_period_days : 0,
                ],
            ]);
            $this->accounts->updateAccount($account, [
                'tier_id' => $newTierId,
                'tier_qualified_at' => now(),
                'tier_expires_at' => null,
            ]);
        }, 3);
    }
}
