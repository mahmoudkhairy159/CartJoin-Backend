<?php

declare(strict_types=1);

namespace Modules\Invoice\App\Services;

use Illuminate\Contracts\Container\BindingResolutionException;
use Illuminate\Contracts\Container\Container;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\BaseModule\App\Services\BaseService;
use Modules\Cart\App\Contracts\CartServiceInterface;
use Modules\Cart\App\Models\Cart;
use Modules\Coupon\App\Contracts\CouponRedemptionServiceInterface;
use Modules\Coupon\App\DTOs\CouponCartContext;
use Modules\GiftCard\App\Contracts\GiftCardCheckoutInterface;
use Modules\GiftCard\App\DTOs\GiftCardApplicationData;
use Modules\Inventory\App\Contracts\InventoryServiceInterface;
use Modules\Invoice\App\Contracts\CheckoutServiceInterface;
use Modules\Invoice\App\Contracts\InvoiceServiceInterface;
use Modules\Invoice\App\Contracts\PaymentInitiatorInterface;
use Modules\Invoice\App\DTOs\CheckoutResult;
use Modules\Invoice\App\DTOs\PaymentInitiationResult;
use Modules\Invoice\App\Exceptions\CheckoutPaymentException;
use Modules\Invoice\App\Exceptions\CheckoutValidationException;
use Modules\Invoice\App\Models\Invoice;
use Modules\Loyalty\App\Contracts\LoyaltyCheckoutInterface;
use Modules\Order\App\Enums\OrderStatus;
use Modules\Order\App\Enums\PaymentStatus;
use Modules\Order\App\Enums\ShippingStatus;
use Modules\Order\App\Events\OrderPlaced;
use Modules\Order\App\Models\Order;
use Modules\Order\App\Models\OrderAddress;
use Modules\Order\App\Models\OrderItem;
use Modules\Order\App\Repositories\OrderItemRepository;
use Modules\Order\App\Repositories\OrderRepository;
use Modules\Payment\App\Enums\PaymentStatus as GatewayPaymentStatus;
use Modules\Payment\App\Models\Payment;
use Modules\Product\App\Models\Product;
use Modules\Shipping\App\Contracts\ShippingCalculatorServiceInterface;
use Modules\Wallet\App\Contracts\WalletCheckoutInterface;
use Modules\Wallet\App\DTOs\Checkout\WalletAttachOrderData;
use Modules\Wallet\App\Support\SourceEventKeyBuilder;

