<?php

declare(strict_types=1);

namespace Modules\Wallet\App\Services;

use Illuminate\Support\Facades\DB;
use Modules\Refund\App\Enums\RefundDestination;
use Modules\Wallet\App\Contracts\WalletAccountServiceInterface;
use Modules\Wallet\App\Contracts\WalletRefundInterface;
use Modules\Wallet\App\DTOs\Ledger\CreditWalletData;
use Modules\Wallet\App\DTOs\Refund\SuccessfulWalletRefundData;
use Modules\Wallet\App\DTOs\Refund\WalletRefundResult;
use Modules\Wallet\App\Enums\WalletLedgerEntryType;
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
        private readonly WalletLedgerService $ledger,
        private readonly WalletReconciliationService $reconciliation,
    ) {}

    public function applySuccessfulRefund(SuccessfulWalletRefundData $data): WalletRefundResult
    {
        $restored = Money::zero();
        $destinationCredit = Money::zero();
        $ledgerEntryIds = [];
        $recoveryCaseIds = [];

        // 1. Restore original Wallet-funded shares from persisted allocations.
        $payment = $this->payments->findForOrder($data->tenantId, $data->orderId);
        if ($payment !== null) {
            foreach ($data->items as $item) {
                $allocation = $this->allocations->forOrderItem($data->tenantId, (int) $item['order_item_id']);
                if ($allocation === null) {
                    continue;
                }

                $remaining = bcsub((string) $allocation->allocated_amount, (string) $allocation->restored_amount, 2);
                if (Money::lte($remaining, Money::zero())) {
                    continue; // already fully restored
                }

                // Pro-rata the refund against the allocation's funded share.
                $lineRefund = bcadd((string) $item['net_amount'], (string) $item['tax_amount'], 2);
                $restoreShare = Money::min($remaining, $lineRefund);
                if (Money::lte($restoreShare, Money::zero())) {
                    continue;
                }

                $accountId = $this->accountService->resolveOrCreate($data->tenantId, $data->userId, $data->currencyId);

                try {
                    $entry = $this->ledger->credit(new CreditWalletData(
                        tenantId: $data->tenantId,
                        walletAccountId: $accountId,
                        currencyId: $data->currencyId,
                        amount: $restoreShare,
                        entryType: WalletLedgerEntryType::REFUND_RESTORATION_CREDIT,
                        idempotencyKey: SourceEventKeyBuilder::refundWalletRestoration($data->tenantId, $data->refundId, (int) $item['order_item_id']),
                        sourceEventKey: SourceEventKeyBuilder::refundWalletRestoration($data->tenantId, $data->refundId, (int) $item['order_item_id']),
                        payloadHash: SourceEventKeyBuilder::payloadHash("restore|{$data->refundId}|{$item['order_item_id']}|$restoreShare"),
                        sourceType: 'refund',
                        sourceId: $data->refundId,
                        sourceLineKey: (string) $item['order_item_id'],
                        reasonCode: 'refund_restoration',
                        correlationId: $data->correlationId,
                    ));

                    $ledgerEntryIds[] = (string) $entry->public_id;
                    $restored = Money::add($restored, $restoreShare);

                    // Bump the allocation's restored headroom.
                    $allocation->update([
                        'restored_amount' => Money::add((string) $allocation->restored_amount, $restoreShare),
                    ]);
                } catch (\Throwable $e) {
                    $case = $this->reconciliation->openRecoveryCase(
                        $data->tenantId,
                        $accountId,
                        'refund-restoration-failure',
                        ['refund_id' => $data->refundId, 'order_item_id' => $item['order_item_id'], 'error' => $e->getMessage()],
                    );
                    $recoveryCaseIds[] = $case;
                }
            }
        }

        // 2. Separately credit a Wallet destination (refund-to-store-credit).
        if ($data->destination->isWallet()) {
            $accountId = $this->accountService->resolveOrCreate($data->tenantId, $data->userId, $data->currencyId);

            try {
                $entry = $this->ledger->credit(new CreditWalletData(
                    tenantId: $data->tenantId,
                    walletAccountId: $accountId,
                    currencyId: $data->currencyId,
                    amount: $data->successfulTotal,
                    entryType: WalletLedgerEntryType::REFUND_CREDIT,
                    idempotencyKey: SourceEventKeyBuilder::refundDestinationCredit($data->tenantId, $data->refundId),
                    sourceEventKey: SourceEventKeyBuilder::refundDestinationCredit($data->tenantId, $data->refundId),
                    payloadHash: SourceEventKeyBuilder::payloadHash("dest-credit|{$data->refundId}|{$data->successfulTotal}"),
                    sourceType: 'refund',
                    sourceId: $data->refundId,
                    reasonCode: 'refund_destination_credit',
                    correlationId: $data->correlationId,
                ));

                $ledgerEntryIds[] = (string) $entry->public_id;
                $destinationCredit = $data->successfulTotal;
            } catch (\Throwable $e) {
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
