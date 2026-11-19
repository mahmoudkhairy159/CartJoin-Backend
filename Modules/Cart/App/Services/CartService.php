<?php

declare(strict_types=1);

namespace Modules\Cart\App\Services;

use App\Contracts\Tenancy\TenantContextInterface;
use Illuminate\Contracts\Container\BindingResolutionException;
use Illuminate\Contracts\Container\Container;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\BaseModule\App\Services\BaseService;
use Modules\Cart\App\Contracts\CartContextInterface;
use Modules\Cart\App\Contracts\CartRecoveryInterface;
use Modules\Cart\App\Contracts\CartServiceInterface;
use Modules\Cart\App\Contracts\CouponEligibilityInterface;
use Modules\Cart\App\Contracts\ShippingEstimatorInterface;
use Modules\Cart\App\DTOs\AddItemResult;
use Modules\Cart\App\DTOs\CartValidationResult;
use Modules\Cart\App\DTOs\UpdateItemResult;
use Modules\Cart\App\Exceptions\CartItemNotFoundException;
use Modules\Cart\App\Exceptions\FeatureUnavailableException;
use Modules\Cart\App\Models\Cart;
use Modules\Cart\App\Models\CartItem;
use Modules\Cart\App\Repositories\CartItemRepository;
use Modules\Cart\App\Repositories\CartRepository;
use Modules\Currency\App\Contracts\CurrencyServiceInterface;
use Modules\GiftCard\App\Contracts\GiftCardCheckoutInterface;
use Modules\Inventory\App\Contracts\InventoryServiceInterface;
use Modules\Loyalty\App\Contracts\LoyaltyCheckoutInterface;
use Modules\Pricing\App\Contracts\PriceResolverInterface;
use Modules\Pricing\App\DTOs\PriceContext;
use Modules\Pricing\App\DTOs\PriceQuote;
use Modules\Product\App\Models\ProductVariant;
use Modules\Storefront\App\Contracts\ShoppingFunnelRecorderInterface;
use Modules\Storefront\App\Contracts\ShoppingMeasurementRequestContextInterface;
use Modules\Storefront\App\Support\ShoppingMeasurementTransaction;
use Modules\Subscription\App\Contracts\EntitlementServiceInterface;
use Modules\Subscription\App\Exceptions\NewPurchasesUnavailableException;
use Modules\Tenant\App\Contracts\CommercePolicyInterface;

class CartService extends BaseService implements CartContextInterface, CartServiceInterface
{
    private ?int $observedMutationCart = null;

    /**
     * Result of the most recent addItem() call. Read once by the controller
     * via consumeAddResult() to pick 201 vs 200 and attach clamping metadata.
     */
    protected ?AddItemResult $lastAddResult = null;

    /**
     * Result of the most recent updateItem() call. Read once by the controller
     * via consumeUpdateResult() to attach clamping metadata.
     */
    protected ?UpdateItemResult $lastUpdateResult = null;

    public function __construct(
        protected readonly CartRepository $cartRepository,
        protected readonly CartItemRepository $cartItemRepository,
        protected readonly PriceResolverInterface $priceResolver,
        protected readonly InventoryServiceInterface $inventoryService,
        protected readonly CurrencyServiceInterface $currencyService,
        protected readonly Container $container,
    ) {}

    /** Serialize actual buyer writes with checkout and recovery; reads never call this hook. */
    private function buyerMutation(Cart $cart, callable $mutation): mixed
    {
        if (! config('cart.recovery_enabled', false)) {
            return $mutation();
        }
        if ($this->observedMutationCart === (int) $cart->id) {
            return $mutation();
        }
        abort_unless(app(TenantContextInterface::class)->id() === (int) $cart->tenant_id, 404);

        return DB::transaction(function () use ($cart, $mutation) {
            DB::table('tenants')->where('id', $cart->tenant_id)->lockForUpdate()->firstOrFail();
            Cart::query()->where('tenant_id', $cart->tenant_id)->whereKey($cart->id)->lockForUpdate()->firstOrFail();
            $cart->refresh();
            $this->observedMutationCart = (int) $cart->id;
            try {
                $result = $mutation();
            } finally {
                $this->observedMutationCart = null;
            }
            $this->container->make(CartRecoveryInterface::class)
                ->observeAction((int) $cart->tenant_id, (int) $cart->id, (int) $cart->user_id);

            return $result;
        }, 3);
    }

