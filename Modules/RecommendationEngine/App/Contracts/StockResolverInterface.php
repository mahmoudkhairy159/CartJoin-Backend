<?php

declare(strict_types=1);

namespace Modules\RecommendationEngine\App\Contracts;

/**
 * Optional override for recommendation stock and backorder eligibility.
 * Otherwise the sellable variant query checks the default checkout location.
 */
interface StockResolverInterface
{
    /**
     * Return the available-for-sale quantity for the product in this tenant,
     * or null when stock is unknown.
     */
    public function availableQuantity(int $productId, int $tenantId): ?int;

    /**
     * Whether backorders are allowed for the product in this tenant.
     */
    public function allowsBackorder(int $productId, int $tenantId): bool;
}
