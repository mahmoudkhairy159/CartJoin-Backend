<?php

declare(strict_types=1);

namespace Modules\Invoice\App\Services;

use App\Support\PhoneNormalizer;
use Illuminate\Contracts\Container\BindingResolutionException;
use Illuminate\Contracts\Container\Container;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\BaseModule\App\Services\BaseService;
use Modules\Cart\App\Contracts\CartMeasurementReadInterface;
use Modules\Cart\App\Contracts\CartQuoteInterface;
use Modules\Cart\App\Contracts\CartServiceInterface;
use Modules\Cart\App\Contracts\GuestShoppingServiceInterface;
use Modules\Cart\App\Contracts\ShippingEstimatorInterface;
use Modules\Cart\App\DTOs\CartQuote;
use Modules\Cart\App\Models\Cart;
use Modules\Cart\App\Models\GuestShoppingSession;
use Modules\Cart\App\Support\GuestPurchaseProof;
use Modules\Coupon\App\Contracts\CouponRedemptionServiceInterface;
use Modules\Coupon\App\Enums\CouponRejectionReason;
use Modules\FlashSale\App\Contracts\FlashSaleAllocationInterface;
use Modules\FlashSale\App\Exceptions\FlashSaleCapacityUnavailable;
use Modules\GiftCard\App\Contracts\GiftCardCheckoutInterface;
use Modules\GiftCard\App\DTOs\GiftCardApplicationData;
use Modules\Inventory\App\Contracts\InventoryServiceInterface;
use Modules\Inventory\App\Models\InventoryLocation;
use Modules\Invoice\App\Contracts\CheckoutServiceInterface;
use Modules\Invoice\App\Contracts\CheckoutSessionRepositoryInterface;
use Modules\Invoice\App\Contracts\InvoiceServiceInterface;
use Modules\Invoice\App\Contracts\PaymentInitiatorInterface;
use Modules\Invoice\App\DTOs\CheckoutResult;
use Modules\Invoice\App\DTOs\PaymentInitiationResult;
use Modules\Invoice\App\Exceptions\CheckoutPaymentException;
use Modules\Invoice\App\Exceptions\CheckoutValidationException;
use Modules\Invoice\App\Models\Invoice;
use Modules\Invoice\App\Models\OrderDraft;
use Modules\Invoice\App\Repositories\OrderDraftRepository;
use Modules\Loyalty\App\Contracts\LoyaltyCheckoutInterface;
use Modules\Order\App\Enums\OrderStatus;
use Modules\Order\App\Enums\PaymentStatus;
use Modules\Order\App\Enums\PaymentStatusCode;
use Modules\Order\App\Enums\ShippingStatus;
use Modules\Order\App\Events\OrderPlaced;
use Modules\Order\App\Models\Order;
use Modules\Order\App\Models\OrderAddress;
use Modules\Order\App\Models\OrderItem;
use Modules\Order\App\Repositories\OrderItemRepository;
use Modules\Order\App\Repositories\OrderRepository;
use Modules\Payment\App\Contracts\PaymentOperationInterface;
use Modules\Payment\App\Models\Payment;
use Modules\Product\App\Contracts\VendorPublicationRequirementsInterface;
use Modules\Storefront\App\Contracts\ShoppingFunnelRecorderInterface;
use Modules\Storefront\App\Contracts\ShoppingMeasurementRequestContextInterface;
use Modules\Storefront\App\DTOs\ShoppingJourneyContext;
use Modules\Storefront\App\Services\StorefrontMaintenance;
use Modules\Storefront\App\Support\ShoppingMeasurementTransaction;
use Modules\Subscription\App\Contracts\EntitlementServiceInterface;
use Modules\Subscription\App\Exceptions\NewPurchasesUnavailableException;
use Modules\Subscription\App\Exceptions\SubscriptionRuleViolation;
use Modules\Subscription\App\Jobs\EvaluateSubscriptionQuotaWarning;
use Modules\Tenant\App\Contracts\CommercePolicyInterface;
use Modules\Vendor\App\Services\VendorFulfillment;
use Modules\Wallet\App\Contracts\WalletCheckoutInterface;
use Modules\Wallet\App\DTOs\Checkout\WalletAttachOrderData;
use Modules\Wallet\App\DTOs\Checkout\WalletAttachOrdersData;
use Modules\Wallet\App\DTOs\Checkout\WalletOrderTenderLeg;
use Modules\Wallet\App\Exceptions\WalletStateConflictException;
use Modules\Wallet\App\Support\SourceEventKeyBuilder;
use Modules\Webhook\App\Contracts\WebhookPublicationInterface;

class CheckoutService extends BaseService implements CheckoutServiceInterface
{
    /**
     * Relation graph every returned invoice carries â€” loaded exactly once
     * per checkout call (no load()+fresh() double round-trip).
     */
    private const INVOICE_GRAPH = ['items.translations', 'orders.items', 'orders.addresses', 'orders.vendor.translations', 'currency'];

    public function __construct(
        protected readonly OrderRepository $orderRepository,
        protected readonly OrderItemRepository $orderItemRepository,
        protected readonly CartServiceInterface $cartService,
        protected readonly CartQuoteInterface $quotes,
        protected readonly InventoryServiceInterface $inventoryService,
        protected readonly OrderGroupingService $orderGroupingService,
        protected readonly Container $container,
        private readonly OrderDraftRepository $drafts,
        private readonly CheckoutSessionRepositoryInterface $sessions,
    ) {}

    protected function getRepository(): CustomBaseRepository
    {
        return $this->orderRepository;
    }

    /**
     * Execute the full checkout orchestration.
     *
     * 079-multi-vendor-checkout: checkout produces N `Order` rows (one per
     * vendor group â€” a single-vendor cart produces exactly 1, the N=1 case
     * of the same model) under one umbrella `Invoice`. Steps:
     *  1. Validate cart (via CartServiceInterface) â€” expired carts are rejected
     *  2. Validate addresses
     *  3. Select shipping method (via ShippingEstimatorInterface)
     *  4. Calculate cart-wide totals server-side (discard client totals)
     *  5. Group cart items by vendor (OrderGroupingService)
     *  6. Reserve inventory per line and create one immutable Order per
     *     group, with per-group totals allocated so they sum exactly to
     *     the cart-wide totals from step 4 (REQ-079-003/005)
     *  7. Issue the umbrella Invoice for all N orders
     *  8. Reserve the quoted coupon once for that invoice; refusal aborts
     *  9. Clear the cart (lines, coupon, totals) — still inside the transaction
     * 10. COMMIT, then initiate payment against the invoice (lazy resolve —
     *     the gateway HTTP call never runs while row locks are held)
     * 11. Return a CheckoutResult (invoice + created flag + payment result)
     *
     * An idempotency replay short-circuits at the top of the transaction:
     * it returns the original invoice with `created = false` and the latest
     * local payment status without initiating a payment.
     *
     * Wallet / GiftCard / Loyalty tenders are cart-level authorisations that
     * checkout freezes into **per-order legs** (see attachTenders()): each
     * order receives a share proportional to its own payable remainder, with
     * an exact-sum guarantee, so that every downstream per-order path â€”
     * capture/consume on confirmation, release on cancel/fail, refund
     * restoration, commission and settlement off `external_payment_due` â€”
     * is correct for every vendor's order, not just the first one. The
     * loyalty *discount* is likewise allocated per group inside
     * allocateGroupTotals(). A single-vendor checkout (N = 1) attaches each
     * tender to its one order through the producers' original single-order
     * entry points, unchanged.
     */
    public function checkout(int $userId, int $tenantId, string $idempotencyKey, array $checkoutData, ?GuestShoppingSession $guest = null): CheckoutResult
    {
        if (str_starts_with(strtolower(trim($idempotencyKey)), 'order-draft:')) {
            throw new CheckoutValidationException(['idempotency_key' => __('invoice::app.checkout.idempotency-key-required')]);
        }

        if (! isset($checkoutData['checkout_id'], $checkoutData['purchase_cycle'], $checkoutData['basket_version'])) {
            throw CheckoutValidationException::conflict('checkout_refresh_required');
        }
        // Persist the binding even when pricing or stock later rejects placement.
        // A retried transaction may use the same inputs, never a different intent.
        $hash = CheckoutSessionService::fingerprint($checkoutData);
        $this->sessions->transaction(function () use ($tenantId, $userId, $guest, $idempotencyKey, $checkoutData, $hash): void {
            $this->sessions->authorize($tenantId, $userId, $guest, true);
            $prior = $this->sessions->binding($tenantId, $userId, CheckoutSessionRepositoryInterface::CONFIRM, $idempotencyKey, $hash);
            if ($prior) {
                return;
            }
            $session = $this->sessions->lockById($tenantId, $userId, $checkoutData['checkout_id']);
            $existing = Invoice::query()->where('tenant_id', $tenantId)->where('user_id', $userId)
                ->where('idempotency_key', $idempotencyKey)->lockForUpdate()->first();
            if ($existing || ($session->confirmed_at && ! hash_equals($session->confirmation_hash, $hash))) {
                throw CheckoutValidationException::conflict('idempotency_conflict');
            }
            $this->sessions->remember($session, CheckoutSessionRepositoryInterface::CONFIRM, $idempotencyKey, $hash);
        });

        return $this->place($userId, $tenantId, $idempotencyKey, $checkoutData, guest: $guest);
    }