    public function repeatOrder(Cart $cart, int $orderId): Cart
    {
        $previous = request()->attributes->get('shopping_measurement.suppress_additions', false);
        request()->attributes->set('shopping_measurement.suppress_additions', true);
        try {
            return $this->buyerMutation($cart, fn () => $this->performRepeatOrder($cart, $orderId));
        } finally {
            request()->attributes->set('shopping_measurement.suppress_additions', $previous);
        }
    }

    public function addItem(Cart $cart, int $variantId, int $qty = 1): mixed
    {
        return $this->measuredAddition($cart, $variantId,
            fn () => $this->buyerMutation($cart, fn () => $this->performAddItem($cart, $variantId, $qty)));
    }

    public function updateItem(CartItem $item, int $qty): ?CartItem
    {
        $cart = $item->cart()->firstOrFail();

        return $this->measuredAddition($cart, (int) $item->variant_id,
            fn () => $this->buyerMutation($cart, fn () => $this->performUpdateItem($item->refresh(), $qty)));
    }

    /** Observe real positive deltas independently of recovery and read-side recalculation. */
    private function measuredAddition(Cart $cart, int $variantId, callable $mutation): mixed
    {
        if (request()->attributes->get('shopping_measurement.suppress_additions', false)
            || request()->attributes->get('shopping_measurement.disabled', false)
            || ! $this->container->bound(ShoppingMeasurementRequestContextInterface::class)
            || ! $this->container->bound(ShoppingFunnelRecorderInterface::class)) {
            return $mutation();
        }
        try {
            $context = $this->container->make(ShoppingMeasurementRequestContextInterface::class)->forRequest(request());
            ShoppingMeasurementTransaction::assertUsable();
        } catch (\Throwable $error) {
            ShoppingMeasurementTransaction::failed($error);

            return $mutation();
        }
        if (! $context || $context->tenantId !== (int) $cart->tenant_id
            || $context->ownerUserId !== (int) $cart->user_id) {
            return $mutation();
        }

        return DB::transaction(function () use ($cart, $variantId, $mutation, $context) {
            DB::table('tenants')->where('id', $cart->tenant_id)->lockForUpdate()->firstOrFail();
            Cart::query()->where('tenant_id', $cart->tenant_id)->where('user_id', $cart->user_id)
                ->whereKey($cart->id)->lockForUpdate()->firstOrFail();
            $cart->refresh();
            $before = (int) $cart->items()->where('tenant_id', $cart->tenant_id)
                ->where('variant_id', $variantId)->lockForUpdate()->value('quantity');
            $result = $mutation();
            $item = $cart->items()->where('tenant_id', $cart->tenant_id)->where('variant_id', $variantId)
                ->with('variant.product')->first();
            $after = (int) ($item?->quantity ?? 0);
            $product = $item?->variant?->product;
            if ($after > $before && $product && (int) $product->tenant_id === (int) $cart->tenant_id
                && ! request()->attributes->get('shopping_measurement.disabled', false)) {
                try {
                    DB::transaction(fn () => $this->container->make(ShoppingFunnelRecorderInterface::class)
                        ->cartQuantityAdded($context, (int) $cart->id, $variantId, $before, $after,
                            $product->vendor_id === null ? null : (int) $product->vendor_id, (string) Str::uuid()));
                    ShoppingMeasurementTransaction::assertUsable();
                } catch (\Throwable $error) {
                    ShoppingMeasurementTransaction::failed($error);
                }
            }

            return $result;
        }, 3);
    }

    public function removeItem(CartItem $item): bool
    {
        return $this->buyerMutation($item->cart()->firstOrFail(), fn () => $this->performRemoveItem($item->refresh()));
    }

    public function applyCoupon(Cart $cart, string $code): Cart
    {
        return $this->buyerMutation($cart, fn () => $this->performApplyCoupon($cart, $code));
    }

    public function removeCoupon(Cart $cart): Cart
    {
        return $this->buyerMutation($cart, fn () => $this->performRemoveCoupon($cart));
    }

