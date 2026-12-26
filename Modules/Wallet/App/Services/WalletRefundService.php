<?php

declare(strict_types=1);

namespace Modules\Wallet\App\Services;

use Illuminate\Support\Facades\DB;
use Modules\Wallet\App\Contracts\OrderWalletPaymentAllocationRepositoryInterface;
use Modules\Wallet\App\Contracts\OrderWalletPaymentRepositoryInterface;
use Modules\Wallet\App\Contracts\WalletAccountRepositoryInterface;
use Modules\Wallet\App\Contracts\WalletAccountServiceInterface;
use Modules\Wallet\App\Contracts\WalletLedgerEntryRepositoryInterface;
use Modules\Wallet\App\Contracts\WalletLedgerServiceInterface;
use Modules\Wallet\App\Contracts\WalletReconciliationServiceInterface;
use Modules\Wallet\App\Contracts\WalletRefundInterface;
use Modules\Wallet\App\DTOs\Ledger\CreditWalletData;
use Modules\Wallet\App\DTOs\Refund\SuccessfulWalletRefundData;
use Modules\Wallet\App\DTOs\Refund\WalletRefundResult;
use Modules\Wallet\App\Enums\OrderWalletPaymentStatus;
use Modules\Wallet\App\Enums\WalletLedgerEntryType;
use Modules\Wallet\App\Exceptions\WalletIdempotencyConflictException;
use Modules\Wallet\App\Exceptions\WalletStateConflictException;
use Modules\Wallet\App\Models\OrderWalletPayment;
use Modules\Wallet\App\Models\WalletLedgerEntry;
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
        private readonly OrderWalletPaymentRepositoryInterface $payments,
        private readonly OrderWalletPaymentAllocationRepositoryInterface $allocations,
        private readonly WalletAccountServiceInterface $accountService,
        private readonly WalletAccountRepositoryInterface $accounts,
        private readonly WalletLedgerServiceInterface $ledger,
        private readonly WalletLedgerEntryRepositoryInterface $entries,
        private readonly WalletReconciliationServiceInterface $reconciliation,
    ) {}

    public function canCreditCustomer(int $tenantId, int $userId, int $currencyId): bool
    {
        $account = $this->accounts->findForUserCurrency($tenantId, $userId, $currencyId);

        return $userId > 0 && ($account === null || $account->status->allowsCredits());
    }

    public function refundableComponents(int $tenantId, int $orderId): array
    {
        $payment = $this->payments->findForOrder($tenantId, $orderId);
        if ($payment === null || $payment->status !== OrderWalletPaymentStatus::CAPTURED || $this->captureReversed($payment)) {
            return [];
        }
        $items = [];
        $total = $payment->shipping_allocated_amount;
        foreach ($this->allocations->paymentLines($tenantId, $payment->id) as $line) {
            $items[$line->order_item_id] = Money::sub($line->allocated_amount, $line->restored_amount);
            $total = Money::add($total, $line->allocated_amount);
        }
        if (Money::ne($total, $payment->captured_amount)) {
            return [];
        }

        return ['items' => $items, 'shipping' => Money::sub($payment->shipping_allocated_amount, $payment->shipping_restored_amount)];
    }

    private function captureReversed(OrderWalletPayment $payment): bool
    {
        return $payment->capture_ledger_entry_id !== null && $this->entries->wasReversed(
            (int) $payment->tenant_id, (int) $payment->capture_ledger_entry_id,
        );
    }

    public function recordSettlementFailure(int $tenantId, int $userId, int $currencyId, int $orderId, int $refundId, string $error): void
    {
        if ($userId < 1) {
            return;
        }
        $account = $this->accountService->resolveOrCreate($tenantId, $userId, $currencyId);
        $this->reconciliation->openRecoveryCase($tenantId, $account, 'allocated-refund:'.$refundId, [
            'refund_id' => $refundId, 'order_id' => $orderId, 'reason' => $error,
        ]);
    }

    public function settleAllocatedRefund(
        int $tenantId,
        int $orderId,
        int $userId,
        int $currencyId,
        int $refundId,
        string $amount,
        bool $restoreOriginal,
        array $lineAmounts = [],
        string $shippingAmount = '0.00',
    ): string {
        return DB::transaction(function () use ($tenantId, $orderId, $userId, $currencyId, $refundId, $amount, $restoreOriginal, $lineAmounts, $shippingAmount): string {
            $payment = $restoreOriginal ? $this->payments->findForOrder($tenantId, $orderId, true) : null;
            if ($restoreOriginal && ($payment === null || $payment->status !== OrderWalletPaymentStatus::CAPTURED || $this->captureReversed($payment)
                || (int) $payment->user_id !== $userId || (int) $payment->currency_id !== $currencyId)) {
                throw new \DomainException('Captured wallet tender is unavailable for this refund.');
            }

            if ($userId <= 0 || ! Money::isValidAmount($shippingAmount) || ! Money::isValidPositiveAmount($amount)) {
                throw new \DomainException('Invalid wallet refund source.');
            }
            $key = $restoreOriginal ? "refund:{$refundId}:allocated-wallet-restoration:{$tenantId}"
                : SourceEventKeyBuilder::refundDestinationCredit($tenantId, $refundId);
            $entry = $this->ledger->credit(new CreditWalletData(
                tenantId: $tenantId,
                walletAccountId: $payment !== null ? (int) $payment->wallet_account_id : $this->accountService->resolveOrCreate($tenantId, $userId, $currencyId),
                currencyId: $currencyId,
                amount: $amount,
                entryType: $restoreOriginal ? WalletLedgerEntryType::REFUND_RESTORATION_CREDIT : WalletLedgerEntryType::REFUND_CREDIT,
                idempotencyKey: $key, sourceEventKey: $key,
                payloadHash: SourceEventKeyBuilder::payloadHash("allocated-refund|{$refundId}|{$orderId}|{$amount}"),
                sourceType: 'refund', sourceId: $refundId, correlationId: 'refund:'.$refundId,
            ));

            if (! $entry->wasRecentlyCreated && $payment !== null) {
                $actual = $this->entries->refundEffects(
                    $tenantId, $refundId, (int) $entry->id, (int) $payment->id, (int) $payment->wallet_account_id,
                );
                $expected = [];
                foreach ($lineAmounts as $id => $credit) {
                    $expected['item:'.$id] = $credit;
                }
                if (Money::gt($shippingAmount, '0.00')) {
                    $expected['shipping'] = $shippingAmount;
                }
                if ($actual->count() !== count($expected) || $actual->isEmpty()) {
                    throw new \DomainException('The retained refund receipt cannot prove these components.');
                }
                foreach ($expected as $key => $credit) {
                    if (! $actual->has($key) || Money::ne((string) $actual->get($key), $credit)) {
                        throw new \DomainException('The retained refund receipt conflicts with the requested components.');
                    }
                }

                return (string) $entry->public_id;
            }
            if ($payment === null) {
                $this->recordEffect($entry, $refundId, null, null, 'destination', $amount);

                return (string) $entry->public_id;
            }

            $attributed = $shippingAmount;
            $allocations = $this->allocations->paymentLines($tenantId, (int) $payment->id, lock: true)->keyBy('order_item_id');
            foreach ($lineAmounts as $itemId => $credit) {
                $line = $allocations->get($itemId);
                if ($line === null || ! Money::isValidPositiveAmount($credit)
                    || Money::gt($credit, Money::sub($line->allocated_amount, $line->restored_amount))) {
                    throw new \DomainException('Refund exceeds the captured wallet funding for this line.');
                }
                $this->allocations->updateAllocation($line, ['restored_amount' => Money::add($line->restored_amount, $credit)]);
                $attributed = Money::add($attributed, $credit);
                $this->recordEffect($entry, $refundId, (int) $payment->id, (int) $itemId, 'item:'.$itemId, $credit);
            }
            $restored = Money::add($payment->restored_amount, $amount);
            $shipping = Money::add($payment->shipping_restored_amount, $shippingAmount);
            if (Money::ne($attributed, $amount) || Money::gt($restored, $payment->captured_amount)
                || Money::gt($shipping, $payment->shipping_allocated_amount)) {
                throw new \DomainException('Refund does not reconcile with retained wallet allocations.');
            }
            if (Money::gt($shippingAmount, '0.00')) {
                $this->recordEffect($entry, $refundId, (int) $payment->id, null, 'shipping', $shippingAmount);
            }
            $this->payments->updatePayment($payment, ['restored_amount' => $restored, 'shipping_restored_amount' => $shipping]);

            return (string) $entry->public_id;
        }, 3);
    }

    public function applySuccessfulRefund(SuccessfulWalletRefundData $data): WalletRefundResult
    {
        $payment = $this->payments->findForOrder($data->tenantId, $data->orderId);
        if ($payment === null && ! $data->destination->isWallet() && ! $data->expectedWalletTender) {
            return new WalletRefundResult('0.00', '0.00');
        }
        $accountId = $this->accountService->resolveOrCreate($data->tenantId, $data->userId, $data->currencyId);
        try {
            return DB::transaction(function () use ($data, $accountId): WalletRefundResult {
                $payment = $this->payments->findForOrder($data->tenantId, $data->orderId, true);
                if (($payment === null && $data->expectedWalletTender) || ($payment !== null && (
                    $payment->status !== OrderWalletPaymentStatus::CAPTURED || (int) $payment->wallet_account_id !== $accountId
                    || (int) $payment->currency_id !== $data->currencyId || (int) $payment->user_id !== $data->userId))) {
                    throw new \DomainException('Historical wallet funding needs review.');
                }
                if ($payment !== null && $this->refundableComponents($data->tenantId, $data->orderId) === []) {
                    throw new \DomainException('Missing historical capture allocations.');
                }
                if ($payment !== null) {
                    $gross = '0.00';
                    $seen = [];
                    foreach ($data->items as $item) {
                        $itemId = (int) $item['order_item_id'];
                        if (isset($seen[$itemId]) || ! Money::isValidAmount($item['net_amount']) || ! Money::isValidAmount($item['tax_amount'])) {
                            throw new \DomainException('Historical refund items cannot be attributed uniquely.');
                        }
                        $seen[$itemId] = true;
                        $gross = Money::add($gross, Money::add($item['net_amount'], $item['tax_amount']));
                    }
                    if (Money::ne($data->shippingAmount, '0.00') || Money::ne($gross, $data->successfulTotal)) {
                        throw new \DomainException('Historical refund has no itemized proof of its full tender allocation.');
                    }
                }
                $shares = [];
                $allocated = '0.00';
                $newRestoration = '0.00';
                $newDestination = '0.00';
                $ids = [];
                foreach ($data->items as $item) {
                    if ($payment === null) {
                        break;
                    }
                    $itemId = (int) $item['order_item_id'];
                    $allocation = $this->allocations->lockLine($data->tenantId, (int) $payment->id, $itemId);
                    if ($allocation === null) {
                        continue;
                    }
                    $gross = Money::add($item['net_amount'], $item['tax_amount']);
                    $prior = (string) ($item['prior_settled_gross'] ?? '0.00');
                    $through = Money::add($prior, $gross);
                    $basis = $item['original_line_amount'];
                    if (! Money::isValidPositiveAmount($basis) || Money::gt($through, $basis)) {
                        throw new \DomainException('Historical refund totals exceed the purchased line.');
                    }
                    // Difference of cumulative entitlements over this specific settlement interval absorbs residual cents.
                    $before = bcdiv(bcmul($allocation->allocated_amount, $prior, 4), $basis, 2);
                    $after = bcdiv(bcmul($allocation->allocated_amount, $through, 4), $basis, 2);
                    $share = Money::sub($after, $before);
                    if (Money::gt($share, '0.00')) {
                        $shares[$itemId] = [$allocation, $share];
                        $allocated = Money::add($allocated, $share);
                    }
                }
                if (Money::gt($allocated, $data->successfulTotal)) {
                    throw new \DomainException('Historical tender restoration exceeds the authorized refund.');
                }

                // Adopt only old postings that agree with their precise retained entitlement.
                $existing = $this->entries->lockedRefundEntries($data->tenantId, $data->refundId);
                $destination = $data->destination->isWallet() ? Money::sub($data->successfulTotal, $allocated) : '0.00';
                foreach ($existing as $row) {
                    $lineId = (int) $row->source_line_key;
                    $destinationRow = $row->entry_type === WalletLedgerEntryType::REFUND_CREDIT;
                    $expected = $destinationRow ? $destination : ($shares[$lineId][1] ?? '0.00');
                    $expectedKey = $destinationRow ? SourceEventKeyBuilder::refundDestinationCredit($data->tenantId, $data->refundId)
                        : SourceEventKeyBuilder::refundWalletRestoration($data->tenantId, $data->refundId, $lineId);
                    if ((int) $row->wallet_account_id !== $accountId || (int) $row->currency_id !== $data->currencyId
                        || $row->source_event_key !== $expectedKey || Money::ne($expected, $row->amount)
                        || (! $destinationRow && $row->entry_type !== WalletLedgerEntryType::REFUND_RESTORATION_CREDIT)) {
                        throw new \DomainException('Existing refund postings require review.');
                    }
                }
                foreach ($shares as $id => [$line, $share]) {
                    $key = SourceEventKeyBuilder::refundWalletRestoration($data->tenantId, $data->refundId, $id);
                    $entry = $this->ledger->credit(new CreditWalletData(
                        tenantId: $data->tenantId, walletAccountId: $accountId, currencyId: $data->currencyId, amount: $share,
                        entryType: WalletLedgerEntryType::REFUND_RESTORATION_CREDIT, idempotencyKey: $key, sourceEventKey: $key,
                        payloadHash: SourceEventKeyBuilder::payloadHash("restore|{$data->refundId}|{$id}|{$share}"),
                        sourceType: 'refund', sourceId: $data->refundId, sourceLineKey: (string) $id,
                        reasonCode: 'refund_restoration', correlationId: $data->correlationId,
                    ));
                    if ($entry->wasRecentlyCreated) {
                        $lineRestored = Money::add($line->restored_amount, $share);
                        if (Money::gt($lineRestored, $line->allocated_amount)) {
                            throw new \DomainException('Historical restoration exceeds captured line funding.');
                        }
                        $this->allocations->updateAllocation($line, ['restored_amount' => $lineRestored]);
                        $newRestoration = Money::add($newRestoration, $share);
                    }
                    $this->recordEffect($entry, $data->refundId, (int) $payment->id, $id, 'item:'.$id, $share);
                    $ids[] = $entry->public_id;
                }
                if ($payment && Money::gt($newRestoration, '0.00')) {
                    $updated = Money::add($payment->restored_amount, $newRestoration);
                    if (Money::gt($updated, $payment->captured_amount)) {
                        throw new \DomainException('Historical restoration exceeds captured order funding.');
                    }
                    $this->payments->updatePayment($payment, ['restored_amount' => $updated]);
                }
                if (Money::gt($destination, '0.00')) {
                    $key = SourceEventKeyBuilder::refundDestinationCredit($data->tenantId, $data->refundId);
                    $entry = $this->ledger->credit(new CreditWalletData(
                        tenantId: $data->tenantId, walletAccountId: $accountId, currencyId: $data->currencyId, amount: $destination,
                        entryType: WalletLedgerEntryType::REFUND_CREDIT, idempotencyKey: $key, sourceEventKey: $key,
                        payloadHash: SourceEventKeyBuilder::payloadHash("dest-credit|{$data->refundId}|{$destination}"),
                        sourceType: 'refund', sourceId: $data->refundId, reasonCode: 'refund_destination_credit', correlationId: $data->correlationId,
                    ));
                    $this->recordEffect($entry, $data->refundId, null, null, 'destination', $destination);
                    $newDestination = $entry->wasRecentlyCreated ? $destination : '0.00';
                    $ids[] = $entry->public_id;
                }

                return new WalletRefundResult($newRestoration, $newDestination, $ids);
            }, 3);
        } catch (WalletStateConflictException|WalletIdempotencyConflictException|\DomainException $exception) {
            $case = $this->reconciliation->openRecoveryCase($data->tenantId, $accountId, 'legacy-refund:'.$data->refundId,
                ['refund_id' => $data->refundId, 'order_id' => $data->orderId, 'reason' => $exception->getMessage()]);

            return new WalletRefundResult('0.00', '0.00', [], [$case]);
        }
    }

    private function recordEffect(WalletLedgerEntry $entry, int $refundId, ?int $paymentId, ?int $itemId, string $component, string $amount): void
    {
        $existing = $this->entries->lockRefundEffect((int) $entry->tenant_id, $refundId, $component);
        if ($existing !== null) {
            if ((int) $existing->wallet_ledger_entry_id !== (int) $entry->id || Money::ne((string) $existing->amount, $amount)) {
                throw new \DomainException('Stored wallet refund receipt conflicts with its retained source.');
            }

            return;
        }
        $this->entries->recordRefundEffect($entry, $refundId, $paymentId, $itemId, $component, $amount);
    }
}
