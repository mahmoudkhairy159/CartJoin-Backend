<?php

declare(strict_types=1);

namespace Modules\Wallet\App\Services;

use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Cart\App\Contracts\CartContextInterface;
use Modules\Order\App\Contracts\OrderFulfillmentRepositoryInterface;
use Modules\Order\App\Contracts\PhysicalHandoffReadInterface;
use Modules\Order\App\Models\Order;
use Modules\Settings\App\Contracts\TenantSettingServiceInterface;
use Modules\Wallet\App\Contracts\OrderWalletPaymentRepositoryInterface;
use Modules\Wallet\App\Contracts\WalletAccountRepositoryInterface;
use Modules\Wallet\App\Contracts\WalletCaptureRecoveryInterface;
use Modules\Wallet\App\Contracts\WalletCartCommandRepositoryInterface;
use Modules\Wallet\App\Contracts\WalletCheckoutInterface;
use Modules\Wallet\App\Contracts\WalletHoldExpiryInterface;
use Modules\Wallet\App\Contracts\WalletHoldRepositoryInterface;
use Modules\Wallet\App\Contracts\WalletLedgerEntryRepositoryInterface;
use Modules\Wallet\App\Contracts\WalletLedgerServiceInterface;
use Modules\Wallet\App\Contracts\WalletOrderAllocationServiceInterface;
use Modules\Wallet\App\Contracts\WalletReconciliationServiceInterface;
use Modules\Wallet\App\DTOs\Checkout\WalletAttachOrderData;
use Modules\Wallet\App\DTOs\Checkout\WalletAttachOrdersData;
use Modules\Wallet\App\DTOs\Checkout\WalletCaptureData;
use Modules\Wallet\App\DTOs\Checkout\WalletCaptureResult;
use Modules\Wallet\App\DTOs\Checkout\WalletOrderReleaseData;
use Modules\Wallet\App\DTOs\Checkout\WalletOrderTenderLeg;
use Modules\Wallet\App\DTOs\Checkout\WalletPreviewData;
use Modules\Wallet\App\DTOs\Checkout\WalletPreviewResult;
use Modules\Wallet\App\DTOs\Checkout\WalletReleaseData;
use Modules\Wallet\App\DTOs\Checkout\WalletReservationData;
use Modules\Wallet\App\DTOs\Checkout\WalletReservationResult;
use Modules\Wallet\App\DTOs\Ledger\DebitWalletData;
use Modules\Wallet\App\Enums\OrderWalletPaymentStatus;
use Modules\Wallet\App\Enums\WalletHoldStatus;
use Modules\Wallet\App\Enums\WalletLedgerEntryType;
use Modules\Wallet\App\Events\OrderWalletAllocationRecorded;
use Modules\Wallet\App\Events\WalletHoldCaptured;
use Modules\Wallet\App\Events\WalletHoldCreated;
use Modules\Wallet\App\Events\WalletHoldExpired;
use Modules\Wallet\App\Events\WalletHoldReleased;
use Modules\Wallet\App\Exceptions\WalletException;
use Modules\Wallet\App\Exceptions\WalletIdempotencyConflictException;
use Modules\Wallet\App\Exceptions\WalletInvalidAmountException;
use Modules\Wallet\App\Exceptions\WalletNotFoundException;
use Modules\Wallet\App\Exceptions\WalletStateConflictException;
use Modules\Wallet\App\Models\OrderWalletPayment;
use Modules\Wallet\App\Models\WalletAccount;
use Modules\Wallet\App\Models\WalletHold;
use Modules\Wallet\App\Support\Money;
use Modules\Wallet\App\Support\SourceEventKeyBuilder;

/**
 * Wallet checkout service (T065–T068).
 *
 * Implements side-effect-free preview, atomic reserve/replace, attach-order,
 * full capture, and idempotent release/expiry. Every value/hold mutation
 * locks the account then the hold in a fixed order.
 */
final class WalletCheckoutService implements WalletCaptureRecoveryInterface, WalletCheckoutInterface, WalletHoldExpiryInterface
{
    public function __construct(
        private readonly WalletAccountRepositoryInterface $accounts,
        private readonly WalletHoldRepositoryInterface $holds,
        private readonly OrderWalletPaymentRepositoryInterface $payments,
        private readonly WalletLedgerServiceInterface $ledger,
        private readonly WalletOrderAllocationServiceInterface $allocationService,
        private readonly WalletReconciliationServiceInterface $reconciliation,
        private readonly CartContextInterface $cart,
        private readonly WalletCartCommandRepositoryInterface $commands,
        private readonly WalletLedgerEntryRepositoryInterface $entries,
    ) {}

    public function preview(WalletPreviewData $data): WalletPreviewResult
    {
        $this->assertPreviewAmounts($data->eligibleRemainder, $data->requestedAmount);

        // Side-effect-free: no hold or ledger mutation.
        $account = $this->accounts->findForUserCurrency($data->tenantId, $data->userId, $data->currencyId);
        $prior = $data->cartId === null ? null : $this->holds->findActiveForCart($data->tenantId, $data->cartId);
        $available = $account !== null && ! $account->status->blocksNewOutgoing()
            ? $this->availableForCart($account, $prior)
            : Money::zero();

        [$percent, $cap] = $this->spendLimit($data->tenantId, $data->eligibleRemainder);
        $maximum = Money::min($available, $cap);

        $walletAmount = $data->useMaximum
            ? $maximum
            : ($data->requestedAmount !== null ? Money::min($data->requestedAmount, $maximum) : Money::zero());

        $externalRemainder = Money::sub($data->eligibleRemainder, $walletAmount);

        $eligible = Money::gt($walletAmount, Money::zero());

        $reasonCodes = [];
        if (! $eligible) {
            $reasonCodes[] = match (true) {
                $account === null => 'no_account',
                $account->status->blocksNewOutgoing() => 'account_not_active',
                $percent === 0 => 'spend_limit_zero',
                default => 'insufficient_available_balance',
            };
        }

        $policyChecksum = SourceEventKeyBuilder::payloadHash(
            "preview|{$data->tenantId}|{$data->userId}|{$data->currencyId}|{$data->eligibleRemainder}|{$maximum}".
            $this->policyContext($data, $percent, $prior)
        );

        return new WalletPreviewResult(
            eligible: $eligible,
            requestedAmount: $data->requestedAmount ?? Money::zero(),
            maximumWalletAmount: $maximum,
            walletAmount: $walletAmount,
            externalRemainder: $externalRemainder,
            currencyId: $data->currencyId,
            policyChecksum: $policyChecksum,
            reasonCodes: $reasonCodes,
            quoteRevision: $data->quoteRevision,
            spendLimitPercent: $percent,
            spendLimitAmount: $cap,
        );
    }

