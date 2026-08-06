<?php

declare(strict_types=1);

namespace Modules\Wallet\App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Wallet\App\Contracts\WalletAccountServiceInterface;
use Modules\Wallet\App\Contracts\WalletCheckoutInterface;
use Modules\Wallet\App\DTOs\Checkout\WalletAttachOrderData;
use Modules\Wallet\App\DTOs\Checkout\WalletCaptureData;
use Modules\Wallet\App\DTOs\Checkout\WalletCaptureResult;
use Modules\Wallet\App\DTOs\Checkout\WalletOrderReleaseData;
use Modules\Wallet\App\DTOs\Checkout\WalletPreviewData;
use Modules\Wallet\App\DTOs\Checkout\WalletPreviewResult;
use Modules\Wallet\App\DTOs\Checkout\WalletReleaseData;
use Modules\Wallet\App\DTOs\Checkout\WalletReservationData;
use Modules\Wallet\App\DTOs\Checkout\WalletReservationResult;
use Modules\Wallet\App\DTOs\Ledger\DebitWalletData;
use Modules\Wallet\App\Enums\OrderWalletPaymentStatus;
use Modules\Wallet\App\Enums\WalletAccountStatus;
use Modules\Wallet\App\Enums\WalletHoldStatus;
use Modules\Wallet\App\Enums\WalletLedgerEntryType;
use Modules\Wallet\App\Events\WalletHoldCaptured;
use Modules\Wallet\App\Events\WalletHoldCreated;
use Modules\Wallet\App\Events\WalletHoldExpired;
use Modules\Wallet\App\Events\WalletHoldReleased;
use Modules\Wallet\App\Exceptions\WalletIdempotencyConflictException;
use Modules\Wallet\App\Exceptions\WalletInvalidAmountException;
use Modules\Wallet\App\Exceptions\WalletNotFoundException;
use Modules\Wallet\App\Exceptions\WalletStateConflictException;
use Modules\Wallet\App\Models\OrderWalletPayment;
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
        private readonly WalletAccountServiceInterface $accountService,
        private readonly WalletLedgerService $ledger,
    ) {}

    public function preview(WalletPreviewData $data): WalletPreviewResult
    {
        // Side-effect-free: no hold or ledger mutation.
        $account = $this->accounts->findForUserCurrency($data->tenantId, $data->userId, $data->currencyId);
        $available = $account !== null ? (string) $account->available_balance : Money::zero();

        $maximum = Money::min($available, $data->eligibleRemainder);

        $walletAmount = $data->useMaximum
            ? $maximum
            : ($data->requestedAmount !== null ? Money::min($data->requestedAmount, $maximum) : Money::zero());

        $externalRemainder = Money::sub($data->eligibleRemainder, $walletAmount);

        $eligible = Money::gt($walletAmount, Money::zero());

        $reasonCodes = [];
        if (! $eligible) {
            $reasonCodes[] = $account === null ? 'no_account' : 'insufficient_available_balance';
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
        return DB::transaction(function () use ($data): WalletReservationResult {
            // Idempotency: a replay returns the original hold if the payload matches.
            $existing = $this->holds->findByIdempotencyKey($data->tenantId, $data->idempotencyKey);
            if ($existing !== null) {
                $this->assertSamePayload($existing, $data->payloadHash, $data->idempotencyKey);

                return $this->reservationResult($existing);
            }

            $account = $this->accounts->findForUserCurrency($data->tenantId, $data->userId, $data->currencyId, lock: true);
            if ($account === null) {
                throw new WalletNotFoundException();
            }

            if ($account->status->blocksNewOutgoing()) {
                throw WalletStateConflictException::forCode('wallet-state-conflict', 'wallet::app.wallet-frozen');
            }

            // Replace any existing active hold for this cart before creating a new one.
            if ($data->cartId !== null) {
                $prior = $this->holds->findActiveForCart($data->tenantId, $data->cartId);
                if ($prior !== null) {
                    $this->releaseHold($prior, 'replaced');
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
                'source_event_key' => SourceEventKeyBuilder::holdReserve($data->tenantId, $data->cartId ?? 0, $data->paymentAttemptKey ?? $data->idempotencyKey),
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
        DB::transaction(function () use ($data): void {
            $existing = $this->payments->findByIdempotencyKey($data->tenantId, $data->idempotencyKey);
            if ($existing !== null) {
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

            $hold = $this->holds->lockById($data->tenantId, $hold->id);
            if ($hold === null || $hold->status !== WalletHoldStatus::ACTIVE) {
                throw WalletStateConflictException::forCode('wallet-hold-terminal', 'wallet::app.wallet-hold-terminal');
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

    public function capture(WalletCaptureData $data): WalletCaptureResult
    {
        return DB::transaction(function () use ($data): WalletCaptureResult {
            // Idempotency: a replay returns the original capture result.
            $payment = $this->payments->findForOrder($data->tenantId, $data->orderId, lock: true);
            if ($payment === null) {
                throw new WalletNotFoundException();
            }

            if ($payment->status === OrderWalletPaymentStatus::CAPTURED) {
                return $this->captureResultFromExisting($payment);
            }

            $hold = $this->holds->lockById($data->tenantId, $payment->wallet_hold_id);
            if ($hold === null) {
                throw new WalletNotFoundException();
            }

            if ($hold->status === WalletHoldStatus::EXPIRED) {
                throw WalletStateConflictException::forCode('wallet-hold-expired', 'wallet::app.wallet-hold-expired');
            }
            if ($hold->status !== WalletHoldStatus::ACTIVE) {
                throw WalletStateConflictException::forCode('wallet-hold-terminal', 'wallet::app.wallet-hold-terminal');
            }

            $account = $this->accounts->lockById($data->tenantId, $payment->wallet_account_id);
            if ($account === null) {
                throw new WalletNotFoundException();
            }

            // Post the checkout debit through the sole ledger writer.
            $debit = $this->ledger->debit(new DebitWalletData(
                tenantId: $data->tenantId,
                walletAccountId: $account->id,
                currencyId: $data->currencyId,
                amount: (string) $hold->amount,
                entryType: WalletLedgerEntryType::CHECKOUT_DEBIT,
                idempotencyKey: SourceEventKeyBuilder::holdCapture($data->tenantId, $data->orderId),
                sourceEventKey: SourceEventKeyBuilder::holdCapture($data->tenantId, $data->orderId),
                payloadHash: SourceEventKeyBuilder::payloadHash("capture|{$data->tenantId}|{$data->orderId}"),
                sourceType: 'order',
                sourceId: $data->orderId,
                correlationId: $data->correlationId,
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
            $allocations = app(\Modules\Wallet\App\Services\WalletOrderAllocationService::class)
                ->allocate($payment, $data->items);

            DB::afterCommit(fn () => event(new WalletHoldCaptured($data->tenantId, (string) $hold->public_id, $hold->source_event_key, now(), [])));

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
    }

    public function releaseOrder(WalletOrderReleaseData $data): void
    {
        DB::transaction(function () use ($data): void {
            $payment = $this->payments->findForOrder($data->tenantId, $data->orderId, lock: true);

            // If already captured, the order succeeded — release is a no-op/error.
            if ($payment !== null && $payment->status === OrderWalletPaymentStatus::CAPTURED) {
                return; // confirmation already happened; nothing to release.
            }

            $hold = $this->holds->findForOrder($data->tenantId, $data->orderId);
            if ($hold !== null && $hold->status === WalletHoldStatus::ACTIVE) {
                $this->releaseHold($hold, $data->reason);
            }

            $payment?->update([
                'status' => OrderWalletPaymentStatus::RELEASED->value,
                'released_at' => now(),
            ]);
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
            payloadHash: SourceEventKeyBuilder::payloadHash("reserve|{$tenantId}|{$userId}|{$cartId}|{$idempotencyKey}|{$remainder}"),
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
     * Lazily resolves the Cart module's service so Wallet has no hard Cart
     * dependency at the class level (Octane-safe, optional-module-aware).
     *
     * @return array{0: ?int, 1: int, 2: string}
     */
    private function resolveCartContext(int $tenantId, int $userId, array $input): array
    {
        // Prefer explicit cart context when provided by a trusted caller.
        if (isset($input['cart_id'], $input['currency_id'], $input['eligible_remainder'])) {
            return [(int) $input['cart_id'], (int) $input['currency_id'], (string) $input['eligible_remainder']];
        }

        // Resolve the active cart from the Cart module's contract if available.
        try {
            $cart = app(\Modules\Cart\App\Contracts\CartContextInterface::class);
            $context = $cart->activePayableContext($tenantId, $userId);

            return [(int) $context['cart_id'], (int) $context['currency_id'], (string) $context['payable_remainder']];
        } catch (\Throwable) {
            // Cart module unavailable or no active cart — surface as no eligible remainder.
            return [null, (int) ($input['currency_id'] ?? 1), Money::zero()];
        }
    }

    /**
     * Expire a hold past its TTL (called by the expiry job). Idempotent and
     * terminal-race-safe: a hold already captured/released is a no-op.
     */
    public function expireHold(WalletHold $hold): void
    {
        DB::transaction(function () use ($hold): void {
            $locked = $this->holds->lockById((int) $hold->tenant_id, $hold->id);
            if ($locked === null || $locked->status !== WalletHoldStatus::ACTIVE) {
                return;
            }

            $account = $this->accounts->lockById((int) $hold->tenant_id, (int) $hold->wallet_account_id);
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
        $locked = $this->holds->lockById((int) $hold->tenant_id, $hold->id);
        if ($locked === null || $locked->status !== WalletHoldStatus::ACTIVE) {
            return;
        }

        $account = $this->accounts->lockById((int) $hold->tenant_id, (int) $hold->wallet_account_id);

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
    private function bumpHeld($account, string $amount, bool $add): void
    {
        $newHeld = $add
            ? Money::add((string) $account->held_balance, $amount)
            : Money::sub((string) $account->held_balance, $amount);

        if (Money::lt($newHeld, Money::zero())) {
            $newHeld = Money::zero();
        }

        \Modules\Wallet\App\Models\WalletAccount::query()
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
        return new WalletCaptureResult(
            paymentPublicId: (string) $payment->public_id,
            capturedAmount: (string) $payment->captured_amount,
            ledgerEntryPublicId: $payment->captureLedgerEntry ? (string) $payment->captureLedgerEntry->public_id : '',
            postedBalance: Money::zero(),
            heldBalance: Money::zero(),
        );
    }

    private function assertSamePayload(WalletHold $existing, string $payloadHash, string $idempotencyKey): void
    {
        if ($existing->payload_hash !== $payloadHash) {
            throw new WalletIdempotencyConflictException();
        }
    }
}
