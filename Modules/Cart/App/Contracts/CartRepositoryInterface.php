<?php

declare(strict_types=1);

namespace Modules\Cart\App\Contracts;

use DateTimeInterface;
use Illuminate\Support\Collection;
use Modules\BaseModule\App\Contracts\CrudRepositoryInterface;
use Modules\Cart\App\Models\Cart;
use Modules\Cart\App\Models\CartItem;

interface CartRepositoryInterface extends CrudRepositoryInterface
{
    public function lockForBuyerMutation(int $tenantId, int $userId, int $cartId): ?Cart;

    public function deleteExpiredForTenant(int $tenantId): void;

    public function findActiveForBuyer(int $tenantId, int $userId): ?Cart;

    public function orderItemsForBuyer(int $tenantId, int $userId, int $orderId): Collection;

    public function measurementSnapshot(int $tenantId, int $userId): ?array;

    public function lockTenant(int $tenantId): void;

    public function lockedCart(Cart $cart): Cart;

    public function activeForUpdate(int $tenantId, int $userId): ?Cart;

    public function createBasket(int $tenantId, int $userId, int $currencyId, DateTimeInterface $expiresAt): Cart;

    public function setCycle(Cart $cart, string $cycle, ?int $version = null): void;

    public function clearBasket(Cart $cart, string $cycle, DateTimeInterface $expiresAt): void;

    public function refreshBasket(Cart $cart): Cart;

    public function saveQuote(Cart $cart, array $totals, DateTimeInterface $expiresAt): Cart;

    public function cartForLine(CartItem $item): ?Cart;

    public function loadBasket(Cart $cart): Cart;

    public function loadPricingContext(Cart $cart): void;

    public function couponCategories(int $tenantId, array $productIds): Collection;
}
