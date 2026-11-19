<?php

declare(strict_types=1);

namespace Modules\OrderReturn\App\Contracts;

use Carbon\CarbonInterface;
use Modules\Order\App\Models\Order;

interface ReturnPolicyServiceInterface
{
    /**
     * Return window in days for a tenant.
     *
     * $tenantId is deliberately part of the signature even though the
     * current implementation ignores it (REQ-053-006): the value is a
     * module config today and a per-tenant Settings (032) lookup later, and
     * no caller should have to change when that happens.
     */
    public function getReturnWindowDays(int $tenantId): int;

    /**
     * When the order was delivered, or null if it never was.
     *
     * `orders` carries no delivered_at column; the date is resolved from
     * Shipping's shipments, falling back to the order's own status history
     * (REQ-053-010). Null means "not delivered" — never "delivered long ago".
     */
    public function resolveDeliveredAt(Order $order): ?CarbonInterface;

    /** @return array<int, list<array{quantity:int, delivered_at: CarbonInterface}>> */
    public function deliveredLines(Order $order): array;

    /**
     * The last moment a return may be requested, or null when the order has
     * not been delivered.
     */
    public function returnWindowExpiresAt(Order $order, int $tenantId): ?CarbonInterface;
}