    public function reserve(WalletReservationData $data): WalletReservationResult
    {
        $this->assertPreviewAmounts($data->eligibleRemainder, $data->requestedAmount);

        return DB::transaction(function () use ($data): WalletReservationResult {
            $account = $this->accounts->findForUserCurrency($data->tenantId, $data->userId, $data->currencyId, lock: true);
            if ($account === null) {
                throw new WalletNotFoundException;
            }

            // Idempotency: a replay returns the original hold if the payload matches.
            $sourceEventKey = SourceEventKeyBuilder::holdReserve($data->tenantId, $data->cartId ?? 0, $data->paymentAttemptKey ?? $data->idempotencyKey);
            $existing = $this->holds->findByIdempotencyKey($data->tenantId, $data->idempotencyKey, lock: true)
                ?? $this->holds->findBySourceEventKey($data->tenantId, $sourceEventKey, lock: true);
            if ($existing !== null) {
                if ((int) $existing->wallet_account_id !== (int) $account->id || ($existing->cart_id === null ? null : (int) $existing->cart_id) !== $data->cartId) {
                    throw new WalletIdempotencyConflictException;
                }
                $this->assertSamePayload($existing, $data->payloadHash);

                if (isset($existing->metadata['reservation_receipt'])) {
                    return new WalletReservationResult(...$existing->metadata['reservation_receipt']);
                }

                return $this->reservationResult(
                    $existing,
                    Money::sub($data->eligibleRemainder, (string) $existing->amount),
                );
            }

            if ($account->status->blocksNewOutgoing()) {
                throw WalletStateConflictException::forCode('wallet-state-conflict', 'wallet::app.wallet-frozen');
            }

            [$percent, $cap] = $this->spendLimit($data->tenantId, $data->eligibleRemainder);
            $prior = $data->cartId === null ? null : $this->holds->findActiveForCart($data->tenantId, $data->cartId, lock: true);
            $replaceableAvailable = $this->availableForCart($account, $prior);
            $expectedPolicyChecksum = SourceEventKeyBuilder::payloadHash(
                "preview|{$data->tenantId}|{$data->userId}|{$data->currencyId}|{$data->eligibleRemainder}|".
                Money::min($replaceableAvailable, $cap).$this->policyContext($data, $percent, $prior)
            );
            if (! hash_equals($expectedPolicyChecksum, $data->policyChecksum)) {
                throw WalletStateConflictException::forCode('wallet-policy-stale', 'wallet::app.wallet-policy-stale');
            }

            // Replace any existing active hold for this cart before creating a new one.
            if ($prior !== null) {
                if ((int) $prior->wallet_account_id !== (int) $account->id) {
                    throw new WalletIdempotencyConflictException;
                }
                $this->releaseHold($prior, 'replaced');
                $account = $this->accounts->lockById($data->tenantId, (int) $account->id);
            }

            $maximum = Money::min((string) $account->available_balance, $cap);
            $walletAmount = $data->useMaximum
                ? $maximum
                : Money::min($data->requestedAmount ?? Money::zero(), $maximum);

            if (! Money::gt($walletAmount, Money::zero())) {
                throw WalletStateConflictException::forCode('wallet-insufficient-available-balance', 'wallet::app.wallet-insufficient-available-balance');
            }

            $externalRemainder = Money::sub($data->eligibleRemainder, $walletAmount);

            $ttl = (int) config('wallet.hold_ttl_minutes', 30);

            $hold = $this->holds->reserve($data->tenantId, [
                'public_id' => (string) Str::uuid(),
                'wallet_account_id' => $account->id,
                'currency_id' => $data->currencyId,
                'amount' => $walletAmount,
                'status' => WalletHoldStatus::ACTIVE->value,
                'idempotency_key' => $data->idempotencyKey,
                'source_event_key' => $sourceEventKey,
                'payload_hash' => $data->payloadHash,
                'cart_id' => $data->cartId,
                'payment_attempt_key' => $data->paymentAttemptKey,
                'expires_at' => now()->addMinutes($ttl),
                'metadata' => [
                    'quote_revision' => $data->quoteRevision,
                    'shipping_method_id' => $data->shippingMethodId,
                    'eligible_remainder' => $data->eligibleRemainder,
                    'spend_limit_percent' => $percent,
                ],
                'correlation_id' => $data->correlationId,
            ]);

            $this->bumpHeld($account, $walletAmount, add: true);

            DB::afterCommit(fn () => event(new WalletHoldCreated($data->tenantId, (string) $hold->public_id, $hold->source_event_key, now(), [])));

            $receipt = $this->reservationResult($hold, $externalRemainder);
            $this->holds->updateHold($hold, ['metadata' => [...$hold->metadata, 'reservation_receipt' => get_object_vars($receipt)]]);

            return $receipt;
        }, 3);
    }

    public function release(WalletReleaseData $data): void
    {
        $this->cartCommand($data->tenantId, $data->userId, $data->idempotencyKey, ['release', $data->cartId], function () use ($data): array {
            $this->releaseCartGeneration($data->tenantId, $data->userId, $data->cartId, null);

            return ['released' => true];
        });
    }

    public function attachOrder(WalletAttachOrderData $data): void
    {
        $this->assertPreviewAmounts($data->eligibleRemainder, null);

        // Tender invariant (data model §5): both legs are non-negative and sum
        // to the eligible remainder. A Wallet leg larger than the remainder
        // would otherwise persist a negative external_amount and let the order
        // claim more Wallet tender than it is payable for.
        if (! Money::isValidAmount($data->walletAmount) || ! Money::isValidAmount($data->externalAmount)
            || Money::gt($data->walletAmount, $data->eligibleRemainder)
            || ! Money::eq(Money::add($data->walletAmount, $data->externalAmount), $data->eligibleRemainder)) {
            throw new WalletInvalidAmountException;
        }

        DB::transaction(function () use ($data): void {
            if (Money::eq($data->walletAmount, Money::zero())) {
                return;
            }
            $account = $this->accounts->findForUserCurrency($data->tenantId, $data->userId, $data->currencyId, lock: true);
            if ($account === null) {
                throw new WalletNotFoundException;
            }
            $existing = $this->payments->findByIdempotencyKey($data->tenantId, $data->idempotencyKey, lock: true)
                ?? $this->payments->findBySourceEventKey($data->tenantId, $data->sourceEventKey, lock: true);
            if ($existing !== null) {
                if ((int) $existing->order_id !== $data->orderId || (int) $existing->user_id !== $data->userId
                    || (int) $existing->currency_id !== $data->currencyId || (int) $existing->wallet_account_id !== (int) $account->id
                    || Money::ne((string) $existing->wallet_amount, $data->walletAmount)
                    || Money::ne((string) $existing->eligible_remainder, $data->eligibleRemainder)
                    || Money::ne((string) $existing->external_amount, $data->externalAmount)
                    || ! hash_equals((string) $existing->payload_hash, $data->payloadHash)) {
                    throw new WalletIdempotencyConflictException;
                }
                $this->attachedHoldReceipt($existing, $data->cartId);

                return;
            }

            $hold = $data->cartId === null ? null : $this->holds->findActiveForCart($data->tenantId, $data->cartId, lock: true);
            if ($hold === null || (int) $hold->wallet_account_id !== (int) $account->id) {
                throw WalletStateConflictException::forCode('wallet-tender-mismatch', 'wallet::app.wallet-tender-mismatch');
            }
            $hold = $this->holds->lockById($data->tenantId, $hold->id);
            if ($hold === null || $hold->order_id !== null || $hold->status !== WalletHoldStatus::ACTIVE) {
                throw WalletStateConflictException::forCode('wallet-hold-terminal', 'wallet::app.wallet-hold-terminal');
            }

            if ($hold->expires_at->isPast()) {
                throw WalletStateConflictException::forCode('wallet-hold-expired', 'wallet::app.wallet-hold-expired');
            }
            $this->assertAttachPolicy($hold, $data, $data->eligibleRemainder);
            if ((int) $hold->currency_id !== $data->currencyId
                || Money::ne((string) $hold->amount, $data->walletAmount)) {
                throw WalletStateConflictException::forCode('wallet-tender-mismatch', 'wallet::app.wallet-tender-mismatch');
            }

            $this->holds->updateHold($hold, ['order_id' => $data->orderId, 'payment_attempt_key' => $data->paymentAttemptKey ?? $hold->payment_attempt_key]);

            $this->payments->reserve($data->tenantId, [
                'public_id' => (string) Str::uuid(),
                'user_id' => $data->userId,
                'currency_id' => $data->currencyId,
                'order_id' => $data->orderId,
                'wallet_account_id' => $hold->wallet_account_id,
                'wallet_hold_id' => $hold->id,
                'status' => OrderWalletPaymentStatus::RESERVED->value,
                'eligible_remainder' => $data->eligibleRemainder,
                'wallet_amount' => $data->walletAmount,
                'external_amount' => $data->externalAmount,
                'idempotency_key' => $data->idempotencyKey,
                'source_event_key' => $data->sourceEventKey,
                'payload_hash' => $data->payloadHash,
                'correlation_id' => $data->correlationId,
            ]);
        }, 3);
    }

