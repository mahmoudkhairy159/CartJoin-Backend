<?php

declare(strict_types=1);

namespace Modules\Shipping\App\Repositories;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Shipping\App\Contracts\ShippingRateRepositoryInterface;
use Modules\Shipping\App\Models\ShippingMethod;
use Modules\Shipping\App\Models\ShippingRate;

class ShippingRateRepository extends CustomBaseRepository implements ShippingRateRepositoryInterface
{
    public function lockMethod(int $tenantId, int $methodId): ShippingMethod
    {
        return ShippingMethod::query()->where('tenant_id', $tenantId)->whereKey($methodId)->lockForUpdate()->firstOrFail();
    }

    public function model(): string
    {
        return ShippingRate::class;
    }

    protected function fileFields(): array
    {
        return [];
    }

    /**
     * All rates for a method in a tenant, ordered for matching.
     */
    public function listForMethod(int $tenantId, int $methodId): Collection
    {
        return $this->model
            ->where('tenant_id', $tenantId)
            ->where('shipping_method_id', $methodId)
            ->orderByDesc('priority')
            ->orderBy('min_order_amount')
            ->orderBy('id')
            ->get();
    }

    /**
     * Tenant-scoped single rate with its method eager-loaded.
     */
    public function findOneForTenant(int $tenantId, int $id): ?ShippingRate
    {
        return $this->model
            ->where('tenant_id', $tenantId)
            ->where('id', $id)
            ->with($this->rateRelations($tenantId))
            ->first();
    }

    public function ratePage(int $tenantId, array $filters, int $perPage, ?string $sortBy, string $sortDirection): LengthAwarePaginator
    {
        return $this->getAll(filters: [...$filters, 'tenantId' => $tenantId], with: $this->rateRelations($tenantId),
            sortBy: $sortBy, sortDirection: $sortDirection)->where('shipping_rates.tenant_id', $tenantId)->paginate($perPage);
    }

    private function rateRelations(int $tenantId): array
    {
        return ['shippingMethod' => fn ($methods) => $methods->where('tenant_id', $tenantId)->with('translations')];
    }

    public function createRate(ShippingMethod $method, array $data): ShippingRate
    {
        $rate = $this->createOne([...$data, 'tenant_id' => $method->tenant_id, 'shipping_method_id' => $method->id]);
        if (! $rate instanceof ShippingRate) {
            throw new \RuntimeException('Failed to persist ShippingRate.');
        }

        return $rate;
    }

    public function saveRate(ShippingRate $rate): bool
    {
        return $rate->save();
    }

    public function deleteRate(ShippingRate $rate): bool
    {
        return (bool) $rate->delete();
    }
}
