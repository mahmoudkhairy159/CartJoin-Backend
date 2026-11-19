<?php

declare(strict_types=1);

namespace Modules\Wallet\App\Services;

use Illuminate\Support\Facades\DB;
use Modules\Wallet\App\Contracts\WalletAccountServiceInterface;
use Modules\Wallet\App\Contracts\WalletLedgerServiceInterface;
use Modules\Wallet\App\Contracts\WalletRefundInterface;
use Modules\Wallet\App\DTOs\Ledger\CreditWalletData;
use Modules\Wallet\App\DTOs\Refund\SuccessfulWalletRefundData;
use Modules\Wallet\App\DTOs\Refund\WalletRefundResult;
use Modules\Wallet\App\Enums\OrderWalletPaymentStatus;
use Modules\Wallet\App\Enums\WalletLedgerEntryType;
use Modules\Wallet\App\Exceptions\WalletStateConflictException;
use Modules\Wallet\App\Repositories\OrderWalletPaymentAllocationRepository;
use Modules\Wallet\App\Repositories\OrderWalletPaymentRepository;
use Modules\Wallet\App\Support\Money;
use Modules\Wallet\App\Support\SourceEventKeyBuilder;

/**
 * Wallet refund service (T087 / US3).
 *
 * On a successful refund:
 *  1. Restores the original Wallet-funded share per allocation headroom, once.
 *  2. Separately credits any explicitly-selected Wallet destination, once.
 *
 * Closed/closing-account failures create recovery cases; retries are safe.
 */
final class WalletRefundService implements WalletRefundInterface
{
    public function __construct(
        private readonly OrderWalletPaymentRepository $payments,
        private readonly OrderWalletPaymentAllocationRepository $allocations,
        private readonly WalletAccountServiceInterface $accountService,
        private readonly WalletLedgerServiceInterface $ledger,
        private readonly WalletReconciliationService $reconciliation,
    ) {}

    public function settleAllocatedRefund(
        int $tenantId,
        int $orderId,
        int $userId,
        int $currencyId,
        int $refundId,
        string $amount,
        bool $restoreOriginal,
    ): void {
        DB::transaction(function () use ($tenantId, $orderId, $userId, $currencyId, $refundId, $amount, $restoreOriginal): void {
            $payment = $restoreOriginal ? $this->payments->findForOrder($tenantId, $orderId, true) : null;
            if ($restoreOriginal && ($payment === null || $payment->status !== OrderWalletPaymentStatus::CAPTURED
                || (int) $payment->user_id !== $userId || (int) $payment->currency_id !== $currencyId)) {
                throw new \DomainException('Captured wallet tender is unavailable for this refund.');
            }

            $key = $restoreOriginal
                ? "refund:{$refundId}:allocated-wallet-restoration:{$tenantId}"
                : SourceEventKeyBuilder::refundDestinationCredit($tenantId, $refundId);
            $entry = $this->ledger->credit(new CreditWalletData(
                tenantId: $tenantId,
                walletAccountId: $payment !== null ? (int) $payment->wallet_account_id : $this->accountService->resolveOrCreate($tenantId, $userId, $currencyId),
                currencyId: $currencyId,
                amount: $amount,
                entryType: $restoreOriginal ? WalletLedgerEntryType::REFUND_RESTORATION_CREDIT : WalletLedgerEntryType::REFUND_CREDIT,
                idempotencyKey: $key,
                sourceEventKey: $key,
                payloadHash: SourceEventKeyBuilder::payloadHash("allocated-refund|{$refundId}|{$orderId}|{$amount}"),
                sourceType: 'refund',
                sourceId: $refundId,
                correlationId: 'refund:'.$refundId,
            ));

            if (! $entry->wasRecentlyCreated || $payment === null) {
                return;
            }

            $remaining = $amount;
            $allocations = $this->allocations->forPayment($tenantId, (int) $payment->id)
                ->orderBy('id')->lockForUpdate()->get();
            foreach ($allocations as $allocation) {
                $headroom = Money::sub((string) $allocation->allocated_amount, (string) $allocation->restored_amount);
                $credit = Money::min($remaining, $headroom);
                if (! Money::gt($credit, Money::zero())) {
                    continue;
                }

                $allocation->update(['restored_amount' => Money::add((string) $allocation->restored_amount, $credit)]);
                $remaining = Money::sub($remaining, $credit);
            }

            $restored = Money::add((string) $payment->restored_amount, $amount);
            if (Money::gt($remaining, Money::zero()) || Money::gt($restored, (string) $payment->captured_amount)) {
                throw new \DomainException('Refund exceeds captured wallet tender.');
            }
            $payment->update(['restored_amount' => $restored]);
        }, 3);
    }

