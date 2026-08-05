<?php

declare(strict_types=1);

namespace Modules\Loyalty\App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Loyalty\App\Repositories\LoyaltyAccountRepository;
use Modules\Loyalty\App\Repositories\LoyaltyLedgerRepository;
use Modules\Loyalty\App\Enums\LoyaltyLotStatus;
use Modules\Loyalty\App\Enums\LoyaltyRiskAlertStatus;
use Modules\Loyalty\App\Models\LoyaltyAccount;
use Modules\Loyalty\App\Models\LoyaltyRiskAlert;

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
        $this->accounts->queryForTenant($tenantId)
            ->select(['id', 'points_balance'])
            ->chunkById(200, function ($accounts) use ($tenantId, &$mismatches): void {
                foreach ($accounts as $account) {
                    $ledgerSum = (int) $this->ledger->transactionQueryForTenant($tenantId)
                        ->where('loyalty_account_id', $account->id)
                        ->sum('points');
                    if ($ledgerSum !== (int) $account->points_balance) {
                        $this->recordMismatch($tenantId, $account->id, (int) $account->points_balance, $ledgerSum);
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

    private function recordMismatch(int $tenantId, int $accountId, int $cached, int $ledgerSum): void
    {
        $alert = LoyaltyRiskAlert::query()
            ->where('tenant_id', $tenantId)
            ->where('loyalty_account_id', $accountId)
            ->where('type', 1)
            ->whereIn('status', [LoyaltyRiskAlertStatus::OPEN->value, LoyaltyRiskAlertStatus::INVESTIGATING->value])
            ->first();
        $payload = [
            'severity' => 2,
            'status' => LoyaltyRiskAlertStatus::OPEN->value,
            'evidence' => [
                'cached_balance' => $cached,
                'ledger_sum' => $ledgerSum,
                'difference' => $cached - $ledgerSum,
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