    public function checkoutDraft(OrderDraft $draft, array $checkoutData): CheckoutResult
    {
        return $this->place((int) $draft->user_id, (int) $draft->tenant_id, 'order-draft:'.$draft->public_id, $checkoutData, $draft);
    }

    public function quoteDraft(OrderDraft $draft, array $checkoutData): array
    {
        $cart = $this->drafts->asCart($draft);
        $prices = $this->validatedPrices($cart);
        $this->validateAddresses($checkoutData);
        $options = $this->shippingOptions($cart, $checkoutData);
        if (! isset($checkoutData['shipping_method_id'])) {
            return ['shipping_options' => $options, 'quote' => null];
        }
        $selected = $this->selectedShippingOption($options, $checkoutData);
        $quote = $this->quotes->quote($cart, $prices, (string) $selected['cost']);

        return [
            'shipping_options' => $options,
            'quote' => $this->draftQuote($draft, $quote, $checkoutData, $selected)
                + ['payable_total' => $this->quotedPayableTotal((int) $draft->tenant_id, (int) $draft->user_id, $cart, $quote)],
        ];
    }

    private function place(int $userId, int $tenantId, string $idempotencyKey, array $checkoutData, ?OrderDraft $draft = null, ?GuestShoppingSession $guest = null): CheckoutResult
    {
        $created = false;
        [$measurement, $submission] = $draft ? [null, null] : $this->measurementSubmission($userId, $tenantId, $idempotencyKey);

        $invoice = $this->sessions->transaction(function () use ($userId, $tenantId, $idempotencyKey, $checkoutData, $draft, $guest, $measurement, $submission, &$created): Invoice {
            // Match financial writers' store-first ordering before locking the
            // cart. A recovery worker holding that cart cannot accept a reminder
            // concurrently with an uncommitted checkout for the same contents.
            $created = false;
            $session = null;
            if ($draft) {
                DB::table('tenants')->where('id', $tenantId)->lockForUpdate()->firstOrFail();
                $draft = $this->drafts->forBuyer($tenantId, $userId, $draft->public_id, lock: true);
                if ($draft->invoice_id !== null) {
                    return Invoice::query()->where('tenant_id', $tenantId)->where('user_id', $userId)->findOrFail($draft->invoice_id);
                }
                abort_unless($draft->isOpen(), 409, __('invoice::drafts.closed'));
            }
            if (! $draft) {
                $this->sessions->authorize($tenantId, $userId, $guest, true);
                $hash = CheckoutSessionService::fingerprint($checkoutData);
                $session = $this->sessions->binding($tenantId, $userId, CheckoutSessionRepositoryInterface::CONFIRM, $idempotencyKey, $hash);
                abort_unless($session && $session->public_id === $checkoutData['checkout_id'], 404);
                if ($session->confirmed_at) {
                    if (! hash_equals($session->confirmation_hash, $hash)) {
                        throw CheckoutValidationException::conflict('idempotency_conflict');
                    }

                    return $this->sessions->invoice($session, true);
                }
                // An invoice may have been claimed since the confirmation key was bound.
                if (Invoice::query()->where('tenant_id', $tenantId)->where('user_id', $userId)
                    ->where('idempotency_key', $idempotencyKey)->lockForUpdate()->first()) {
                    throw CheckoutValidationException::conflict('idempotency_conflict');
                }
                if (! $session->expires_at->isFuture()) {
                    throw CheckoutValidationException::conflict('checkout_expired');
                }
            }

            $this->container->make(StorefrontMaintenance::class)->assertAvailable($tenantId);
            if ($guest !== null) {
                $this->container->make(GuestShoppingServiceInterface::class)->prepareCheckout($guest, $checkoutData);
            }

            $cart = $draft ? $this->drafts->asCart($draft) : $this->getActiveCart($userId, $tenantId, (int) $session->cart_id);
            if ($session && ($session->purchase_cycle !== $checkoutData['purchase_cycle']
                || $session->basket_version !== (int) $checkoutData['basket_version']
                || $session->status($cart) !== 'open' || $cart->basket_version !== $session->basket_version)) {
                throw CheckoutValidationException::conflict();
            }
            if ($draft === null && array_key_exists('wallet_hold_public_id', $checkoutData)
                && ($checkoutData['wallet_hold_public_id'] !== null || $this->container->bound(WalletCheckoutInterface::class))) {
                $this->container->make(WalletCheckoutInterface::class)->assertExpectedCartHold(
                    $tenantId, $userId, (int) $cart->currency_id, (int) $cart->id, $checkoutData['wallet_hold_public_id'],
                );
            }
            if (! app(CommercePolicyInterface::class)->storefrontOpen($tenantId)
                || (app()->bound(EntitlementServiceInterface::class) && ! app(EntitlementServiceInterface::class)->canStartSales($tenantId))) {
                $message = __('subscription::app.checkout-unavailable');

                throw new CheckoutValidationException([
                    'subscription' => $message,
                    'code' => NewPurchasesUnavailableException::REASON,
                ], $message);
            }
            // Step 2: Validate addresses
            $this->validateAddresses($checkoutData);
            $prices = $this->validatedPrices($cart);
            $cartItems = $cart->items->loadMissing([
                'variant.translations',
                'variant.product.translations',
                'variant.product.categories',
            ]);
            $shipping = $this->selectedShippingOption($this->shippingOptions($cart, $checkoutData), $checkoutData);
            $quote = $this->quotes->quote($cart, $prices, (string) $shipping['cost']);
            $quotePayload = $draft ? $this->draftQuote($draft, $quote, $checkoutData, $shipping) : $quote->toArray();
            // BE-2 item 9: the storefront displays the quote's net payable —
            // the amount the buyer still has to pay through the external
            // gateway after wallet, gift cards and loyalty, computed with the
            // same waterfall PaymentService applies to a frozen invoice.
            $quotePayload['payable_total'] = $this->quotedPayableTotal($tenantId, $userId, $cart, $quote);
            if ($quote->coupon !== null && ! $quote->coupon->eligible) {
                $this->rejectCoupon($quote->coupon->reason ?? CouponRejectionReason::NOT_FOUND);
            }
            $changedFlashLines = [];
            foreach ($cartItems as $item) {
                $line = $quote->lines[$item->id];
                $old = $item->flash_sale_product_id === null ? null : (int) $item->flash_sale_product_id;
                $new = $line['flash_sale_product_id'];
                if ($old !== $new || ($old !== null && $item->flash_sale_offer !== null
                    && $item->flash_sale_offer['sale_price'] !== $line['flash_sale']['sale_price'])) {
                    $changedFlashLines[$item->variant_id] = $line['flash_sale']['reason'] ?? 'campaign_unavailable';
                }
            }
            $submittedRevision = $checkoutData['quote_revision'] ?? null;
            $missingRequiredRevision = false;
            if ($submittedRevision === null) {
                $missingRequiredRevision = $draft !== null || $this->requiresQuoteRevision($tenantId);
                Log::info('Checkout submitted without a quote revision.', [
                    'tenant_id' => $tenantId,
                    'revision_required' => $missingRequiredRevision,
                ]);
            }

            if (($submittedRevision !== null && $submittedRevision !== $quotePayload['revision'])
                || ($submittedRevision === null && ($missingRequiredRevision || $changedFlashLines !== []))) {
                $message = $missingRequiredRevision
                    ? __('invoice::app.checkout.quote-required')
                    : __('invoice::app.checkout.quote-changed');
                throw new CheckoutValidationException(
                    array_filter(['quote_revision' => $message, 'flash_sale' => $changedFlashLines]), $message,
                    quote: $quotePayload,
                );
            }
            if ($session && isset($checkoutData['tender_revision'])) {
                $tenders = $this->cartService->reviewedTenders($cart, (string) $quote->totals['grand_total']);
                if (! hash_equals($tenders['tender_revision'], $checkoutData['tender_revision'])) {
                    throw CheckoutValidationException::conflict();
                }
            }
            // BE-2 item 6: loyalty is a TENDER, not a post-tax discount. It
            // never touches the order's discount_total or grand_total (which
            // must satisfy header = Σ lines); it lives in
            // `loyalty_discount_total`, lowers `payable_total`, and reduces
            // the gateway amount exactly like a gift card or wallet leg.
            $loyaltyAdjustment = $draft ? '0.00' : $this->resolveLoyaltyAdjustment($tenantId, (int) $cart->id, $quote->totals);
            if ($quote->hasVendorAgreement() && bccomp($loyaltyAdjustment, '0.00', 2) > 0) {
                $message = __('invoice::app.checkout.contract-loyalty');
                throw new CheckoutValidationException(['loyalty_adjustment' => $message], $message);
            }

            // Step 5: Group cart items by vendor (REQ-079-001)
            $groups = $this->orderGroupingService->groupByVendor($cartItems);

            $groupAllocations = $this->allocateGroupTotals($groups, $quote, $loyaltyAdjustment);
            $orderCount = count($groupAllocations);
            $subscriptionOrderPeriod = null;
            if ($this->container->bound(EntitlementServiceInterface::class)) {
                try {
                    $subscriptionOrderPeriod = $this->container->make(EntitlementServiceInterface::class)
                        ->orderPeriodForPlacement($tenantId, $orderCount);
                } catch (SubscriptionRuleViolation $e) {
                    $message = __('subscription::app.checkout-unavailable');
                    $code = $e->reason === 'order_quota_reached' ? $e->reason : NewPurchasesUnavailableException::REASON;

                    throw new CheckoutValidationException(['subscription' => $message, 'code' => $code], $message);
                }
            }

            // Keep seller eligibility stable through placement. Lock vendors in
            // a consistent order after the tenant lock, including across stores.
            $vendorIds = collect(array_keys($groups))->filter(fn ($key) => $key !== 'tenant')->map(fn ($key) => (int) $key);
            $activeVendors = DB::table('vendors')->whereIn('id', $vendorIds)
                ->where('is_active', 1)->orderBy('id')->lockForUpdate()->pluck('id')->map(fn ($id) => (int) $id);

            // One tenant lock + one COUNT for all N order numbers.
            $orderNumbers = $this->generateOrderNumbers($tenantId, $orderCount);

            // Step 6 (cont.): Reserve inventory and create one order per group
            $orders = [];
            $measurementChildren = [];
            $index = 0;
            foreach ($groupAllocations as $groupKey => $groupTotals) {
                // Group key is the vendor id, or 'tenant' for lines whose
                // product has no vendor (platform/tenant-owned).
                $vendorId = $groupKey === 'tenant' ? null : (int) $groupKey;
                if ($vendorId !== null && (! $activeVendors->containsStrict($vendorId)
                    || ! app(CommercePolicyInterface::class)->canSellVendor($tenantId, $vendorId))) {
                    throw new CheckoutValidationException(['commerce_mode' => __('tenant::app.commerce.marketplace-required')]);
                }
                if ($vendorId !== null && $this->container->bound(VendorPublicationRequirementsInterface::class)) {
                    $product = $groups[$groupKey]->first()?->variant?->product;
                    if ($product === null) {
                        throw new CheckoutValidationException(['commerce_mode' => __('tenant::app.commerce.marketplace-required')]);
                    }
                    try {
                        $this->container->make(VendorPublicationRequirementsInterface::class)->assertEligible($product);
                    } catch (ValidationException $error) {
                        throw new CheckoutValidationException($error->errors(), previous: $error);
                    }
                }

                $orders[] = $this->createOrderWithReservations(
                    $userId,
                    $tenantId,
                    $idempotencyKey,
                    $orderNumbers[$index],
                    $cart,
                    $groups[$groupKey],
                    $groupTotals,
                    [...$checkoutData, 'shipping_selection' => $shipping],
                    $vendorId,
                    $quote,
                    $subscriptionOrderPeriod,
                );
                $measurementChildren[] = ['order_id' => (int) $orders[array_key_last($orders)]->id, 'vendor_id' => $vendorId];
                $index++;
            }

            // Step 6 (cont.): freeze the cart-level Wallet / GiftCard /
            // Loyalty authorisations into per-order legs across ALL orders.
            if (! $draft) {
                $unfundedGiftCard = $this->attachTenders(
                    $tenantId, $userId, $cart, $orders, array_values($groupAllocations), $idempotencyKey,
                    $quote->revision, $this->quotes->quote($cart, $prices)->revision, (int) $shipping['id'],
                );
                $this->assertExternalPaymentWasReviewed($orders, $checkoutData, $quotePayload, $unfundedGiftCard);
            }

            $invoiceService = $this->container->make(InvoiceServiceInterface::class);
            $invoice = $invoiceService->issueForOrders($orders, $userId, $idempotencyKey);
            if ($session) {
                $invoice->forceFill(['checkout_session_id' => $session->public_id])->save();
                $session->forceFill(['confirmed_at' => now(), 'confirmation_hash' => $hash])->save();
            }
            if ($orders[0]->is_guest_checkout) {
                $phone = PhoneNormalizer::normalizePhone($checkoutData['shipping_address']['phone']);
                if ($phone === null) {
                    throw new CheckoutValidationException(['shipping_address.phone' => 'Enter a valid phone number.']);
                }
                $invoice->forceFill([
                    'guest_claim_phone_hash' => GuestPurchaseProof::fingerprint($tenantId, (int) $invoice->id, $phone),
                ])->save();
            }
            $this->reserveCoupon($cart, $invoice, $quote);
            $this->measurePlacement($measurement, $submission, (int) $invoice->id, $measurementChildren);
            if ($subscriptionOrderPeriod !== null) {
                EvaluateSubscriptionQuotaWarning::dispatch($tenantId, 'orders')->afterCommit();
            }

            // issueForOrders() links orders via a bulk UPDATE; mirror that on
            // the in-memory models so OrderPlaced listeners see invoice_id
            // without a fresh() per order.
            foreach ($orders as $order) {
                $order->forceFill(['invoice_id' => $invoice->id])->syncOriginal();
                app(WebhookPublicationInterface::class)->publishAfterCommit(new OrderPlaced($order));
            }

            if ($this->container->bound(PaymentOperationInterface::class)) {
                $this->container->make(PaymentOperationInterface::class)->stage($invoice, $checkoutData['payment_method'] ?? null);
            }

            // Step 9: the cart's lines are now immutable order snapshots â€”
            // empty it inside the transaction so a rollback restores it.
            if ($draft) {
                $placedAt = now();
                $draft->update(['invoice_id' => $invoice->id, 'placed_at' => $placedAt]);
                $this->drafts->suppressReminder($draft, $placedAt);
            } else {
                $this->cartService->clearAfterCheckout($cart);
            }

            $created = true;

            return $invoice;
        });

        $invoice->loadMissing(self::INVOICE_GRAPH);

        if (! $created) {
            return new CheckoutResult(
                invoice: $invoice,
                created: false,
                payment: $this->latestPaymentFor($invoice),
                paymentUnavailable: false,
            );
        }

        // Step 10: payment runs strictly AFTER the commit â€” the orders and
        // invoice are durable regardless of what the gateway does next.
        return $this->initiatePayment($invoice, $checkoutData['payment_method'] ?? null);
    }