    public function applyGiftCard(Cart $cart, string $rawCode, string $requestedAmount): array
    {
        return $this->buyerMutation($cart, fn () => $this->performApplyGiftCard($cart, $rawCode, $requestedAmount));
    }

    public function removeGiftCard(Cart $cart, int $applicationId): void
    {
        $this->buyerMutation($cart, fn () => $this->performRemoveGiftCard($cart, $applicationId));
    }

    public function applyLoyalty(Cart $cart, int $pointsRequested, string $idempotencyKey, string $policyChecksum): array
    {
        return $this->buyerMutation($cart, fn () => $this->performApplyLoyalty($cart, $pointsRequested, $idempotencyKey, $policyChecksum));
    }

    public function removeLoyalty(Cart $cart): void
    {
        $this->buyerMutation($cart, fn () => $this->performRemoveLoyalty($cart));
    }

    protected function getRepository(): CustomBaseRepository
    {
        return $this->cartRepository;
    }

    // ---------------------------------------------------------------------
    // Active-cart resolution
    // ---------------------------------------------------------------------

    public function getOrCreateForUser(int $userId, int $tenantId): Cart
    {
        return DB::transaction(function () use ($userId, $tenantId) {
            // Lock-for-update on the lookup so two concurrent first-or-create
            // calls do not duplicate the (tenant_id, user_id) active cart.
            $existing = Cart::active()
                ->where('tenant_id', $tenantId)
                ->where('user_id', $userId)
                ->lockForUpdate()
                ->first();

            if ($existing) {
                return $existing;
            }

            return Cart::create([
                'tenant_id' => $tenantId,
                'user_id' => $userId,
                'currency_id' => $this->resolveCurrencyId(),
                'coupon_discount' => 0,
                'subtotal' => 0,
                'discount_total' => 0,
                'tax_total' => 0,
                'shipping_total' => 0,
                'grand_total' => 0,
                'expires_at' => now()->addDays((int) config('cart.expiry_days', 7)),
            ]);
        });
    }

    public function activePayableContext(int $tenantId, int $userId): array
    {
        $cart = Cart::active()
            ->where('tenant_id', $tenantId)
            ->where('user_id', $userId)
            ->first();

        if ($cart === null) {
            abort(404);
        }

        $cart = $this->recalculate($cart);
        $remainder = (string) $cart->grand_total;

        try {
            $loyalty = $this->container->make(LoyaltyCheckoutInterface::class)
                ->activeAdjustmentForCart($tenantId, (int) $cart->id);
            $remainder = bcsub($remainder, $loyalty, 2);
        } catch (BindingResolutionException) {
            // Optional tender module is not enabled.
        }

        try {
            $giftCards = '0.00';
            foreach ($this->container->make(GiftCardCheckoutInterface::class)
                ->cartApplications($tenantId, (int) $cart->id) as $application) {
                $giftCards = bcadd($giftCards, (string) $application->requested_amount, 2);
            }
            $remainder = bcsub($remainder, $giftCards, 2);
        } catch (BindingResolutionException) {
            // Optional tender module is not enabled.
        }

        if (bccomp($remainder, '0.00', 2) < 0) {
            $remainder = '0.00';
        }

        return [
            'cart_id' => (int) $cart->id,
            'currency_id' => (int) $cart->currency_id,
            'payable_remainder' => bcadd($remainder, '0', 2),
        ];
    }

    /**
     * Resolve the currency id for a new cart. Uses the configured default
     * currency code; falls back to the first row in the currencies table.
     *
     * REQ-056-001: routed through CurrencyServiceInterface::findDefault()
     * (the producer-owned contract) rather than querying the Currency model
     * directly — Currency owns the fallback semantics now, not Cart
     * (constitution Principle II).
     */
    protected function resolveCurrencyId(): int
    {
        $code = (string) config('cart.default_currency', 'USD');

        $currency = $this->currencyService->findDefault($code);

        if (! $currency) {
            throw new \RuntimeException('No currency is configured. Seed the currencies table.');
        }

        return (int) $currency->id;
    }

    // ---------------------------------------------------------------------
    // Read + recalculation
    // ---------------------------------------------------------------------