    /**
     * Multi-vendor checkout: divide the customer's single cart hold into one
     * child hold per order that carries Wallet tender, and record one
     * order tender row per child. The parent hold moves to the terminal
     * SPLIT status.
     *
     * Invariants preserved, and why each matters:
     *  - SUM(child.amount) === parent.amount, enforced up front — so the
     *    account's `held_balance` projection is left untouched (the parent
     *    stopped counting, the children started, same total) and the
     *    reconciliation check `sum(active holds) == held_balance` holds.
     *  - Each child is an ordinary ACTIVE hold with `order_id` set, so the
     *    existing per-order `capture()` / `releaseOrder()` / refund-restore
     *    paths, the expiry sweep and the reconciliation service all keep
     *    working with no knowledge of the split.
     *  - Each leg satisfies `wallet + external === eligible` (the DB-level
     *    `owp_tender_equation` check), and `wallet <= eligible`.
     *  - Deterministic child keys (`SourceEventKeyBuilder::holdSplit`) make
     *    a replay resolve to the same rows; a replay with a different
     *    payload is an idempotency conflict, never a silent re-split.
     *
     * Lock order matches every other mutation here: account → hold.
     */
    public function attachOrders(WalletAttachOrdersData $data): void
    {
        $legs = $this->assertSplitLegs($data);
        $legTotal = array_reduce(
            $legs,
            static fn (string $carry, WalletOrderTenderLeg $leg): string => Money::add($carry, $leg->walletAmount),
            Money::zero(),
        );

        DB::transaction(function () use ($data, $legs, $legTotal): void {
            if (Money::eq($legTotal, Money::zero())) {
                return;
            }
            $account = $this->accounts->findForUserCurrency($data->tenantId, $data->userId, $data->currencyId, lock: true);
            if ($account === null) {
                throw new WalletNotFoundException;
            }
            $hold = $this->holds->findActiveForCart($data->tenantId, $data->cartId, lock: true);
            if ($hold === null) {
                $this->assertReplayedSplitMatches($data, $legs);

                return;
            }
            if ((int) $hold->wallet_account_id !== (int) $account->id) {
                throw new WalletNotFoundException;
            }
            if ($hold->expires_at->isPast()) {
                throw WalletStateConflictException::forCode('wallet-hold-expired', 'wallet::app.wallet-hold-expired');
            }
            $payable = array_reduce($legs, fn (string $sum, $leg): string => Money::add($sum, $leg->eligibleRemainder), Money::zero());
            $this->assertAttachPolicy($hold, $data, $payable);
            if ((int) $hold->currency_id !== $data->currencyId || Money::ne((string) $hold->amount, $legTotal)) {
                // The legs were computed from the orders' payable remainders;
                // a hold that no longer matches them is stale (e.g. a gift
                // card was applied after Wallet was reserved). Same honest
                // conflict attachOrder raises for one order.
                throw WalletStateConflictException::forCode('wallet-tender-mismatch', 'wallet::app.wallet-tender-mismatch');
            }

            $childIds = [];
            $created = [];

            foreach ($legs as $leg) {
                if (! Money::gt($leg->walletAmount, Money::zero())) {
                    continue; // this order carries no Wallet tender
                }

                $childKey = SourceEventKeyBuilder::holdSplit($data->tenantId, (int) $hold->id, $leg->orderId);
                $legHash = $this->splitLegHash($data, $hold, $leg);

                $child = $this->holds->reserve($data->tenantId, [
                    'public_id' => (string) Str::uuid(),
                    'wallet_account_id' => $hold->wallet_account_id,
                    'currency_id' => $hold->currency_id,
                    'amount' => $leg->walletAmount,
                    'status' => WalletHoldStatus::ACTIVE->value,
                    'idempotency_key' => $childKey,
                    'source_event_key' => $childKey,
                    'payload_hash' => $legHash,
                    'cart_id' => $hold->cart_id,
                    'order_id' => $leg->orderId,
                    'payment_attempt_key' => $data->paymentAttemptKey ?? $hold->payment_attempt_key,
                    'expires_at' => $hold->expires_at,
                    'metadata' => ['parent_hold_id' => (int) $hold->id],
                    'correlation_id' => $data->correlationId ?? $hold->correlation_id,
                ]);

                $this->payments->reserve($data->tenantId, [
                    'public_id' => (string) Str::uuid(),
                    'user_id' => $data->userId,
                    'currency_id' => $data->currencyId,
                    'order_id' => $leg->orderId,
                    'wallet_account_id' => $hold->wallet_account_id,
                    'wallet_hold_id' => $child->id,
                    'status' => OrderWalletPaymentStatus::RESERVED->value,
                    'eligible_remainder' => $leg->eligibleRemainder,
                    'wallet_amount' => $leg->walletAmount,
                    'external_amount' => $leg->externalAmount,
                    'idempotency_key' => $childKey,
                    'source_event_key' => $childKey,
                    'payload_hash' => $legHash,
                    'correlation_id' => $data->correlationId,
                ]);

                $childIds[] = (int) $child->id;
                $created[] = $child;
            }

            // The parent's value now lives on its children. No held_balance
            // change: children sum to the parent, so the projection is
            // already right, and SPLIT does not count against held.
            $this->holds->updateHold($hold, [
                'status' => WalletHoldStatus::SPLIT->value,
                'metadata' => array_merge((array) ($hold->metadata ?? []), [
                    'split_into' => $childIds,
                    'split_at' => now()->toIso8601String(),
                    'split_idempotency_key' => $data->idempotencyKey,
                    'split_payload_hash' => $data->payloadHash,
                ]),
            ]);

            foreach ($created as $child) {
                DB::afterCommit(fn () => event(new WalletHoldCreated($data->tenantId, (string) $child->public_id, $child->source_event_key, now(), ['parent_hold_id' => (int) $hold->id])));
            }
        }, 3);
    }