class CheckoutService extends BaseService implements CheckoutServiceInterface
{
    /**
     * Relation graph every returned invoice carries — loaded exactly once
     * per checkout call (no load()+fresh() double round-trip).
     */
    private const INVOICE_GRAPH = ['items', 'orders.items', 'orders.addresses'];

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
     * Execute the full checkout orchestration.
     *
     * 079-multi-vendor-checkout: checkout produces N `Order` rows (one per
     * vendor group — a single-vendor cart produces exactly 1, the N=1 case
     * of the same model) under one umbrella `Invoice`. Steps:
     *  1. Validate cart (via CartServiceInterface) — expired carts are rejected
     *  2. Validate addresses
     *  3. Select shipping method (via ShippingCalculatorServiceInterface)
     *  4. Calculate cart-wide totals server-side (discard client totals)
     *  5. Group cart items by vendor (OrderGroupingService)
     *  6. Reserve inventory per line and create one immutable Order per
     *     group, with per-group totals allocated so they sum exactly to
     *     the cart-wide totals from step 4 (REQ-079-003/005)
     *  7. Redeem the cart's coupon once (re-validated; refusal aborts)
     *  8. Issue the umbrella Invoice for all N orders
     *  9. Clear the cart (lines, coupon, totals) — still inside the transaction
     * 10. COMMIT, then initiate payment against the invoice (lazy resolve —
     *     the gateway HTTP call never runs while row locks are held)
     * 11. Return a CheckoutResult (invoice + created flag + payment result)
     *
     * An idempotency replay short-circuits at the top of the transaction:
     * it returns the original invoice with `created = false` and the latest
     * non-failed Payment (if any) mapped into `payment`, and never
     * re-initiates payment.
     *
     * Wallet/GiftCard/Loyalty tender attachment is a known, documented
     * interim limitation: it still attaches to a single order (the first
     * group created) rather than the invoice, because
     * WalletCheckoutInterface/GiftCardCheckoutInterface/
     * LoyaltyCheckoutInterface all key off a single order_id today.
     * Redesigning those three contracts to be invoice-aware is explicitly
     * out of scope for this feature (spec 079 decision, 2026-09-04). The
     * loyalty *discount* itself, however, IS allocated proportionally across
     * every group's grand total (see allocateGroupTotals()).
     */
    public function checkout(int $userId, int $tenantId, string $idempotencyKey, array $checkoutData): CheckoutResult
    {
        // Pre-flight: validate that cart exists, is not expired, and has items
        $cart = $this->getActiveCart($userId, $tenantId);

        $created = false;

        $invoice = DB::transaction(function () use ($userId, $tenantId, $idempotencyKey, $checkoutData, $cart, &$created): Invoice {
            // Idempotency check: lock-for-update lookup (mirrors Cart's
            // getOrCreate pattern). Lives on Invoice — one checkout key
            // maps to one invoice, which may have N child orders.
            $existingInvoice = Invoice::where('tenant_id', $tenantId)
                ->where('user_id', $userId)
                ->where('idempotency_key', $idempotencyKey)
                ->lockForUpdate()
                ->first();

            if ($existingInvoice) {
                return $existingInvoice;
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

            // Reload cart items with variant + product + image in one graph
            // (the image feeds the OrderItem snapshot's image_url).
            $cartItems = $cart->items()->with(['variant.product', 'variant.image'])->get();

            if ($cartItems->isEmpty()) {
                throw new CheckoutValidationException([], 'Cart is empty.');
            }

            // Step 4: Calculate cart-wide totals server-side — never trust client
            $cartTotals = $this->calculateTotals($cartItems, $shippingCost, $cart);
            $cartTotals = $this->applyLoyaltyAdjustment($tenantId, (int) $cart->id, $cartTotals);

            // Step 5: Group cart items by vendor (REQ-079-001)
            $groups = $this->orderGroupingService->groupByVendor($cartItems);

            // Step 6: Allocate the cart-wide discount / coupon / shipping /
            // loyalty buckets across groups so SUM(group totals) === cart
            // totals exactly (REQ-079-005), while subtotal/tax stay genuinely
            // independent per-group sums (REQ-079-003).
            $groupAllocations = $this->allocateGroupTotals($groups, $cartTotals);

            // One tenant lock + one COUNT for all N order numbers.
            $orderNumbers = $this->generateOrderNumbers($tenantId, count($groupAllocations));

            // Step 6 (cont.): Reserve inventory and create one order per group
            $orders = [];
            $index = 0;
            foreach ($groupAllocations as $groupKey => $groupTotals) {
                $orders[] = $this->createOrderWithReservations(
                    $userId,
                    $tenantId,
                    $idempotencyKey,
                    $orderNumbers[$index],
                    $cart,
                    $groups[$groupKey],
                    $groupTotals,
                    $checkoutData,
                    // Wallet/GiftCard/Loyalty attach only to the first
                    // group's order — see method docblock.
                    attachTenders: $index === 0,
                );
                $index++;
            }

            // Step 7: redeem the (cart-wide) coupon exactly once, keyed to the
            // first order. Re-validates eligibility; a refusal aborts the
            // whole checkout so a stale coupon never discounts an order.
            $this->redeemCoupon($cart, $cartItems, $cartTotals, $orders[0]);

            // Step 8: issue the umbrella invoice for all N orders together
            $invoiceService = $this->container->make(InvoiceServiceInterface::class);
            $invoice = $invoiceService->issueForOrders($orders, $userId, $idempotencyKey);

            // issueForOrders() links orders via a bulk UPDATE; mirror that on
            // the in-memory models so OrderPlaced listeners see invoice_id
            // without a fresh() per order.
            foreach ($orders as $order) {
                $order->forceFill(['invoice_id' => $invoice->id])->syncOriginal();
                DB::afterCommit(fn () => OrderPlaced::dispatch($order));
            }

            // Step 9: the cart's lines are now immutable order snapshots —
            // empty it inside the transaction so a rollback restores it.
            $this->cartService->clearAfterCheckout($cart);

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

        // Step 10: payment runs strictly AFTER the commit — the orders and
        // invoice are durable regardless of what the gateway does next.
        return $this->initiatePayment($invoice, $checkoutData['payment_method'] ?? null);
    }

    // ---------------------------------------------------------------------
    // Step implementations
    // ---------------------------------------------------------------------

    /**
     * Resolve the buyer's cart for this tenant. An expired cart is rejected
     * outright (its lines would be lazily wiped by CartService::list() on
     * the next read anyway) rather than silently converted into orders.
     */
    protected function getActiveCart(int $userId, int $tenantId): Cart
    {
        $cart = Cart::where('tenant_id', $tenantId)
            ->where('user_id', $userId)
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
     * Calculate cart-wide totals server-side using bcmath. Never trusts
     * client-submitted totals.
     *
     * `cart_items.tax_amount` and `unit_discount` are PER-UNIT values (see
     * CartService::recalculate(), which divides the line quote by qty), so
     * every per-line figure here is multiplied by quantity.
     *
     * Two discount buckets are carried separately because they apply at
     * different points of the formula:
     *  - `discount_total` (line discounts + coupon) is pre-tax and clamped
     *    at `subtotal`;
     *  - `loyalty_adjustment` (filled by applyLoyaltyAdjustment()) is taken
     *    off the post-tax, post-shipping grand total.
     *
     * @return array{subtotal: string, discount_total: string, line_discount_total: string, coupon_discount: string, loyalty_adjustment: string, tax_total: string, shipping_total: string, grand_total: string}
     */
    protected function calculateTotals($cartItems, string $shippingCost, Cart $cart): array
    {
        $subtotal = '0.00';
        $lineDiscountTotal = '0.00';
        $taxTotal = '0.00';

        foreach ($cartItems as $item) {
            $unitPrice = (string) ($item->unit_price ?? '0.00');
            $unitDiscount = (string) ($item->unit_discount ?? '0.00');
            $unitTax = (string) ($item->tax_amount ?? '0.00');
            $qty = (string) max(1, (int) ($item->quantity ?? 1));

            $subtotal = bcadd($subtotal, bcmul($unitPrice, $qty, 2), 2);
            $lineDiscountTotal = bcadd($lineDiscountTotal, bcmul($unitDiscount, $qty, 2), 2);
            $taxTotal = bcadd($taxTotal, bcmul($unitTax, $qty, 2), 2);
        }

        $subtotal = $this->clampNegative($subtotal);
        $lineDiscountTotal = $this->clampNegative($lineDiscountTotal);

        // Include coupon discount if present on cart
        $couponDiscount = $this->clampNegative((string) ($cart->coupon_discount ?? 0));
        $discountTotal = bcadd($lineDiscountTotal, $couponDiscount, 2);

        // Pre-tax discounts can never exceed the goods subtotal.
        if (bccomp($discountTotal, $subtotal, 2) > 0) {
            $discountTotal = $subtotal;
        }
        if (bccomp($couponDiscount, $discountTotal, 2) > 0) {
            $couponDiscount = $discountTotal;
        }

        $afterDiscount = bcsub($subtotal, $discountTotal, 2);
        $grandTotal = bcadd($afterDiscount, bcadd($taxTotal, $shippingCost, 2), 2);

        return [
            'subtotal' => $subtotal,
            'discount_total' => $discountTotal,
            'line_discount_total' => $lineDiscountTotal,
            'coupon_discount' => $couponDiscount,
            'loyalty_adjustment' => '0.00',
            'tax_total' => $taxTotal,
            'shipping_total' => $shippingCost,
            'grand_total' => $grandTotal,
        ];
    }

    /**
     * 079-multi-vendor-checkout: splits cart-wide totals across N vendor
     * groups so `SUM(group totals) === cart-wide totals` to the cent
     * (REQ-079-005), while keeping subtotal/tax genuinely independent per
     * group (REQ-079-003 — plain per-item sums × quantity, never a
     * proportional split).
     *
     * Allocation order matters:
     *  1. `discount_total` (line + coupon, pre-tax) proportionally by group
     *     subtotal, capped at each group's subtotal;
     *  2. `coupon_discount` proportionally by subtotal, capped at that
     *     group's discount share (it is a subset of it);
     *  3. `shipping_total` proportionally by subtotal;
     *  4. each group's pre-loyalty grand = (subtotal − discount) + tax + shipping;
     *  5. `loyalty_adjustment` proportionally by pre-loyalty grand, capped
     *     at that grand so no group ever goes negative;
     *  6. group grand = pre-loyalty grand − loyalty share, and group
     *     discount_total = discount share + loyalty share.
     *
     * The last group absorbs every rounding remainder; caps redistribute
     * any overflow to groups with headroom, so the sums are exact.
     *
     * @param  array<int|string, Collection>  $groups
     * @param  array{subtotal: string, discount_total: string, line_discount_total: string, coupon_discount: string, loyalty_adjustment: string, tax_total: string, shipping_total: string, grand_total: string}  $cartTotals
     * @return array<int|string, array{subtotal: string, discount_total: string, coupon_discount: string, tax_total: string, shipping_total: string, grand_total: string}>
     */
    protected function allocateGroupTotals(array $groups, array $cartTotals): array
    {
        $groupSubtotals = [];
        $groupTaxes = [];
        $groupLineDiscounts = [];

        foreach ($groups as $key => $items) {
            $subtotal = '0.00';
            $tax = '0.00';
            $lineDiscount = '0.00';

            foreach ($items as $item) {
                $qty = (string) max(1, (int) ($item->quantity ?? 1));
                $subtotal = bcadd($subtotal, bcmul((string) ($item->unit_price ?? '0.00'), $qty, 2), 2);
                $tax = bcadd($tax, bcmul((string) ($item->tax_amount ?? '0.00'), $qty, 2), 2);
                $lineDiscount = bcadd($lineDiscount, bcmul((string) ($item->unit_discount ?? '0.00'), $qty, 2), 2);
            }

            $groupSubtotals[$key] = $subtotal;
            $groupTaxes[$key] = $tax;
            // Line-level (flash sale / price list) discounts belong to the
            // vendor whose lines carry them — never split proportionally,
            // or vendor A's promotion would land on vendor B's order.
            $groupLineDiscounts[$key] = bccomp($lineDiscount, $subtotal, 2) > 0 ? $subtotal : $lineDiscount;
        }

        // Only the cart-wide coupon is proportional (by subtotal), capped at
        // each group's remaining discountable subtotal.
        $couponCaps = [];
        foreach ($groupSubtotals as $key => $subtotal) {
            $couponCaps[$key] = $this->clampNegative(bcsub($subtotal, $groupLineDiscounts[$key], 2));
        }
        $couponShares = $this->allocateProportionally($groupSubtotals, $cartTotals['coupon_discount'], $couponCaps);

        $discountShares = [];
        foreach ($groupSubtotals as $key => $subtotal) {
            $discountShares[$key] = bcadd($groupLineDiscounts[$key], $couponShares[$key], 2);
        }

        $shippingShares = $this->allocateProportionally($groupSubtotals, $cartTotals['shipping_total']);

        $preLoyaltyGrands = [];
        foreach ($groups as $key => $items) {
            $afterDiscount = $this->clampNegative(bcsub($groupSubtotals[$key], $discountShares[$key], 2));
            $preLoyaltyGrands[$key] = bcadd($afterDiscount, bcadd($groupTaxes[$key], $shippingShares[$key], 2), 2);
        }

        $loyaltyShares = $this->allocateProportionally($preLoyaltyGrands, $cartTotals['loyalty_adjustment'], $preLoyaltyGrands);

        $result = [];
        foreach ($groups as $key => $items) {
            $result[$key] = [
                'subtotal' => $groupSubtotals[$key],
                'discount_total' => bcadd($discountShares[$key], $loyaltyShares[$key], 2),
                'coupon_discount' => $couponShares[$key],
                'tax_total' => $groupTaxes[$key],
                'shipping_total' => $shippingShares[$key],
                'grand_total' => $this->clampNegative(bcsub($preLoyaltyGrands[$key], $loyaltyShares[$key], 2)),
            ];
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
                // No weight anywhere (e.g. every line is free) — split evenly.
                $share = bcdiv($total, (string) count($keys), 2);
            } else {
                // (total × weight) / sum, truncated at 2dp — never over-allocates.
                $share = bcdiv(bcmul($total, $weights[$key], 4), $weightSum, 2);
            }

            if ($caps !== null && bccomp($share, $caps[$key], 2) > 0) {
                $share = $caps[$key];
            }

            $allocated[$key] = $share;
            $runningTotal = bcadd($runningTotal, $share, 2);
        }

        // Caps may have left a shortfall (a capped key could not take its
        // full share) — spread it across keys that still have headroom.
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
     * Apply Loyalty's authorized adjustment without letting Loyalty own
     * order, tax, or gateway totals. The adjustment is capped at the cart's
     * (post-tax, post-shipping) grand total and carried in its own
     * `loyalty_adjustment` bucket so allocateGroupTotals() can split it
     * across groups by grand total — folding it into the pre-tax
     * `discount_total` would truncate any adjustment larger than a group's
     * subtotal and break SUM(order.grand_total) === cart grand_total.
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

        $value = $this->clampNegative((string) $value);
        $value = bccomp($value, $totals['grand_total'], 2) > 0
            ? $totals['grand_total']
            : $value;

        $totals['loyalty_adjustment'] = $value;
        $totals['grand_total'] = $this->clampNegative(bcsub($totals['grand_total'], $value, 2));

        return $totals;
    }

    /**
     * Create immutable order snapshot + inventory reservations inside the
     * same transaction. Any failure aborts everything (no partial order,
     * no dangling reservation).
     *
     * 079-multi-vendor-checkout: `$cartItems` is one vendor group's items,
     * not the whole cart, and `$totals` is that group's own allocated share
     * (see `allocateGroupTotals()`). `$orderNumber` comes from the batch
     * handed out by `generateOrderNumbers()`. `$attachTenders` gates
     * Wallet/GiftCard/Loyalty attachment — see `checkout()`'s docblock for
     * why this stays scoped to a single group's order for now.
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
        bool $attachTenders = true,
    ): Order {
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

        // Create OrderItem snapshots. tax_amount / unit_discount stay
        // PER-UNIT here — Invoice and Refund multiply by quantity themselves.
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

        // Reserve inventory per line (inside same transaction).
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
     * Redeem the cart's coupon once per checkout (the coupon is cart-wide,
     * so exactly one `coupon_redemptions` row, keyed to the first order).
     *
     * Coupon re-validates the full rulebook against the CURRENT cart before
     * claiming a usage slot; a refusal (expired, cap hit, no longer
     * eligible) aborts checkout with the reason so a stale coupon never
     * silently discounts an order. Degrades to a no-op when the Coupon port
     * is unbound. Confirmation/release of the pending row is driven by
     * OrderService::confirmOrder() / handleCancellation().
     *
     * @param  Collection  $cartItems
     */
    protected function redeemCoupon(Cart $cart, $cartItems, array $cartTotals, Order $firstOrder): void
    {
        $code = trim((string) ($cart->coupon_code ?? ''));
        if ($code === '' || ! interface_exists(CouponRedemptionServiceInterface::class)) {
            return;
        }

        try {
            $redemptions = $this->container->make(CouponRedemptionServiceInterface::class);
        } catch (BindingResolutionException) {
            // Coupon module disabled — the cart-stamped discount stands.
            return;
        }

        $result = $redemptions->redeem(
            $code,
            $this->buildCouponContext($cart, $cartItems, $cartTotals),
            (int) $firstOrder->id,
        );

        if (! $result->redeemed) {
            $reason = $result->reason?->label() ?? 'Coupon is no longer valid.';

            throw new CheckoutValidationException(
                ['coupon_code' => $reason, 'reason_code' => $result->reasonCode()],
                'Coupon "'.$code.'" could not be redeemed: '.$reason,
            );
        }

        if (bccomp($result->discountAmount, $cartTotals['coupon_discount'], 2) !== 0) {
            Log::warning('Coupon discount at redemption differs from the cart-stamped amount.', [
                'coupon_code' => $code,
                'cart_id' => $cart->id,
                'order_id' => $firstOrder->id,
                'cart_coupon_discount' => $cartTotals['coupon_discount'],
                'redeemed_discount' => $result->discountAmount,
            ]);
        }
    }

    /**
     * Translate the cart into Coupon's scalar context (constitution
     * Principle II — no Cart/Order types cross into Coupon).
     *
     * @param  Collection  $cartItems
     */
    protected function buildCouponContext(Cart $cart, $cartItems, array $cartTotals): CouponCartContext
    {
        $productIds = $cartItems
            ->map(fn ($item) => $item->variant?->product_id ?? $item->product_id ?? null)
            ->filter()
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();

        $categoryIds = [];
        if ($productIds !== []) {
            $categoryIds = DB::table('product_category')
                ->whereIn('product_id', $productIds)
                ->pluck('category_id')
                ->map(fn ($id) => (int) $id)
                ->unique()
                ->values()
                ->all();
        }

        return new CouponCartContext(
            tenantId: (int) $cart->tenant_id,
            userId: (int) $cart->user_id,
            subtotal: $cartTotals['subtotal'],
            shippingTotal: $cartTotals['shipping_total'],
            productIds: $productIds,
            categoryIds: $categoryIds,
            // Line-level discounts already applied by Pricing (flash sale,
            // promotion) — excluding the coupon itself, otherwise a
            // non-stackable coupon would refuse on its own discount.
            hasExistingDiscount: bccomp($cartTotals['line_discount_total'], '0.00', 2) > 0,
            evaluatedAt: now(),
        );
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
     * Step 10: initiate payment against the umbrella invoice — strictly
     * AFTER the checkout transaction committed, so the gateway HTTP call
     * never runs while the tenant / invoice row locks are held and a
     * gateway failure can never roll the orders/invoice back.
     *
     *  - Port unbound (051 not shipped): degrade — the invoice and its
     *    orders stay pending and the result flags `paymentUnavailable`
     *    (controller → 503).
     *  - Port throws (no gateway configured, unknown provider, ...): wrapped
     *    in CheckoutPaymentException carrying the committed invoice
     *    (controller → 422); the buyer retries via the user pay endpoint.
     */
    protected function initiatePayment(Invoice $invoice, ?string $paymentMethod): CheckoutResult
    {
        try {
            $paymentService = $this->container->make(PaymentInitiatorInterface::class);
        } catch (BindingResolutionException $e) {
            Log::info('Payment module not available. Invoice created in pending status.', [
                'invoice_id' => $invoice->id,
                'invoice_number' => $invoice->invoice_number,
                'exception' => $e->getMessage(),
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
                'payment_method' => $paymentMethod,
                'exception' => $e->getMessage(),
            ]);

            throw new CheckoutPaymentException($invoice, $e->getMessage(), $e);
        }

        return new CheckoutResult(
            invoice: $invoice,
            created: true,
            payment: $payment,
            paymentUnavailable: false,
        );
    }

    /**
     * On an idempotency replay, rebuild the payment result from the latest
     * non-failed Payment row so the client can resume where it left off.
     * Read-only; null when Payment is not installed or nothing was started.
     */
    protected function latestPaymentFor(Invoice $invoice): ?PaymentInitiationResult
    {
        if (! class_exists(Payment::class)) {
            return null;
        }

        try {
            $payment = Payment::where('tenant_id', $invoice->tenant_id)
                ->where('invoice_id', $invoice->id)
                ->where('status', '!=', GatewayPaymentStatus::FAILED->value)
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
     * number — which the `unique(tenant_id, order_number)` constraint then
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
     * (tenant_id, created_at) index — not whereYear/whereMonth, which wrap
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
