<?php

declare(strict_types=1);

namespace Modules\OrderReturn\App\Services;

use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Modules\Order\App\Enums\OrderStatus;
use Modules\Order\App\Models\Order;
use Modules\OrderReturn\App\Contracts\ReturnPolicyServiceInterface;
use Modules\Settings\App\Contracts\TenantSettingServiceInterface;
use Modules\Shipping\App\Enums\ShipmentStatus;

class ReturnPolicyService implements ReturnPolicyServiceInterface
{
    public function __construct(private readonly TenantSettingServiceInterface $tenantSettings) {}

    public function getReturnWindowDays(int $tenantId): int
    {
        return (int) ($this->tenantSettings->findByTenantId($tenantId)?->return_window_days
            ?? config('orderreturn.return_window_days', 14));
    }

    /**
     * Delivery date resolution (REQ-053-010), in order:
     *
     *   1. the latest `shipments.delivered_at` for the order — Shipping
     *      stamps it on the `delivered` transition and is the most precise
     *      signal the platform has;
     *   2. the `order_status_history` row that moved the order to
     *      `delivered` — covers digital goods, in-person handover, and
     *      back-office corrections that never produced a shipment;
     *   3. null.
     *
     * Null is returned rather than falling back to `placed_at`: an order that
     * was never delivered must be rejected as undelivered, not as
     * window-expired. Silently starting the clock at purchase would deny
     * returns on goods still in transit.
     */
    public function resolveDeliveredAt(Order $order): ?CarbonInterface
    {
        $shipped = DB::table('shipments')
            ->where('order_id', $order->id)
            ->where('tenant_id', $order->tenant_id)
            ->where('status', ShipmentStatus::DELIVERED->value)
            ->whereNotNull('delivered_at')
            ->max('delivered_at');

        if ($shipped) {
            return Carbon::parse($shipped);
        }

        $history = DB::table('order_status_history')
            ->where('order_id', $order->id)
            ->where('tenant_id', $order->tenant_id)
            ->where('to_status', OrderStatus::DELIVERED->value)
            ->max('created_at');

        if ($history) {
            return Carbon::parse($history);
        }

        // Last resort: the order sits in `delivered` but carries neither a
        // shipment nor a history row (seeded or imported data). Trust the
        // status and use the row's own last update.
        if ($order->status === OrderStatus::DELIVERED && $order->updated_at) {
            return Carbon::parse($order->updated_at);
        }

        return null;
    }

    public function returnWindowExpiresAt(Order $order, int $tenantId): ?CarbonInterface
    {
        $deliveredAt = $this->resolveDeliveredAt($order);

        if ($deliveredAt === null) {
            return null;
        }

        return $deliveredAt->copy()->addDays($this->getReturnWindowDays($tenantId))->endOfDay();
    }
}
