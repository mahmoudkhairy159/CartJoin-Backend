<?php

declare(strict_types=1);

namespace Modules\Order\App\Services;

use Illuminate\Contracts\Container\BindingResolutionException;
use Illuminate\Contracts\Container\Container;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\BaseModule\App\Services\BaseService;
use Modules\Cart\App\Contracts\CartServiceInterface;
use Modules\Cart\App\Exceptions\FeatureUnavailableException;
use Modules\Cart\App\Models\Cart;
use Modules\GiftCard\App\Contracts\GiftCardCheckoutInterface;
use Modules\GiftCard\App\DTOs\GiftCardApplicationData;
use Modules\Inventory\App\Contracts\InventoryServiceInterface;
use Modules\Invoice\App\Contracts\InvoiceServiceInterface;
use Modules\Invoice\App\Models\Invoice;
use Modules\Loyalty\App\Contracts\LoyaltyCheckoutInterface;
use Modules\Order\App\Contracts\CheckoutServiceInterface;
use Modules\Order\App\Contracts\PaymentInitiatorInterface;
use Modules\Order\App\Enums\OrderStatus;
use Modules\Order\App\Enums\PaymentStatus;
use Modules\Order\App\Enums\ShippingStatus;
use Modules\Order\App\Events\OrderPlaced;
use Modules\Order\App\Exceptions\CheckoutValidationException;
use Modules\Order\App\Models\Order;
use Modules\Order\App\Models\OrderAddress;
use Modules\Order\App\Models\OrderItem;
use Modules\Order\App\Repositories\OrderItemRepository;
use Modules\Order\App\Repositories\OrderRepository;
use Modules\Product\App\Models\Product;
use Modules\Shipping\App\Contracts\ShippingCalculatorServiceInterface;
use Modules\Wallet\App\Contracts\WalletCheckoutInterface;
use Modules\Wallet\App\DTOs\Checkout\WalletAttachOrderData;
use Modules\Wallet\App\Support\SourceEventKeyBuilder;

class CheckoutService extends BaseService implements CheckoutServiceInterface
{
    public function __construct(
        protected readonly OrderRepository $orderRepository,
        protected readonly OrderItemRepository $orderItemRepository,
        protected readonly CartServiceInterface $cartService,
        protected readonly InventoryServiceInterface $inventoryService,
        protected readonly OrderGroupingService $orderGroupingService,
        protected readonly Container $container,
    ) {}

    protected function getRepository(): CustomBaseRepository
    {
        return $this->orderRepository;
    }