    public function list(Cart $cart): Cart
    {
        // Lazy expiry-reset on read: clear items and refresh expires_at so the
        // buyer sees an empty cart instead of stale lines.
        if ($cart->isExpired()) {
            $this->resetCart($cart);
        }

        return $this->recalculate($cart)
            ->load([
                'currency',
                'items.variant.product',
                'items.variant.product.translations',
                'items.variant.product.vendor',
                'items.variant.image',
                'items' => fn ($q) => $q->orderBy('created_at', 'desc'),
            ])
            ->loadCount(['items']);
    }

    public function recalculate(Cart $cart): Cart
    {
        return DB::transaction(function () use ($cart) {
            $items = $cart->items()
                ->orderBy('created_at', 'desc')
                ->get();

            $currency = $this->cartCurrencyCode($cart);

            $subtotal = '0.00';
            $discountLines = '0.00';
            $taxTotal = '0.00';

            foreach ($items as $item) {
                $quote = $this->resolveQuote($cart, $item, $currency);

                $qty = max(1, (int) $item->quantity);

                // Per-line snapshot from the quote. The resolver's subtotal
                // already factors in quantity (via PriceContext). NOTE: in
                // EXCLUSIVE tax mode the resolver's subtotal is gross + tax
                // (in INCLUSIVE it is the gross that contains the tax) — the
                // cart columns are pre-tax + tax, so store
                // subtotal - tax on the line or `grand = subtotal + tax`
                // bills the VAT twice (10,146 + 1,246 seen live).
                $lineSubtotal = bcsub($quote->subtotal->amount, $quote->tax->amount, 2);
                $lineDiscount = $quote->discount->amount;
                $lineTax = $quote->tax->amount;

                $unitPrice = $this->safeDiv($quote->base->amount, (string) $qty);
                $unitDiscount = $this->safeDiv($lineDiscount, (string) $qty);
                $unitTax = $this->safeDiv($lineTax, (string) $qty);

                $item->forceFill([
                    'flash_sale_product_id' => $quote->source['flash_sale']['flash_sale_product_id'] ?? null,
                    'unit_price' => $unitPrice,
                    'unit_discount' => $unitDiscount,
                    'tax_amount' => $unitTax,
                    'line_total' => $lineSubtotal,
                ])->save();

                $subtotal = bcadd($subtotal, $lineSubtotal, 2);
                $discountLines = bcadd($discountLines, $lineDiscount, 2);
                $taxTotal = bcadd($taxTotal, $lineTax, 2);
            }

            $couponDiscount = (string) ($cart->coupon_discount ?? 0);
            $discountTotal = bcadd($discountLines, $couponDiscount, 2);

            // grand = subtotal - discount + tax + shipping
            $afterDiscount = bcsub($subtotal, $discountTotal, 2);
            $afterDiscount = $this->clampNegative($afterDiscount);
            $grand = bcadd($afterDiscount, bcadd($taxTotal, (string) ($cart->shipping_total ?? 0), 2), 2);

            $cart->forceFill([
                'subtotal' => $subtotal,
                'discount_total' => $discountTotal,
                'tax_total' => $taxTotal,
                'grand_total' => $grand,
                'expires_at' => now()->addDays((int) config('cart.expiry_days', 7)),
            ])->save();

            return $cart->refresh();
        });
    }

    /**
     * Run the full Pricing pipeline for a single cart line.
     */
    protected function resolveQuote(Cart $cart, CartItem $item, string $currency): PriceQuote
    {
        $ctx = new PriceContext(
            tenantId: (int) $cart->tenant_id,
            userId: (int) $cart->user_id,
            quantity: max(1, (int) $item->quantity),
            currency: $currency,
            couponCode: $cart->coupon_code,
            evaluatedAt: now(),
            channel: 'web',
        );

        return $this->priceResolver->forCart($ctx, (int) $item->variant_id);
    }

    protected function cartCurrencyCode(Cart $cart): string
    {
        $code = $cart->relationLoaded('currency') && $cart->currency
            ? $cart->currency->code
            : null;

        return $code ?: (string) config('cart.default_currency', 'USD');
    }

