<?php

declare(strict_types=1);

namespace Modules\Promotion\App\Contracts;

use Modules\Promotion\App\DTOs\PromotionAdjustment;

/**
 * Read contract exposing automatic promotions to price-computing consumers
 * (today: Modules\Pricing's PromotionStage).
 *
 * Owned by Promotion, the module that owns the data — mirroring
 * Modules\FlashSale\App\Contracts\FlashSalePriceResolverInterface. Consumers
 * depend on this interface instead of importing Promotion's Eloquent models
 * (and, importantly, instead of knowing how promotion_rules encodes product
 * targeting), so Promotion can change its schema without breaking them
 * (constitution Principle II).
 *
 * Only scalars cross the boundary: the contract must not reference Pricing's
 * PriceContext, which would invert the dependency direction.
 *
 * The caller passes `$productId` rather than a variant id so that Promotion
 * carries no dependency on Modules\Product — resolving variant → product is
 * the caller's job, and Pricing already depends on Product legitimately.
 */
interface PromotionPriceResolverInterface
{
    /**
     * Resolve the highest-priority active promotion for the tenant at the given
     * time, evaluated against the supplied product, or null when none is active.
     *
     * A null `$productId` means the product could not be resolved; a promotion
     * carrying product-targeting rules is then reported as not eligible.
     */
    public function resolve(
        int $tenantId,
        ?int $productId,
        \DateTimeInterface $evaluatedAt,
    ): ?PromotionAdjustment;
}
