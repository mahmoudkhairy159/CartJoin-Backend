<?php

declare(strict_types=1);

namespace Modules\Shipping\App\Repositories;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Cart\App\Models\Cart;
use Modules\Shipping\App\Contracts\ShippingMethodRepositoryInterface;
use Modules\Shipping\App\Models\ShippingMethod;
use Modules\Shipping\App\Models\ShippingZone;

class ShippingMethodRepository extends CustomBaseRepository implements ShippingMethodRepositoryInterface
{
    public function model(): string
    {
        return ShippingMethod::class;
    }

    protected function fileFields(): array
    {
        return [];
    }

    /**
     * All methods for a zone in a tenant, ordered for display.
     */
    public function listForZone(int $tenantId, int $zoneId): Collection
    {
        return $this->model
            ->where('tenant_id', $tenantId)
            ->where('shipping_zone_id', $zoneId)
            ->with('translations')
            ->orderBy('sort_order')
            ->get();
    }

    /**
     * Tenant-scoped single method with zone + rates eager-loaded.
     */
    public function findOneForTenant(int $tenantId, int $id): ?ShippingMethod
    {
        return $this->model
            ->where('tenant_id', $tenantId)
            ->where('id', $id)
            ->with($this->methodRelations($tenantId))
            ->with(['rates' => fn ($rates) => $rates->where('tenant_id', $tenantId)])
            ->first();
    }

    /**
     * Whether a method id belongs to the tenant (Principle I — wrong-tenant
     * looks like not-found). Used by ShippingRateService's method-ownership gate.
     */
    public function existsForTenant(int $tenantId, int $methodId): bool
    {
        return $this->model
            ->where('tenant_id', $tenantId)
            ->where('id', $methodId)
            ->exists();
    }

    public function methodPage(int $tenantId, array $filters, int $perPage, ?string $sortBy, string $sortDirection): LengthAwarePaginator
    {
        return $this->getAll(filters: [...$filters, 'tenantId' => $tenantId], with: $this->methodRelations($tenantId),
            sortBy: $sortBy, sortDirection: $sortDirection)->where('shipping_methods.tenant_id', $tenantId)->paginate($perPage);
    }

    private function methodRelations(int $tenantId): array
    {
        return ['translations', 'shippingZone' => fn ($zones) => $zones->where('tenant_id', $tenantId)->with('translations')];
    }

    public function createMethod(int $tenantId, int $zoneId, array $data): ShippingMethod
    {
        $method = $this->createOne([...$data, 'tenant_id' => $tenantId, 'shipping_zone_id' => $zoneId]);
        if (! $method instanceof ShippingMethod) {
            throw new \RuntimeException('Failed to persist ShippingMethod.');
        }

        return $method;
    }

    public function updateMethod(ShippingMethod $method, array $changes): bool
    {
        unset($changes['tenant_id'], $changes['shipping_zone_id']);

        return $method->update($changes);
    }

    public function deleteMethod(ShippingMethod $method): bool
    {
        return (bool) $method->delete();
    }

    public function activeForZone(ShippingZone $zone): iterable
    {
        return $zone->methods()->where('tenant_id', $zone->tenant_id)->where('is_active', 1)
            ->with(['translations', 'rates' => fn ($rates) => $rates->where('tenant_id', $zone->tenant_id)])
            ->orderBy('sort_order')->orderBy('id')->lazy(100);
    }

    public function ratesForQuote(ShippingMethod $method): Collection
    {
        $method->loadMissing(['rates' => fn ($rates) => $rates->where('tenant_id', $method->tenant_id)]);

        // Callers may already have loaded an unconstrained rates relation.
        return $method->rates->where('tenant_id', $method->tenant_id)->where('shipping_method_id', $method->id);
    }

    public function weightInputs(Cart $cart): Collection
    {
        // Keep the in-memory lines supplied by assisted order drafts.
        $tenant = fn ($query) => $query->where('tenant_id', $cart->tenant_id);
        $cart->loadMissing(['items' => $tenant, 'items.variant' => $tenant, 'items.variant.product' => $tenant]);

        return $cart->items;
    }
}