    /**
     * Execute the full checkout orchestration atomically.
     *
     * 079-multi-vendor-checkout: checkout now produces N `Order` rows (one
     * per vendor group — a single-vendor cart produces exactly 1, the N=1
     * case of the same model) under one umbrella `Invoice`, instead of a
     * single Order. Steps:
     *  1. Validate cart (via CartServiceInterface)
     *  2. Validate addresses
     *  3. Select shipping method (via ShippingCalculatorServiceInterface)
     *  4. Calculate cart-wide totals server-side (discard client totals)
     *  5. Group cart items by vendor (OrderGroupingService)
     *  6. Reserve inventory per line and create one immutable Order per
     *     group, with per-group totals allocated so they sum exactly to
     *     the cart-wide totals from step 4 (REQ-079-003/005)
     *  7. Issue the umbrella Invoice for all N orders in the same transaction
     *  8. Initiate payment against the Invoice (lazy resolve — degrade if unbound)
     *  9. Return the invoice
     *
     * Wallet/GiftCard/Loyalty tender attachment is a known, documented
     * interim limitation: it still attaches to a single order (the first
     * group created) rather than the invoice, because
     * WalletCheckoutInterface/GiftCardCheckoutInterface/
     * LoyaltyCheckoutInterface all key off a single order_id today.
     * Redesigning those three contracts to be invoice-aware is explicitly
     * out of scope for this feature (spec 079 decision, 2026-09-04) — a
     * multi-vendor checkout that also uses Wallet/GiftCard/Loyalty tenders
     * will apply that tender's full discount to only its first vendor
     * group's order, not proportionally across all groups.
     */
    public function checkout(int $userId, int $tenantId, string $idempotencyKey, array $checkoutData): Invoice
    {
        // Pre-flight: validate that cart exists and has items
        $cart = $this->getActiveCart($userId, $tenantId);

        $paymentUnavailable = false;

        $invoice = DB::transaction(function () use ($userId, $tenantId, $idempotencyKey, $checkoutData, $cart, &$paymentUnavailable): Invoice {
            // Idempotency check: lock-for-update lookup (mirrors Cart's
            // getOrCreate pattern). Lives on Invoice now — one checkout key
            // maps to one invoice, which may have N child orders.
            $existingInvoice = Invoice::where('tenant_id', $tenantId)
                ->where('user_id', $userId)
                ->where('idempotency_key', $idempotencyKey)
                ->lockForUpdate()
                ->first();

            if ($existingInvoice) {
                return $existingInvoice->load(['orders.items', 'orders.addresses']);
            }

            // Step 1: Validate cart
            $validationResult = $this->cartService->validate($cart);
            if (! $validationResult->ready) {
                throw new CheckoutValidationException(
                    $validationResult->issues,
                    'Cart validation failed.',
                );
            }

            // Step 2: Validate addresses
            $this->validateAddresses($checkoutData);

            // Step 3: Select shipping method
            $shippingCost = $this->resolveShippingCost($tenantId, $cart, $checkoutData);

            // Reload cart items with variants for total calculation
            $cartItems = $cart->items()->with('variant.product')->get();

            if ($cartItems->isEmpty()) {
                throw new CheckoutValidationException([], 'Cart is empty.');
            }

            // Step 4: Calculate cart-wide totals server-side — never trust client
            $cartTotals = $this->calculateTotals($cartItems, $shippingCost, $cart);
            $cartTotals = $this->applyLoyaltyAdjustment($tenantId, (int) $cart->id, $cartTotals);

            // Step 5: Group cart items by vendor (REQ-079-001)
            $groups = $this->orderGroupingService->groupByVendor($cartItems);

            // Step 6: Allocate the cart-wide discount_total/shipping_total
            // across groups proportionally by each group's own (exact,
            // independently-summed) subtotal share, with the remainder
            // absorbed by the last group — guarantees
            // SUM(group totals) === cart-wide totals exactly (REQ-079-005),
            // while subtotal/tax stay genuinely independent per group
            // (REQ-079-003), since those are plain per-item sums, not a
            // proportional split.
            $groupAllocations = $this->allocateGroupTotals($groups, $cartTotals);

            // Step 7: Reserve inventory and create one order per group
            $orders = [];
            $isFirstGroup = true;
            foreach ($groupAllocations as $groupKey => $groupTotals) {
                $order = $this->createOrderWithReservations(
                    $userId,
                    $tenantId,
                    $idempotencyKey,
                    $cart,
                    $groups[$groupKey],
                    $groupTotals,
                    $checkoutData,
                    // Wallet/GiftCard/Loyalty attach only to the first
                    // group's order — see method docblock.
                    attachTenders: $isFirstGroup,
                );
                $orders[] = $order;
                $isFirstGroup = false;
            }

            // Step 8: issue the umbrella invoice for all N orders together
            $invoiceService = $this->container->make(InvoiceServiceInterface::class);
            $invoice = $invoiceService->issueForOrders($orders, $userId, $idempotencyKey);

            // Step 9: Initiate payment against the invoice (lazy resolve —
            // degrade gracefully). Signals unavailability by reference
            // rather than throwing: an exception here would roll the
            // transaction back and destroy the orders/invoice we are
            // required to keep.
            $paymentUnavailable = ! $this->initiatePayment($invoice);

            return $invoice->load(['orders.items', 'orders.addresses']);
        });

        // Surface payment unavailability AFTER the commit, so the
        // orders/invoice survive (module doc §8 step 8) but the caller is not
        // told the checkout succeeded when no payment was ever initiated.
        // The controller maps this to 503.
        if ($paymentUnavailable) {
            throw new FeatureUnavailableException(
                'payment',
                __('order::app.orders.payment-unavailable'),
            );
        }

        return $invoice->fresh(['orders.items', 'orders.addresses']);
    }

    // ---------------------------------------------------------------------
    // Step implementations
    // ---------------------------------------------------------------------

