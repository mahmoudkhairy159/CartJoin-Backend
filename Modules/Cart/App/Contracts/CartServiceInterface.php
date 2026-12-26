<?php

declare(strict_types=1);

namespace Modules\Cart\App\Contracts;

use Modules\BaseModule\App\Contracts\BaseServiceInterface;
use Modules\Cart\App\DTOs\CartValidationResult;
use Modules\Cart\App\Models\Cart;
use Modules\Cart\App\Models\CartItem;

/**
 * Cart service contract. Consumed by the Cart module's own controllers and
 * by other modules (e.g. Wishlist's move-to-cart). The `getOrCreateForUser`
 * and `addItem` methods are the original Wishlist-port surface; their
 * signatures are kept stable for source-compat. The remaining methods form
 * the full buyer-facing cart surface.
 */
interface CartServiceInterface extends BaseServiceInterface
{
    public function reviewedTenders(Cart $cart, string $grandTotal): array;

    /** Read the current cart without extending expiry or repricing unrelated contents. */
    public function snapshot(Cart $cart): Cart;

    /** A line in the current buyer's active cart, or CartItemNotFoundException. */
    public function itemForBuyer(int $tenantId, int $userId, int $itemId): CartItem;

    public function expireForTenant(int $tenantId): void;

    public function getOrCreateForUser(int $userId, int $tenantId): Cart;

    /**
     * Add a variant to the cart. Returns a CartItem (kept as mixed for the
     * Wishlist port's source-compat — internal callers cast as needed).
     */
    public function repeatOrder(Cart $cart, int $orderId): Cart;

    public function addItem(Cart $cart, int $variantId, int $qty = 1): mixed;

    /**
     * List the cart with eager-loaded items + variant + product + media and
     * server-side recalculated totals. Resets an expired cart to empty.
     */
    public function list(Cart $cart): Cart;

    /**
     * Update a cart item's quantity. qty = 0 removes the line. Soft-clamps
     * to available stock. Returns the updated item (or null when removed).
     */
    public function updateItem(CartItem $item, int $qty): ?CartItem;

    /**
     * Remove a cart item from its cart.
     */
    public function removeItem(CartItem $item): bool;

    /**
     * Apply an eligible coupon against the buyer's current server quote.
     */
    public function applyCoupon(Cart $cart, string $code): Cart;

    /**
     * Remove the applied coupon and recalculate the quote.
     */
    public function removeCoupon(Cart $cart): Cart;

    /**
     * Estimate shipping for the cart to a destination address.
     *
     * @param  array{country?: string, region?: string, city?: ?string, postal_code?: ?string}  $address
     * @return array<int, array{method: string, rate: string, eta: ?string}>
     */
    public function estimateShipping(Cart $cart, array $address): array;

    /**
     * Re-run the PriceResolver pipeline for every line and recompute cart
     * totals server-side. Client-submitted totals are ignored.
     */
    public function recalculate(Cart $cart): Cart;

    /**
     * Pre-checkout readiness check. Surfaced read-only at the cart layer.
     */
    public function validate(Cart $cart): CartValidationResult;

    public function applyGiftCard(Cart $cart, string $rawCode, ?string $requestedAmount): array;

    public function applyOwnedGiftCard(Cart $cart, string $publicId, ?string $requestedAmount): array;

    public function removeGiftCard(Cart $cart, int $applicationId): void;

    /**
     * Side-effect-free loyalty redemption preview against the cart total.
     */
    public function previewLoyalty(Cart $cart, int $pointsRequested): array;

    /**
     * Create/update the active loyalty reservation for this cart.
     */
    public function applyLoyalty(Cart $cart, int $pointsRequested, string $idempotencyKey, string $policyChecksum): array;

    /**
     * Release the cart's active loyalty reservation (idempotent).
     */
    public function removeLoyalty(Cart $cart): void;

    /**
     * Empty the cart once its contents have been converted into orders:
     * delete every line, drop the applied coupon, zero the totals, and
     * refresh expires_at. Called by Order's CheckoutService INSIDE the
     * checkout transaction, so a rollback restores the cart untouched.
     */
    public function clearAfterCheckout(Cart $cart): void;
}