    private function validatedPrices(Cart $cart): array
    {
        $validation = $this->cartService->validate($cart);
        if (! $validation->ready) {
            throw new CheckoutValidationException($validation->issues, 'Cart validation failed.');
        }
        $items = $cart->exists ? $cart->items()->with(['variant.product', 'variant.image'])->orderBy('id')->get() : $cart->items;
        if ($items->isEmpty()) {
            throw new CheckoutValidationException([], 'Cart is empty.');
        }
        $cart->setRelation('items', $items);
        $prices = $this->quotes->priceLines($cart, $items);
        foreach ($prices as $line) {
            if (($line['quote']->source['resolved'] ?? true) === false) {
                throw new CheckoutValidationException(['items' => __('cart::app.cart-item.not-found')], 'A cart item is unavailable.');
            }
        }
        $cart->setAttribute('subtotal', $this->quotes->quote($cart, $prices)->shippingBasis());

        return $prices;
    }

    private function draftQuote(OrderDraft $draft, CartQuote $quote, array $data, array $shipping): array
    {
        $address = $data['shipping_address'];
        ksort($address);
        unset($shipping['name']);

        return [
            ...$quote->toArray(),
            'revision' => hash('sha256', json_encode([$draft->public_id, $quote->revision, $address, $shipping], JSON_THROW_ON_ERROR)),
        ];
    }

    private function requiresQuoteRevision(int $tenantId): bool
    {
        $tenants = array_map('trim', explode(',', (string) config('invoice.require_quote_revision_tenants', '')));

        return in_array('*', $tenants, true) || in_array((string) $tenantId, $tenants, true);
    }

