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
 */
interface PriceListResolverInterface
{
    /**
     * Resolve the active price-list override for a variant, or null when no
     * active list targets it.
     */
    public function resolve(
        int $variantId,
        int $tenantId,
        string $currency,
        ?int $userGroupId,
        \DateTimeInterface $evaluatedAt,
    ): ?PriceListPrice;
}
