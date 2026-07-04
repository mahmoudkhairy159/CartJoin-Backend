<?php

declare(strict_types=1);

namespace Modules\Cart\App\Contracts;

use Modules\Cart\App\Models\Cart;

/**
 * Cart service port consumed by other modules (e.g. Wishlist's move-to-cart).
 *
 * The Cart module ships a concrete binding in its ServiceProvider when the
 * implementation lands. Until then, consumers depend on this abstraction only.
 */
interface CartServiceInterface
{
    /**
     * Resolve (or create) the buyer's cart for the given tenant.
     */
    public function getOrCreateForUser(int $userId, int $tenantId): Cart;

    /**
     * Add a variant to the cart.
     *
     * Returns the added cart-item model (mixed until the Cart module ships a
     * dedicated CartItem model).
     */
    public function addItem(Cart $cart, int $variantId, int $qty = 1): mixed;
}
