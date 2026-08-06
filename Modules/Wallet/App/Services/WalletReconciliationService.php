<?php

declare(strict_types=1);

namespace Modules\Wallet\App\Services;

use Illuminate\Support\Str;
use Modules\Wallet\App\Enums\WalletReconciliationCaseType;
use Modules\Wallet\App\Enums\WalletReconciliationSeverity;
use Modules\Wallet\App\Enums\WalletReconciliationStatus;
use Modules\Wallet\App\Models\WalletReconciliationCase;
use Modules\Wallet\App\Repositories\WalletAccountRepository;
use Modules\Wallet\App\Repositories\WalletLedgerEntryRepository;
use Modules\Wallet\App\Repositories\WalletReconciliationCaseRepository;
use Modules\Wallet\App\Repositories\WalletHoldRepository;
use Modules\Wallet\App\Support\Money;

/**
 * Reconciliation service (T123 / US6).
 *
 * Detects drift between account projections and ledger/hold authorities,
 * upserts idempotent cases, and NEVER auto-corrects financial history.
 */
final class WalletReconciliationService
{
    public function __construct(
        private readonly WalletReconciliationCaseRepository $cases,
        private readonly WalletAccountRepository $accounts,
        private readonly WalletLedgerEntryRepository $ledger,
        private readonly WalletHoldRepository $holds,
    ) {}

    /**
     * Reconcile a single tenant's accounts in bounded chunks.
     */
    public function reconcileTenant(int $tenantId): array
    {
        $batch = (int) config('wallet.reconciliation_batch_size', 500);
        $mismatches = 0;

        $this->accounts->accountQueryForTenant($tenantId)
            ->select('id')
            ->chunkById($batch, function ($accountIds) use ($tenantId, &$mismatches): void {
                foreach ($accountIds as $row) {
                    $mismatches += $this->reconcileAccount($tenantId, (int) $row->id) ? 1 : 0;
                }
            });

        return ['tenant_id' => $tenantId, 'mismatches' => $mismatches];
    }

    /**
     * Compare one account's posted/held projections to its authorities.
     */
    public function reconcileAccount(int $tenantId, int $accountId): bool
    {
        $account = $this->accounts->lockById($tenantId, $accountId);
        if ($account === null) {
            return false;
        }

        $ledgerSum = $this->ledger->sumSignedForAccount($tenantId, $accountId);
        $heldSum = $this->holds->sumActiveHoldsForAccount($tenantId, $accountId);

        $mismatch = false;

        if (Money::ne($ledgerSum, (string) $account->balance)) {
            $this->upsertCase(
                tenantId: $tenantId,
                accountId: $accountId,
                type: WalletReconciliationCaseType::BALANCE_DRIFT,
                expected: $ledgerSum,
                actual: (string) $account->balance,
                evidence: ['account_id' => $accountId, 'ledger_sum' => $ledgerSum, 'balance' => (string) $account->balance],
            );
            $mismatch = true;
        }

        if (Money::ne($heldSum, (string) $account->held_balance)) {
            $this->upsertCase(
                tenantId: $tenantId,
                accountId: $accountId,
                type: WalletReconciliationCaseType::HELD_BALANCE_DRIFT,
                expected: $heldSum,
                actual: (string) $account->held_balance,
                evidence: ['account_id' => $accountId, 'hold_sum' => $heldSum, 'held_balance' => (string) $account->held_balance],
            );
            $mismatch = true;
        }

        return $mismatch;
    }

    /**
     * Open a recovery case for an integration failure (used by refund service).
     */
    public function openRecoveryCase(int $tenantId, int $accountId, string $deduplicationKey, array $evidence): string
    {
        $case = $this->upsertCase(
            tenantId: $tenantId,
            accountId: $accountId,
            type: WalletReconciliationCaseType::INTEGRATION_FAILURE,
            expected: null,
            actual: null,
            evidence: $evidence,
            deduplicationSuffix: $deduplicationKey,
            severity: WalletReconciliationSeverity::HIGH,
        );

        return (string) $case->public_id;
    }

    /**
     * Upsert an idempotent case. Repeated detection refreshes last_detected_at
     * and merges evidence; it NEVER corrects the underlying financial rows.
     */
    private function upsertCase(
        int $tenantId,
        int $accountId,
        WalletReconciliationCaseType $type,
        ?string $expected,
        ?string $actual,
        array $evidence,
        string $deduplicationSuffix = '',
        ?WalletReconciliationSeverity $severity = null,
    ): WalletReconciliationCase {
        $deduplicationKey = "wallet:{$type->value}:{$tenantId}:{$accountId}".($deduplicationSuffix !== '' ? ":{$deduplicationSuffix}" : '');

        $existing = $this->cases->findByDeduplicationKey($tenantId, $deduplicationKey);
        if ($existing !== null && ! $existing->status->isTerminal()) {
            $existing->update([
                'last_detected_at' => now(),
                'expected_amount' => $expected ?? $existing->expected_amount,
                'actual_amount' => $actual ?? $existing->actual_amount,
                'evidence' => array_merge((array) $existing->evidence, $evidence),
            ]);

            return $existing;
        }

        return WalletReconciliationCase::query()->create([
            'public_id' => (string) Str::uuid(),
            'tenant_id' => $tenantId,
            'wallet_account_id' => $accountId,
            'case_type' => $type->value,
            'severity' => ($severity ?? WalletReconciliationSeverity::MEDIUM)->value,
            'status' => WalletReconciliationStatus::OPEN->value,
            'deduplication_key' => $deduplicationKey,
            'expected_amount' => $expected,
            'actual_amount' => $actual,
            'difference_amount' => ($expected !== null && $actual !== null) ? bcsub($expected, $actual, 2) : null,
            'evidence' => $evidence,
            'detected_at' => now(),
            'last_detected_at' => now(),
        ]);
    }
}