    protected function getActiveCart(int $userId, int $tenantId): Cart
    {
        $cart = Cart::where('tenant_id', $tenantId)
            ->where('user_id', $userId)
            ->first();

        if (! $cart) {
            throw new CheckoutValidationException([], 'No active cart found.');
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

        // Billing address is optional — fall back to shipping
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

    protected function resolveShippingCost(int $tenantId, Cart $cart, array $checkoutData): string
    {
        $shippingMethodId = $checkoutData['shipping_method_id'] ?? null;

        try {
            $calculator = $this->container->make(ShippingCalculatorServiceInterface::class);

            if ($shippingMethodId) {
                $shippingAddress = $checkoutData['shipping_address'] ?? [];
                $methods = $calculator->getAvailableMethods(
                    $tenantId,
                    $shippingAddress,
                    (float) ($cart->subtotal ?? 0),
                    0,
                );

                foreach ($methods as $option) {
                    if (isset($option->method) && (int) $option->method->id === (int) $shippingMethodId) {
                        return bcmul((string) ($option->rate ?? 0), '1', 2);
                    }
                }
            }
        } catch (BindingResolutionException $e) {
            // Shipping calculator not available — degrade gracefully (zero cost)
        } catch (\Throwable) {
            // Shipping module error — degrade gracefully
        }

        // Default: zero shipping when no calculator/method available
        return '0.00';
    }

    /**
     * Calculate order totals server-side using bcmath.
     * Never trusts client-submitted totals.
     *
     * @return array{subtotal: string, discount_total: string, coupon_discount: string, tax_total: string, shipping_total: string, grand_total: string}
     */
    protected function calculateTotals($cartItems, string $shippingCost, Cart $cart): array
    {
        $subtotal = '0.00';
        $discountTotal = '0.00';
        $taxTotal = '0.00';

        foreach ($cartItems as $item) {
            $unitPrice = (string) ($item->unit_price ?? '0.00');
            $unitDiscount = (string) ($item->unit_discount ?? '0.00');
            $taxAmount = (string) ($item->tax_amount ?? '0.00');
            $qty = (string) max(1, (int) ($item->quantity ?? 1));

            $lineSubtotal = bcmul($unitPrice, $qty, 2);
            $lineDiscount = bcmul($unitDiscount, $qty, 2);

            $subtotal = bcadd($subtotal, $lineSubtotal, 2);
            $discountTotal = bcadd($discountTotal, $lineDiscount, 2);
            $taxTotal = bcadd($taxTotal, $taxAmount, 2);
        }

        // Include coupon discount if present on cart
        $couponDiscount = (string) ($cart->coupon_discount ?? 0);
        $discountTotal = bcadd($discountTotal, $couponDiscount, 2);

        // Clamp negatives
        $subtotal = $this->clampNegative($subtotal);
        $discountTotal = $this->clampNegative($discountTotal);

        $afterDiscount = bcsub($subtotal, $discountTotal, 2);
        $afterDiscount = $this->clampNegative($afterDiscount);

        $grandTotal = bcadd($afterDiscount, bcadd($taxTotal, $shippingCost, 2), 2);

        return [
            'subtotal' => $subtotal,
            'discount_total' => $discountTotal,
            'coupon_discount' => $couponDiscount,
            'tax_total' => $taxTotal,
            'shipping_total' => $shippingCost,
            'grand_total' => $grandTotal,
        ];
    }

    /**
     * 079-multi-vendor-checkout: splits cart-wide totals across N vendor
     * groups so `SUM(group totals) === cart-wide totals` exactly
     * (REQ-079-005), while keeping subtotal/tax genuinely independent per
     * group (REQ-079-003 — these are plain per-item sums, not a
     * proportional split). `discount_total` and `shipping_total` are
     * inherently cart-wide values in this codebase's current checkout
     * architecture (a single coupon/loyalty discount, a single shipping
     * quote) — they are allocated proportionally by each group's own
     * subtotal share, with the remainder absorbed by the last group so the
     * allocation always sums exactly, never approximately.
     *
     * @param  array<int|string, Collection>  $groups
     * @param  array{subtotal: string, discount_total: string, coupon_discount: string, tax_total: string, shipping_total: string, grand_total: string}  $cartTotals
     * @return array<int|string, array{subtotal: string, discount_total: string, coupon_discount: string, tax_total: string, shipping_total: string, grand_total: string}>
     */
    protected function allocateGroupTotals(array $groups, array $cartTotals): array
    {
        $groupSubtotals = [];
        $groupTaxes = [];

        foreach ($groups as $key => $items) {
            $subtotal = '0.00';
            $tax = '0.00';

            foreach ($items as $item) {
                $qty = (string) max(1, (int) ($item->quantity ?? 1));
                $subtotal = bcadd($subtotal, bcmul((string) ($item->unit_price ?? '0.00'), $qty, 2), 2);
                $tax = bcadd($tax, (string) ($item->tax_amount ?? '0.00'), 2);
            }

            $groupSubtotals[$key] = $subtotal;
            $groupTaxes[$key] = $tax;
        }

        $discountShares = $this->allocateProportionally($groupSubtotals, $cartTotals['discount_total']);
        $shippingShares = $this->allocateProportionally($groupSubtotals, $cartTotals['shipping_total']);

        $result = [];
        foreach ($groups as $key => $items) {
            $subtotal = $groupSubtotals[$key];
            $discountTotal = $discountShares[$key];
            $taxTotal = $groupTaxes[$key];
            $shippingTotal = $shippingShares[$key];

            $afterDiscount = $this->clampNegative(bcsub($subtotal, $discountTotal, 2));
            $grandTotal = bcadd($afterDiscount, bcadd($taxTotal, $shippingTotal, 2), 2);

            $result[$key] = [
                'subtotal' => $subtotal,
                'discount_total' => $discountTotal,
                'coupon_discount' => '0.00', // cart-level coupon is folded into discount_total's allocation above
                'tax_total' => $taxTotal,
                'shipping_total' => $shippingTotal,
                'grand_total' => $grandTotal,
            ];
        }

        return $result;
    }

    /**
     * Proportionally allocates `$total` across `$weights` (by each key's
     * share of the weight sum), guaranteeing the allocated amounts sum to
     * exactly `$total` — the largest-remainder-style absorption lands on
     * the last key rather than being distributed by rounding error.
     *
     * @param  array<int|string, string>  $weights
     * @return array<int|string, string>
     */
    protected function allocateProportionally(array $weights, string $total): array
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
                // No weight anywhere (e.g. every line is free) — split evenly.
                $share = bcdiv($total, (string) count($keys), 2);
            } else {
                $share = bcmul($total, bcdiv($weights[$key], $weightSum, 6), 2);
            }

            $allocated[$key] = $share;
            $runningTotal = bcadd($runningTotal, $share, 2);
        }