    public function validate(Cart $cart): CartValidationResult
    {
        // Eager-load variant + product once to prevent N+1 across the loop.
        $cart->loadMissing(['items.variant.product']);

        $issues = [];

        foreach ($cart->items as $item) {
            // Collect static model-level issues (variant-deleted, -inactive,
            // product-inactive, product-cross-tenant).
            foreach ($item->issues() as $code) {
                $issues[] = ['item_id' => (int) $item->id, 'code' => $code];
            }

            // Per-line inventory check (fail open — no issue if Inventory
            // is unresolvable or has no balance row).
            try {
                $balance = $this->inventoryService->getBalance(
                    (int) $item->variant_id,
                    (int) $item->tenant_id,
                );

                if ($balance !== null) {
                    $available = (int) ($balance->available ?? 0);

                    if ((int) $item->quantity > $available) {
                        $issues[] = ['item_id' => (int) $item->id, 'code' => 'insufficient-stock'];
                    }
                }
            } catch (\Throwable) {
                // Inventory module disabled or unbound — emit no issue (fail open).
            }
        }

        return CartValidationResult::fromIssues($issues);
    }

    // ---------------------------------------------------------------------
    // Items — add / update / remove
    // ---------------------------------------------------------------------

    protected function performRepeatOrder(Cart $cart, int $orderId): Cart
    {
        return DB::transaction(function () use ($cart, $orderId) {
            $locked = Cart::query()->where('tenant_id', $cart->tenant_id)->where('user_id', $cart->user_id)
                ->lockForUpdate()->findOrFail($cart->id);
            $items = $this->cartRepository->orderItemsForBuyer((int) $locked->tenant_id, (int) $locked->user_id, $orderId);
            abort_if($items->isEmpty(), 422);
            foreach ($items->groupBy('variant_id') as $variantId => $lines) {
                $visible = ProductVariant::query()->where('tenant_id', $locked->tenant_id)->whereKey($variantId)
                    ->where('is_active', 1)->where('price', '>', 0)->whereHas('product', fn ($q) => $q->published())->exists();
                abort_unless($visible, 422);
                $quantity = (int) $lines->sum('quantity');
                $existing = (int) $locked->items()->where('variant_id', $variantId)->lockForUpdate()->value('quantity');
                if ($quantity <= $existing) {
                    continue;
                }
                $stock = $this->inventoryService->getBalance((int) $variantId, (int) $locked->tenant_id, (int) $this->inventoryService->getDefaultLocation((int) $locked->tenant_id)->id);
                abort_if(! $stock || $stock->available < $quantity, 422);
                $this->addItem($locked, (int) $variantId, $quantity - $existing);
                abort_if($this->consumeAddResult()?->adjustment !== null, 422);
            }

            return $this->list($locked);
        }, 3);
    }