    /** A validated request is an attempt, separate from the later placement transaction and gateway result. */
    private function measurementSubmission(int $userId, int $tenantId, string $key): array
    {
        if (request()->attributes->get('shopping_measurement.disabled', false)
            || ! $this->container->bound(ShoppingMeasurementRequestContextInterface::class)
            || ! $this->container->bound(ShoppingFunnelRecorderInterface::class)
            || ! $this->container->bound(CartMeasurementReadInterface::class)) {
            return [null, null];
        }
        try {
            // This is only a telemetry replay precheck; the locked check below remains authoritative.
            if (Invoice::query()->where('tenant_id', $tenantId)->where('user_id', $userId)
                ->where('idempotency_key', $key)->exists()) {
                return [null, null];
            }
            $context = $this->container->make(ShoppingMeasurementRequestContextInterface::class)->forRequest(request());
            ShoppingMeasurementTransaction::assertUsable();
            if (! $context || $context->tenantId !== $tenantId || $context->ownerUserId !== $userId) {
                return [null, null];
            }
            $cart = $this->container->make(CartMeasurementReadInterface::class)->snapshot($userId, $tenantId);
            if (! $cart || $cart['user_id'] !== $userId) {
                return [null, null];
            }
            $receipt = DB::transaction(fn () => $this->container->make(ShoppingFunnelRecorderInterface::class)
                ->checkoutSubmitted($context, $cart['cart_id'], $key, $cart['vendor_ids']));
            ShoppingMeasurementTransaction::assertUsable();

            return [$context, $receipt];
        } catch (\Throwable $error) {
            ShoppingMeasurementTransaction::failed($error);

            return [null, null];
        }
    }

    /** Optional savepoint failure cannot abort the financial transaction or leave an orphan placement fact. */
    private function measurePlacement(?ShoppingJourneyContext $context, ?int $receipt, int $invoiceId, array $children): void
    {
        if (! $context || request()->attributes->get('shopping_measurement.disabled', false)) {
            return;
        }
        try {
            DB::transaction(fn () => $this->container->make(ShoppingFunnelRecorderInterface::class)
                ->invoicePlaced($context, $receipt, $invoiceId, $children));
            ShoppingMeasurementTransaction::assertUsable();
        } catch (\Throwable $error) {
            ShoppingMeasurementTransaction::failed($error);
        }
    }

    // ---------------------------------------------------------------------
    // Step implementations
    // ---------------------------------------------------------------------

    /**
     * Lock the buyer's cart for this tenant. An expired cart is rejected
     * outright (its lines would be lazily wiped by CartService::list() on
     * the next read anyway) rather than silently converted into orders.
     */
    protected function getActiveCart(int $userId, int $tenantId, int $cartId): Cart
    {
        $cart = Cart::where('tenant_id', $tenantId)->whereKey($cartId)
            ->where('user_id', $userId)
            ->lockForUpdate()
            ->first();

        if (! $cart) {
            throw new CheckoutValidationException([], 'No active cart found.');
        }

        if ($cart->isExpired()) {
            throw new CheckoutValidationException(
                ['cart' => 'Cart has expired.'],
                'Cart has expired.',
            );
        }

        return $cart->load('items');
    }

    protected function validateAddresses(array $checkoutData): void
    {
        if (empty($checkoutData['shipping_address']) || ! is_array($checkoutData['shipping_address'])) {
            throw new CheckoutValidationException(
                ['shipping_address' => 'Shipping address is required.'],
                'Shipping address is required.',
            );
        }

        $required = ['first_name', 'last_name', 'address_line_1', 'city', 'country'];
        foreach ($required as $field) {
            if (empty($checkoutData['shipping_address'][$field])) {
                throw new CheckoutValidationException(
                    ["shipping_address.{$field}" => 'Shipping address '.str_replace('_', ' ', $field).' is required.'],
                    'Shipping address validation failed.',
                );
            }
        }

        // Billing address is optional â€” fall back to shipping
        if (! empty($checkoutData['billing_address']) && is_array($checkoutData['billing_address'])) {
            foreach ($required as $field) {
                if (empty($checkoutData['billing_address'][$field])) {
                    throw new CheckoutValidationException(
                        ["billing_address.{$field}" => 'Billing address '.str_replace('_', ' ', $field).' is required.'],
                        'Billing address validation failed.',
                    );
                }
            }
        }
    }

    private function shippingOptions(Cart $cart, array $checkoutData): array
    {
        $cart->loadMissing('items.variant.product');
        foreach ($cart->items->pluck('variant.product.vendor_id')->filter()->unique() as $vendorId) {
            $reason = app(VendorFulfillment::class)->unavailableReason((int) $cart->tenant_id, (int) $vendorId, $checkoutData['shipping_address']);
            if ($reason !== null) {
                throw new CheckoutValidationException(['shipping_address' => $reason], $reason);
            }
        }
        try {
            return $this->container->make(ShippingEstimatorInterface::class)->estimate($cart, $checkoutData['shipping_address']);
        } catch (\Throwable $exception) {
            report($exception);
            $message = __('invoice::app.checkout.shipping-unavailable');
            throw new CheckoutValidationException(['shipping_method_id' => $message], $message, 503, $exception);
        }
    }

    private function selectedShippingOption(array $options, array $checkoutData): array
    {
        $methodId = $checkoutData['shipping_method_id'] ?? null;
        foreach ($options as $option) {
            if ($methodId === null || (int) $option['id'] !== (int) $methodId) {
                continue;
            }
            if (isset($checkoutData['quoted_shipping_cost'])
                && bccomp((string) $option['cost'], (string) $checkoutData['quoted_shipping_cost'], 2) !== 0) {
                break;
            }

            return [
                'id' => (int) $option['id'],
                'name' => $option['name'] ?? null,
                'cost' => (string) $option['cost'],
                'eta_min_days' => $option['eta_min_days'] ?? null,
                'eta_max_days' => $option['eta_max_days'] ?? null,
                'rate_context' => $option['rate_context'] ?? null,
            ];
        }

        $message = __('invoice::app.checkout.shipping-reselect');
        throw new CheckoutValidationException(['shipping_method_id' => $message], $message);
    }

    /**
     * Sum the exact line allocations within each vendor order. Loyalty is a
     * cart-level TENDER (BE-2 item 6): it is split across orders by
     * pre-loyalty grand total share and carried in its own
     * `loyalty_adjustment` bucket — it is never folded into
     * `discount_total`, and it never reduces `grand_total`, so the header
     * invariant (subtotal − discount_total + tax_total + shipping_total ==
     * grand_total) holds on every order and on the invoice built from them.
     */
    protected function allocateGroupTotals(array $groups, CartQuote $quote, string $loyaltyAdjustment): array
    {
        $result = [];
        $preLoyaltyGrands = [];
        foreach ($groups as $key => $items) {
            $totals = array_fill_keys([
                'subtotal', 'discount_total', 'coupon_discount', 'coupon_shipping_discount',
                'tax_total', 'shipping_total', 'grand_total',
            ], '0.00');
            foreach ($items as $item) {
                $line = $quote->lines[$item->id];
                foreach ($totals as $field => $amount) {
                    $totals[$field] = bcadd($amount, $line[$field], 2);
                }
            }

            $result[$key] = $totals;
            $preLoyaltyGrands[$key] = $this->clampNegative(bcsub($totals['grand_total'], $totals['shipping_total'], 2));
        }

        foreach ($this->allocateProportionally($preLoyaltyGrands, $loyaltyAdjustment, $preLoyaltyGrands) as $key => $loyalty) {
            $result[$key]['loyalty_adjustment'] = $loyalty;
        }

        return $result;
    }

    /**
     * Proportionally allocates `$total` across `$weights` (by each key's
     * share of the weight sum), guaranteeing the allocated amounts sum to
     * exactly `$total`: non-last shares are truncated, and the last key
     * absorbs the remainder.
     *
     * When `$caps` is given, no key receives more than its cap; overflow is
     * pushed to keys that still have headroom (in key order). Callers only
     * pass caps whose sum is >= `$total`, so the redistribution always
     * converges and the exact-sum guarantee holds.
     *
     * @param  array<int|string, string>  $weights
     * @param  array<int|string, string>|null  $caps
     * @return array<int|string, string>
     */
    protected function allocateProportionally(array $weights, string $total, ?array $caps = null): array
    {
        $weightSum = array_reduce($weights, fn (string $carry, string $w): string => bcadd($carry, $w, 2), '0.00');

        $keys = array_keys($weights);
        $allocated = [];
        $runningTotal = '0.00';

        foreach ($keys as $index => $key) {
            $isLast = $index === count($keys) - 1;

            if ($isLast) {
                $share = $this->clampNegative(bcsub($total, $runningTotal, 2));
            } elseif (bccomp($weightSum, '0.00', 2) === 0) {
                // No weight anywhere (e.g. every line is free) â€” split evenly.
                $share = bcdiv($total, (string) count($keys), 2);
            } else {
                // (total Ã— weight) / sum, truncated at 2dp â€” never over-allocates.
                $share = bcdiv(bcmul($total, $weights[$key], 4), $weightSum, 2);
            }

            if ($caps !== null && bccomp($share, $caps[$key], 2) > 0) {
                $share = $caps[$key];
            }

            $allocated[$key] = $share;
            $runningTotal = bcadd($runningTotal, $share, 2);
        }

        // Caps may have left a shortfall (a capped key could not take its
        // full share) â€” spread it across keys that still have headroom.
        if ($caps !== null) {
            $shortfall = bcsub($total, $runningTotal, 2);

            foreach ($keys as $key) {
                if (bccomp($shortfall, '0.00', 2) <= 0) {
                    break;
                }

                $headroom = bcsub($caps[$key], $allocated[$key], 2);
                if (bccomp($headroom, '0.00', 2) <= 0) {
                    continue;
                }

                $extra = bccomp($headroom, $shortfall, 2) < 0 ? $headroom : $shortfall;
                $allocated[$key] = bcadd($allocated[$key], $extra, 2);
                $shortfall = bcsub($shortfall, $extra, 2);
            }
        }

        return $allocated;
    }

