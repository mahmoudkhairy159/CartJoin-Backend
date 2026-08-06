<?php

declare(strict_types=1);

namespace Modules\Wallet\App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Wallet\App\Enums\OrderWalletPaymentStatus;
use Modules\Wallet\App\Enums\WalletHoldStatus;
use Modules\Wallet\App\Enums\WalletLedgerEntryType;
use Modules\Wallet\App\Enums\WalletReconciliationCaseType;
use Modules\Wallet\App\Enums\WalletReconciliationSeverity;
use Modules\Wallet\App\Enums\WalletReconciliationStatus;
use Modules\Wallet\App\Models\WalletReconciliationCase;
use Modules\Wallet\App\Repositories\WalletAccountRepository;
use Modules\Wallet\App\Repositories\WalletHoldRepository;
use Modules\Wallet\App\Repositories\WalletLedgerEntryRepository;
use Modules\Wallet\App\Repositories\WalletReconciliationCaseRepository;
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
        $account = $this->accounts->accountQueryForTenant($tenantId)->whereKey($accountId)->first();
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

        $staleHeld = bcadd((string) DB::table('wallet_holds')
            ->where('tenant_id', $tenantId)
            ->where('wallet_account_id', $accountId)
            ->where('status', WalletHoldStatus::ACTIVE->value)
            ->where('expires_at', '<=', now())
            ->sum('amount'), '0', 2);
        if (Money::gt($staleHeld, Money::zero())) {
            $this->upsertCase(
                $tenantId,
                $accountId,
                WalletReconciliationCaseType::STALE_HOLD,
                Money::zero(),
                $staleHeld,
                ['account_id' => $accountId, 'overdue_active_hold_total' => $staleHeld],
            );
            $mismatch = true;
        }

        $payments = DB::table('order_wallet_payments')
            ->where('tenant_id', $tenantId)
            ->where('wallet_account_id', $accountId)
            ->where('status', OrderWalletPaymentStatus::CAPTURED->value)
            ->get();
        foreach ($payments as $payment) {
            $ledgerAmount = bcadd((string) DB::table('wallet_ledger_entries')
                ->where('tenant_id', $tenantId)
                ->where('id', $payment->capture_ledger_entry_id)
                ->where('entry_type', WalletLedgerEntryType::CHECKOUT_DEBIT->value)
                ->value('amount'), '0', 2);
            if (Money::ne($ledgerAmount, (string) $payment->captured_amount)) {
                $this->upsertCase(
                    $tenantId,
                    $accountId,
                    WalletReconciliationCaseType::CAPTURE_MISMATCH,
                    (string) $payment->captured_amount,
                    $ledgerAmount,
                    ['order_wallet_payment_id' => (int) $payment->id],
                    'payment:'.(int) $payment->id,
                    WalletReconciliationSeverity::HIGH,
                );
                $mismatch = true;
            }

            $allocationTotal = bcadd((string) DB::table('order_wallet_payment_allocations')
                ->where('tenant_id', $tenantId)
                ->where('order_wallet_payment_id', $payment->id)
                ->sum('allocated_amount'), '0', 2);
            if (Money::ne($allocationTotal, (string) $payment->captured_amount)) {
                $this->upsertCase(
                    $tenantId,
                    $accountId,
                    WalletReconciliationCaseType::ORDER_ALLOCATION_MISMATCH,
                    (string) $payment->captured_amount,
                    $allocationTotal,
                    ['order_wallet_payment_id' => (int) $payment->id],
                    'payment:'.(int) $payment->id,
                );
                $mismatch = true;
            }
        }

        $restoredAllocations = bcadd((string) DB::table('order_wallet_payment_allocations as allocation')
            ->join('order_wallet_payments as payment', 'payment.id', '=', 'allocation.order_wallet_payment_id')
            ->where('allocation.tenant_id', $tenantId)
            ->where('payment.wallet_account_id', $accountId)
            ->sum('allocation.restored_amount'), '0', 2);
        $restorationLedger = bcadd((string) DB::table('wallet_ledger_entries')
            ->where('tenant_id', $tenantId)
            ->where('wallet_account_id', $accountId)
            ->where('entry_type', WalletLedgerEntryType::REFUND_RESTORATION_CREDIT->value)
            ->sum('amount'), '0', 2);
        if (Money::ne($restoredAllocations, $restorationLedger)) {
            $this->upsertCase(
                $tenantId,
                $accountId,
                WalletReconciliationCaseType::REFUND_RESTORATION_MISMATCH,
                $restorationLedger,
                $restoredAllocations,
                ['restoration_ledger' => $restorationLedger, 'restored_allocations' => $restoredAllocations],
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

        return DB::transaction(function () use ($tenantId, $accountId, $type, $severity, $deduplicationKey, $expected, $actual, $evidence): WalletReconciliationCase {
            $existing = $this->cases->findByDeduplicationKey($tenantId, $deduplicationKey, lock: true);
            if ($existing !== null) {
                $existing->update([
                    'status' => WalletReconciliationStatus::OPEN->value,
                    'last_detected_at' => now(),
                    'expected_amount' => $expected ?? $existing->expected_amount,
                    'actual_amount' => $actual ?? $existing->actual_amount,
                    'difference_amount' => ($expected !== null && $actual !== null) ? bcsub($expected, $actual, 2) : null,
                    'evidence' => array_merge((array) $existing->evidence, $evidence),
                    'resolution_note' => null,
                    'resolved_at' => null,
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
        }, 3);
    }
}