        return $allocated;
    }

    /**
     * Apply Loyalty's authorized adjustment without letting Loyalty own order,
     * tax, or gateway totals. The adjustment is already capped at cart total.
     */
    protected function applyLoyaltyAdjustment(int $tenantId, int $cartId, array $totals): array
    {
        if (! interface_exists(LoyaltyCheckoutInterface::class)) {
            return $totals;
        }

        try {
            $value = $this->container->make(LoyaltyCheckoutInterface::class)
                ->activeAdjustmentForCart($tenantId, $cartId);
        } catch (BindingResolutionException) {
            return $totals;
        }

        $value = bccomp($value, $totals['grand_total'], 2) > 0
            ? $totals['grand_total']
            : $value;
        $totals['discount_total'] = bcadd($totals['discount_total'], $value, 2);
        $totals['grand_total'] = $this->clampNegative(bcsub($totals['grand_total'], $value, 2));

        return $totals;
    }

    /**
     * Create immutable order snapshot + inventory reservations inside the
     * same transaction. Any failure aborts everything (no partial order,
     * no dangling reservation).
     *
     * 079-multi-vendor-checkout: `$cartItems` is now one vendor group's
     * items, not the whole cart, and `$totals` is that group's own
     * allocated share (see `allocateGroupTotals()`). `$attachTenders`
     * gates Wallet/GiftCard/Loyalty attachment — see `checkout()`'s
     * docblock for why this stays scoped to a single group's order for now.
     */
    protected function createOrderWithReservations(
        int $userId,
        int $tenantId,
        string $idempotencyKey,
        Cart $cart,
        $cartItems,
        array $totals,
        array $checkoutData,
        bool $attachTenders = true,
    ): Order {
        $orderNumber = $this->generateOrderNumber($tenantId);
        $couponId = $cart->coupon_id;
        $couponCode = $cart->coupon_code;

        // Create the Order row first (needed as referenceable for inventory)
        $order = Order::create([
            'tenant_id' => $tenantId,
            'user_id' => $userId,
            'order_number' => $orderNumber,
            'status' => OrderStatus::PENDING,
            'currency_id' => $cart->currency_id,
            'subtotal' => $totals['subtotal'],
            'discount_total' => $totals['discount_total'],
            'coupon_id' => $couponId,
            'coupon_code' => $couponCode,
            'coupon_discount' => $totals['coupon_discount'],
            'tax_total' => $totals['tax_total'],
            'shipping_total' => $totals['shipping_total'],
            'grand_total' => $totals['grand_total'],
            'payable_total' => $totals['grand_total'],
            'gift_card_total' => '0.00',
            'wallet_total' => '0.00',
            'external_payment_due' => $totals['grand_total'],
            'payment_status' => PaymentStatus::PENDING,
            'shipping_status' => ShippingStatus::PENDING,
            'idempotency_key' => $idempotencyKey,
            'placed_at' => now(),
        ]);

        DB::afterCommit(fn () => OrderPlaced::dispatch($order->fresh()));

        // Create OrderItem snapshots
        foreach ($cartItems as $item) {
            $productId = $item->variant?->product_id ?? $item->product_id;

            // Immutable vendor-ownership snapshot (AUTH-001): Refund and
            // other downstream modules must authorize/report from this
            // frozen value, not from a live join to the mutable/deletable
            // Product row.
            $vendorId = $item->variant?->product?->vendor_id
                ?? Product::whereKey($productId)->value('vendor_id');

            OrderItem::create([
                'order_id' => $order->id,
                'tenant_id' => $tenantId,
                'variant_id' => $item->variant_id,
                'product_id' => $productId,
                'vendor_id' => $vendorId,
                'product_name' => $item->variant?->product?->name ?? $item->product_name ?? '',
                'variant_name' => $item->variant?->name ?? '',
                'sku' => $item->variant?->sku ?? $item->sku ?? '',
                'unit_price' => (string) ($item->unit_price ?? '0.00'),
                'unit_discount' => (string) ($item->unit_discount ?? '0.00'),
                'tax_amount' => (string) ($item->tax_amount ?? '0.00'),
                'quantity' => (int) ($item->quantity ?? 1),
                'line_total' => (string) ($item->line_total ?? '0.00'),
                'image_url' => $item->variant?->image?->url ?? $item->image_url ?? null,
            ]);
        }

        // Create OrderAddress snapshots
        $shippingAddress = $checkoutData['shipping_address'];
        $this->createAddressSnapshot($order, $tenantId, 'shipping', $shippingAddress);

        $billingAddress = $checkoutData['billing_address'] ?? $checkoutData['shipping_address'];
        $this->createAddressSnapshot($order, $tenantId, 'billing', $billingAddress);

        // Step 5: Reserve inventory per line (inside same transaction)
        // reserve() is idempotent on the referenceable — safe for retries.
        foreach ($cartItems as $item) {
            $this->inventoryService->reserve(
                (int) $item->variant_id,
                (int) ($item->quantity ?? 1),
                $order, // Order is the referenceable — links reservation to this order
                $tenantId,
            );
        }

        // 079-multi-vendor-checkout: Wallet/GiftCard/Loyalty attach to a
        // single order only (see checkout()'s docblock — a known, deferred
        // interim limitation, not a bug). $attachTenders is false for every
        // group after the first.
        if ($attachTenders) {
            $giftCards = $this->container->make(GiftCardCheckoutInterface::class);
            $applications = $giftCards->cartApplications($tenantId, (int) $cart->id);
            if ($applications->isNotEmpty()) {
                $result = $giftCards->reserve(
                    $tenantId,
                    (int) $order->currency_id,
                    (string) $order->payable_total,
                    $applications->map(fn ($application) => new GiftCardApplicationData(
                        (string) $application->giftCard->public_id,
                        (string) $application->requested_amount,
                    ))->all(),
                    'order:'.$order->id.':'.$idempotencyKey,
                    (int) $cart->id,
                    (int) $order->id,
                );
                $order->forceFill([
                    'gift_card_total' => bcsub((string) $order->payable_total, $result->externalRemainder, 2),
                    'external_payment_due' => $result->externalRemainder,
                ])->save();
            }

            $this->attachLoyaltyReservation($tenantId, (int) $cart->id, (int) $order->id);
            $this->attachWalletReservation($order, $cart, $idempotencyKey);
        }

        return $order;
    }

    /**
     * Move the active cart hold onto the order inside the checkout transaction.
     * A bound Loyalty module is authoritative: domain failures abort checkout
     * instead of leaving an order whose reserved value can never be consumed.
     */
    protected function attachLoyaltyReservation(int $tenantId, int $cartId, int $orderId): void
    {
        if (! interface_exists(LoyaltyCheckoutInterface::class)) {
            return;
        }

        try {
            $this->container->make(LoyaltyCheckoutInterface::class)
                ->attachOrder($tenantId, $cartId, $orderId);
        } catch (BindingResolutionException) {
            // Loyalty module is disabled; checkout remains available.
        }
    }

    protected function attachWalletReservation(Order $order, Cart $cart, string $idempotencyKey): void
    {
        try {
            $wallet = $this->container->make(WalletCheckoutInterface::class);
            $walletAmount = $wallet->activeAdjustmentForCart((int) $order->tenant_id, (int) $cart->id);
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
            // customer must re-apply Wallet — surfaced as an honest 409.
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
                correlationId: $idempotencyKey,
            ));

            $order->forceFill([
                'wallet_total' => $walletAmount,
                'external_payment_due' => $externalAmount,
            ])->save();
        } catch (BindingResolutionException) {
            // Wallet module is optional; checkout continues without Wallet tender.
        }
    }

    /**
     * Step 9: Initiate payment lazily, against the umbrella invoice.
     * When PaymentInitiatorInterface is not bound (051 not implemented),
     * catch the BindingResolutionException and degrade gracefully — the
     * invoice and its orders stay pending (per REQ-050-001).
     *
     * IMPORTANT: This method must NOT throw inside the DB::transaction(),
     * because any exception propagating out of the transaction closure
     * triggers a rollback that would destroy the already-created
     * orders/invoice. It reports unavailability via its return value
     * instead; checkout() raises FeatureUnavailableException once the
     * transaction has committed.
     *
     * @return bool True if payment was initiated; false if the port is unbound.
     */
    protected function initiatePayment(Invoice $invoice): bool
    {
        try {
            $paymentService = $this->container->make(PaymentInitiatorInterface::class);
            $paymentService->initiate($invoice);

            return true;
        } catch (BindingResolutionException $e) {
            // Payment module not implemented yet — degrade gracefully.
            // The invoice and its orders stay pending.
            Log::info('Payment module not available. Invoice created in pending status.', [
                'invoice_id' => $invoice->id,
                'invoice_number' => $invoice->invoice_number,
                'exception' => $e->getMessage(),
            ]);

            return false;
        }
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
     * Generate a unique order number.
     *
     * Format: {TENANT_CODE(3)}-{YYYYMM}-{SEQUENCE(5)}
     *
     * The sequence is per-tenant per-month, derived from a COUNT, so the read
     * and the subsequent insert must be serialized per tenant or two
     * concurrent checkouts both observe the same count and generate the same
     * number — which the `unique(tenant_id, order_number)` constraint then
     * rejects, failing one customer's checkout outright.
     *
     * The lock is taken on the **tenant row**, not on the most recent order:
     * a lock on "the newest order this tenant/month" is a no-op for the first
     * order of a month, because `lockForUpdate()` on a query matching zero
     * rows locks nothing. That is precisely the moment two concurrent
     * checkouts would collide on `-00001`. The tenant row always exists, so
     * locking it gives a real serialization point in every case. The
     * surrounding DB::transaction() releases it on commit/rollback.
     *
     * Note: the idempotency-key lockForUpdate (in checkout()) serialises
     * *per-user*; this lock serialises *per-tenant* to prevent duplicate
     * sequence numbers across different users.
     */
    protected function generateOrderNumber(int $tenantId): string
    {
        $tenantCode = str_pad((string) $tenantId, 3, '0', STR_PAD_LEFT);
        $datePart = now()->format('Ym');

        // Serialize concurrent order-number generation for this tenant.
        DB::table('tenants')
            ->where('id', $tenantId)
            ->lockForUpdate()
            ->first();

        $sequence = Order::where('tenant_id', $tenantId)
            ->whereYear('created_at', now()->year)
            ->whereMonth('created_at', now()->month)
            ->count();

        return "{$tenantCode}-{$datePart}-".str_pad((string) ($sequence + 1), 5, '0', STR_PAD_LEFT);
    }

    protected function clampNegative(string $amount): string
    {
        return bccomp($amount, '0', 2) < 0 ? '0.00' : $amount;
    }
}