    public function capture(WalletCaptureData $data): WalletCaptureResult
    {
        try {
            return DB::transaction(function () use ($data): WalletCaptureResult {
                $order = app(OrderFulfillmentRepositoryInterface::class)->lockOrder($data->tenantId, $data->orderId);
                $capturePayloadHash = SourceEventKeyBuilder::payloadHash(
                    "capture|{$data->tenantId}|{$data->orderId}|{$data->currencyId}|".json_encode($data->items, JSON_THROW_ON_ERROR)
                );
                $payment = $this->payments->findForOrder($data->tenantId, $data->orderId);
                if ($payment === null) {
                    throw new WalletNotFoundException;
                }

                if ((int) $payment->currency_id !== $data->currencyId) {
                    throw WalletStateConflictException::forCode('wallet-currency-mismatch', 'wallet::app.wallet-currency-mismatch');
                }

                // Store/order boundary is already retained, followed by
                // account -> hold -> order tender.
                $account = $this->accounts->lockById($data->tenantId, (int) $payment->wallet_account_id);
                if ($account === null) {
                    throw new WalletNotFoundException;
                }
                $hold = $this->holds->lockById($data->tenantId, $payment->wallet_hold_id);
                if ($hold === null) {
                    throw new WalletNotFoundException;
                }
                $payment = $this->payments->findForOrder($data->tenantId, $data->orderId, lock: true);
                if ($payment === null) {
                    throw new WalletNotFoundException;
                }

                if ((int) $hold->wallet_account_id !== (int) $account->id
                    || (int) $hold->order_id !== $data->orderId || (int) $hold->currency_id !== $data->currencyId
                    || (int) $account->currency_id !== $data->currencyId || (int) $payment->user_id !== (int) $account->user_id
                    || (int) $order->user_id !== (int) $account->user_id || (int) $order->currency_id !== $data->currencyId
                    || Money::ne((string) $order->wallet_total, (string) $payment->wallet_amount)
                    || Money::ne((string) $payment->wallet_amount, (string) $hold->amount)) {
                    throw WalletStateConflictException::forCode('wallet-tender-mismatch', 'wallet::app.wallet-tender-mismatch');
                }
                if ($payment->status === OrderWalletPaymentStatus::CAPTURED) {
                    if (! $this->capturedReceiptMatches($payment, $hold, lock: true)) {
                        throw WalletStateConflictException::forCode('wallet-tender-mismatch', 'wallet::app.wallet-tender-mismatch');
                    }
                    $entry = $payment->captureLedgerEntry;
                    if ($entry->idempotency_key !== $data->idempotencyKey) {
                        throw new WalletIdempotencyConflictException;
                    }
                    if (! hash_equals($entry->payload_hash, $capturePayloadHash)
                        && ! $this->matchesLegacyOrderCapture($order, $payment, $data, $entry->payload_hash)) {
                        throw new WalletIdempotencyConflictException;
                    }

                    return $this->captureResultFromExisting($payment);
                }

                if ($data->requireExistingCapture) {
                    throw WalletStateConflictException::forCode('wallet-tender-mismatch', 'wallet::app.wallet-tender-mismatch');
                }
                if ($hold->status === WalletHoldStatus::EXPIRED || $hold->expires_at->isPast()) {
                    throw WalletStateConflictException::forCode('wallet-hold-expired', 'wallet::app.wallet-hold-expired');
                }
                if ($hold->status !== WalletHoldStatus::ACTIVE || $payment->status !== OrderWalletPaymentStatus::RESERVED) {
                    throw WalletStateConflictException::forCode('wallet-hold-terminal', 'wallet::app.wallet-hold-terminal');
                }

                if ($account->compliance_frozen_at !== null) {
                    throw WalletStateConflictException::forCode('wallet-state-conflict', 'wallet::app.wallet-frozen');
                }

                // Remove only this reservation before debiting available funds in the same transaction.
                $this->bumpHeld($account, (string) $hold->amount, add: false);
                $debit = $this->ledger->debit(new DebitWalletData(
                    tenantId: $data->tenantId,
                    walletAccountId: $account->id,
                    currencyId: $data->currencyId,
                    amount: (string) $hold->amount,
                    entryType: WalletLedgerEntryType::CHECKOUT_DEBIT,
                    idempotencyKey: $data->idempotencyKey,
                    sourceEventKey: SourceEventKeyBuilder::holdCapture($data->tenantId, $data->orderId),
                    payloadHash: $capturePayloadHash,
                    sourceType: 'order',
                    sourceId: $data->orderId,
                    correlationId: $data->correlationId,
                    mayConsumeHeldBalance: true,
                ));

                // Transition hold → CAPTURED and reduce both posted and held projections.
                $this->holds->updateHold($hold, [
                    'status' => WalletHoldStatus::CAPTURED->value,
                    'captured_ledger_entry_id' => $debit->id,
                    'metadata' => [...($hold->metadata ?? []), 'held_after_capture' => Money::sub((string) $account->held_balance, (string) $hold->amount)],
                    'captured_at' => now(),
                ]);

                $this->payments->updatePayment($payment, [
                    'status' => OrderWalletPaymentStatus::CAPTURED->value,
                    'captured_amount' => (string) $hold->amount,
                    'capture_ledger_entry_id' => $debit->id,
                    'captured_at' => now(),
                ]);

                // Persist per-line/vendor allocations (deterministic largest-remainder).
                $allocations = $this->allocationService->allocate($payment, $data->items);

                DB::afterCommit(fn () => event(new WalletHoldCaptured($data->tenantId, (string) $hold->public_id, $hold->source_event_key, now(), [])));
                DB::afterCommit(fn () => event(new OrderWalletAllocationRecorded(
                    $data->tenantId,
                    $data->orderId,
                    (string) $payment->public_id,
                    (string) $hold->amount,
                    $allocations,
                )));

                $refreshed = $this->accounts->lockById($data->tenantId, $account->id);

                return new WalletCaptureResult(
                    paymentPublicId: (string) $payment->public_id,
                    capturedAmount: (string) $hold->amount,
                    ledgerEntryPublicId: (string) $debit->public_id,
                    postedBalance: (string) $refreshed->balance,
                    heldBalance: (string) $refreshed->held_balance,
                    allocations: $allocations,
                    shippingAllocatedAmount: (string) ($payment->shipping_allocated_amount ?? Money::zero()),
                );
            }, 3);
        } catch (WalletException $exception) {
            // An outer order transaction records recovery after rolling back its savepoint.
            if (DB::transactionLevel() === 0) {
                $this->recordFailedCapture($data->tenantId, $data->orderId, null, $data->currencyId, $exception->getErrorCode());
            }
            throw $exception;
        }
    }

