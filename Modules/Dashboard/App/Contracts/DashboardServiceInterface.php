<?php

declare(strict_types=1);

namespace Modules\Dashboard\App\Contracts;

interface DashboardServiceInterface
{
    public function widget(
        string $guard,
        int $actorId,
        string $key,
        string $period = 'today',
        ?int $tenantId = null,
        ?int $vendorId = null,
    ): array;

    /**
     * Combine every vendor-api widget key (`overview, sales, open_orders,
     * low_stock, product_review`) for a single `period` into one response,
     * keyed by widget key. Purely additive — reuses `widget()` per key
     * (same cache, same per-key shape) rather than duplicating widget logic.
     */
    public function vendorSummary(int $actorId, string $period, int $tenantId, int $vendorId): array;
}
