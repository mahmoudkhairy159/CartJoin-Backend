<?php

declare(strict_types=1);

namespace Modules\ShippingProvider\App\Repositories;

use App\Scopes\ActiveScope;
use Modules\ShippingProvider\App\Contracts\TestCarrierRepositoryInterface;
use Modules\ShippingProvider\App\Models\ShippingProvider;
use Modules\ShippingProvider\App\Models\TenantShippingProvider;
use Modules\Shipping\App\Models\Shipment;
use Prettus\Repository\Eloquent\BaseRepository;

final class TestCarrierRepository extends BaseRepository implements TestCarrierRepositoryInterface
{
    public function model(): string
    {
        return TenantShippingProvider::class;
    }

    public function binding(int $tenantId, int $providerId, bool $enabled = true): ?TenantShippingProvider
    {
        return $this->model->newQuery()->withoutGlobalScope(ActiveScope::class)->where('tenant_id', $tenantId)->where('provider_id', $providerId)->when($enabled, fn ($q) => $q->where('is_active', 1))->first();
    }

    public function providerId(): ?int
    {
        return ShippingProvider::query()->where('code', 'test')->value('id');
    }

    public function shipment(int $tenantId, int $shipmentId): Shipment
    {
        return Shipment::query()->where('tenant_id', $tenantId)->whereKey($shipmentId)->firstOrFail();
    }
}