    /**
     * Resolve Loyalty's authorized adjustment for this cart, capped at the
     * quoted grand total after excluding shipping.
     *
     * BE-2 item 6: the returned value is a TENDER amount — the caller keeps
     * it out of `discount_total` and `grand_total` and instead lowers
     * `payable_total` / the gateway amount with it.
     */
    protected function resolveLoyaltyAdjustment(int $tenantId, int $cartId, array $totals): string
    {
        if (! interface_exists(LoyaltyCheckoutInterface::class)) {
            return '0.00';
        }

        $eligibleTotal = $this->clampNegative(bcsub($totals['grand_total'], $totals['shipping_total'] ?? '0.00', 2));

        try {
            $value = $this->container->make(LoyaltyCheckoutInterface::class)
                ->activeAdjustmentForCart($tenantId, $cartId, $eligibleTotal);
        } catch (BindingResolutionException) {
            return '0.00';
        }

        $value = $this->clampNegative((string) $value);

        return bccomp($value, $eligibleTotal, 2) > 0 ? $eligibleTotal : $value;
    }

    /**
     * BE-2 item 9: the quote's net payable — what the buyer still has to pay
     * through the external gateway after wallet, gift cards and loyalty.
     *
     * Same waterfall `PaymentService::invoiceExternalPaymentDue()` applies to
     * the frozen orders (grand → loyalty → gift cards → wallet, each capped
     * at what remains, clamped at zero). At quote time the tenders are still
     * cart-level holds, so their cart-level equivalents are read through the
     * same port interfaces checkout attaches from. Deterministic per quote
     * revision: the same cart + revision + tenders always produce the same
     * payable, so a storefront displaying this value stays consistent with
     * the `quote_revision` it submits.
     */
    protected function quotedPayableTotal(int $tenantId, int $userId, Cart $cart, CartQuote $quote): string
    {
        $payable = (string) $quote->totals['grand_total'];

        $loyalty = $this->resolveLoyaltyAdjustment($tenantId, (int) $cart->id, $quote->totals);
        $payable = $this->clampNegative(bcsub($payable, $loyalty, 2));
        if (bccomp($payable, '0.00', 2) === 0) {
            return '0.00';
        }

        try {
            $giftCards = $this->container->make(GiftCardCheckoutInterface::class);
            $requestedTotal = $giftCards->cartApplications($tenantId, (int) $cart->id)
                ->reduce(static fn (string $carry, $application): string => bcadd($carry, (string) $application->requested_amount, 2), '0.00');
            $payable = $this->clampNegative(bcsub($payable, bccomp($requestedTotal, $payable, 2) > 0 ? $payable : $requestedTotal, 2));
        } catch (BindingResolutionException) {
            // GiftCard module is optional.
        }
        if (bccomp($payable, '0.00', 2) === 0) {
            return '0.00';
        }

        try {
            $wallet = $this->container->make(WalletCheckoutInterface::class);
            $hold = $this->clampNegative((string) $wallet->activeAdjustmentForCart($tenantId, (int) $cart->id, $userId, (int) $cart->currency_id));
            $payable = $this->clampNegative(bcsub($payable, bccomp($hold, $payable, 2) > 0 ? $payable : $hold, 2));
        } catch (BindingResolutionException) {
            // Wallet module is optional.
        }

        return $payable;
    }

    /**
     * Create immutable order snapshot + inventory reservations inside the
     * same transaction. Any failure aborts everything (no partial order,
     * no dangling reservation).
     *
     * 079-multi-vendor-checkout: `$cartItems` is one vendor group's items,
     * not the whole cart, and `$totals` is that group's own allocated share
     * (see `allocateGroupTotals()`). `$orderNumber` comes from the batch
     * handed out by `generateOrderNumbers()`. Tender attachment is NOT done
     * here â€” the order is created with its full grand total as the payable
     * and external amounts, and attachTenders() lowers `external_payment_due`
     * once every order exists and the cart-level tenders can be split.
     *
     * `$vendorId` is the group's vendor (NULL for the 'tenant' group) and is
     * written to `orders.vendor_id` â€” the order-level ownership snapshot.
     */
    protected function createOrderWithReservations(
        int $userId,
        int $tenantId,
        string $idempotencyKey,
        string $orderNumber,
        Cart $cart,
        $cartItems,
        array $totals,
        array $checkoutData,
        ?int $vendorId,
        CartQuote $quote,
        ?string $subscriptionOrderPeriod = null,
    ): Order {
        $benefitsFromCoupon = bccomp(bcadd($totals['coupon_discount'], $totals['coupon_shipping_discount'], 2), '0.00', 2) > 0;

        // Create the Order row first (needed as referenceable for inventory).
        // BE-2 item 6: snapshot v4 = v3's exact per-line allocation plus
        // loyalty as a TENDER. `grand_total` stays pre-loyalty (header = Σ
        // lines); `payable_total` carries the loyalty reduction, and the
        // gift-card / wallet waterfall lowers `external_payment_due` from
        // there.
        $loyaltyAdjustment = (string) ($totals['loyalty_adjustment'] ?? '0.00');
        $payableTotal = $this->clampNegative(bcsub((string) $totals['grand_total'], $loyaltyAdjustment, 2));
        $fulfillmentLocation = null;
        $fulfillment = app(VendorFulfillment::class);
        if ($vendorId !== null && $fulfillment->hasBranchRestrictions($tenantId, $vendorId)) {
            $locations = InventoryLocation::query()->where('inventory_locations.tenant_id', $tenantId)
                ->availableForCheckout()->inCheckoutOrder()->select('inventory_locations.*');
            $fulfillmentLocation = $fulfillment->scopeLocations($locations, $vendorId)->first();
            if ($fulfillmentLocation === null) {
                throw new CheckoutValidationException(['fulfillment' => __('vendor::fulfillment.no-location')]);
            }
        }
        $fulfillmentLocation ??= $this->inventoryService->getDefaultLocation($tenantId);

        $order = Order::create([
            'pricing_snapshot_version' => 4,
            'is_guest_checkout' => (int) ($cart->user?->is_guest ?? 0),
            'tenant_id' => $tenantId,
            'tenant_branch_id' => $fulfillmentLocation->tenant_branch_id,
            'fulfillment_location_id' => $fulfillmentLocation->id,
            'subscription_order_period_start' => $subscriptionOrderPeriod,
            'user_id' => $userId,
            'vendor_id' => $vendorId,
            'order_number' => $orderNumber,
            'notes' => $checkoutData['notes'] ?? null,
            'status' => OrderStatus::PENDING,
            'currency_id' => $cart->currency_id,
            'subtotal' => $totals['subtotal'],
            'discount_total' => $totals['discount_total'],
            'loyalty_discount_total' => $totals['loyalty_adjustment'],
            'coupon_id' => $benefitsFromCoupon ? $quote->coupon?->couponId : null,
            'coupon_code' => $benefitsFromCoupon ? $quote->coupon?->code : null,
            'coupon_discount' => $totals['coupon_discount'],
            'coupon_shipping_discount' => $totals['coupon_shipping_discount'],
            'tax_total' => $totals['tax_total'],
            'shipping_total' => $totals['shipping_total'],
            'shipping_selection' => $checkoutData['shipping_selection'],
            'grand_total' => $totals['grand_total'],
            'payable_total' => $payableTotal,
            'gift_card_total' => '0.00',
            'wallet_total' => '0.00',
            'external_payment_due' => $payableTotal,
            'payment_status' => PaymentStatus::PENDING,
            'shipping_status' => ShippingStatus::PENDING,
            'idempotency_key' => $idempotencyKey,
            'placed_at' => now(),
        ]);

        foreach ($cartItems as $item) {
            $line = $quote->lines[$item->id];
            $productId = $item->variant?->product_id ?? $item->product_id;

            // Immutable vendor-ownership snapshot (AUTH-001): Refund and
            // other downstream modules must authorize/report from this
            // frozen value, not from a live join to the mutable/deletable
            // Product row. Lines always agree with the order's vendor; the
            // product lookup is only a fallback for the tenant group.
            $lineVendorId = $vendorId
                ?? $item->variant?->product?->vendor_id;

            // Snapshot image chain: variant image â†’ product primary image â†’
            // the cart line's own image_url. Without the product fallback
            // every seeded order item froze with a null image.
            $imageUrl = $item->variant?->image?->url
                ?? $item->variant?->product?->image_url
                ?? $item->image_url
                ?? null;

            $priceList = $quote->priceListSnapshotForItem((int) $item->id);
            $agreement = $priceList['vendor_agreement'] ?? null;
            if ($agreement !== null && (int) $lineVendorId !== (int) $agreement['vendor_id']) {
                throw new CheckoutValidationException(['items' => __('cart::app.cart-item.not-found')], 'A cart item is unavailable.');
            }
            $orderItem = OrderItem::create([
                'order_id' => $order->id,
                'tenant_id' => $tenantId,
                'flash_sale_product_id' => $line['flash_sale_product_id'],
                'variant_id' => $item->variant_id,
                'product_id' => $productId,
                'vendor_id' => $lineVendorId,
                'product_name' => $item->variant?->product?->name ?? $item->product_name ?? '',
                'variant_name' => $item->variant?->name ?? '',
                'sku' => $item->variant?->sku ?? $item->sku ?? '',
                'unit_price' => $line['unit_price'],
                'unit_discount' => $line['unit_discount'],
                'tax_amount' => $line['unit_tax'],
                'checkout_base_total' => $line['subtotal'],
                'checkout_line_discount' => $line['line_discount_total'],
                'checkout_tax_total' => $line['tax_total'],
                'price_list_snapshot' => $priceList,
                'loyalty_catalog_snapshot' => [
                    'brand_id' => $item->variant?->product?->brand_id,
                    'category_ids' => $item->variant?->product?->categories?->modelKeys() ?? [],
                ],
                'coupon_discount' => $line['coupon_discount'],
                'tenant_coupon_funding' => $lineVendorId === null ? '0.00' : $line['coupon_discount'],
                'tenant_price_list_funding' => $agreement === null ? null
                    : bcmul($agreement['tenant_funding_per_unit'], (string) $line['quantity'], 2),
                'quantity' => (int) ($item->quantity ?? 1),
                'line_total' => $line['paid_goods'],
                'image_url' => $imageUrl,
            ]);
            if ($line['flash_sale_product_id'] !== null) {
                try {
                    $this->container->make(FlashSaleAllocationInterface::class)->reserve(
                        $tenantId, (int) $order->id, (int) $orderItem->id, $line['flash_sale_product_id'],
                        (int) $item->variant_id, $userId, $line['quantity'], (int) $order->currency_id,
                        $line['flash_sale_base_price'], $line['flash_discount'], now(),
                    );
                } catch (FlashSaleCapacityUnavailable $error) {
                    $message = __('invoice::app.checkout.quote-changed');
                    throw new CheckoutValidationException(['quote_revision' => $message, 'flash_sale' => [$error->variantId => $error->reason]], $message, 422, $error);
                }
            }
        }

        // Create OrderAddress snapshots
        $shippingAddress = $checkoutData['shipping_address'];
        $this->createAddressSnapshot($order, $tenantId, 'shipping', $shippingAddress);

        $billingAddress = $checkoutData['billing_address'] ?? $checkoutData['shipping_address'];
        $this->createAddressSnapshot($order, $tenantId, 'billing', $billingAddress);

        // Reserve inventory per line (inside same transaction).
        // reserve() is idempotent on the referenceable â€” safe for retries.
        foreach ($cartItems as $item) {
            $this->inventoryService->reserve(
                (int) $item->variant_id,
                (int) ($item->quantity ?? 1),
                $order, // Order is the referenceable â€” links reservation to this order
                $tenantId,
                (int) $fulfillmentLocation->id,
            );
        }

        return $order;
    }