    public function recordFailedCapture(int $tenantId, int $orderId, ?int $userId, int $currencyId, string $code): void
    {
        $payment = $this->payments->findForOrder($tenantId, $orderId);
        $accountId = $payment?->wallet_account_id;
        if ($accountId === null && $userId !== null) {
            $accountId = $this->accounts->findForUserCurrency($tenantId, $userId, $currencyId)?->id;
        }
        if ($accountId !== null) {
            $this->reconciliation->openRecoveryCase($tenantId, (int) $accountId, 'capture:'.$orderId, [
                'order_id' => $orderId,
                'error_code' => $code,
            ]);
        }
    }

    public function releaseOrder(WalletOrderReleaseData $data): void
    {
        DB::transaction(function () use ($data): void {
            if ($this->hasRetainedHandoff($data->tenantId, $data->orderId)) {
                return;
            }
            $payment = $this->payments->findForOrder($data->tenantId, $data->orderId);

            // If already captured, the order succeeded — release is a no-op/error.
            if ($payment !== null && $payment->status === OrderWalletPaymentStatus::CAPTURED) {
                return; // confirmation already happened; nothing to release.
            }

            $hold = $this->holds->findForOrder($data->tenantId, $data->orderId);
            if ($hold !== null && $hold->status === WalletHoldStatus::ACTIVE) {
                $this->releaseHold($hold, $data->reason);
            }

            $lockedPayment = $this->payments->findForOrder($data->tenantId, $data->orderId, lock: true);
            if ($lockedPayment !== null && $lockedPayment->status !== OrderWalletPaymentStatus::CAPTURED) {
                $this->payments->updatePayment($lockedPayment, [
                    'status' => OrderWalletPaymentStatus::RELEASED->value,
                    'released_at' => now(),
                ]);
            }
        }, 3);
    }

    public function canFundOrder(int $tenantId, int $userId, int $orderId, int $currencyId, string $amount, bool $lock = false): bool
    {
        $account = $this->accounts->findForUserCurrency($tenantId, $userId, $currencyId, $lock);
        $payment = $this->payments->findForOrder($tenantId, $orderId, $lock);
        if ($account === null || $payment === null || (int) $payment->user_id !== $userId
            || (int) $payment->wallet_account_id !== (int) $account->id || (int) $payment->currency_id !== $currencyId
            || Money::ne((string) $payment->wallet_amount, $amount)) {
            return false;
        }
        $hold = $lock ? $this->holds->lockById($tenantId, (int) $payment->wallet_hold_id) : $payment->walletHold;
        if ($hold === null || (int) $hold->order_id !== $orderId || (int) $hold->tenant_id !== $tenantId
            || (int) $hold->currency_id !== $currencyId || (int) $hold->wallet_account_id !== (int) $account->id
            || Money::ne((string) $hold->amount, $amount)) {
            return false;
        }
        if ($payment->status === OrderWalletPaymentStatus::CAPTURED) {
            return $this->capturedReceiptMatches($payment, $hold, $lock);
        }

        return $payment->status === OrderWalletPaymentStatus::RESERVED && $hold->status === WalletHoldStatus::ACTIVE
            && $hold->expires_at->isFuture() && $account->compliance_frozen_at === null && ! $account->status->isTerminal()
            && Money::gte((string) $account->held_balance, $amount);
    }

    private function capturedReceiptMatches(OrderWalletPayment $payment, WalletHold $hold, bool $lock): bool
    {
        $entry = $payment->captureLedgerEntry;
        $tenant = (int) $payment->tenant_id;
        $order = (int) $payment->order_id;

        return $hold->status === WalletHoldStatus::CAPTURED && $entry !== null
            && (int) $hold->captured_ledger_entry_id === (int) $entry->id && (int) $entry->tenant_id === $tenant
            && (int) $entry->wallet_account_id === (int) $payment->wallet_account_id
            && (int) $entry->currency_id === (int) $payment->currency_id && $entry->entry_type === WalletLedgerEntryType::CHECKOUT_DEBIT
            && $entry->source_type === 'order' && (int) $entry->source_id === $order
            && $entry->source_event_key === SourceEventKeyBuilder::holdCapture($tenant, $order)
            && Money::eq((string) $entry->amount, (string) $payment->captured_amount)
            && Money::eq((string) $payment->captured_amount, (string) $payment->wallet_amount)
            && $this->entries->findCompensationFor($tenant, (int) $entry->id, $lock) === null;
    }

    public function assertExpectedCartHold(int $tenantId, int $userId, int $currencyId, int $cartId, ?string $holdPublicId): void
    {
        $account = $this->accounts->findForUserCurrency($tenantId, $userId, $currencyId, lock: true);
        $hold = $this->holds->findActiveForCart($tenantId, $cartId, lock: true);
        if ($hold?->public_id !== $holdPublicId || ($hold !== null && ((int) $hold->wallet_account_id !== (int) $account?->id
            || $hold->expires_at->isPast()))) {
            throw WalletStateConflictException::forCode('wallet-policy-stale', 'wallet::app.wallet-policy-stale');
        }
    }

    public function activeAdjustmentForCart(int $tenantId, int $cartId, ?int $userId = null, ?int $currencyId = null): string
    {
        $lock = DB::transactionLevel() > 0 && $userId !== null && $currencyId !== null;
        if ($lock) {
            $this->accounts->findForUserCurrency($tenantId, $userId, $currencyId, lock: true);
        }
        $hold = $this->holds->findActiveForCart($tenantId, $cartId, $lock);

        return $hold !== null ? (string) $hold->amount : Money::zero();
    }

    /**
     * User-facing cart preview adapter. Resolves the active cart's payable
     * remainder (after Loyalty/GiftCard) via the Cart module's contract and
     * delegates to the side-effect-free preview().
     */
    public function previewForUser(int $tenantId, int $userId, array $input): WalletPreviewResult
    {
        [$cartId, $currencyId, $remainder, $revision] = $this->resolveCartContext($tenantId, $userId, $input);

        return $this->preview(new WalletPreviewData(
            tenantId: $tenantId,
            userId: $userId,
            currencyId: $currencyId,
            eligibleRemainder: $remainder,
            requestedAmount: $input['requested_amount'] ?? null,
            useMaximum: (int) ($input['use_maximum'] ?? 0) === 1,
            cartId: $cartId,
            quoteRevision: $revision,
        ));
    }

