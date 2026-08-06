<?php

declare(strict_types=1);

namespace Modules\RecommendationEngine\App\Contracts;

/**
 * Optional port for reaching stock/availability without hard-coupling this
 * module to Modules\Inventory (Principle II). Bound in
 * RecommendationEngineServiceProvider inside a try/catch
 * BindingResolutionException guard — when unbound, the stock leg of
 * eligibility is skipped (publishability still applies), per research.md R7.
 */
interface StockResolverInterface
{
    /**
     * Return the available-for-sale quantity for the product in this tenant,
     * or null when unknown (in which case the stock check is skipped).
     */
    public function availableQuantity(int $productId, int $tenantId): ?int;

    /**
     * Whether backorders are allowed for the product in this tenant.
     */
    public function allowsBackorder(int $productId, int $tenantId): bool;
}