    // ---------------------------------------------------------------------
    // Tender attachment: cart-level authorisations â†’ per-order legs
    // ---------------------------------------------------------------------

    /**
     * Freeze the buyer's cart-level Wallet / GiftCard / Loyalty authorisations
     * onto the N orders just created.
     *
     * Waterfall per order (identical to the single-order semantics each
     * producer was built for): `payable_total = grand_total` (the loyalty
     * *discount* is already inside it) â†’ gift cards reduce it â†’ Wallet
     * reduces what is left â†’ `external_payment_due` is what the gateway
     * charges. Each tender is split across orders proportionally to that
     * order's remaining payable at its step, capped at it, with the exact-sum
     * guarantee of allocateProportionally(), so:
     *
     *  - SUM(order.gift_card_total) == what GiftCard actually reserved,
     *  - SUM(order.wallet_total)   == the cart's Wallet hold (else Wallet
     *    refuses the split â€” the same tender-mismatch conflict the single-
     *    order path raises when a hold has gone stale),
     *  - every order's `external_payment_due` is its true gateway share, so
     *    a vendor's commission/settlement basis is no longer skewed by a
     *    tender that happened to land entirely on the first order.
     *
     * Order of application also matters for refunds: a refund on ANY child
     * order can now restore that order's own gift-card / wallet legs, where
     * before only the first order carried any.
     *
     * N = 1 keeps the producers' original single-order entry points so the
     * common case is byte-for-byte the pre-existing behaviour.
     *
     * @param  list<Order>  $orders  In the same order as `$groupAllocations`.
     * @param  list<array{grand_total: string, loyalty_adjustment: string}>  $groupAllocations
     */
    protected function attachTenders(int $tenantId, int $userId, Cart $cart, array $orders, array $groupAllocations, string $idempotencyKey, ?string $quoteRevision = null, ?string $baseQuoteRevision = null, ?int $shippingMethodId = null): string
    {
        $unfundedGiftCard = $this->attachGiftCardTenders($tenantId, $userId, $cart, $orders, $idempotencyKey);
        $this->attachLoyaltyTenders($tenantId, $cart, $orders, $groupAllocations);
        $this->attachWalletTenders($tenantId, $userId, $cart, $orders, $idempotencyKey, $quoteRevision, $baseQuoteRevision, $shippingMethodId);

        return $unfundedGiftCard;
    }

    /** Refuse a larger external charge while placement and holds are still reversible. */
    private function assertExternalPaymentWasReviewed(array $orders, array $checkoutData, array $quote, string $unfundedGiftCard): void
    {
        $due = array_reduce($orders, static fn (string $sum, Order $order): string => bcadd($sum, (string) $order->external_payment_due, 2), '0.00');
        $reviewed = $checkoutData['quoted_external_payment_due'] ?? null;
        $increased = $reviewed === null
            ? bccomp($unfundedGiftCard, '0.00', 2) > 0
            : bccomp($due, (string) $reviewed, 2) !== 0;
        if (! $increased) {
            return;
        }

        $message = __('invoice::app.checkout.quote-changed');
        throw new CheckoutValidationException(
            ['external_payment_due' => $message],
            $message,
            quote: [...$quote, 'external_payment_due' => $due],
        );
    }