    public function applyForUser(int $tenantId, int $userId, string $idempotencyKey, array $input): WalletReservationResult
    {
        $result = $this->cartCommand($tenantId, $userId, $idempotencyKey, ['apply', $input], function () use ($tenantId, $userId, $idempotencyKey, $input): array {
            [$cartId, $currencyId, $remainder, $revision] = $this->resolveCartContext($tenantId, $userId, $input);

            $policyChecksum = (string) ($input['policy_checksum'] ?? '');
            // Historical cart reservations used the raw header as a tenant-wide key.
            $legacy = $this->holds->findCustomerReservation($tenantId, $userId, $idempotencyKey);
            $reservationKey = $legacy !== null ? $idempotencyKey : 'customer:'.$userId.':'.hash('sha256', $idempotencyKey);

            $result = $this->reserve(new WalletReservationData(
                tenantId: $tenantId,
                userId: $userId,
                currencyId: $currencyId,
                eligibleRemainder: $remainder,
                requestedAmount: $input['requested_amount'] ?? null,
                useMaximum: (int) ($input['use_maximum'] ?? 0) === 1,
                idempotencyKey: $reservationKey,
                policyChecksum: $policyChecksum,
                payloadHash: SourceEventKeyBuilder::payloadHash(
                    "reserve|{$tenantId}|{$userId}|{$cartId}|{$currencyId}|{$remainder}|".
                    ($input['requested_amount'] ?? '').'|'.((int) ($input['use_maximum'] ?? 0))."|{$policyChecksum}"
                ),
                cartId: $cartId,
                correlationId: $idempotencyKey,
                quoteRevision: $revision,
                shippingMethodId: isset($input['shipping_method_id']) ? (int) $input['shipping_method_id'] : null,
            ));

            return get_object_vars($result);
        });

        return new WalletReservationResult(...$result);
    }

    public function removeForUser(int $tenantId, int $userId, string $idempotencyKey, ?string $holdPublicId = null): array
    {
        return $this->cartCommand($tenantId, $userId, $idempotencyKey, ['remove', $holdPublicId], function () use ($tenantId, $userId, $holdPublicId): array {
            $cartId = $this->cart->lockActiveCartId($tenantId, $userId);
            $this->releaseCartGeneration($tenantId, $userId, $cartId, $holdPublicId);

            return ['released' => true];
        });
    }

    private function releaseCartGeneration(int $tenantId, int $userId, ?int $cartId, ?string $target): void
    {
        if ($cartId === null) {
            return;
        }
        $hold = $this->holds->findActiveForCart($tenantId, $cartId);
        if ($hold === null) {
            return;
        }
        $account = $this->accounts->lockById($tenantId, (int) $hold->wallet_account_id);
        if ($account === null || (int) $account->user_id !== $userId) {
            throw new WalletNotFoundException;
        }
        $active = $this->holds->findActiveForCart($tenantId, $cartId, lock: true);
        if ($active === null || (int) $active->wallet_account_id !== (int) $account->id
            || $active->public_id !== $hold->public_id || ($target !== null && $active->public_id !== $target)) {
            throw WalletStateConflictException::forCode('wallet-policy-stale', 'wallet::app.wallet-policy-stale');
        }
        $this->releaseHold($active, 'customer-removed');
    }

    /** One durable customer command receipt, including a remove that found no hold. */
    private function cartCommand(int $tenantId, int $userId, string $key, array $payload, callable $execute): array
    {
        $fingerprint = hash('sha256', json_encode(Arr::sortRecursive($payload), JSON_THROW_ON_ERROR));

        return DB::transaction(function () use ($tenantId, $userId, $key, $fingerprint, $execute): array {
            $receipt = $this->commands->lockForCustomer($tenantId, $userId, $key);
            if ($receipt !== null) {
                if (! hash_equals($receipt->payload_hash, $fingerprint)) {
                    throw new WalletIdempotencyConflictException;
                }

                return $receipt->response;
            }

            $result = $execute();
            $this->commands->record($tenantId, $userId, $key, $fingerprint, $result);

            return $result;
        }, 3);
    }

    /**
     * Resolve the active cart id, currency, and payable remainder for a user.
     *
     * Cart is a hard dependency of the Wallet checkout surface (spec
     * "Dependencies: Requires ... Cart"): the customer-facing preview/apply
     * endpoints have no meaning without an authoritative payable remainder, so
     * an unbound Cart contract is a configuration error and must surface rather
     * than silently degrade to a zero remainder.
     *
     * @return array{0: int, 1: int, 2: string, 3: ?string}
     */
    private function resolveCartContext(int $tenantId, int $userId, array $input): array
    {
        // Cart owns the tenant/user-scoped payable calculation; request totals are ignored.
        $context = $this->cart->activePayableContext($tenantId, $userId, $input);
        $revision = $context['quote_revision'] ?? null;
        if (isset($input['quote_revision']) && $input['quote_revision'] !== $revision) {
            throw WalletStateConflictException::forCode('wallet-policy-stale', 'wallet::app.wallet-policy-stale');
        }
        $currencyId = (int) $context['currency_id'];

        if (isset($input['currency_id']) && (int) $input['currency_id'] !== $currencyId) {
            throw WalletStateConflictException::forCode('wallet-currency-mismatch', 'wallet::app.wallet-currency-mismatch');
        }

        return [(int) $context['cart_id'], $currencyId, (string) $context['payable_remainder'], $revision];
    }

    /**
     * Expire a hold past its TTL (called by the expiry job). Idempotent and
     * terminal-race-safe: a hold already captured/released is a no-op.
     */
    public function expireHold(WalletHold $hold): void
    {
        DB::transaction(function () use ($hold): void {
            $hold = $this->holds->findByPublicId((int) $hold->tenant_id, (string) $hold->public_id);
            if ($hold === null) {
                return;
            }
            if ($hold->expires_at === null || $hold->expires_at->isFuture()) {
                return;
            }
            $retained = $hold->order_id !== null && $this->hasRetainedHandoff((int) $hold->tenant_id, (int) $hold->order_id);

            $account = $this->accounts->lockById((int) $hold->tenant_id, (int) $hold->wallet_account_id);
            $locked = $this->holds->lockById((int) $hold->tenant_id, $hold->id);
            if ($locked === null || $locked->status !== WalletHoldStatus::ACTIVE) {
                return;
            }
            if ($locked->order_id !== $hold->order_id) {
                throw WalletStateConflictException::forCode('wallet-state-conflict', 'wallet::app.wallet-recovery-required');
            }

            if ($account === null) {
                return;
            }

            if ($retained) {
                if (! isset($locked->metadata['retained_after_expiry_at'])) {
                    $this->holds->updateHold($locked, ['metadata' => [...($locked->metadata ?? []), 'retained_after_expiry_at' => now()->toIso8601String()]]);
                    $this->reconciliation->openRecoveryCase((int) $locked->tenant_id, (int) $account->id, 'retained:'.$locked->id, [
                        'hold_public_id' => $locked->public_id,
                        'order_id' => (int) $locked->order_id,
                        'error_code' => 'wallet-retained-after-handoff',
                    ]);
                }

                return;
            }

            $this->holds->updateHold($locked, [
                'status' => WalletHoldStatus::EXPIRED->value,
                'expired_at' => now(),
            ]);

            $this->bumpHeld($account, (string) $locked->amount, add: false);

            if ($locked->order_id !== null) {
                $payment = $this->payments->findForOrder((int) $hold->tenant_id, (int) $locked->order_id, lock: true);
                if ($payment !== null && (int) $payment->wallet_hold_id === (int) $locked->id
                    && $payment->status === OrderWalletPaymentStatus::RESERVED) {
                    $this->payments->updatePayment($payment, ['status' => OrderWalletPaymentStatus::RELEASED->value, 'released_at' => now()]);
                }
            }

            DB::afterCommit(fn () => event(new WalletHoldExpired((int) $hold->tenant_id, (string) $locked->public_id, $locked->source_event_key, now(), [])));
        }, 3);
    }

