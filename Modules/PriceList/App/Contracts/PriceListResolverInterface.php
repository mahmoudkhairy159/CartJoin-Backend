<?php

declare(strict_types=1);

namespace Modules\PriceList\App\Contracts;

use Modules\PriceList\App\DTOs\PriceListPrice;
use Modules\PriceList\App\DTOs\ContractBuyer;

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
     * to `$tenantId`). Only a tenant-wide audience explicitly approved for all
     * shoppers can match a guest. Unclassified legacy lists are ineligible.
     */
    public function resolve(
        int $variantId,
        int $tenantId,
        string $currency,
        ?int $userId,
        int $quantity,
        \DateTimeInterface $evaluatedAt,
        ?ContractBuyer $contractBuyer = null,
    ): ?PriceListPrice;

    /**
     * @param  int[]  $variantIds
     * @return array<int, PriceListPrice> Selected overrides keyed by variant ID.
     */
    public function resolveMany(
        array $variantIds,
        int $tenantId,
        string $currency,
        ?int $userId,
        int $quantity,
        \DateTimeInterface $evaluatedAt,
    ): array;

    public function resolveForPreview(
        int $variantId,
        int $tenantId,
        string $currency,
        int $buyerId,
        int $quantity,
        \DateTimeInterface $evaluatedAt,
        int $listId,
        int $versionId,
        ?ContractBuyer $contractBuyer = null,
    ): ?PriceListPrice;

    /** @return int[] Eligible published thresholds above the current quantity. */
    public function futureQuantities(
        int $variantId,
        int $tenantId,
        string $currency,
        ?int $buyerId,
        int $quantity,
        \DateTimeInterface $evaluatedAt,
    ): array;

    public function buyerBelongsToGroup(int $tenantId, int $buyerId, int $groupId): bool;
}
