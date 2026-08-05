<?php

declare(strict_types=1);

namespace Modules\Loyalty\App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Loyalty\App\Contracts\LoyaltyAccountRepositoryInterface;
use Modules\Loyalty\App\Contracts\LoyaltyProgramRepositoryInterface;
use Modules\Loyalty\App\Enums\LoyaltyQualificationMetric;
use Modules\Loyalty\App\Enums\LoyaltyTierStatus;
use Modules\Loyalty\App\Models\LoyaltyTierHistory;

/**
 * Versioned qualification evaluation + append-only tier history. Redeeming
 * points never causes a downgrade (qualification uses qualifying_points, not
 * spendable balance).
 */
final class LoyaltyTierEvaluationService
{
    public function __construct(
        private LoyaltyAccountRepositoryInterface $accounts,
        private LoyaltyProgramRepositoryInterface $programs,
    ) {}

    public function evaluateForAccount(int $tenantId, int $accountId): void
    {
        $account = $this->accounts->lockById($tenantId, $accountId);
        if ($account === null) {
            return;
        }
        $version = $this->programs->versionQueryForTenant($tenantId)
            ->where('loyalty_program_id', $account->loyalty_program_id)
            ->where('status', 4)
            ->latest('version_number')->first();
        if ($version === null) {
            return;
        }

        $metric = $version->qualification_metric ?? LoyaltyQualificationMetric::ROLLING_POINTS;
        $qualifyingValue = $metric === LoyaltyQualificationMetric::ROLLING_SPEND
            ? (int) $account->qualifying_spend_minor
            : (int) $account->qualifying_points;

        // Find the highest tier whose threshold is met, in threshold order.
        $tier = $this->programs->tierQueryForTenant($tenantId)
            ->where('loyalty_program_id', $account->loyalty_program_id)
            ->where('status', LoyaltyTierStatus::ACTIVE->value)
            ->where('threshold_value', '<=', $qualifyingValue)
            ->orderByDesc('threshold_value')
            ->first();

        $newTierId = $tier?->id;
        if ($newTierId === $account->tier_id) {
            return; // no change, no history row
        }

        DB::transaction(function () use ($tenantId, $accountId, $account, $newTierId, $version, $qualifyingValue, $metric): void {
            LoyaltyTierHistory::query()->create([
                'tenant_id' => $tenantId,
                'public_id' => (string) Str::uuid(),
                'loyalty_account_id' => $accountId,
                'prior_tier_id' => $account->tier_id,
                'new_tier_id' => $newTierId,
                'program_version_id' => $version->id,
                'qualification_metric' => $metric->value,
                'qualification_value' => $qualifyingValue,
                'reason' => 'automatic_evaluation',
                'effective_from' => now(),
                'evaluation_snapshot' => [
                    'qualifying_points' => (int) $account->qualifying_points,
                    'qualifying_spend_minor' => (int) $account->qualifying_spend_minor,
                ],
            ]);
            $account->update([
                'tier_id' => $newTierId,
                'tier_qualified_at' => now(),
                'tier_expires_at' => now()->addDays($version->qualification_window_days),
            ]);
        }, 3);
    }
}