    protected function performAddItem(Cart $cart, int $variantId, int $qty = 1): mixed
    {
        $qty = max(1, (int) $qty);

        // Tenant-match check (Principle I): variant must belong to the cart's tenant.
        $variant = ProductVariant::with('product')->find($variantId);
        if (
            ! $variant
            || ! $variant->product
            || (int) $variant->tenant_id !== (int) $cart->tenant_id
            || (int) $variant->product->tenant_id !== (int) $cart->tenant_id
        ) {
            throw new CartItemNotFoundException;
        }
        $this->assertNewSalesAllowed((int) $cart->tenant_id);

        if ($variant->product->vendor_id !== null && ! app(CommercePolicyInterface::class)->canSellVendor((int) $cart->tenant_id, (int) $variant->product->vendor_id)) {
            throw new CartItemNotFoundException;
        }
        if (! (bool) $variant->is_active) {
            throw new \RuntimeException(__('cart::app.cart-item.variant-inactive'));
        }

        [$appliedQty, $adjusted, $checked] = $this->clampQuantity(
            (int) $cart->tenant_id,
            $variantId,
            $qty,
            $cart->items()->where('variant_id', $variantId)->value('quantity') ?? 0
        );

        $item = DB::transaction(function () use ($cart, $variantId, $appliedQty) {
            // Lock-for-update on the lookup so two concurrent addItem calls
            // for the same variant do not both miss the existing row and race
            // to insert — the second would hit the (cart_id, variant_id)
            // unique constraint and throw an unhandled QueryException.
            $existing = $cart->items()
                ->where('variant_id', $variantId)
                ->lockForUpdate()
                ->first();

            if ($existing) {
                $existing->forceFill([
                    'quantity' => (int) $existing->quantity + $appliedQty,
                ])->save();

                return $existing->refresh();
            }

            // Cap check (inside transaction to close concurrent-overshoot race)
            $maxItems = (int) config('cart.max_items', 50);
            $currentCount = $cart->items()->count();
            if ($currentCount >= $maxItems) {
                throw new \RuntimeException(__('cart::app.cart-item.limit-reached'));
            }

            try {
                return CartItem::create([
                    'cart_id' => $cart->id,
                    'tenant_id' => $cart->tenant_id,
                    'variant_id' => $variantId,
                    'quantity' => $appliedQty,
                    'unit_price' => 0,
                    'line_total' => 0,
                ]);
            } catch (QueryException $e) {
                // Belt-and-suspenders: if the unique constraint on
                // (cart_id, variant_id) fires despite the lock (e.g. nested
                // transaction / savepoint), re-query and sum into the row.
                if (str_contains($e->getMessage(), '23000') || str_contains($e->getMessage(), 'UNIQUE')) {
                    $existing = $cart->items()
                        ->where('variant_id', $variantId)
                        ->lockForUpdate()
                        ->first();

                    if ($existing) {
                        $existing->forceFill([
                            'quantity' => (int) $existing->quantity + $appliedQty,
                        ])->save();

                        return $existing->refresh();
                    }
                }

                throw $e;
            }
        });

        // Capture wasRecentlyCreated BEFORE fresh() — fresh() rebuilds the
        // model from the DB and resets the flag to false.
        $wasCreated = (bool) $item->wasRecentlyCreated;

        $this->recalculate($cart);

        $adjustment = $adjusted ? [
            'requested' => $qty,
            'applied' => $appliedQty,
            'available' => $adjusted['available'],
        ] : null;

        $this->lastAddResult = new AddItemResult(
            item: $item->fresh(['variant.product', 'variant.image']),
            wasCreated: $wasCreated,
            adjustment: $adjustment,
            inventoryChecked: $checked,
        );

        return $item->fresh(['variant.product', 'variant.image']);
    }

    protected function performUpdateItem(CartItem $item, int $qty): ?CartItem
    {
        $qty = (int) $qty;
        if ($qty > (int) $item->quantity) {
            $this->assertNewSalesAllowed((int) $item->tenant_id);
        }

        if ($qty <= 0) {
            $this->removeItem($item);

            $this->lastUpdateResult = new UpdateItemResult(
                item: null,
                adjustment: null,
                inventoryChecked: true,
            );

            return null;
        }

        [$appliedQty, $adjusted, $checked] = $this->clampQuantity(
            (int) $item->tenant_id,
            (int) $item->variant_id,
            $qty,
        );

        $cart = $item->cart()->first();

        DB::transaction(function () use ($item, $appliedQty, $cart) {
            $item->forceFill(['quantity' => $appliedQty])->save();
            $this->recalculate($cart);
        });

        $adjustment = $adjusted ? [
            'requested' => $qty,
            'applied' => $appliedQty,
            'available' => $adjusted['available'],
        ] : null;

        $this->lastUpdateResult = new UpdateItemResult(
            item: $item->fresh(['variant.product', 'variant.image']),
            adjustment: $adjustment,
            inventoryChecked: $checked,
        );

        return $item->fresh(['variant.product', 'variant.image']);
    }

    protected function performRemoveItem(CartItem $item): bool
    {
        $cart = $item->cart()->first();

        $deleted = DB::transaction(fn () => (bool) $item->delete());

        if ($cart) {
            $this->recalculate($cart);
        }

        $this->lastAddResult = null;
        $this->lastUpdateResult = null;

        return $deleted;
    }