    /**
     * Gift cards: the cart's applications carry one `requested_amount` per
     * card. Capacity G = min(Î£ requested, Î£ payable) is allocated across
     * orders by payable share (capped at each order's payable); each order
     * then reserves its share against the cards' *remaining* requested
     * amounts, in card order, through GiftCard's own per-order reserve() â€”
     * the producer needs no change. What a card actually yields can be less
     * than planned (stale application, card partly drained elsewhere); the
     * order records what was really reserved, and the shortfall simply
     * stays in that order's `external_payment_due`, exactly as it would on
     * a single-order checkout.
     *
     * @param  list<Order>  $orders
     */
    protected function attachGiftCardTenders(int $tenantId, int $userId, Cart $cart, array $orders, string $idempotencyKey): string
    {
        try {
            $giftCards = $this->container->make(GiftCardCheckoutInterface::class);
        } catch (BindingResolutionException) {
            return '0.00'; // GiftCard module is optional
        }

        $applications = $giftCards->cartApplications($tenantId, (int) $cart->id);
        if ($applications->isEmpty()) {
            return '0.00';
        }

        $payables = array_map(static fn (Order $order): string => (string) $order->payable_total, $orders);
        $payableTotal = array_reduce($payables, static fn (string $sum, string $value): string => bcadd($sum, $value, 2), '0.00');
        $preview = $giftCards->previewCart($tenantId, $userId, (int) $cart->id, (int) $cart->currency_id, $payableTotal);

        $requestedTotal = '0.00';
        $publicIdByCardId = [];
        foreach ($applications as $application) {
            $requestedTotal = bcadd($requestedTotal, (string) $application->requested_amount, 2);
            if ($application->giftCard !== null) {
                $publicIdByCardId[(int) $application->gift_card_id] = (string) $application->giftCard->public_id;
            }
        }
        $expected = bccomp($requestedTotal, $payableTotal, 2) < 0 ? $requestedTotal : $payableTotal;
        $capacity = $preview['gift_card_total'];

        if (bccomp($capacity, '0.00', 2) <= 0) {
            return $expected;
        }

        // Use the same pricing and card order as the buyer's quote. Invalid
        // or unusable applications contribute zero and stay removable in Cart.
        $remaining = array_column($preview['applications'], 'amount', 'public_id');
        $shares = count($orders) === 1
            ? [$capacity]
            : $this->allocateProportionally($payables, $capacity, $payables);

        $reservedTotal = '0.00';
        foreach ($orders as $index => $order) {
            $share = $shares[$index];
            if (bccomp($share, '0.00', 2) <= 0) {
                continue;
            }

            $legApplications = [];
            foreach ($remaining as $publicId => $amount) {
                if (bccomp($amount, '0.00', 2) > 0) {
                    $legApplications[] = new GiftCardApplicationData($publicId, $amount);
                }
            }
            if ($legApplications === []) {
                break; // every card's requested amount is used up
            }

            $result = $giftCards->reserve(
                $tenantId,
                (int) $order->currency_id,
                $share,
                $legApplications,
                'order:'.$order->id.':'.hash('sha256', $idempotencyKey),
                (int) $cart->id,
                (int) $order->id,
                $userId,
            );

            foreach ($result->reservations as $reservation) {
                $publicId = $publicIdByCardId[(int) $reservation->gift_card_id] ?? null;
                if ($publicId !== null) {
                    $remaining[$publicId] = $this->clampNegative(bcsub($remaining[$publicId], (string) $reservation->amount, 2));
                }
            }

            $reserved = bcadd((string) $result->reservedTotal, '0', 2);
            $reservedTotal = bcadd($reservedTotal, $reserved, 2);
            $order->forceFill([
                'gift_card_total' => $reserved,
                'external_payment_due' => $this->clampNegative(bcsub((string) $order->payable_total, $reserved, 2)),
            ])->save();
        }

        return $this->clampNegative(bcsub($expected, $reservedTotal, 2));
    }

    /**
     * Loyalty: the *value* was already split per group by
     * allocateGroupTotals(); here the *points reservation* follows it, so
     * consume() on each order debits exactly the points that order's
     * discount represents. N = 1 uses the original attachOrder().
     *
     * @param  list<Order>  $orders
     * @param  list<array{loyalty_adjustment: string}>  $groupAllocations
     */
    protected function attachLoyaltyTenders(int $tenantId, Cart $cart, array $orders, array $groupAllocations): void
    {
        if (count($orders) === 1) {
            $this->attachLoyaltyReservation($tenantId, (int) $cart->id, (int) $orders[0]->id,
                (string) ($groupAllocations[0]['loyalty_adjustment'] ?? $orders[0]->loyalty_discount_total ?? '0.00'));

            return;
        }

        if (! interface_exists(LoyaltyCheckoutInterface::class)) {
            return;
        }

        $legs = [];
        foreach ($orders as $index => $order) {
            $legs[] = [
                'order_id' => (int) $order->id,
                'value' => (string) ($groupAllocations[$index]['loyalty_adjustment'] ?? '0.00'),
            ];
        }

        try {
            $this->container->make(LoyaltyCheckoutInterface::class)->attachOrders($tenantId, (int) $cart->id, $legs);
        } catch (BindingResolutionException) {
            // Loyalty module is disabled; checkout remains available.
        }
    }

    /**
     * Wallet: the cart hold is split across orders proportionally to each
     * order's post-gift-card `external_payment_due`, capped at it. If the
     * hold exceeds what the orders can absorb (it went stale â€” e.g. a gift
     * card was applied after Wallet was reserved) the legs cannot sum to
     * the hold and Wallet raises the same tender-mismatch conflict the
     * single-order path does; the buyer re-applies Wallet. N = 1 uses the
     * original attachOrder() path.
     *
     * @param  list<Order>  $orders
     */
    protected function attachWalletTenders(int $tenantId, int $userId, Cart $cart, array $orders, string $idempotencyKey, ?string $quoteRevision = null, ?string $baseQuoteRevision = null, ?int $shippingMethodId = null): void
    {
        if (strlen($idempotencyKey) > 128) {
            $idempotencyKey = hash('sha256', $idempotencyKey);
        }
        if (count($orders) === 1) {
            $this->attachWalletReservation($orders[0], $cart, $idempotencyKey, $quoteRevision, $baseQuoteRevision, $shippingMethodId);

            return;
        }

        try {
            $wallet = $this->container->make(WalletCheckoutInterface::class);
        } catch (BindingResolutionException) {
            return; // Wallet module is optional
        }

        $walletAmount = $wallet->activeAdjustmentForCart($tenantId, (int) $cart->id, $userId, (int) $cart->currency_id);
        if (bccomp($walletAmount, '0.00', 2) <= 0) {
            return;
        }

        $remainders = array_map(static fn (Order $order): string => (string) $order->external_payment_due, $orders);
        $available = array_reduce($remainders, fn (string $sum, string $leg): string => bcadd($sum, $leg, 2), '0.00');
        if (bccomp($walletAmount, $available, 2) > 0) {
            throw WalletStateConflictException::forCode('wallet-policy-stale', 'wallet::app.wallet-policy-stale');
        }
        $shares = $this->allocateProportionally($remainders, $walletAmount, $remainders);

        $legs = [];
        $canonical = [];
        foreach ($orders as $index => $order) {
            $external = $this->clampNegative(bcsub($remainders[$index], $shares[$index], 2));
            $legs[] = new WalletOrderTenderLeg(
                orderId: (int) $order->id,
                eligibleRemainder: $remainders[$index],
                walletAmount: $shares[$index],
                externalAmount: $external,
            );
            $canonical[] = "{$order->id}:{$remainders[$index]}:{$shares[$index]}:{$external}";
        }

        $splitKey = 'order-wallet-split:'.$tenantId.':'.(int) $cart->id.':'.$idempotencyKey;

        $wallet->attachOrders(new WalletAttachOrdersData(
            tenantId: $tenantId,
            userId: $userId,
            cartId: (int) $cart->id,
            currencyId: (int) $orders[0]->currency_id,
            legs: $legs,
            idempotencyKey: $splitKey,
            payloadHash: SourceEventKeyBuilder::payloadHash("split|{$tenantId}|{$userId}|{$cart->id}|{$walletAmount}|".implode('|', $canonical)),
            paymentAttemptKey: $idempotencyKey,
            baseQuoteRevision: $baseQuoteRevision,
            shippingMethodId: $shippingMethodId,
            quoteRevision: $quoteRevision,
            correlationId: $idempotencyKey,
        ));

        foreach ($orders as $index => $order) {
            $order->forceFill([
                'wallet_total' => $shares[$index],
                'external_payment_due' => $this->clampNegative(bcsub($remainders[$index], $shares[$index], 2)),
            ])->save();
        }
    }

    private function reserveCoupon(Cart $cart, Invoice $invoice, CartQuote $quote): void
    {
        if ($quote->coupon === null) {
            return;
        }

        try {
            $redemptions = $this->container->make(CouponRedemptionServiceInterface::class);
        } catch (BindingResolutionException) {
            $this->rejectCoupon(CouponRejectionReason::NOT_FOUND);
        }

        $result = $redemptions->reserveForInvoice(
            (int) $cart->tenant_id,
            (int) $cart->user_id,
            (int) $invoice->id,
            $quote->coupon,
            (int) $cart->currency_id,
        );
        if (! $result->redeemed) {
            $this->rejectCoupon($result->reason ?? CouponRejectionReason::NOT_FOUND);
        }
    }

    private function rejectCoupon(CouponRejectionReason $reason): never
    {
        $message = $reason->label();
        throw new CheckoutValidationException(['coupon_code' => $message, 'reason_code' => $reason->value], $message);
    }

    /**
     * Move the active cart hold onto the order inside the checkout transaction.
     * A bound Loyalty module is authoritative: domain failures abort checkout
     * instead of leaving an order whose reserved value can never be consumed.
     */
    protected function attachLoyaltyReservation(int $tenantId, int $cartId, int $orderId, string $expectedValue): void
    {
        if (! interface_exists(LoyaltyCheckoutInterface::class)) {
            return;
        }

        try {
            $this->container->make(LoyaltyCheckoutInterface::class)
                ->attachOrder($tenantId, $cartId, $orderId, $expectedValue);
        } catch (BindingResolutionException) {
            // Loyalty module is disabled; checkout remains available.
        }
    }