    /**
     * Release an active hold (internal helper). Reduces held projection only —
     * no ledger entry is created (release/expiry never credit the ledger).
     */
    private function releaseHold(WalletHold $hold, string $reason): void
    {
        if ($hold->order_id !== null && $this->hasRetainedHandoff((int) $hold->tenant_id, (int) $hold->order_id)) {
            return;
        }
        $account = $this->accounts->lockById((int) $hold->tenant_id, (int) $hold->wallet_account_id);
        $locked = $this->holds->lockById((int) $hold->tenant_id, $hold->id);
        if ($locked === null || $locked->status !== WalletHoldStatus::ACTIVE) {
            return;
        }
        if ($locked->order_id !== $hold->order_id) {
            throw WalletStateConflictException::forCode('wallet-state-conflict', 'wallet::app.wallet-recovery-required');
        }

        $this->holds->updateHold($locked, [
            'status' => WalletHoldStatus::RELEASED->value,
            'released_at' => now(),
            'release_reason' => $reason,
        ]);

        if ($account !== null) {
            $this->bumpHeld($account, (string) $locked->amount, add: false);
        }

        DB::afterCommit(fn () => event(new WalletHoldReleased((int) $hold->tenant_id, (string) $locked->public_id, $locked->source_event_key, now(), [])));
    }

    /**
     * Atomically bump (or reduce) the held_balance projection by an amount.
     */
    private function hasRetainedHandoff(int $tenantId, int $orderId): bool
    {
        // Store -> order locks must precede wallet account / hold locks.
        app(OrderFulfillmentRepositoryInterface::class)->lockOrder($tenantId, $orderId);

        return app(PhysicalHandoffReadInterface::class)->hasForOrder($tenantId, $orderId);
    }

    private function bumpHeld(WalletAccount $account, string $amount, bool $add): void
    {
        $newHeld = $add
            ? Money::add((string) $account->held_balance, $amount)
            : Money::sub((string) $account->held_balance, $amount);

        if (Money::lt($newHeld, Money::zero())) {
            throw WalletStateConflictException::forCode('wallet-held-projection-mismatch', 'wallet::app.wallet-recovery-required');
        }
        if ($add && Money::gt($newHeld, (string) $account->balance)) {
            throw WalletStateConflictException::forCode('wallet-insufficient-available-balance', 'wallet::app.wallet-insufficient-available-balance');
        }

        $this->accounts->projectHeldBalance($account, $newHeld);
    }

    private function reservationResult(WalletHold $hold, ?string $externalRemainder = null): WalletReservationResult
    {
        $account = $this->accounts->lockById((int) $hold->tenant_id, (int) $hold->wallet_account_id);

        return new WalletReservationResult(
            holdPublicId: (string) $hold->public_id,
            walletAmount: (string) $hold->amount,
            externalRemainder: $externalRemainder ?? Money::zero(),
            postedBalance: $account ? (string) $account->balance : Money::zero(),
            heldBalance: $account ? (string) $account->held_balance : Money::zero(),
            availableBalance: $account ? (string) $account->available_balance : Money::zero(),
            expiresAt: $hold->expires_at?->toIso8601String(),
        );
    }

    /** Rebuild the original v1 producer hash for orders captured before shipping had a separate allocation. */
    private function matchesLegacyOrderCapture(Order $order, OrderWalletPayment $payment, WalletCaptureData $data, string $storedHash): bool
    {
        if (! $data->fromPurchasedOrder || (int) ($payment->wallet_allocation_version ?? 1) !== 1
            || $data->idempotencyKey !== 'order-confirmed:'.$data->orderId
            || Money::ne((string) $order->wallet_total, (string) $payment->wallet_amount)) {
            return false;
        }
        $items = $this->payments->legacyOrderItems($order)->map(static fn ($item): array => [
            'order_item_id' => (int) $item->id,
            'vendor_id' => $item->vendor_id === null ? null : (int) $item->vendor_id,
            'line_amount' => (string) $item->line_total,
            'quantity' => max(1, (int) $item->quantity),
        ])->all();
        $basis = array_reduce($items, fn (string $sum, array $item): string => Money::add($sum, $item['line_amount']), Money::zero());
        if ($items !== [] && Money::lt($basis, (string) $order->wallet_total)) {
            $last = array_key_last($items);
            $items[$last]['line_amount'] = Money::add($items[$last]['line_amount'], Money::sub((string) $order->wallet_total, $basis));
        }
        $historicalHash = SourceEventKeyBuilder::payloadHash(
            "capture|{$data->tenantId}|{$data->orderId}|{$data->currencyId}|".json_encode($items, JSON_THROW_ON_ERROR),
        );

        return hash_equals($storedHash, $historicalHash);
    }

    private function captureResultFromExisting(OrderWalletPayment $payment): WalletCaptureResult
    {
        $account = $this->accounts->lockById((int) $payment->tenant_id, (int) $payment->wallet_account_id);
        $allocations = $this->payments->orderedAllocations($payment)->map(static fn ($allocation): array => [
            'order_item_id' => (int) $allocation->order_item_id,
            'vendor_id' => $allocation->vendor_id !== null ? (int) $allocation->vendor_id : null,
            'allocated_amount' => (string) $allocation->allocated_amount,
            'allocation_rank' => (int) $allocation->allocation_rank,
        ])->all();

        return new WalletCaptureResult(
            paymentPublicId: (string) $payment->public_id,
            capturedAmount: (string) $payment->captured_amount,
            ledgerEntryPublicId: $payment->captureLedgerEntry ? (string) $payment->captureLedgerEntry->public_id : '',
            postedBalance: (string) $payment->captureLedgerEntry->balance_after,
            heldBalance: (string) ($payment->walletHold?->metadata['held_after_capture'] ?? $account?->held_balance ?? Money::zero()),
            allocations: $allocations,
            shippingAllocatedAmount: (string) ($payment->shipping_allocated_amount ?? Money::zero()),
        );
    }

    /**
     * Validate every split leg's tender equation and return the legs typed.
     *
     * @return list<WalletOrderTenderLeg>
     */
    private function assertSplitLegs(WalletAttachOrdersData $data): array
    {
        if ($data->legs === []) {
            throw new WalletInvalidAmountException;
        }

        $seen = [];
        $legs = [];
        foreach ($data->legs as $leg) {
            if (! $leg instanceof WalletOrderTenderLeg || isset($seen[$leg->orderId])) {
                throw new WalletInvalidAmountException;
            }
            $seen[$leg->orderId] = true;

            if (! Money::isValidAmount($leg->eligibleRemainder)
                || ! Money::isValidAmount($leg->walletAmount)
                || ! Money::isValidAmount($leg->externalAmount)
                || Money::gt($leg->walletAmount, $leg->eligibleRemainder)
                || ! Money::eq(Money::add($leg->walletAmount, $leg->externalAmount), $leg->eligibleRemainder)) {
                throw new WalletInvalidAmountException;
            }

            $legs[] = $leg;
        }

        return $legs;
    }

