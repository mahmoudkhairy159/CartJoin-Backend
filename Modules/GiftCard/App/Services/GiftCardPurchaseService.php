<?php

declare(strict_types=1);

namespace Modules\GiftCard\App\Services;

use App\Support\ApiPagination;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\AuditLog\App\Contracts\AuditLogServiceInterface;
use Modules\GiftCard\App\Contracts\GiftCardPurchaseInterface;
use Modules\GiftCard\App\Contracts\GiftCardPurchaseRepositoryInterface;
use Modules\GiftCard\App\Contracts\GiftCardRepositoryInterface;
use Modules\GiftCard\App\Contracts\GiftCardReservationRepositoryInterface;
use Modules\GiftCard\App\Contracts\OrderGiftCardRedemptionRepositoryInterface;
use Modules\GiftCard\App\DTOs\IssueGiftCardData;
use Modules\GiftCard\App\Enums\GiftCardPolicyStatus;
use Modules\GiftCard\App\Enums\GiftCardPurchaseStatus as Status;
use Modules\GiftCard\App\Enums\GiftCardStatus;
use Modules\GiftCard\App\Enums\GiftCardTransactionType;
use Modules\GiftCard\App\Enums\GiftCardType;
use Modules\GiftCard\App\Models\GiftCard;
use Modules\GiftCard\App\Models\GiftCardOffer;
use Modules\GiftCard\App\Models\GiftCardPurchase;
use Modules\Invoice\App\Contracts\InvoiceServiceInterface;
use Modules\Invoice\App\Contracts\PaymentInitiatorInterface;
use Modules\Invoice\App\DTOs\PaymentInitiationResult;
use Modules\Order\App\Contracts\OrderServiceInterface;
use Modules\Order\App\Enums\OrderStatus;
use Modules\Order\App\Enums\PaymentStatusCode;
use Modules\Order\App\Models\Order;
use Modules\Payment\App\Contracts\PaymentServiceInterface;
use Modules\Payment\App\Enums\PaymentGatewayProvider;
use Modules\Payment\App\Enums\PaymentStatus;
use Modules\Payment\App\Models\Payment;
use Modules\Refund\App\Enums\RefundStatus;
use Modules\Refund\App\Exceptions\InvalidRefundTransitionException;
use Modules\Refund\App\Models\Refund;
use Modules\Storefront\App\Services\StorefrontMaintenance;
use Modules\Subscription\App\Contracts\EntitlementServiceInterface;
use Modules\User\App\Contracts\UserAddressServiceInterface;
use Throwable;

final class GiftCardPurchaseService implements GiftCardPurchaseInterface
{
    public const PROVIDERS = ['paymob', 'paymob_apple_pay'];

    public function __construct(
        private readonly GiftCardRepositoryInterface $cards,
        private readonly GiftCardPurchaseRepositoryInterface $repository,
        private readonly GiftCardIssuanceService $issuance,
        private readonly GiftCardDeliveryService $delivery,
        private readonly GiftCardStateService $states,
        private readonly GiftCardLedgerService $ledger,
        private readonly InvoiceServiceInterface $invoices,
        private readonly UserAddressServiceInterface $addresses,
        private readonly AuditLogServiceInterface $audit,
        private readonly StorefrontMaintenance $maintenance,
        private readonly GiftCardReservationRepositoryInterface $holds,
        private readonly OrderGiftCardRedemptionRepositoryInterface $captures,
    ) {}

    public function offers(int $tenantId, bool $manage = false): array
    {
        $query = $manage ? $this->repository->offers($tenantId) : $this->purchasableOffers($tenantId);

        return $query->with('currency')
            ->orderBy('amount')->orderBy('id')->limit(100)->get()
            ->map(fn (GiftCardOffer $offer) => $this->offerData($offer))->all();
    }

    public function offerPage(int $tenantId, int $perPage): LengthAwarePaginator
    {
        return $this->purchasableOffers($tenantId)->with('currency')
            ->orderBy('amount')->orderBy('id')->paginate(ApiPagination::limit($perPage))
            ->through(fn (GiftCardOffer $offer) => $this->offerData($offer));
    }

    private function purchasableOffers(int $tenantId): Builder
    {
        $query = $this->repository->offers($tenantId);
        if (! config('giftcard.purchases_enabled')) {
            return $query->whereRaw('1 = 0');
        }

        try {
            $this->delivery->assertTransport();

            return $this->issuance->constrainPurchasableOffers(
                $query->where('status', GiftCardPolicyStatus::ACTIVE->value), $tenantId,
            );
        } catch (ValidationException) {
            return $query->whereRaw('1 = 0');
        }
    }

