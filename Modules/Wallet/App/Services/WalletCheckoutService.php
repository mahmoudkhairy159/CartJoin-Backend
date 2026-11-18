<?php

declare(strict_types=1);

namespace Modules\Wallet\App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Cart\App\Contracts\CartContextInterface;
use Modules\Order\App\Contracts\OrderFulfillmentRepositoryInterface;
use Modules\Order\App\Contracts\PhysicalHandoffReadInterface;
use Modules\Wallet\App\Contracts\WalletCheckoutInterface;
use Modules\Wallet\App\Contracts\WalletLedgerServiceInterface;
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
use Modules\Wallet\App\Exceptions\WalletIdempotencyConflictException;
use Modules\Wallet\App\Exceptions\WalletInvalidAmountException;
use Modules\Wallet\App\Exceptions\WalletNotFoundException;
use Modules\Wallet\App\Exceptions\WalletStateConflictException;
use Modules\Wallet\App\Models\OrderWalletPayment;
use Modules\Wallet\App\Models\WalletAccount;
use Modules\Wallet\App\Models\WalletHold;
use Modules\Wallet\App\Repositories\OrderWalletPaymentRepository;
use Modules\Wallet\App\Repositories\WalletAccountRepository;
use Modules\Wallet\App\Repositories\WalletHoldRepository;
use Modules\Wallet\App\Support\Money;
use Modules\Wallet\App\Support\SourceEventKeyBuilder;

/**
 * Wallet checkout service (T065–T068).
 *
 * Implements side-effect-free preview, atomic reserve/replace, attach-order,
 * full capture, and idempotent release/expiry. Every value/hold mutation
 * locks the account then the hold in a fixed order.
 */
final class WalletCheckoutService implements WalletCheckoutInterface
{
    public function __construct(
        private readonly WalletAccountRepository $accounts,
        private readonly WalletHoldRepository $holds,
        private readonly OrderWalletPaymentRepository $payments,
        private readonly WalletLedgerServiceInterface $ledger,
        private readonly WalletOrderAllocationService $allocationService,
        private readonly WalletReconciliationService $reconciliation,
        private readonly CartContextInterface $cart,
    ) {}