    /**
     * Replay protection for attachOrders(): with no ACTIVE cart hold left,
     * each positive leg must resolve to a matching child of the original
     * split and collectively cover its entire recorded set of children.
     *
     * @param  list<WalletOrderTenderLeg>  $legs
     */
    private function assertReplayedSplitMatches(WalletAttachOrdersData $data, array $legs): void
    {
        $childIds = [];
        $parent = null;
        foreach ($legs as $leg) {
            if (! Money::gt($leg->walletAmount, Money::zero())) {
                continue;
            }

            $payment = $this->payments->findForOrder($data->tenantId, $leg->orderId, lock: true);
            if ($payment === null) {
                throw WalletStateConflictException::forCode('wallet-tender-mismatch', 'wallet::app.wallet-tender-mismatch');
            }

            if ((int) $payment->user_id !== $data->userId || (int) $payment->currency_id !== $data->currencyId
                || Money::ne((string) $payment->wallet_amount, $leg->walletAmount)
                || Money::ne((string) $payment->eligible_remainder, $leg->eligibleRemainder)
                || Money::ne((string) $payment->external_amount, $leg->externalAmount)) {
                throw new WalletIdempotencyConflictException;
            }
            $child = $this->attachedHoldReceipt($payment, $data->cartId);
            $parentId = (int) ($child->metadata['parent_hold_id'] ?? 0);
            $parent = $parentId > 0 ? $this->holds->lockById($data->tenantId, $parentId) : null;
            $childIds[] = (int) $payment->wallet_hold_id;
            $expected = $parent !== null ? $this->splitLegHash($data, $parent, $leg) : null;

            if ($expected === null || (int) $parent->cart_id !== $data->cartId
                || ($parent->metadata['split_idempotency_key'] ?? null) !== $data->idempotencyKey
                || (isset($parent->metadata['split_payload_hash']) && ! hash_equals($parent->metadata['split_payload_hash'], $data->payloadHash))
                || ! hash_equals((string) $payment->payload_hash, $expected)) {
                throw new WalletIdempotencyConflictException;
            }
        }
        $expectedChildren = array_map('intval', $parent?->metadata['split_into'] ?? []);
        sort($expectedChildren);
        sort($childIds);
        if ($expectedChildren !== $childIds) {
            throw new WalletIdempotencyConflictException;
        }
    }

    private function attachedHoldReceipt(OrderWalletPayment $payment, ?int $cartId): WalletHold
    {
        $hold = $this->holds->lockById((int) $payment->tenant_id, (int) $payment->wallet_hold_id);
        if ($hold === null || (int) $hold->order_id !== (int) $payment->order_id
            || (int) $hold->cart_id !== (int) $cartId || (int) $hold->wallet_account_id !== (int) $payment->wallet_account_id
            || (int) $hold->currency_id !== (int) $payment->currency_id || Money::ne((string) $hold->amount, (string) $payment->wallet_amount)) {
            throw WalletStateConflictException::forCode('wallet-tender-mismatch', 'wallet::app.wallet-tender-mismatch');
        }
        if ($payment->status === OrderWalletPaymentStatus::RESERVED && $hold->status === WalletHoldStatus::ACTIVE) {
            if ($hold->expires_at->isPast()) {
                throw WalletStateConflictException::forCode('wallet-hold-expired', 'wallet::app.wallet-hold-expired');
            }

            return $hold;
        }
        if ($payment->status === OrderWalletPaymentStatus::CAPTURED && $hold->status === WalletHoldStatus::CAPTURED
            && $payment->capture_ledger_entry_id !== null && (int) $payment->capture_ledger_entry_id === (int) $hold->captured_ledger_entry_id) {
            return $hold;
        }

        throw WalletStateConflictException::forCode('wallet-hold-terminal', 'wallet::app.wallet-hold-terminal');
    }

    private function splitLegHash(WalletAttachOrdersData $data, WalletHold $parent, WalletOrderTenderLeg $leg): string
    {
        return SourceEventKeyBuilder::payloadHash(
            "split|{$data->tenantId}|{$data->userId}|{$parent->id}|{$leg->orderId}|{$data->currencyId}|{$leg->eligibleRemainder}|{$leg->walletAmount}|{$leg->externalAmount}"
        );
    }

    private function assertSamePayload(WalletHold $existing, string $payloadHash): void
    {
        if ($existing->payload_hash !== $payloadHash) {
            throw new WalletIdempotencyConflictException;
        }
    }

    private function assertPreviewAmounts(string $eligibleRemainder, ?string $requestedAmount): void
    {
        if (! Money::isValidAmount($eligibleRemainder)
            || ($requestedAmount !== null && ! Money::isValidPositiveAmount($requestedAmount))) {
            throw new WalletInvalidAmountException;
        }
    }

    private function assertAttachPolicy(WalletHold $hold, WalletAttachOrderData|WalletAttachOrdersData $data, string $payable): void
    {
        $expectedRevision = $hold->metadata['quote_revision'] ?? null;
        $methodId = $hold->metadata['shipping_method_id'] ?? null;
        $revision = $methodId === null ? $data->baseQuoteRevision : $data->quoteRevision;
        [, $cap] = $this->spendLimit((int) $hold->tenant_id, $payable);
        if (($expectedRevision !== null && $revision !== $expectedRevision)
            || ($methodId !== null && ((int) $methodId !== $data->shippingMethodId || Money::ne((string) $hold->metadata['eligible_remainder'], $payable)))
            || Money::gt((string) $hold->amount, $cap)) {
            throw WalletStateConflictException::forCode('wallet-policy-stale', 'wallet::app.wallet-policy-stale');
        }
    }

    private function spendLimit(int $tenantId, string $remainder): array
    {
        $percent = app(TenantSettingServiceInterface::class)->walletSpendLimitPercent($tenantId, DB::transactionLevel() > 0);

        return [$percent, bcdiv(bcmul($remainder, (string) $percent, 2), '100', 2)];
    }

    private function policyContext(WalletPreviewData|WalletReservationData $data, int $percent, ?WalletHold $active): string
    {
        // A released/expired generation must still invalidate previews made before it existed.
        $generation = $active;
        if ($generation === null && $data->cartId !== null) {
            $generation = $this->holds->latestCartGeneration($data->tenantId, $data->cartId, $data instanceof WalletReservationData);
        }

        return "|{$data->cartId}|{$data->quoteRevision}|{$percent}|".$generation?->public_id.'|'.$generation?->status->value;
    }

    private function availableForCart(WalletAccount $account, ?WalletHold $active): string
    {
        $available = (string) $account->available_balance;
        if ($active !== null && (int) $active->wallet_account_id === (int) $account->id) {
            return Money::add($available, (string) $active->amount);
        }

        return $available;
    }

    /** @return array{amount: string, public_id: string}|null */
    public function cartHoldSummary(int $tenantId, int $cartId): ?array
    {
        $hold = $this->holds->findActiveForCart($tenantId, $cartId);

        return $hold === null ? null : ['amount' => (string) $hold->amount, 'public_id' => $hold->public_id];
    }
}
