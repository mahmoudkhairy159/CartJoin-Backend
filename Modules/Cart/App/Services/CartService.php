<?php

declare(strict_types=1);

namespace Modules\Cart\App\Services;

use App\Contracts\Tenancy\TenantContextInterface;
use Illuminate\Contracts\Container\BindingResolutionException;
use Illuminate\Contracts\Container\Container;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\BaseModule\App\Services\BaseService;
use Modules\Cart\App\Contracts\CartContextInterface;
use Modules\Cart\App\Contracts\CartItemRepositoryInterface;
use Modules\Cart\App\Contracts\CartQuoteInterface;
use Modules\Cart\App\Contracts\CartRecoveryInterface;
use Modules\Cart\App\Contracts\CartServiceInterface;
use Modules\Cart\App\Contracts\ShippingEstimatorInterface;
use Modules\Cart\App\DTOs\AddItemResult;
use Modules\Cart\App\DTOs\CartQuote;
use Modules\Cart\App\DTOs\CartValidationResult;
use Modules\Cart\App\DTOs\UpdateItemResult;
use Modules\Cart\App\Exceptions\CartItemLimitReachedException;
use Modules\Cart\App\Exceptions\CartItemNotFoundException;
use Modules\Cart\App\Exceptions\CouponRejectedException;
use Modules\Cart\App\Exceptions\FeatureUnavailableException;
use Modules\Cart\App\Models\Cart;
use Modules\Cart\App\Models\CartItem;
use Modules\Cart\App\Repositories\CartRepository;
use Modules\Coupon\App\Enums\CouponRejectionReason;
use Modules\Currency\App\Contracts\CurrencyServiceInterface;
use Modules\GiftCard\App\Contracts\GiftCardCheckoutInterface;
use Modules\Inventory\App\Contracts\InventoryServiceInterface;
use Modules\Loyalty\App\Contracts\LoyaltyCheckoutInterface;
use Modules\PriceList\App\Contracts\ContractCatalogInterface;
use Modules\Product\App\Contracts\VendorOfferVisibilityInterface;
use Modules\Product\App\Models\Product;
use Modules\Product\App\Models\ProductVariant;
use Modules\Settings\App\Contracts\TenantSettingServiceInterface;
use Modules\Storefront\App\Contracts\ShoppingFunnelRecorderInterface;
use Modules\Storefront\App\Contracts\ShoppingMeasurementRequestContextInterface;
use Modules\Storefront\App\Services\StorefrontMaintenance;
use Modules\Storefront\App\Support\ShoppingMeasurementTransaction;
use Modules\Subscription\App\Contracts\EntitlementServiceInterface;
use Modules\Subscription\App\Exceptions\NewPurchasesUnavailableException;
use Modules\Tenant\App\Contracts\CommercePolicyInterface;
use Modules\Wallet\App\Contracts\WalletCheckoutInterface;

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
        protected readonly CartItemRepositoryInterface $cartItemRepository,
        protected readonly CartQuoteInterface $quotes,
        protected readonly InventoryServiceInterface $inventoryService,
        protected readonly CurrencyServiceInterface $currencyService,
        protected readonly Container $container,
    ) {}

    public function expireForTenant(int $tenantId): void
    {
        $this->cartRepository->deleteExpiredForTenant($tenantId);
    }

    private function lockBuyerMutation(Cart $cart): void
    {
        $locked = $this->cartRepository->lockForBuyerMutation(
            (int) $cart->tenant_id, (int) $cart->user_id, (int) $cart->id,
        ) ?? throw new CartItemNotFoundException;

        $cart->setRawAttributes($locked->getAttributes(), true)->unsetRelations();
    }

    /** Serialize actual buyer writes with checkout and recovery; reads never call this hook. */
    private function buyerMutation(Cart $cart, callable $mutation): mixed
    {
        if ($this->observedMutationCart === (int) $cart->id) {
            return $mutation();
        }
        $resolvedTenant = app(TenantContextInterface::class)->id();
        abort_if($resolvedTenant !== null && $resolvedTenant !== (int) $cart->tenant_id, 404);

        return DB::transaction(function () use ($cart, $mutation) {
            $this->lockBuyerMutation($cart);
            $cart->forceFill([
                'purchase_cycle' => $cart->purchase_cycle ?? (string) Str::uuid(),
                'basket_version' => $cart->basket_version + 1,
            ])->save();
            $this->observedMutationCart = (int) $cart->id;
            try {
                $result = $mutation();
            } finally {
                $this->observedMutationCart = null;
            }
            if (config('cart.recovery_enabled', false) && app(TenantContextInterface::class)->id() === (int) $cart->tenant_id) {
                $this->container->make(CartRecoveryInterface::class)
                    ->observeAction((int) $cart->tenant_id, (int) $cart->id, (int) $cart->user_id);
            }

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

    public function itemForBuyer(int $tenantId, int $userId, int $itemId): CartItem
    {
        return $this->cartItemRepository->findForBuyer($tenantId, $userId, $itemId)
            ?? throw new CartItemNotFoundException;
    }

    /** Recheck the original owner and line after buyerMutation locks and refreshes the cart. */
    private function lockedBuyerItem(Cart $cart, int $userId, int $itemId): CartItem
    {
        if ($cart->isExpired() || (int) $cart->user_id !== $userId) {
            throw new CartItemNotFoundException;
        }

        return $this->cartItemRepository->lockLine((int) $cart->tenant_id, (int) $cart->id, $itemId)
            ?? throw new CartItemNotFoundException;
    }

    public function updateItem(CartItem $item, int $qty): ?CartItem
    {
        $cart = $item->cart ?? throw new CartItemNotFoundException;
        $userId = (int) $cart->user_id;

        return $this->measuredAddition($cart, (int) $item->variant_id,
            fn () => $this->buyerMutation($cart, fn () => $this->performUpdateItem(
                $this->lockedBuyerItem($cart, $userId, (int) $item->id), $qty,
            )));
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
            $this->lockBuyerMutation($cart);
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
        $cart = $item->cart ?? throw new CartItemNotFoundException;
        $userId = (int) $cart->user_id;

        return $this->buyerMutation($cart, fn () => $this->performRemoveItem(
            $this->lockedBuyerItem($cart, $userId, (int) $item->id),
        ));
    }

    public function applyCoupon(Cart $cart, string $code): Cart
    {
        return $this->buyerMutation($cart, fn () => $this->performApplyCoupon($cart, $code));
    }

    public function removeCoupon(Cart $cart): Cart
    {
        return $this->buyerMutation($cart, fn () => $this->performRemoveCoupon($cart));
    }

    public function applyGiftCard(Cart $cart, string $rawCode, ?string $requestedAmount): array
    {
        return $this->buyerMutation($cart, fn () => $this->performApplyGiftCard($cart, $rawCode, $requestedAmount));
    }

    public function applyOwnedGiftCard(Cart $cart, string $publicId, ?string $requestedAmount): array
    {
        return $this->buyerMutation($cart, fn () => $this->container->make(GiftCardCheckoutInterface::class)
            ->applyOwnedToCart((int) $cart->tenant_id, (int) $cart->user_id, (int) $cart->id, (int) $cart->currency_id, $publicId, $requestedAmount));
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
                if ($existing->purchase_cycle === null) {
                    $existing->forceFill(['purchase_cycle' => (string) Str::uuid()])->save();
                }

                return $existing;
            }

            return Cart::create([
                'tenant_id' => $tenantId,
                'user_id' => $userId,
                'currency_id' => $this->resolveCurrencyId($tenantId),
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

    public function lockActiveCartId(int $tenantId, int $userId): ?int
    {
        $cart = Cart::active()->where('tenant_id', $tenantId)->where('user_id', $userId)->lockForUpdate()->first(['id']);

        return $cart === null ? null : (int) $cart->id;
    }

    public function activePayableContext(int $tenantId, int $userId, array $selection = []): array
    {
        $cart = Cart::active()
            ->where('tenant_id', $tenantId)
            ->where('user_id', $userId)
            ->when(DB::transactionLevel() > 0, fn ($query) => $query->lockForUpdate())
            ->first();

        if ($cart === null) {
            abort(404);
        }

        $prices = $this->quotes->priceLines($cart);
        $quote = $this->quotes->quote($cart, $prices);
        if (isset($selection['shipping_method_id'])) {
            $cart->setAttribute('subtotal', $quote->shippingBasis());
            $methods = $this->resolveShipping()->estimate($cart, $selection['shipping_address']);
            $method = collect($methods)->firstWhere('id', (int) $selection['shipping_method_id']);
            if ($method === null) {
                throw ValidationException::withMessages([
                    'shipping_method_id' => [__('invoice::app.checkout.shipping-reselect')],
                ]);
            }
            $quote = $this->quotes->quote($cart, $prices, (string) $method['cost']);
        }
        $tenders = $this->tenderProjection($cart, (string) $quote->totals['grand_total'], includeWallet: false);

        return [
            'cart_id' => (int) $cart->id,
            'currency_id' => (int) $cart->currency_id,
            'quote_revision' => $quote->revision,
            'payable_remainder' => $tenders['external_payment_due'],
        ];
    }

    private function tenderProjection(Cart $cart, string $grandTotal, bool $includeWallet = true, bool $withDetails = false): array
    {
        $tenantId = (int) $cart->tenant_id;
        $cartId = (int) $cart->id;
        $loyaltyService = $this->container->bound(LoyaltyCheckoutInterface::class)
            ? $this->container->make(LoyaltyCheckoutInterface::class) : null;
        $redemption = $withDetails ? $loyaltyService?->cartRedemptionSummary($tenantId, $cartId) : null;
        $loyalty = $withDetails
            ? ($redemption['value'] ?? '0.00')
            : ($loyaltyService?->activeAdjustmentForCart($tenantId, $cartId) ?? '0.00');
        $loyalty = $this->clampNegative($loyalty);
        $remaining = $this->clampNegative(bcsub($grandTotal, $loyalty, 2));
        $loyaltyDiscount = bcsub($grandTotal, $remaining, 2);
        $giftCards = $this->container->bound(GiftCardCheckoutInterface::class)
            ? $this->container->make(GiftCardCheckoutInterface::class)->previewCart(
                $tenantId, (int) $cart->user_id, $cartId, (int) $cart->currency_id, $remaining,
            )
            : ['applications' => [], 'gift_card_total' => '0.00'];
        $remaining = $this->clampNegative(bcsub($remaining, $giftCards['gift_card_total'], 2));
        $walletService = $includeWallet && $this->container->bound(WalletCheckoutInterface::class)
            ? $this->container->make(WalletCheckoutInterface::class) : null;
        $hold = $withDetails ? $walletService?->cartHoldSummary($tenantId, $cartId) : null;
        $wallet = $withDetails
            ? ($hold['amount'] ?? '0.00')
            : ($walletService?->activeAdjustmentForCart($tenantId, $cartId) ?? '0.00');

        // A held wallet amount greater than the eligible remainder needs new
        // authorization. Do not advertise it as part of the priced tender.
        $walletNeedsRefresh = bccomp($wallet, $remaining, 2) > 0;
        if ($walletNeedsRefresh) {
            $wallet = '0.00';
        }

        return [
            'gift_card_applications' => $giftCards['applications'],
            'gift_card_total' => $giftCards['gift_card_total'],
            'wallet_tender_total' => $wallet,
            'wallet_needs_refresh' => $walletNeedsRefresh,
            'loyalty_discount_total' => $loyaltyDiscount,
            'external_payment_due' => bcsub($remaining, $wallet, 2),
            ...($withDetails ? [
                'wallet_applied' => $hold['amount'] ?? '0.00',
                'wallet_hold_public_id' => $hold['public_id'] ?? null,
                'loyalty_redemption' => $redemption,
            ] : []),
        ];
    }

    /**
     * Resolve the currency id for a new cart. Uses the configured default
     * currency code; falls back to the first row in the currencies table.
     *
     * REQ-056-001: routed through CurrencyServiceInterface::findActivePayable()
     * (the producer-owned contract) rather than querying the Currency model
     * directly — Currency owns the fallback semantics now, not Cart
     * (constitution Principle II).
     */
    protected function resolveCurrencyId(int $tenantId): int
    {
        $currencyId = app(TenantSettingServiceInterface::class)->findByTenantId($tenantId)?->currency_id;
        $currency = $this->currencyService->findActivePayable(
            $currencyId === null ? null : (int) $currencyId,
            (string) config('cart.default_currency', 'USD'),
        );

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
        return DB::transaction(function () use ($cart): Cart {
            $cart = $this->lockCart($cart);
            if ($cart->isExpired()) {
                $this->resetCart($cart);
            }

            return $this->loadCartItems($this->recalculate($cart));
        });
    }

    public function recalculate(Cart $cart): Cart
    {
        return DB::transaction(function () use ($cart): Cart {
            $cart = $this->lockCart($cart);

            return $this->persistQuote($cart, $this->quotes->quote($cart, $this->quotes->priceLines($cart)));
        });
    }

    private function lockCart(Cart $cart): Cart
    {
        return Cart::query()->where('tenant_id', $cart->tenant_id)
            ->where('user_id', $cart->user_id)->whereKey($cart->id)->lockForUpdate()->firstOrFail();
    }

    private function persistQuote(Cart $cart, CartQuote $quote): Cart
    {
        foreach ($cart->items()->get() as $item) {
            $line = $quote->lines[$item->id];
            $item->forceFill([
                'flash_sale_product_id' => $line['flash_sale_product_id'],
                'flash_sale_offer' => $line['flash_sale'],
                'unit_price' => $line['unit_price'],
                'unit_discount' => $line['unit_discount'],
                'tax_amount' => $line['unit_tax'],
                'line_total' => bcsub($line['paid_goods'], $line['tax_total'], 2),
            ])->save();
        }

        $cart->forceFill([
            ...array_intersect_key($quote->totals, array_flip([
                'subtotal', 'discount_total', 'coupon_discount', 'shipping_total', 'tax_total', 'grand_total',
            ])),
            'expires_at' => now()->addDays((int) config('cart.expiry_days', 7)),
        ])->save();

        return $cart->refresh()->setAttribute('coupon_reason_code', $quote->coupon?->reasonCode())
            ->setAttribute('coupon_message', $quote->coupon?->reason?->label())
            ->setAttribute('coupon_pending_shipping', $quote->awaitingShipping());
    }

    public function snapshot(Cart $cart): Cart
    {
        return $this->loadCartItems($cart);
    }

    private function loadCartItems(Cart $cart): Cart
    {
        $cart = $cart->load([
            'currency',
            'items.variant.product.translations',
            'items.variant.product.vendor.translations',
            'items.variant.image',
            'items' => fn ($query) => $query->orderBy('created_at', 'desc'),
        ])->loadCount('items');

        return $cart->setAttribute('tender_projection', $this->tenderProjection($cart, (string) $cart->grand_total, withDetails: true));
    }

    public function validate(Cart $cart): CartValidationResult
    {
        // Eager-load variant + product once to prevent N+1 across the loop.
        $cart->loadMissing(['items.variant.product']);

        $issues = [];
        $productIds = $cart->items->pluck('variant.product_id')->filter()->unique()->map(fn ($id) => (int) $id)->all();
        $eligible = array_fill_keys($this->operationallyEligibleIds((int) $cart->tenant_id, $productIds), true);

        foreach ($cart->items as $item) {
            // Collect static model-level issues (variant-deleted, -inactive,
            // product-inactive, product-cross-tenant).
            foreach ($item->issues() as $code) {
                $issues[] = ['item_id' => (int) $item->id, 'code' => $code];
            }
            $productId = $item->variant?->product_id;
            if ($productId !== null && (! isset($eligible[$productId]) || ! $this->contractProductVisible($cart, (int) $productId))) {
                $issues[] = ['item_id' => (int) $item->id, 'code' => 'product-unavailable'];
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
            $this->container->make(StorefrontMaintenance::class)->assertAvailable((int) $locked->tenant_id);
            foreach ($items->groupBy('variant_id') as $variantId => $lines) {
                $visible = ProductVariant::query()->where('tenant_id', $locked->tenant_id)->whereKey($variantId)
                    ->where('is_active', 1)->where('price', '>', 0)->whereHas('product', fn ($q) => $q->published())->exists();
                abort_unless($visible, 422);
                $quantity = (int) $lines->sum('quantity');
                $existing = (int) $locked->items()->where('variant_id', $variantId)->lockForUpdate()->value('quantity');
                if ($quantity <= $existing) {
                    continue;
                }
                $stock = $this->inventoryService->getBalance((int) $variantId, (int) $locked->tenant_id);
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
            || ! $this->contractProductVisible($cart, (int) $variant->product_id)
            || $this->operationallyEligibleIds((int) $cart->tenant_id, [(int) $variant->product_id]) === []
        ) {
            throw new CartItemNotFoundException;
        }
        $this->assertNewSalesAllowed((int) $cart->tenant_id);

        if ($variant->product->vendor_id !== null && ! app(CommercePolicyInterface::class)->canSellVendor((int) $cart->tenant_id, (int) $variant->product->vendor_id)) {
            throw new CartItemNotFoundException;
        }
        if (! (bool) $variant->is_active || ($variant->product->vendor_id !== null && bccomp((string) $variant->price, '0', 2) <= 0)) {
            throw new \RuntimeException(__('cart::app.cart-item.variant-inactive'));
        }
        if (($variant->product->vendor_id !== null || $variant->product->published_at !== null)
            && ! $variant->product->isCurrentlyPublished()) {
            throw new CartItemNotFoundException;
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
                throw new CartItemLimitReachedException;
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
            $this->performRemoveItem($item);

            $this->lastUpdateResult = new UpdateItemResult(
                item: null,
                adjustment: null,
                inventoryChecked: true,
            );

            return null;
        }

        $cart = $item->cart()->firstOrFail();
        $productId = $item->variant?->product_id;
        if (! $item->isAvailable() || ($productId !== null && (! $this->contractProductVisible($cart, (int) $productId)
            || $this->operationallyEligibleIds((int) $cart->tenant_id, [(int) $productId]) === []))) {
            throw new CartItemNotFoundException;
        }
        [$appliedQty, $adjusted, $checked] = $this->clampQuantity(
            (int) $item->tenant_id,
            (int) $item->variant_id,
            $qty,
        );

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

    private function contractProductVisible(Cart $cart, int $productId): bool
    {
        $catalog = $this->container->make(ContractCatalogInterface::class);
        $tenantId = (int) $cart->tenant_id;

        return $catalog->canSee($tenantId, $productId, $catalog->buyer($tenantId, (int) $cart->user_id));
    }

    private function operationallyEligibleIds(int $tenantId, array $productIds): array
    {
        if ($productIds === [] || ! $this->container->bound(VendorOfferVisibilityInterface::class)) {
            return $productIds;
        }

        $products = Product::query()->where('products.tenant_id', $tenantId)->whereKey($productIds);

        return $this->container->make(VendorOfferVisibilityInterface::class)->apply($products)->pluck('products.id')->all();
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
        $quote = $this->quotes->quote($cart, $this->quotes->priceLines($cart), code: $code);
        if (! $quote->coupon?->eligible) {
            throw new CouponRejectedException($quote->coupon?->reason ?? CouponRejectionReason::NOT_FOUND);
        }
        $cart->forceFill(['coupon_id' => $quote->coupon->couponId, 'coupon_code' => $quote->coupon->code]);

        return $this->loadCartItems($this->persistQuote($cart, $quote));
    }

    protected function performRemoveCoupon(Cart $cart): Cart
    {
        $cart->forceFill(['coupon_id' => null, 'coupon_code' => null]);

        return $this->loadCartItems($this->persistQuote($cart, $this->quotes->quote($cart, $this->quotes->priceLines($cart))));
    }

    protected function performApplyGiftCard(Cart $cart, string $rawCode, ?string $requestedAmount): array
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
            ->preview((int) $cart->tenant_id, (int) $cart->user_id, (int) $cart->id, (int) $cart->currency_id, $pointsRequested, $this->clampNegative(bcsub((string) $cart->grand_total, (string) ($cart->shipping_total ?? '0.00'), 2)))
            ->toArray();
    }

    protected function performApplyLoyalty(Cart $cart, int $pointsRequested, string $idempotencyKey, string $policyChecksum): array
    {
        $cart = $this->recalculate($cart);
        $result = $this->container->make(LoyaltyCheckoutInterface::class)
            ->reserve((int) $cart->tenant_id, (int) $cart->user_id, (int) $cart->id, (int) $cart->currency_id, $pointsRequested, $this->clampNegative(bcsub((string) $cart->grand_total, (string) ($cart->shipping_total ?? '0.00'), 2)), $idempotencyKey, $policyChecksum);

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

    public function reviewedTenders(Cart $cart, string $grandTotal): array
    {
        $projection = $this->tenderProjection($cart, $grandTotal);

        return $projection + [
            'purchase_cycle' => $cart->purchase_cycle,
            'basket_version' => $cart->basket_version,
            'tender_revision' => hash('sha256', json_encode([$cart->purchase_cycle, $cart->basket_version, $projection], JSON_THROW_ON_ERROR)),
        ];
    }

    public function estimateShipping(Cart $cart, array $address): array
    {
        return DB::transaction(function () use ($cart, $address): array {
            $cart = $this->lockCart($cart);
            if ($cart->isExpired()) {
                return [];
            }
            $prices = $this->quotes->priceLines($cart);
            $cart->setAttribute('subtotal', $this->quotes->quote($cart, $prices)->shippingBasis());

            $methods = $this->resolveShipping()->estimate($cart, $address);
            foreach ($methods as &$method) {
                $quote = $this->quotes->quote($cart, $prices, (string) $method['cost']);
                $method['quote'] = [
                    ...$quote->toArray(),
                    ...$this->reviewedTenders($cart, (string) $quote->totals['grand_total']),
                ];
                $method['shipping_charges'] = [
                    'buyer_shipping_quote_total' => $method['cost'],
                    'checkout_shipping_total' => $method['quote']['shipping_total'],
                    'shipping_discount_total' => bcsub((string) $method['cost'], (string) $method['quote']['shipping_total'], 2),
                ];
            }
            unset($method);

            return $methods;
        });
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
            if ($this->container->bound(GiftCardCheckoutInterface::class)) {
                $this->container->make(GiftCardCheckoutInterface::class)
                    ->clearCartApplications((int) $cart->tenant_id, (int) $cart->id);
            }
            $cart->forceFill([
                'purchase_cycle' => (string) Str::uuid(),
                'basket_version' => 1,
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

    protected function clampNegative(string $amount): string
    {
        return bccomp($amount, '0', 2) < 0 ? '0.00' : $amount;
    }

    private function assertNewSalesAllowed(int $tenantId): void
    {
        $this->container->make(StorefrontMaintenance::class)->assertAvailable($tenantId);

        if (! app(CommercePolicyInterface::class)->storefrontOpen($tenantId)
            || (app()->bound(EntitlementServiceInterface::class) && ! app(EntitlementServiceInterface::class)->canStartSales($tenantId))) {
            throw new NewPurchasesUnavailableException;
        }
    }
}