    public function applySuccessfulRefund(SuccessfulWalletRefundData $data): WalletRefundResult
    {
        $restored = Money::zero();
        $destinationCredit = Money::zero();
        $ledgerEntryIds = [];
        $recoveryCaseIds = [];

        // 1. Restore original Wallet-funded shares from persisted allocations.
        $payment = $this->payments->findForOrder($data->tenantId, $data->orderId);
        if ($payment !== null
            && $payment->status === OrderWalletPaymentStatus::CAPTURED
            && (int) $payment->user_id === $data->userId
            && (int) $payment->currency_id === $data->currencyId) {
            foreach ($data->items as $item) {
                try {
                    $result = DB::transaction(function () use ($data, $item, $payment): ?array {
                        $allocation = $this->allocations->forPayment($data->tenantId, (int) $payment->id)
                            ->where('order_item_id', (int) $item['order_item_id'])
                            ->lockForUpdate()
                            ->first();
                        if ($allocation === null) {
                            return null;
                        }

                        $remaining = Money::sub((string) $allocation->allocated_amount, (string) $allocation->restored_amount);
                        $originalLine = (string) $item['original_line_amount'];
                        if (! Money::gt($remaining, Money::zero()) || ! Money::gt($originalLine, Money::zero())) {
                            return null;
                        }

                        // Derive restoration from the cumulative refunded
                        // total for this line, not this event's isolated
                        // share. Each partial refund truncating its own
                        // proportional slice to two decimals can lose
                        // sub-cent value permanently; computing a
                        // deterministic cumulative target and restoring only
                        // the delta since last restored_amount makes the sum
                        // across any partitioning of partial refunds equal
                        // the single-refund result, and absorbs all residual
                        // on whichever event completes the line (BUG-004).
                        $cumulativeRefunded = Money::min(
                            $originalLine,
                            (string) ($item['cumulative_line_refunded_amount'] ?? Money::add((string) $item['net_amount'], (string) $item['tax_amount'])),
                        );
                        $target = Money::min(
                            (string) $allocation->allocated_amount,
                            bcmul((string) $allocation->allocated_amount, bcdiv($cumulativeRefunded, $originalLine, 10), 2),
                        );
                        $restoreShare = Money::sub($target, (string) $allocation->restored_amount);
                        if (! Money::gt($restoreShare, Money::zero())) {
                            return null;
                        }
                        $restoreShare = Money::min($remaining, $restoreShare);

                        $key = SourceEventKeyBuilder::refundWalletRestoration($data->tenantId, $data->refundId, (int) $item['order_item_id']);
                        $entry = $this->ledger->credit(new CreditWalletData(
                            tenantId: $data->tenantId,
                            walletAccountId: (int) $payment->wallet_account_id,
                            currencyId: $data->currencyId,
                            amount: $restoreShare,
                            entryType: WalletLedgerEntryType::REFUND_RESTORATION_CREDIT,
                            idempotencyKey: $key,
                            sourceEventKey: $key,
                            payloadHash: SourceEventKeyBuilder::payloadHash("restore|{$data->refundId}|{$item['order_item_id']}|{$restoreShare}"),
                            sourceType: 'refund',
                            sourceId: $data->refundId,
                            sourceLineKey: (string) $item['order_item_id'],
                            reasonCode: 'refund_restoration',
                            correlationId: $data->correlationId,
                        ));

                        // A replayed refund returns the ORIGINAL entry instead of
                        // posting a second credit. Only a genuinely new credit may
                        // consume restoration headroom — otherwise redelivery would
                        // silently inflate restored_amount and destroy headroom for
                        // later legitimate refunds (REQ-061-013 / SC-005).
                        if (! $entry->wasRecentlyCreated) {
                            return null;
                        }

                        $allocation->update(['restored_amount' => Money::add((string) $allocation->restored_amount, $restoreShare)]);

                        $this->payments->incrementRestored($data->tenantId, (int) $payment->id, $restoreShare);

                        return ['entry' => (string) $entry->public_id, 'amount' => $restoreShare];
                    }, 3);

                    if ($result !== null) {
                        $ledgerEntryIds[] = $result['entry'];
                        $restored = Money::add($restored, $result['amount']);
                    }
                } catch (WalletStateConflictException $e) {
                    $case = $this->reconciliation->openRecoveryCase(
                        $data->tenantId,
                        (int) $payment->wallet_account_id,
                        'refund-restoration-failure',
                        ['refund_id' => $data->refundId, 'order_item_id' => $item['order_item_id'], 'error' => $e->getMessage()],
                    );
                    $recoveryCaseIds[] = $case;
                }
            }
        }

        // 2. Separately credit a Wallet destination (refund-to-store-credit).
        //
        // The original Wallet-funded share of this refund was already
        // restored in step 1 above. Crediting the full `successfulTotal`
        // here would pay that same share out a second time. Only the
        // remainder — value originally paid through a non-Wallet tender —
        // may be redirected to the Wallet destination, so every effect
        // sums exactly to the approved refund total (see BUG-001).
        $nonWalletTenderShare = Money::sub($data->successfulTotal, $restored);
        if ($data->destination->isWallet() && Money::isValidPositiveAmount($nonWalletTenderShare)) {
            $accountId = $this->accountService->resolveOrCreate($data->tenantId, $data->userId, $data->currencyId);

            try {
                $entry = $this->ledger->credit(new CreditWalletData(
                    tenantId: $data->tenantId,
                    walletAccountId: $accountId,
                    currencyId: $data->currencyId,
                    amount: $nonWalletTenderShare,
                    entryType: WalletLedgerEntryType::REFUND_CREDIT,
                    idempotencyKey: SourceEventKeyBuilder::refundDestinationCredit($data->tenantId, $data->refundId),
                    sourceEventKey: SourceEventKeyBuilder::refundDestinationCredit($data->tenantId, $data->refundId),
                    payloadHash: SourceEventKeyBuilder::payloadHash("dest-credit|{$data->refundId}|{$nonWalletTenderShare}"),
                    sourceType: 'refund',
                    sourceId: $data->refundId,
                    reasonCode: 'refund_destination_credit',
                    correlationId: $data->correlationId,
                ));

                $ledgerEntryIds[] = (string) $entry->public_id;
                // Report new value only for a genuinely new credit; a replay
                // returns the original entry and adds nothing (SC-005).
                $destinationCredit = $entry->wasRecentlyCreated
                    ? Money::normalize($nonWalletTenderShare)
                    : Money::zero();
            } catch (WalletStateConflictException $e) {
                $case = $this->reconciliation->openRecoveryCase(
                    $data->tenantId,
                    $accountId,
                    'refund-destination-credit-failure',
                    ['refund_id' => $data->refundId, 'error' => $e->getMessage()],
                );
                $recoveryCaseIds[] = $case;
            }
        }

        return new WalletRefundResult(
            restoredWalletTenderAmount: $restored,
            newRefundDestinationCreditAmount: $destinationCredit,
            ledgerEntryPublicIds: $ledgerEntryIds,
            recoveryCasePublicIds: $recoveryCaseIds,
        );
    }
}