    public function preview(WalletPreviewData $data): WalletPreviewResult
    {
        $this->assertPreviewAmounts($data->eligibleRemainder, $data->requestedAmount);

        // Side-effect-free: no hold or ledger mutation.
        $account = $this->accounts->findForUserCurrency($data->tenantId, $data->userId, $data->currencyId);
        $available = $account !== null && ! $account->status->blocksNewOutgoing()
            ? $this->availableForCart($account, $data->cartId)
            : Money::zero();

        $maximum = Money::min($available, $data->eligibleRemainder);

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
                default => 'insufficient_available_balance',
            };
        }

        $policyChecksum = SourceEventKeyBuilder::payloadHash(
            "preview|{$data->tenantId}|{$data->userId}|{$data->currencyId}|{$data->eligibleRemainder}|{$maximum}"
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
        );
    }

    public function reserve(WalletReservationData $data): WalletReservationResult
    {
        $this->assertPreviewAmounts($data->eligibleRemainder, $data->requestedAmount);

        return DB::transaction(function () use ($data): WalletReservationResult {
            // Idempotency: a replay returns the original hold if the payload matches.
            $sourceEventKey = SourceEventKeyBuilder::holdReserve($data->tenantId, $data->cartId ?? 0, $data->paymentAttemptKey ?? $data->idempotencyKey);
            $existing = $this->holds->findByIdempotencyKey($data->tenantId, $data->idempotencyKey)
                ?? $this->holds->findBySourceEventKey($data->tenantId, $sourceEventKey);
            if ($existing !== null) {
                $this->assertSamePayload($existing, $data->payloadHash);

                return $this->reservationResult(
                    $existing,
                    Money::sub($data->eligibleRemainder, (string) $existing->amount),
                );
            }

            $account = $this->accounts->findForUserCurrency($data->tenantId, $data->userId, $data->currencyId, lock: true);
            if ($account === null) {
                throw new WalletNotFoundException;
            }

            if ($account->status->blocksNewOutgoing()) {
                throw WalletStateConflictException::forCode('wallet-state-conflict', 'wallet::app.wallet-frozen');
            }

            $replaceableAvailable = $this->availableForCart($account, $data->cartId);
            $expectedPolicyChecksum = SourceEventKeyBuilder::payloadHash(
                "preview|{$data->tenantId}|{$data->userId}|{$data->currencyId}|{$data->eligibleRemainder}|".
                Money::min($replaceableAvailable, $data->eligibleRemainder)
            );
            if (! hash_equals($expectedPolicyChecksum, $data->policyChecksum)) {
                throw WalletStateConflictException::forCode('wallet-policy-stale', 'wallet::app.wallet-policy-stale');
            }

            // Replace any existing active hold for this cart before creating a new one.
            if ($data->cartId !== null) {
                $prior = $this->holds->findActiveForCart($data->tenantId, $data->cartId);
                if ($prior !== null) {
                    $this->releaseHold($prior, 'replaced');
                    $account->refresh();
                }
            }

            $maximum = Money::min((string) $account->available_balance, $data->eligibleRemainder);
            $walletAmount = $data->useMaximum
                ? $maximum
                : Money::min($data->requestedAmount ?? Money::zero(), $maximum);

            if (! Money::gt($walletAmount, Money::zero())) {
                throw WalletStateConflictException::forCode('wallet-insufficient-available-balance', 'wallet::app.wallet-insufficient-available-balance');
            }

            $externalRemainder = Money::sub($data->eligibleRemainder, $walletAmount);

            $ttl = (int) config('wallet.hold_ttl_minutes', 30);

            $hold = WalletHold::query()->create([
                'public_id' => (string) Str::uuid(),
                'tenant_id' => $data->tenantId,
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
                'correlation_id' => $data->correlationId,
            ]);

            $this->bumpHeld($account, $walletAmount, add: true);

            DB::afterCommit(fn () => event(new WalletHoldCreated($data->tenantId, (string) $hold->public_id, $hold->source_event_key, now(), [])));

            return $this->reservationResult($hold, $externalRemainder);
        }, 3);
    }

    public function release(WalletReleaseData $data): void
    {
        DB::transaction(function () use ($data): void {
            $hold = $data->cartId !== null
                ? $this->holds->findActiveForCart($data->tenantId, $data->cartId)
                : null;

            if ($hold !== null) {
                $this->releaseHold($hold, 'customer-removed');
            }
        }, 3);
    }

    public function attachOrder(WalletAttachOrderData $data): void
    {
        $this->assertPreviewAmounts($data->eligibleRemainder, $data->walletAmount);

        // Tender invariant (data model §5): both legs are non-negative and sum
        // to the eligible remainder. A Wallet leg larger than the remainder
        // would otherwise persist a negative external_amount and let the order
        // claim more Wallet tender than it is payable for.
        if (! Money::isValidAmount($data->externalAmount)
            || Money::gt($data->walletAmount, $data->eligibleRemainder)
            || ! Money::eq(Money::add($data->walletAmount, $data->externalAmount), $data->eligibleRemainder)) {
            throw new WalletInvalidAmountException;
        }

        DB::transaction(function () use ($data): void {
            $existing = $this->payments->findByIdempotencyKey($data->tenantId, $data->idempotencyKey)
                ?? $this->payments->findBySourceEventKey($data->tenantId, $data->sourceEventKey);
            if ($existing !== null) {
                if (! hash_equals((string) $existing->payload_hash, $data->payloadHash)) {
                    throw new WalletIdempotencyConflictException;
                }

                return; // idempotent attach
            }

            // Resolve the active hold for this cart/order.
            $hold = $data->cartId !== null
                ? $this->holds->findActiveForCart($data->tenantId, $data->cartId)
                : null;

            if ($hold === null) {
                // No hold to attach; Wallet tender not applied — record nothing.
                return;
            }

            $account = $this->accounts->lockById($data->tenantId, (int) $hold->wallet_account_id);
            $hold = $this->holds->lockById($data->tenantId, $hold->id);
            if ($hold === null || $hold->status !== WalletHoldStatus::ACTIVE) {
                throw WalletStateConflictException::forCode('wallet-hold-terminal', 'wallet::app.wallet-hold-terminal');
            }

            if ($hold->expires_at->isPast()) {
                throw WalletStateConflictException::forCode('wallet-hold-expired', 'wallet::app.wallet-hold-expired');
            }
            if ((int) $hold->currency_id !== $data->currencyId
                || Money::ne((string) $hold->amount, $data->walletAmount)) {
                throw WalletStateConflictException::forCode('wallet-tender-mismatch', 'wallet::app.wallet-tender-mismatch');
            }

            if ($account === null || (int) $account->user_id !== $data->userId) {
                throw new WalletNotFoundException;
            }

            $hold->update(['order_id' => $data->orderId, 'payment_attempt_key' => $data->paymentAttemptKey ?? $hold->payment_attempt_key]);

            OrderWalletPayment::query()->create([
                'public_id' => (string) Str::uuid(),
                'tenant_id' => $data->tenantId,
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
            $hold = $this->holds->findActiveForCart($data->tenantId, $data->cartId);

            if ($hold === null) {
                // Either there was never a hold (no Wallet tender — record
                // nothing, mirroring attachOrder), or this is a replay after
                // a successful split: the parent is no longer ACTIVE and the
                // children exist under their deterministic keys.
                $this->assertReplayedSplitMatches($data, $legs);

                return;
            }

            $account = $this->accounts->lockById($data->tenantId, (int) $hold->wallet_account_id);
            $hold = $this->holds->lockById($data->tenantId, $hold->id);
            if ($hold === null || $hold->status !== WalletHoldStatus::ACTIVE) {
                throw WalletStateConflictException::forCode('wallet-hold-terminal', 'wallet::app.wallet-hold-terminal');
            }
            if ($hold->expires_at->isPast()) {
                throw WalletStateConflictException::forCode('wallet-hold-expired', 'wallet::app.wallet-hold-expired');
            }
            if ((int) $hold->currency_id !== $data->currencyId || Money::ne((string) $hold->amount, $legTotal)) {
                // The legs were computed from the orders' payable remainders;
                // a hold that no longer matches them is stale (e.g. a gift
                // card was applied after Wallet was reserved). Same honest
                // conflict attachOrder raises for one order.
                throw WalletStateConflictException::forCode('wallet-tender-mismatch', 'wallet::app.wallet-tender-mismatch');
            }
            if ($account === null || (int) $account->user_id !== $data->userId) {
                throw new WalletNotFoundException;
            }

            $childIds = [];
            $created = [];

            foreach ($legs as $leg) {
                if (! Money::gt($leg->walletAmount, Money::zero())) {
                    continue; // this order carries no Wallet tender
                }

                $childKey = SourceEventKeyBuilder::holdSplit($data->tenantId, (int) $hold->id, $leg->orderId);
                $legHash = $this->splitLegHash($data, $hold, $leg);

                $child = WalletHold::query()->create([
                    'public_id' => (string) Str::uuid(),
                    'tenant_id' => $data->tenantId,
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

                OrderWalletPayment::query()->create([
                    'public_id' => (string) Str::uuid(),
                    'tenant_id' => $data->tenantId,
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
            $hold->update([
                'status' => WalletHoldStatus::SPLIT->value,
                'metadata' => array_merge((array) ($hold->metadata ?? []), [
                    'split_into' => $childIds,
                    'split_at' => now()->toIso8601String(),
                    'split_idempotency_key' => $data->idempotencyKey,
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
                app(OrderFulfillmentRepositoryInterface::class)->lockOrder($data->tenantId, $data->orderId);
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

                if ($payment->status === OrderWalletPaymentStatus::CAPTURED) {
                    if ($payment->captureLedgerEntry === null
                        || ! hash_equals((string) $payment->captureLedgerEntry->idempotency_key, $data->idempotencyKey)
                        || ! hash_equals((string) $payment->captureLedgerEntry->payload_hash, $capturePayloadHash)) {
                        throw new WalletIdempotencyConflictException;
                    }

                    return $this->captureResultFromExisting($payment);
                }

                if ($hold->status === WalletHoldStatus::EXPIRED || $hold->expires_at->isPast()) {
                    throw WalletStateConflictException::forCode('wallet-hold-expired', 'wallet::app.wallet-hold-expired');
                }
                if ($hold->status !== WalletHoldStatus::ACTIVE) {
                    throw WalletStateConflictException::forCode('wallet-hold-terminal', 'wallet::app.wallet-hold-terminal');
                }

                // Post the checkout debit through the sole ledger writer.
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
                $hold->update([
                    'status' => WalletHoldStatus::CAPTURED->value,
                    'captured_ledger_entry_id' => $debit->id,
                    'captured_at' => now(),
                ]);

                // The ledger already reduced posted balance; reduce held by the same amount.
                $this->bumpHeld($account, (string) $hold->amount, add: false);

                $payment->update([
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
                );
            }, 3);
        } catch (WalletStateConflictException|WalletIdempotencyConflictException $exception) {
            // Any capture-time conflict — not only three previously selected
            // state-conflict codes, and not only WalletStateConflictException
            // — can strand a paid order with an uncaptured Wallet tender
            // (BUG-002). Every conflict opens a durable, deduplicated
            // recovery case so the failure is never reduced to a log line
            // the caller (the Payment listener) can silently swallow.
            $payment = $this->payments->findForOrder($data->tenantId, $data->orderId);
            if ($payment !== null) {
                $this->reconciliation->openRecoveryCase(
                    $data->tenantId,
                    (int) $payment->wallet_account_id,
                    'capture:'.$data->orderId,
                    [
                        'order_id' => $data->orderId,
                        'error_code' => $exception instanceof WalletStateConflictException
                            ? $exception->getErrorCode()
                            : 'wallet-idempotency-conflict',
                    ],
                );
            }

            throw $exception;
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
                $lockedPayment->update([
                    'status' => OrderWalletPaymentStatus::RELEASED->value,
                    'released_at' => now(),
                ]);
            }
        }, 3);
    }

    public function activeAdjustmentForCart(int $tenantId, int $cartId): string
    {
        $hold = $this->holds->findActiveForCart($tenantId, $cartId);

        return $hold !== null ? (string) $hold->amount : Money::zero();
    }

    /**
     * User-facing cart preview adapter. Resolves the active cart's payable
     * remainder (after Loyalty/GiftCard) via the Cart module's contract and
     * delegates to the side-effect-free preview().
     */
    public function previewForUser(int $tenantId, int $userId, array $input): WalletPreviewResult
    {
        [$cartId, $currencyId, $remainder] = $this->resolveCartContext($tenantId, $userId, $input);

        return $this->preview(new WalletPreviewData(
            tenantId: $tenantId,
            userId: $userId,
            currencyId: $currencyId,
            eligibleRemainder: $remainder,
            requestedAmount: $input['requested_amount'] ?? null,
            useMaximum: (int) ($input['use_maximum'] ?? 0) === 1,
            cartId: $cartId,
        ));
    }

    public function applyForUser(int $tenantId, int $userId, string $idempotencyKey, array $input): WalletReservationResult
    {
        [$cartId, $currencyId, $remainder] = $this->resolveCartContext($tenantId, $userId, $input);

        $policyChecksum = (string) ($input['policy_checksum'] ?? '');

        return $this->reserve(new WalletReservationData(
            tenantId: $tenantId,
            userId: $userId,
            currencyId: $currencyId,
            eligibleRemainder: $remainder,
            requestedAmount: $input['requested_amount'] ?? null,
            useMaximum: (int) ($input['use_maximum'] ?? 0) === 1,
            idempotencyKey: $idempotencyKey,
            policyChecksum: $policyChecksum,
            payloadHash: SourceEventKeyBuilder::payloadHash(
                "reserve|{$tenantId}|{$userId}|{$cartId}|{$currencyId}|{$remainder}|".
                ($input['requested_amount'] ?? '').'|'.((int) ($input['use_maximum'] ?? 0))."|{$policyChecksum}"
            ),
            cartId: $cartId,
            correlationId: $idempotencyKey,
        ));
    }

    public function removeForUser(int $tenantId, int $userId, string $idempotencyKey): array
    {
        [$cartId] = $this->resolveCartContext($tenantId, $userId, []);

        $this->release(new WalletReleaseData(
            tenantId: $tenantId,
            userId: $userId,
            idempotencyKey: $idempotencyKey,
            cartId: $cartId,
        ));

        return ['released' => true];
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
     * @return array{0: ?int, 1: int, 2: string}
     */
    private function resolveCartContext(int $tenantId, int $userId, array $input): array
    {
        // Cart owns the tenant/user-scoped payable calculation; request totals are ignored.
        $context = $this->cart->activePayableContext($tenantId, $userId);
        $currencyId = (int) $context['currency_id'];

        if (isset($input['currency_id']) && (int) $input['currency_id'] !== $currencyId) {
            throw WalletStateConflictException::forCode('wallet-currency-mismatch', 'wallet::app.wallet-currency-mismatch');
        }

        return [(int) $context['cart_id'], $currencyId, (string) $context['payable_remainder']];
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

            if ($account === null) {
                return;
            }

            $locked->update([
                'status' => WalletHoldStatus::EXPIRED->value,
                'expired_at' => now(),
            ]);

            $this->bumpHeld($account, (string) $locked->amount, add: false);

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

        $locked->update([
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

    private function bumpHeld($account, string $amount, bool $add): void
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

        WalletAccount::query()
            ->where('tenant_id', (int) $account->tenant_id)
            ->whereKey((int) $account->id)
            ->update([
                'held_balance' => $newHeld,
                'last_activity_at' => now(),
            ]);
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

    private function captureResultFromExisting(OrderWalletPayment $payment): WalletCaptureResult
    {
        $account = $this->accounts->lockById((int) $payment->tenant_id, (int) $payment->wallet_account_id);
        $allocations = $payment->allocations()->orderBy('allocation_rank')->get()->map(static fn ($allocation): array => [
            'order_item_id' => (int) $allocation->order_item_id,
            'vendor_id' => $allocation->vendor_id !== null ? (int) $allocation->vendor_id : null,
            'allocated_amount' => (string) $allocation->allocated_amount,
            'allocation_rank' => (int) $allocation->allocation_rank,
        ])->all();

        return new WalletCaptureResult(
            paymentPublicId: (string) $payment->public_id,
            capturedAmount: (string) $payment->captured_amount,
            ledgerEntryPublicId: $payment->captureLedgerEntry ? (string) $payment->captureLedgerEntry->public_id : '',
            postedBalance: $account !== null ? (string) $account->balance : Money::zero(),
            heldBalance: $account !== null ? (string) $account->held_balance : Money::zero(),
            allocations: $allocations,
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
     * either nothing was ever reserved (fine — attach nothing) or the split
     * already happened. In the latter case every positive leg must resolve
     * to an existing child under its deterministic key with an identical
     * payload; a differing payload is a conflict, not a re-split.
     *
     * @param  list<WalletOrderTenderLeg>  $legs
     */
    private function assertReplayedSplitMatches(WalletAttachOrdersData $data, array $legs): void
    {
        foreach ($legs as $leg) {
            if (! Money::gt($leg->walletAmount, Money::zero())) {
                continue;
            }

            $payment = $this->payments->findForOrder($data->tenantId, $leg->orderId);
            if ($payment === null) {
                // No tender recorded for this order and no hold to split —
                // consistent with "no Wallet applied"; nothing to verify.
                continue;
            }

            $parentId = (int) ($payment->walletHold?->metadata['parent_hold_id'] ?? 0);
            $parent = $parentId > 0 ? $this->holds->lockById($data->tenantId, $parentId) : null;
            $expected = $parent !== null ? $this->splitLegHash($data, $parent, $leg) : null;

            if ($expected === null || ! hash_equals((string) $payment->payload_hash, $expected)) {
                throw new WalletIdempotencyConflictException;
            }
        }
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

    private function availableForCart(WalletAccount $account, ?int $cartId): string
    {
        $available = (string) $account->available_balance;
        if ($cartId === null) {
            return $available;
        }

        $active = $this->holds->findActiveForCart((int) $account->tenant_id, $cartId);
        if ($active !== null && (int) $active->wallet_account_id === (int) $account->id) {
            return Money::add($available, (string) $active->amount);
        }

        return $available;
    }
}
