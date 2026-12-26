<?php

declare(strict_types=1);

namespace Modules\ShippingProvider\App\Repositories;

use Illuminate\Database\Eloquent\Builder;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\ShippingProvider\App\Contracts\DhlTrackingRepositoryInterface;
use Modules\ShippingProvider\App\Models\ShipmentLabel;
use Modules\ShippingProvider\App\Models\TenantShippingProvider;

final class DhlTrackingRepository extends CustomBaseRepository implements DhlTrackingRepositoryInterface
{
    public function model(): string
    {
        return ShipmentLabel::class;
    }

    public function label(int $tenantId, int $shipmentId, int $labelId): ShipmentLabel
    {
        return $this->model->newQuery()
            ->where('tenant_id', $tenantId)->where('shipment_id', $shipmentId)->whereKey($labelId)
            ->whereHas('shipment', fn (Builder $shipment) => $shipment->where('tenant_id', $tenantId)->whereNull('voided_at')
                ->whereHas('order', fn (Builder $order) => $order->where('tenant_id', $tenantId)))
            ->whereHas('provider', fn (Builder $provider) => $provider
                ->where('code', 'dhl')->where('status', 1)->where('supports_tracking', 1))
            ->firstOrFail();
    }

    public function activeBinding(int $tenantId, int $providerId): TenantShippingProvider
    {
        return TenantShippingProvider::query()->where('tenant_id', $tenantId)->where('provider_id', $providerId)
            ->where('is_active', 1)->firstOrFail();
    }
}