    /**
     * Soft-clamp the requested quantity against available inventory stock.
     * Never rejects — returns the clamped qty and an adjustment descriptor
     * when clamping occurred. When the Inventory port cannot resolve, the
     * requested qty is returned as-is with checked=false.
     *
     * @param  int|null  $existingQty  quantity already in the cart (for add-sum clamp)
     * @return array{0:int, 1:?array{available:int}, 2:bool}
     *                                                       [appliedQty, adjustment|null, inventoryChecked]
     */
    protected function clampQuantity(int $tenantId, int $variantId, int $requested, ?int $existingQty = null): array
    {
        try {
            $balance = $this->inventoryService->getBalance($variantId, $tenantId);
        } catch (\Throwable $e) {
            // Inventory module disabled or row missing — apply requested qty.
            return [$requested, null, false];
        }

        if (! $balance) {
            return [$requested, null, false];
        }

        // InventoryBalance exposes availability via the `available` accessor
        // (on_hand - reserved), not a persisted column.
        $available = (int) ($balance->available ?? 0);
        $toApply = $requested + (int) $existingQty;

        if ($available > 0 && $toApply > $available) {
            // Clamp the DELTA so the cart total lands on `available`.
            $clampedDelta = max(1, $available - (int) $existingQty);

            return [$clampedDelta, ['available' => $available], true];
        }

        return [$requested, null, true];
    }

    /**
     * Controller-side accessor: read (and clear) the most recent addItem()
     * result so the controller can pick 201 vs 200 and attach metadata.
     */
    public function consumeAddResult(): ?AddItemResult
    {
        $result = $this->lastAddResult;
        $this->lastAddResult = null;

        return $result;
    }

    /**
     * Controller-side accessor: read (and clear) the most recent updateItem()
     * result so the controller can attach quantity-clamping metadata.
     */
    public function consumeUpdateResult(): ?UpdateItemResult
    {
        $result = $this->lastUpdateResult;
        $this->lastUpdateResult = null;

        return $result;
    }

    // ---------------------------------------------------------------------
    // Coupon (lazy port)
    // ---------------------------------------------------------------------

    protected function performApplyCoupon(Cart $cart, string $code): Cart
    {
        $service = $this->resolveCoupon();

        $coupon = $service->findValidByCode((int) $cart->tenant_id, $code);
        if (! $coupon) {
            throw new \RuntimeException(__('cart::app.cart.coupon-unavailable'));
        }

        $cart->forceFill([
            'coupon_id' => method_exists($coupon, 'getKey') ? $coupon->getKey() : ($coupon->id ?? null),
            'coupon_code' => $code,
        ])->save();

        $discount = $service->computeDiscount($cart);
        $cart->forceFill(['coupon_discount' => $discount])->save();

        return $this->recalculate($cart);
    }

    protected function performRemoveCoupon(Cart $cart): Cart
    {
        // If a coupon is already absent, recalculate and return.
        if ($cart->coupon_id === null && $cart->coupon_code === null) {
            return $this->recalculate($cart);
        }

        // We only need the port to RE-VALIDATE removal semantics later; for
        // the MVP we clear the fields and recalculate.
        $cart->forceFill([
            'coupon_id' => null,
            'coupon_code' => null,
            'coupon_discount' => 0,
        ])->save();

        return $this->recalculate($cart);
    }

    protected function performApplyGiftCard(Cart $cart, string $rawCode, string $requestedAmount): array
    {
        return $this->container->make(GiftCardCheckoutInterface::class)->applyToCart((int) $cart->tenant_id, (int) $cart->user_id, (int) $cart->id, (int) $cart->currency_id, $rawCode, $requestedAmount);
    }

    protected function performRemoveGiftCard(Cart $cart, int $applicationId): void
    {
        $this->container->make(GiftCardCheckoutInterface::class)->removeFromCart((int) $cart->tenant_id, (int) $cart->user_id, (int) $cart->id, $applicationId);
    }

    /**
     * Loyalty redemption preview/apply/remove — resolved through the container
     * so Cart has no hard dependency on the Loyalty module (degrades gracefully
     * if Loyalty is disabled). Cart keeps authoritative totals; Loyalty returns
     * an authorized adjustment + allocation and Cart/Pricing/Tax own the final
     * payable remainder.
     */
    public function previewLoyalty(Cart $cart, int $pointsRequested): array
    {
        $cart = $this->recalculate($cart);

        return $this->container->make(LoyaltyCheckoutInterface::class)
            ->preview((int) $cart->tenant_id, (int) $cart->user_id, (int) $cart->id, (int) $cart->currency_id, $pointsRequested, (string) $cart->grand_total)
            ->toArray();
    }