    public function saveOffer(int $tenantId, array $data, ?string $publicId, int $actorId): array
    {
        return DB::transaction(function () use ($tenantId, $data, $publicId, $actorId): array {
            $this->cards->lockTenant($tenantId);
            $offer = $publicId === null ? new GiftCardOffer(['tenant_id' => $tenantId, 'public_id' => (string) Str::uuid()])
                : $this->repository->offers($tenantId)->where('public_id', $publicId)->lockForUpdate()->firstOrFail();
            if ((int) $data['status'] === GiftCardPolicyStatus::ACTIVE->value) {
                $this->issuance->assertIssuable($tenantId, (int) $data['currency_id'], GiftCardType::PURCHASED, (string) $data['amount']);
            }
            $this->repository->saveOffer($offer, $data);
            $this->audit->record('gift-card.offer-saved', $offer, [
                'tenant_id' => $tenantId, 'public_id' => $offer->public_id, 'actor_id' => $actorId,
                'amount' => $offer->amount, 'currency_id' => $offer->currency_id, 'status' => $offer->status->value,
            ], auth('tenant-api')->user());

            return $this->offerData($offer);
        }, 3);
    }

    public function orders(int $tenantId, ?int $userId, int $perPage): array
    {
        $page = $this->purchases($tenantId, $userId)->with('currency')->latest('id')->paginate(max(1, min(100, $perPage)));

        return [
            'items' => $page->getCollection()->map(fn (GiftCardPurchase $purchase) => $this->describe($purchase))->all(),
            'pagination' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(),
                'per_page' => $page->perPage(), 'total' => $page->total()],
        ];
    }

    public function show(int $tenantId, ?int $userId, string $publicId): array
    {
        $purchase = $this->purchases($tenantId, $userId)->with('currency')->where('public_id', $publicId)->firstOrFail();
        $data = $this->describe($purchase);
        if ($userId !== null || $purchase->review_reason !== 'chargeback-reported'
            || ! auth('tenant-api')->user()?->hasPermission('gift-cards.purchase-reversals.manage')) {
            return $data;
        }
        $evidence = $this->repository->latestChargebackReview($tenantId, (int) $purchase->id);
        if ($evidence === null) {
            return $data;
        }

        return $data + [
            'can_decide_chargeback' => (int) $evidence->actor_id !== (int) auth('tenant-api')->id(),
            'chargeback_evidence_reference' => is_string($evidence->evidence_reference) ? Crypt::decryptString($evidence->evidence_reference) : null,
        ];
    }

    public function purchase(int $tenantId, int $userId, array $data): array
    {
        abort_unless(config('giftcard.purchases_enabled'), 404);
        $purchase = DB::transaction(function () use ($tenantId, $userId, $data): GiftCardPurchase {
            $this->cards->lockTenant($tenantId);
            $fingerprint = hash('sha256', json_encode([
                $userId, $data['offer_id'], strtolower($data['recipient_email']), $data['recipient_name'] ?? null,
                $data['gift_message'] ?? null, $data['deliver_at'] ?? null, $data['billing_address_id'], $data['payment_method'],
            ], JSON_THROW_ON_ERROR));
            $requestKey = $data['idempotency_key'];
            $existing = $this->purchases($tenantId)->where('idempotency_key', $requestKey)->lockForUpdate()->first();
            if ($existing !== null) {
                abort_unless((int) $existing->user_id === $userId && hash_equals($existing->request_fingerprint, $fingerprint),
                    409, __('giftcard::issuance.replay_conflict'));

                return $existing;
            }
            $this->maintenance->assertAvailable($tenantId);

            if ($this->purchases($tenantId, $userId)->where('status', Status::PENDING_PAYMENT->value)->count() >= 5) {
                throw ValidationException::withMessages(['purchase' => __('giftcard::purchase.pending_limit')]);
            }
            $merchant = app(PaymentServiceInterface::class)->getActiveMethods($tenantId)
                ->firstWhere('provider', PaymentGatewayProvider::PAYMOB);
            if ($merchant === null || ($data['payment_method'] === 'paymob_apple_pay'
                && ! in_array('Apple Pay', $merchant->getAttribute('hosted_methods') ?? [], true))) {
                throw ValidationException::withMessages(['payment_method' => __('giftcard::purchase.online_required')]);
            }
            $offer = $this->repository->offers($tenantId)->where('public_id', $data['offer_id'])
                ->where('status', GiftCardPolicyStatus::ACTIVE->value)->lockForUpdate()->firstOrFail();
            $policy = $this->issuance->assertIssuable($tenantId, (int) $offer->currency_id, GiftCardType::PURCHASED, (string) $offer->amount);
            $this->delivery->assertTransport();
            $deliverAt = filled($data['deliver_at'] ?? null) ? \Illuminate\Support\Carbon::parse($data['deliver_at'])->utc() : null;
            if ($deliverAt !== null && $policy?->expiry_days !== null && $deliverAt->greaterThanOrEqualTo(now()->addDays((int) $policy->expiry_days))) {
                throw ValidationException::withMessages(['deliver_at' => __('giftcard::purchase.delivery_after_expiry')]);
            }
            $address = $this->addresses->findOneForUser($userId, (int) $data['billing_address_id']);
            abort_unless((int) $address->tenant_id === $tenantId, 404);

            $subscriptionOrderPeriod = app()->bound(EntitlementServiceInterface::class)
                ? app(EntitlementServiceInterface::class)->orderPeriodForPlacement($tenantId, 1)
                : null;
            $id = (string) Str::uuid();
            $origin = 'gift-card-purchase:'.$id;
            $amount = (string) $offer->amount;
            $order = $this->repository->createOrder($tenantId, [
                'user_id' => $userId, 'order_number' => 'GC-'.strtoupper((string) Str::ulid()),
                'status' => OrderStatus::PENDING, 'currency_id' => $offer->currency_id, 'is_gift_card_purchase' => 1,
                'subtotal' => $amount, 'grand_total' => $amount, 'payable_total' => $amount, 'external_payment_due' => $amount,
                'idempotency_key' => $origin, 'placed_at' => now(),
                'subscription_order_period_start' => $subscriptionOrderPeriod,
            ]);
            $item = $this->repository->createItem($order, [
                'product_name' => $offer->name, 'unit_price' => $amount, 'quantity' => 1,
                'checkout_base_total' => $amount, 'checkout_line_discount' => '0.00', 'checkout_tax_total' => '0.00',
                'line_total' => $amount,
            ]);
            $this->repository->recordBillingAddress($order, $address);
            $card = $this->issuance->issuePurchased($tenantId, new IssueGiftCardData(
                $amount, (int) $offer->currency_id, $origin, 'gift-card-purchase', $userId,
                strtolower($data['recipient_email']), $data['recipient_name'] ?? null, $data['gift_message'] ?? null,
                deliverAt: $data['deliver_at'] ?? null,
            ), $origin, (int) $order->id);
            $invoice = $this->invoices->issueForOrders([$order], $userId, $origin);
            if ($subscriptionOrderPeriod !== null) {
                \Modules\Subscription\App\Jobs\EvaluateSubscriptionQuotaWarning::dispatch($tenantId, 'orders')->afterCommit();
            }

            return $this->repository->createPurchase($tenantId, [
                'public_id' => $id, 'gift_card_offer_id' => $offer->id, 'gift_card_id' => $card->id,
                'order_id' => $order->id, 'order_item_id' => $item->id, 'invoice_id' => $invoice->id,
                'user_id' => $userId, 'currency_id' => $offer->currency_id, 'amount' => $amount,
                'idempotency_key' => $requestKey, 'request_fingerprint' => $fingerprint, 'status' => Status::PENDING_PAYMENT,
                'deliver_at' => $deliverAt, 'expires_at' => now()->addHours(24),
            ]);
        }, 3);

        $payment = null;
        if ($purchase->status === Status::PENDING_PAYMENT && ! $purchase->expires_at->isPast()) {
            try {
                $payment = app(PaymentInitiatorInterface::class)->initiate($purchase->invoice, $data['payment_method']);
            } catch (Throwable) {
                // Payment owns retry and duplicate-intent protection for the committed invoice.
            }
        }

        return $this->describe($this->purchases($tenantId, $userId)->with('currency')->findOrFail($purchase->id), $payment);
    }

    public function captured(Payment $payment): void
    {
        if ($payment->invoice_id === null) {
            return;
        }
        DB::transaction(function () use ($payment): void {
            $tenantId = (int) $payment->tenant_id;
            $this->cards->lockTenant($tenantId);
            $purchase = $this->purchases($tenantId)->where('invoice_id', $payment->invoice_id)->lockForUpdate()->first();
            if ($purchase === null || $purchase->activated_at !== null) {
                return;
            }
            $payment = $this->repository->invoicePayments($purchase)->whereKey($payment->id)->lockForUpdate()->firstOrFail();
            $allocation = $payment->frozenOrderAllocations()?->firstWhere('order_id', (int) $purchase->order_id);
            if ($payment->status !== PaymentStatus::PAID || $payment->provider !== PaymentGatewayProvider::PAYMOB
                || $payment->paid_at === null || (int) $payment->currency_id !== (int) $purchase->currency_id
                || bccomp((string) $payment->amount, (string) $purchase->amount, 2) !== 0 || $allocation === null
                || (int) $allocation->tenant_id !== $tenantId || (int) $allocation->currency_id !== (int) $purchase->currency_id
                || bccomp((string) $allocation->external_amount, (string) $purchase->amount, 2) !== 0
                || bccomp((string) $allocation->gift_card_amount, '0', 2) !== 0 || bccomp((string) $allocation->wallet_amount, '0', 2) !== 0
                || (($payment->metadata['is_test'] ?? false) && ! config('giftcard.allow_test_purchases'))) {
                $this->review($purchase, 'payment-evidence-mismatch', (int) $payment->id);

                return;
            }

            $order = $this->repository->purchaseOrder($purchase);
            if ($purchase->status !== Status::PENDING_PAYMENT || $order->status === OrderStatus::CANCELLED
                || $payment->paid_at->isAfter($purchase->expires_at)) {
                $this->review($purchase, 'payment-after-purchase-closure', (int) $payment->id);

                return;
            }
            $card = $this->cards->lockedCard($tenantId, (int) $purchase->gift_card_id);
            $source = 'gift-card-purchase:'.$purchase->public_id;
            if (! $order->is_gift_card_purchase || (int) $order->invoice_id !== (int) $purchase->invoice_id
                || (int) $order->user_id !== (int) $purchase->user_id
                || (int) $order->currency_id !== (int) $purchase->currency_id
                || bccomp((string) $order->grand_total, (string) $purchase->amount, 2) !== 0
                || ! $this->belongsToPurchase($card, $purchase)
                || $card->activated_at !== null || $card->lifecycle_status !== GiftCardStatus::PENDING_PAYMENT
                || bccomp((string) $card->current_balance, '0.00', 2) !== 0
                || (int) $card->currency_id !== (int) $purchase->currency_id
                || bccomp((string) $card->initial_balance, (string) $purchase->amount, 2) !== 0) {
                $this->review($purchase, 'payment-evidence-mismatch', (int) $payment->id);

                return;
            }
            $card = $this->issuance->activatePurchased($tenantId, $source);
            $this->repository->updatePurchase($purchase, ['status' => Status::ACTIVE, 'payment_id' => $payment->id, 'activated_at' => now()]);
            $date = $purchase->deliver_at?->isFuture() ? $purchase->deliver_at : now();
            $this->delivery->release($card, $date);
        }, 3);
    }

    public function paymentFailed(Payment $payment): void
    {
        if ($payment->invoice_id === null) {
            return;
        }

        DB::transaction(function () use ($payment): void {
            $tenantId = (int) $payment->tenant_id;
            $this->cards->lockTenant($tenantId);
            $purchase = $this->purchases($tenantId)->where('invoice_id', $payment->invoice_id)->lockForUpdate()->first();
            if ($purchase === null || $purchase->status !== Status::PENDING_PAYMENT
                || $this->repository->invoicePayments($purchase)
                    ->whereIn('status', [PaymentStatusCode::PAID->value, PaymentStatusCode::PENDING->value])->exists()) {
                return;
            }
            $card = $this->lockCard($purchase);
            $this->states->transition($card, GiftCardStatus::CANCELLED);
            $this->delivery->cancelPending($card);
            $this->repository->updatePurchase($purchase, ['status' => Status::CANCELLED]);
        }, 3);
    }

    public function paymentOpen(int $tenantId, int $invoiceId): bool
    {
        return $this->purchases($tenantId)->where('invoice_id', $invoiceId)
            ->where('status', Status::PENDING_PAYMENT->value)->where('expires_at', '>', now())->exists();
    }

    public function financeReviewOpen(GiftCard $card): bool
    {
        return $card->card_type === GiftCardType::PURCHASED && $this->purchases((int) $card->tenant_id)
            ->where('gift_card_id', $card->id)->whereIn('status', [Status::REFUND_PENDING->value, Status::REVIEW->value])->exists();
    }

    public function authorizePurchaseRefund(Order $order, string $amount, bool $walletDestination): void
    {
        if (! $order->is_gift_card_purchase) {
            return;
        }
        $purchase = $this->purchases((int) $order->tenant_id)->where('order_id', $order->id)->lockForUpdate()->firstOrFail();
        $card = $this->lockCard($purchase);
        if ($walletDestination || bccomp($amount, (string) $purchase->amount, 2) !== 0 || $purchase->payment_id === null) {
            throw new InvalidRefundTransitionException(__('giftcard::purchase.refund_requires_review'));
        }
        if ($purchase->status === Status::REVIEW && $purchase->review_reason === 'payment-after-purchase-closure'
            && $purchase->activated_at === null && bccomp((string) $card->current_balance, '0', 2) === 0) {
            $this->repository->updatePurchase($purchase, ['status' => Status::REFUND_PENDING, 'review_reason' => null]);

            return;
        }
        $spent = $this->captures->queryForTenant((int) $card->tenant_id)->where('gift_card_id', $card->id)->exists();
        $held = $this->holds->hasActiveHold($card);
        if ($purchase->status !== Status::ACTIVE || ! ($card->policy_snapshot['purchase_refundable'] ?? false)
            || $spent || $held || $card->lifecycle_status !== GiftCardStatus::ACTIVE
            || bccomp((string) $card->current_balance, (string) $purchase->amount, 2) !== 0) {
            throw new InvalidRefundTransitionException(__('giftcard::purchase.refund_requires_review'));
        }
        $this->states->transition($card, GiftCardStatus::SUSPENDED);
        $this->repository->updatePurchase($purchase, ['status' => Status::REFUND_PENDING]);
    }

    public function authorizeRefundRetry(Order $order, Refund $verifiedFailure): void
    {
        $purchase = $this->purchases((int) $order->tenant_id)->where('order_id', $order->id)->lockForUpdate()->firstOrFail();
        if ($this->isRefundReview($purchase) && $verifiedFailure->verified_non_execution_at !== null
            && (int) $purchase->payment_id === (int) $verifiedFailure->payment_id
            && bccomp((string) $verifiedFailure->amount, (string) $purchase->amount, 2) === 0) {
            $this->repository->updatePurchase($purchase, ['status' => Status::REFUND_PENDING, 'review_reason' => null]);

            return;
        }
        $this->authorizePurchaseRefund($order, (string) $verifiedFailure->amount, false);
    }

    public function refundSettled(Refund $refund): void
    {
        DB::transaction(function () use ($refund): void {
            $tenantId = (int) $refund->tenant_id;
            $this->cards->lockTenant($tenantId);
            $purchase = $this->purchases($tenantId)->where('order_id', $refund->order_id)->lockForUpdate()->first();
            if ($purchase === null || $refund->status !== RefundStatus::SUCCEEDED) {
                return;
            }
            $key = 'purchase-refund:'.$refund->id;
            if (! $this->recordReversal($purchase, $key, 'refund', (string) $refund->amount, refundId: (int) $refund->id)) {
                return;
            }
            if (! $this->isRefundReview($purchase) || (int) $purchase->payment_id !== (int) $refund->payment_id
                || (int) $purchase->currency_id !== (int) $refund->currency_id || bccomp((string) $refund->amount, (string) $purchase->amount, 2) !== 0) {
                $this->review($purchase, 'unexpected-purchase-refund', (int) $refund->payment_id);

                return;
            }
            $card = $this->lockCard($purchase);
            if ($purchase->activated_at === null && bccomp((string) $card->current_balance, '0', 2) === 0
                && in_array($card->lifecycle_status, [GiftCardStatus::PENDING_PAYMENT, GiftCardStatus::CANCELLED], true)) {
                $this->states->transition($card, GiftCardStatus::CANCELLED);
                $this->delivery->cancelPending($card);
                $this->repository->updatePurchase($purchase, ['status' => Status::REFUNDED, 'review_reason' => null]);

                return;
            }
            if ($card->lifecycle_status !== GiftCardStatus::SUSPENDED || bccomp((string) $card->current_balance, (string) $purchase->amount, 2) !== 0) {
                $this->review($purchase, 'unsafe-purchase-writeoff', (int) $refund->payment_id);

                return;
            }
            $this->ledger->append($card, GiftCardTransactionType::CANCELLATION_DEBIT, '-'.$purchase->amount, $key, $key,
                ['purchase_id' => $purchase->public_id], reference: $refund);
            $this->states->transition($card, GiftCardStatus::CANCELLED);
            $this->delivery->cancelPending($card);
            $this->repository->updatePurchase($purchase, ['status' => Status::REFUNDED]);
        }, 3);
    }

    public function reportChargeback(int $tenantId, string $publicId, int $actorId, string $evidenceReference, string $reason): array
    {
        return DB::transaction(function () use ($tenantId, $publicId, $actorId, $evidenceReference, $reason): array {
            $this->cards->lockTenant($tenantId);
            $purchase = $this->purchases($tenantId)->where('public_id', $publicId)->lockForUpdate()->firstOrFail();
            $key = 'chargeback:'.$purchase->public_id.':'.hash('sha256', strtolower(trim($evidenceReference)));
            if ($this->repository->hasReversal($tenantId, $key)) {
                return $this->describe($purchase);
            }
            abort_unless($purchase->payment_id !== null && $purchase->status === Status::ACTIVE, 409);
            if ($this->recordReversal($purchase, $key, 'chargeback-review', actorId: $actorId, reason: $reason, evidenceReference: $evidenceReference)) {
                $this->review($purchase, 'chargeback-reported', (int) $purchase->payment_id);
                $this->audit->record('gift-card.chargeback-reported', $purchase, [
                    'tenant_id' => $tenantId, 'public_id' => $publicId, 'actor_id' => $actorId,
                ], auth('tenant-api')->user());
            }

            return $this->describe($purchase);
        }, 3);
    }

    public function decideChargeback(int $tenantId, string $publicId, int $actorId, string $decision, string $reason): array
    {
        return DB::transaction(function () use ($tenantId, $publicId, $actorId, $decision, $reason): array {
            $this->cards->lockTenant($tenantId);
            $purchase = $this->purchases($tenantId)->where('public_id', $publicId)->lockForUpdate()->firstOrFail();
            abort_unless($purchase->status === Status::REVIEW && $purchase->review_reason === 'chargeback-reported', 409);
            $evidence = $this->repository->latestChargebackReview($tenantId, (int) $purchase->id);
            abort_unless($evidence !== null && (int) $evidence->actor_id !== $actorId, 409, __('giftcard::purchase.second_reviewer'));
            $card = $this->lockCard($purchase);
            $confirmed = $decision === 'confirm';
            if ($confirmed) {
                abort_if($this->holds->hasActiveHold($card), 409,
                    __('giftcard::app.active_reservations_block_cancel'));
                $remaining = (string) $card->current_balance;
                $key = 'chargeback-confirmed:'.$evidence->id;
                if (bccomp($remaining, '0', 2) > 0) {
                    $this->ledger->append($card, GiftCardTransactionType::CANCELLATION_DEBIT, '-'.$remaining, $key, $key,
                        ['purchase_id' => $publicId], actor: auth('tenant-api')->user(), reference: $purchase);
                }
                if (! in_array($card->lifecycle_status, [GiftCardStatus::EXPIRED, GiftCardStatus::CANCELLED], true)) {
                    $this->states->transition($card, GiftCardStatus::CANCELLED);
                }
                $this->delivery->cancelPending($card);
                $this->repository->updatePurchase($purchase, [
                    'status' => Status::REVERSED,
                    'review_reason' => bccomp($remaining, (string) $purchase->amount, 2) < 0 ? 'chargeback-with-spent-value' : null,
                ]);
            } else {
                $key = 'chargeback-dismissed:'.$evidence->id;
                if ($card->lifecycle_status === GiftCardStatus::SUSPENDED && ($card->expires_at === null || $card->expires_at->isFuture())) {
                    $this->states->transition($card, GiftCardStatus::ACTIVE);
                }
                $this->repository->updatePurchase($purchase, ['status' => Status::ACTIVE, 'review_reason' => null]);
            }
            $this->recordReversal($purchase, $key, $confirmed ? 'chargeback-confirmed' : 'chargeback-dismissed',
                $confirmed ? (string) $purchase->amount : null, actorId: $actorId, reason: $reason);
            $this->audit->record('gift-card.chargeback-decision', $purchase, [
                'tenant_id' => $tenantId, 'public_id' => $publicId, 'actor_id' => $actorId, 'decision' => $decision,
            ], auth('tenant-api')->user());

            return $this->describe($purchase);
        }, 3);
    }

    public function recover(int $tenantId): void
    {
        $this->purchases($tenantId)->where(fn ($query) => $query
            ->whereIn('status', [Status::PENDING_PAYMENT->value, Status::REFUND_PENDING->value])
            ->orWhere(fn ($review) => $review->where('status', Status::REVIEW->value)
                ->where('review_reason', 'refund-non-execution-unverified')))
            ->chunkById(50, function ($batch) use ($tenantId): void {
                foreach ($batch as $purchase) {
                    if ($this->isRefundReview($purchase)) {
                        $this->recoverRefund($tenantId, (int) $purchase->id);

                        continue;
                    }
                    $payments = $this->repository->invoicePayments($purchase);
                    $paid = (clone $payments)->where('status', PaymentStatusCode::PAID->value)->first();
                    if ($paid !== null) {
                        $this->captured($paid);

                        continue;
                    }
                    $failed = (clone $payments)->where('status', PaymentStatusCode::FAILED->value)->latest('id')->first();
                    if ($failed !== null) {
                        $this->paymentFailed($failed);

                        continue;
                    }
                    if ($purchase->expires_at->isPast()) {
                        $this->expirePurchase($tenantId, (int) $purchase->id);
                    }
                }
            });
    }

    private function isRefundReview(GiftCardPurchase $purchase): bool
    {
        return $purchase->status === Status::REFUND_PENDING
            || ($purchase->status === Status::REVIEW && $purchase->review_reason === 'refund-non-execution-unverified');
    }

    private function recoverRefund(int $tenantId, int $purchaseId): void
    {
        DB::transaction(function () use ($tenantId, $purchaseId): void {
            $this->cards->lockTenant($tenantId);
            $purchase = $this->purchases($tenantId)->whereKey($purchaseId)->lockForUpdate()->firstOrFail();
            if (! $this->isRefundReview($purchase)) {
                return;
            }
            $refund = $this->repository->lockLatestRefund($purchase);
            if ($refund?->status === RefundStatus::SUCCEEDED) {
                $this->refundSettled($refund);

                return;
            }
            if ($refund?->status !== RefundStatus::FAILED) {
                return;
            }
            if ($refund->dispatch_started_at !== null && $refund->verified_non_execution_at === null && $refund->withdrawn_at === null) {
                if ($purchase->status !== Status::REVIEW) {
                    $this->review($purchase, 'refund-non-execution-unverified', (int) $refund->payment_id);
                }

                return;
            }
            $card = $this->lockCard($purchase);
            if ($card->lifecycle_status === GiftCardStatus::SUSPENDED && ($card->expires_at === null || $card->expires_at->isFuture())) {
                $this->states->transition($card, GiftCardStatus::ACTIVE);
            }
            $this->recordReversal($purchase, 'purchase-refund-release:'.$refund->id, 'refund-released', refundId: (int) $refund->id);
            $this->repository->updatePurchase($purchase, $purchase->activated_at === null
                ? ['status' => Status::REVIEW, 'review_reason' => 'payment-after-purchase-closure']
                : ['status' => Status::ACTIVE, 'review_reason' => null]);
        }, 3);
    }

    private function expirePurchase(int $tenantId, int $purchaseId): void
    {
        DB::transaction(function () use ($tenantId, $purchaseId): void {
            $this->cards->lockTenant($tenantId);
            $purchase = $this->purchases($tenantId)->whereKey($purchaseId)->lockForUpdate()->firstOrFail();
            if ($purchase->status !== Status::PENDING_PAYMENT) {
                return;
            }
            // A retained provider intent can settle late. Never activate after closing the window.
            $retained = $this->repository->hasRetainedIntent($purchase);
            if ($retained) {
                $this->review($purchase, 'payment-window-expired-with-provider-evidence');

                return;
            }
            $card = $this->lockCard($purchase);
            $this->states->transition($card, GiftCardStatus::CANCELLED);
            $this->delivery->cancelPending($card);
            $this->repository->updatePurchase($purchase, ['status' => Status::CANCELLED]);
            $order = $this->repository->purchaseOrder($purchase);
            app(OrderServiceInterface::class)->failOrder($order, __('giftcard::purchase.payment_expired'));
        }, 3);
    }

    private function review(GiftCardPurchase $purchase, string $reason, ?int $paymentId = null): void
    {
        $card = $this->cards->lockedCard((int) $purchase->tenant_id, (int) $purchase->gift_card_id);
        $bound = $this->belongsToPurchase($card, $purchase);
        if ($bound && $card->lifecycle_status === GiftCardStatus::ACTIVE) {
            $this->states->transition($card, GiftCardStatus::SUSPENDED);
        }
        $this->repository->updatePurchase($purchase, ['status' => Status::REVIEW, 'review_reason' => $reason, 'payment_id' => $purchase->payment_id ?? $paymentId]);
        app(GiftCardSecurityService::class)->recordSignal((int) $purchase->tenant_id, 'purchase_reversal', 'purchase:'.$purchase->public_id, [
            'card_public_id' => $bound ? $card->public_id : null, 'payment_id' => $paymentId, 'order_id' => $purchase->order_id,
            'amount' => $purchase->amount, 'currency_id' => $purchase->currency_id, 'operation' => $reason,
        ]);
    }

    private function recordReversal(
        GiftCardPurchase $purchase, string $key, string $kind, ?string $amount = null,
        ?int $refundId = null, ?int $actorId = null, ?string $reason = null, ?string $evidenceReference = null,
    ): bool {
        return $this->repository->recordReversal($purchase, $key, [
            'kind' => $kind, 'amount' => $amount, 'refund_id' => $refundId, 'actor_id' => $actorId,
            'reason' => GiftCardService::safeReason($reason),
            'evidence_reference' => $evidenceReference === null ? null : Crypt::encryptString(trim($evidenceReference)),
        ]);
    }

    private function lockCard(GiftCardPurchase $purchase): GiftCard
    {
        $card = $this->cards->lockedCard((int) $purchase->tenant_id, (int) $purchase->gift_card_id);
        abort_unless($this->belongsToPurchase($card, $purchase), 409, __('giftcard::purchase.refund_requires_review'));

        return $card;
    }

    private function belongsToPurchase(GiftCard $card, GiftCardPurchase $purchase): bool
    {
        return $card->card_type === GiftCardType::PURCHASED
            && $card->purchase_source_key === 'gift-card-purchase:'.$purchase->public_id
            && ($card->purchase_order_id === null || (int) $card->purchase_order_id === (int) $purchase->order_id)
            && ($card->purchaser_user_id === null || (int) $card->purchaser_user_id === (int) $purchase->user_id);
    }

    private function purchases(int $tenantId, ?int $userId = null): Builder
    {
        return $this->repository->queryForTenant($tenantId)->when($userId !== null, fn (Builder $query) => $query->where('user_id', $userId));
    }

    private function offerData(GiftCardOffer $offer): array
    {
        return ['public_id' => $offer->public_id, 'name' => $offer->name, 'amount' => $offer->amount,
            'currency_id' => $offer->currency_id, 'currency_code' => $offer->currency?->code, 'status' => $offer->status->value];
    }

    private function describe(GiftCardPurchase $purchase, ?PaymentInitiationResult $payment = null): array
    {
        return [
            'public_id' => $purchase->public_id, 'status' => $purchase->status->key(), 'invoice_id' => (int) $purchase->invoice_id,
            'order_id' => (int) $purchase->order_id, 'amount' => (string) $purchase->amount, 'currency_id' => (int) $purchase->currency_id,
            'currency_code' => $purchase->currency?->code,
            'deliver_at' => $purchase->deliver_at?->toIso8601String(), 'expires_at' => $purchase->expires_at?->toIso8601String(),
            'activated_at' => $purchase->activated_at?->toIso8601String(), 'created_at' => $purchase->created_at?->toIso8601String(),
            'review_reason' => $purchase->review_reason,
            'payment' => $payment ? ['status' => $payment->status, 'redirect_url' => $payment->redirectUrl,
                'gateway_reference' => $payment->gatewayReference, 'is_test' => $payment->isTest,
                'payment_id' => $payment->paymentId, 'proof_expires_at' => $payment->proofExpiresAt] : null,
        ];
    }
}
