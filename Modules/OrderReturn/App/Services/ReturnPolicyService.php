<?php

declare(strict_types=1);

namespace Modules\OrderReturn\App\Services;

use Carbon\Carbon;
use Carbon\CarbonInterface;
use Modules\Order\App\Models\Order;
use Modules\OrderReturn\App\Contracts\ReturnItemRepositoryInterface;
use Modules\OrderReturn\App\Contracts\ReturnPolicyServiceInterface;
use Modules\Settings\App\Contracts\TenantSettingServiceInterface;
use Modules\Shipping\App\Contracts\DeliveredOrderLinesInterface;

class ReturnPolicyService implements ReturnPolicyServiceInterface
{
    public function __construct(
        private readonly TenantSettingServiceInterface $tenantSettings,
        private readonly DeliveredOrderLinesInterface $deliveries,
        private readonly ReturnItemRepositoryInterface $items,
    ) {}

    public function getReturnWindowDays(int $tenantId): int
    {
        return (int) ($this->tenantSettings->findByTenantId($tenantId)?->return_window_days
            ?? config('orderreturn.return_window_days', 14));
    }

    public function deliveredLines(Order $order): array
    {
        $qualified = $this->deliveries->deliveredLines((int) $order->tenant_id, (int) $order->id);
        if ($qualified['has_manifest']) {
            return $qualified['lines'];
        }

        $history = $this->items->legacyDeliveryTime($order);

        if (! $history) {
            return [];
        }

        $deliveredAt = Carbon::parse($history);

        return $this->items->orderLines($order)
            ->mapWithKeys(fn ($item) => [(int) $item->id => [[
                'quantity' => (int) $item->quantity, 'delivered_at' => $deliveredAt,
            ]]])->all();
    }

    public function resolveDeliveredAt(Order $order): ?CarbonInterface
    {
        return collect($this->deliveredLines($order))->collapse()->max('delivered_at');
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