    protected function performApplyLoyalty(Cart $cart, int $pointsRequested, string $idempotencyKey, string $policyChecksum): array
    {
        $cart = $this->recalculate($cart);
        $result = $this->container->make(LoyaltyCheckoutInterface::class)
            ->reserve((int) $cart->tenant_id, (int) $cart->user_id, (int) $cart->id, (int) $cart->currency_id, $pointsRequested, (string) $cart->grand_total, $idempotencyKey, $policyChecksum);

        // Recalculate so the response reflects the post-reservation totals.
        $this->recalculate($cart);

        return $result->toArray();
    }

    protected function performRemoveLoyalty(Cart $cart): void
    {
        $this->container->make(LoyaltyCheckoutInterface::class)
            ->releaseCart((int) $cart->tenant_id, (int) $cart->id, 'cart-remove:'.((int) $cart->id).':'.$cart->updated_at->timestamp);
        $this->recalculate($cart);
    }

    protected function resolveCoupon(): CouponEligibilityInterface
    {
        try {
            return $this->container->make(CouponEligibilityInterface::class);
        } catch (BindingResolutionException $e) {
            throw new FeatureUnavailableException('coupon', __('cart::app.cart.coupon-unavailable'), 0, $e);
        }
    }

    // ---------------------------------------------------------------------
    // Shipping (lazy port)
    // ---------------------------------------------------------------------

    public function estimateShipping(Cart $cart, array $address): array
    {
        $estimator = $this->resolveShipping();

        $cart = $this->recalculate($cart);

        // The estimator self-normalizes: id keys and name strings both resolve
        // to the area ids its zone matcher needs.
        return $estimator->estimate($cart, $address);
    }

    protected function resolveShipping(): ShippingEstimatorInterface
    {
        try {
            return $this->container->make(ShippingEstimatorInterface::class);
        } catch (BindingResolutionException $e) {
            throw new FeatureUnavailableException('shipping', __('cart::app.cart.shipping-unavailable'), 0, $e);
        }
    }

    // ---------------------------------------------------------------------
    // Post-checkout lifecycle
    // ---------------------------------------------------------------------

    /**
     * The cart's lines are now immutable order snapshots; the cart itself
     * becomes an empty, freshly-extended container for the next purchase.
     * Runs in a (nested) transaction so the caller's rollback undoes it.
     */
    public function clearAfterCheckout(Cart $cart): void
    {
        $this->resetCart($cart);
    }

    /**
     * Shared reset used by lazy expiry (list()) and by checkout: delete all
     * lines, drop the coupon, zero every total, and extend expires_at.
     */
    protected function resetCart(Cart $cart): void
    {
        DB::transaction(function () use ($cart) {
            $cart->items()->delete();
            $cart->forceFill([
                'subtotal' => 0,
                'discount_total' => 0,
                'tax_total' => 0,
                'shipping_total' => 0,
                'grand_total' => 0,
                'coupon_id' => null,
                'coupon_code' => null,
                'coupon_discount' => 0,
                'expires_at' => now()->addDays((int) config('cart.expiry_days', 7)),
            ])->save();
        });
        $cart->refresh();
    }

    // ---------------------------------------------------------------------
    // Helpers
    // ---------------------------------------------------------------------

    /**
     * Decimal-safe division by qty at scale 2.
     */
    protected function safeDiv(string $amount, string $divisor): string
    {
        if (bccomp($divisor, '0', 2) === 0) {
            return '0.00';
        }

        return bcdiv($amount, $divisor, 2);
    }

    /**
     * Floor a decimal string at zero (negative clamp).
     */
    protected function clampNegative(string $amount): string
    {
        return bccomp($amount, '0', 2) < 0 ? '0.00' : $amount;
    }

    private function assertNewSalesAllowed(int $tenantId): void
    {
        if (app()->bound(EntitlementServiceInterface::class) && ! app(EntitlementServiceInterface::class)->canStartSales($tenantId)) {
            throw new NewPurchasesUnavailableException;
        }
    }
}