    protected function attachWalletReservation(Order $order, Cart $cart, string $idempotencyKey, ?string $quoteRevision = null, ?string $baseQuoteRevision = null, ?int $shippingMethodId = null): void
    {
        try {
            $wallet = $this->container->make(WalletCheckoutInterface::class);
        } catch (BindingResolutionException) {
            return;
        }
        $walletAmount = $wallet->activeAdjustmentForCart((int) $order->tenant_id, (int) $cart->id, (int) $order->user_id, (int) $order->currency_id);
        if (bccomp($walletAmount, '0.00', 2) <= 0) {
            return;
        }

        $eligibleRemainder = (string) $order->external_payment_due;

        // The hold amount is NOT clamped to the remainder. Wallet's
        // attachOrder requires the attached tender to equal the reserved
        // hold exactly, so clamping here would only guarantee a confusing
        // wallet-tender-mismatch after silently changing the amount. A hold
        // larger than the remaining payable means the reservation went stale
        // (e.g. a gift card was applied after Wallet was reserved) and the
        // customer must re-apply Wallet â€” surfaced as an honest 409.
        if (bccomp($walletAmount, $eligibleRemainder, 2) > 0) {
            throw WalletStateConflictException::forCode('wallet-policy-stale', 'wallet::app.wallet-policy-stale');
        }
        $externalAmount = bcsub($eligibleRemainder, $walletAmount, 2);
        $sourceKey = 'order-wallet-attach:'.(int) $order->tenant_id.':'.(int) $order->id;
        $payloadHash = SourceEventKeyBuilder::payloadHash(
            "attach|{$order->tenant_id}|{$order->user_id}|{$order->id}|{$order->currency_id}|{$eligibleRemainder}|{$walletAmount}|{$externalAmount}"
        );

        $wallet->attachOrder(new WalletAttachOrderData(
            tenantId: (int) $order->tenant_id,
            userId: (int) $order->user_id,
            orderId: (int) $order->id,
            currencyId: (int) $order->currency_id,
            eligibleRemainder: $eligibleRemainder,
            walletAmount: $walletAmount,
            externalAmount: $externalAmount,
            idempotencyKey: $sourceKey,
            sourceEventKey: $sourceKey,
            payloadHash: $payloadHash,
            cartId: (int) $cart->id,
            paymentAttemptKey: $idempotencyKey,
            baseQuoteRevision: $baseQuoteRevision,
            shippingMethodId: $shippingMethodId,
            quoteRevision: $quoteRevision,
            correlationId: $idempotencyKey,
        ));

        $order->forceFill([
            'wallet_total' => $walletAmount,
            'external_payment_due' => $externalAmount,
        ])->save();
    }

    /**
     * Step 10: initiate payment against the umbrella invoice â€” strictly
     * AFTER the checkout transaction committed, so the gateway HTTP call
     * never runs while the tenant / invoice row locks are held and a
     * gateway failure can never roll the orders/invoice back.
     *
     *  - Port unbound (051 not shipped): degrade â€” the invoice and its
     *    orders stay pending and the result flags `paymentUnavailable`
     *    (controller â†’ 503).
     *  - Port throws (no gateway configured, unknown provider, ...): wrapped
     *    in CheckoutPaymentException carrying the committed invoice
     *    (controller â†’ 422); the buyer retries via the user pay endpoint.
     */
    protected function initiatePayment(Invoice $invoice, ?string $paymentMethod): CheckoutResult
    {
        try {
            $paymentService = $this->container->make(PaymentInitiatorInterface::class);
        } catch (BindingResolutionException $e) {
            Log::info('Payment module not available. Invoice created in pending status.', [
                'invoice_id' => $invoice->id,
                'invoice_number' => $invoice->invoice_number,
                'exception' => $e::class,
            ]);

            return new CheckoutResult(
                invoice: $invoice,
                created: true,
                payment: null,
                paymentUnavailable: true,
            );
        }

        try {
            $payment = $paymentService->initiate($invoice, $paymentMethod !== null && $paymentMethod !== '' ? $paymentMethod : null);
        } catch (\Throwable $e) {
            Log::warning('Payment initiation failed after checkout commit; invoice stays issued.', [
                'invoice_id' => $invoice->id,
                'invoice_number' => $invoice->invoice_number,
                'exception' => $e::class,
            ]);

            throw new CheckoutPaymentException($invoice, __('invoice::app.checkout.payment-failed'), $e);
        }

        return new CheckoutResult(
            invoice: $invoice,
            created: true,
            payment: $payment,
            paymentUnavailable: false,
        );
    }

    /**
     * Read local payment state on replay. Older installations without
     * the operation service fall back to the last non-failed payment.
     */
    protected function latestPaymentFor(Invoice $invoice): ?PaymentInitiationResult
    {
        if ($this->container->bound(PaymentOperationInterface::class) && $this->container->bound(PaymentInitiatorInterface::class)) {
            return $this->container->make(PaymentOperationInterface::class)->status($invoice);
        }
        if (! class_exists(Payment::class)) {
            return null;
        }

        try {
            $payment = Payment::where('tenant_id', $invoice->tenant_id)
                ->where('invoice_id', $invoice->id)
                ->where('status', '!=', PaymentStatusCode::FAILED->value)
                ->orderByDesc('id')
                ->first();
        } catch (\Throwable) {
            return null;
        }

        if ($payment === null) {
            return null;
        }

        $metadata = is_array($payment->metadata) ? $payment->metadata : [];

        return new PaymentInitiationResult(
            status: $payment->status instanceof \BackedEnum ? (string) $payment->status->value : (string) $payment->status,
            redirectUrl: isset($metadata['redirect_url']) ? (string) $metadata['redirect_url'] : null,
            gatewayReference: $payment->provider_transaction_id !== null ? (string) $payment->provider_transaction_id : null,
            isTest: ($metadata['is_test'] ?? false) === true,
            paymentId: (int) $payment->id,
            proofExpiresAt: $metadata['proof_expires_at'] ?? null,
        );
    }

    // ---------------------------------------------------------------------
    // Helpers
    // ---------------------------------------------------------------------

    protected function createAddressSnapshot(Order $order, int $tenantId, string $type, array $address): OrderAddress
    {
        return OrderAddress::create([
            'order_id' => $order->id,
            'tenant_id' => $tenantId,
            'type' => $type,
            'first_name' => $address['first_name'] ?? '',
            'last_name' => $address['last_name'] ?? '',
            'phone' => $address['phone'] ?? '',
            'address_line_1' => $address['address_line_1'] ?? '',
            'address_line_2' => $address['address_line_2'] ?? '',
            'city' => $address['city'] ?? '',
            'state' => $address['state'] ?? '',
            'country' => $address['country'] ?? '',
            'postal_code' => $address['postal_code'] ?? '',
        ]);
    }

    /**
     * Generate `$count` consecutive unique order numbers for one checkout.
     *
     * Format: {TENANT_CODE(3)}-{YYYYMM}-{SEQUENCE(5)}
     *
     * The sequence is per-tenant per-month, derived from a COUNT, so the read
     * and the subsequent inserts must be serialized per tenant or two
     * concurrent checkouts both observe the same count and generate the same
     * number â€” which the `unique(tenant_id, order_number)` constraint then
     * rejects, failing one customer's checkout outright.
     *
     * The lock is taken ONCE per checkout on the **tenant row**, not on the
     * most recent order: a lock on "the newest order this tenant/month" is a
     * no-op for the first order of a month, because `lockForUpdate()` on a
     * query matching zero rows locks nothing. The tenant row always exists,
     * so locking it gives a real serialization point in every case. The
     * surrounding DB::transaction() releases it on commit/rollback.
     *
     * One sargable COUNT (created_at range, backed by the
     * (tenant_id, created_at) index â€” not whereYear/whereMonth, which wrap
     * the column in functions and defeat the index) then hands out
     * sequence+1 .. sequence+N to the N vendor groups.
     *
     * Note: the idempotency-key lockForUpdate (in checkout()) serialises
     * *per-user*; this lock serialises *per-tenant* to prevent duplicate
     * sequence numbers across different users.
     *
     * @return list<string>
     */
    protected function generateOrderNumbers(int $tenantId, int $count): array
    {
        $tenantCode = str_pad((string) $tenantId, 3, '0', STR_PAD_LEFT);
        $now = now();
        $datePart = $now->format('Ym');

        // Serialize concurrent order-number generation for this tenant.
        DB::table('tenants')
            ->where('id', $tenantId)
            ->lockForUpdate()
            ->first();

        $sequence = Order::where('tenant_id', $tenantId)
            ->where('created_at', '>=', $now->copy()->startOfMonth())
            ->where('created_at', '<', $now->copy()->startOfMonth()->addMonth())
            ->count();

        $numbers = [];
        for ($i = 1; $i <= max(1, $count); $i++) {
            $numbers[] = "{$tenantCode}-{$datePart}-".str_pad((string) ($sequence + $i), 5, '0', STR_PAD_LEFT);
        }

        return $numbers;
    }

    protected function clampNegative(string $amount): string
    {
        return bccomp($amount, '0', 2) < 0 ? '0.00' : $amount;
    }
}
