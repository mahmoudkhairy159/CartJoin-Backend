<?php

declare(strict_types=1);

namespace Modules\PriceList\App\Contracts;

use Modules\PriceList\App\DTOs\PriceListPrice;

/**
 * Read contract exposing price-list overrides to price-computing consumers
 * (today: Modules\Pricing's BasePriceStage).
 *
 * Owned by PriceList, the module that owns the data — mirroring
 * Modules\FlashSale\App\Contracts\FlashSalePriceResolverInterface. Consumers
 * depend on this interface instead of importing PriceList's Eloquent models,
 * so PriceList can change its schema without breaking them (constitution
 * Principle II).
 *
 * Only scalars cross the boundary: the contract must not reference Pricing's
 * PriceContext, which would invert the dependency direction.
 *
 * Feature 074 (2026-08-07): the 4th argument changed from `?int $userGroupId`
 * to `?int $userId`, and `int $quantity` was added. PriceList now resolves the
 * user's group membership internally (closing the always-null `userGroupId`
 * gap documented by the 036-pricing-audit) and enforces `min_quantity`.
 */
interface PriceListResolverInterface
{
    /**
     * Resolve the active, currently-valid, min-quantity-eligible price-list
     * override for a variant, or null when no list targets it.
     *
     * The user's group membership is resolved internally from `$userId` (scoped
     * to `$tenantId`); a null `$userId` resolves no group-scoped list (only a
     * tenant-wide `NULL user_group_id` list may still match for an
     * authenticated tenant context).
     */
    public function resolve(
        int $variantId,
        int $tenantId,
        string $currency,
        ?int $userId,
        int $quantity,
        \DateTimeInterface $evaluatedAt,
    ): ?PriceListPrice;
}
