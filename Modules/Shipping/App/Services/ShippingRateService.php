<?php

declare(strict_types=1);

namespace Modules\Shipping\App\Services;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Collection;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\BaseModule\App\Services\BaseService;
use Modules\Shipping\App\Contracts\ShippingRateServiceInterface;
use Modules\Shipping\App\Models\ShippingMethod;
use Modules\Shipping\App\Models\ShippingRate;
use Modules\Shipping\App\Repositories\ShippingRateRepository;

class ShippingRateService extends BaseService implements ShippingRateServiceInterface
{
    public function __construct(
        private readonly ShippingRateRepository $rateRepository,
    ) {}

    protected function getRepository(): CustomBaseRepository
    {
        return $this->rateRepository;
    }

    public function listForTenant(int $tenantId, array $filters = []): LengthAwarePaginator
    {
        $filters = array_merge($filters, ['tenantId' => $tenantId]);

        return $this->rateRepository
            ->getAll(filters: $filters, with: ['shippingMethod'])
            ->paginate(15);
    }

    public function listForMethod(int $tenantId, int $methodId): Collection
    {
        $this->ensureMethodOwnedByTenant($tenantId, $methodId);

        return ShippingRate::query()
            ->where('tenant_id', $tenantId)
            ->where('shipping_method_id', $methodId)
            ->orderBy('min_order_amount')
            ->get();
    }

    public function findOneForTenant(int $tenantId, int $id): ShippingRate
    {
        $rate = ShippingRate::query()
            ->where('tenant_id', $tenantId)
            ->where('id', $id)
            ->with(['shippingMethod'])
            ->first();

        if (! $rate) {
            throw new ModelNotFoundException(__('shipping::app.errors.not-found'));
        }

        return $rate;
    }

    public function createForMethod(int $tenantId, int $methodId, array $data): ShippingRate
    {
        $this->ensureMethodOwnedByTenant($tenantId, $methodId);

        $data['tenant_id'] = $tenantId;
        $data['shipping_method_id'] = $methodId;

        return $this->rateRepository->createOne($data);
    }

    public function updateForTenant(int $tenantId, int $id, array $data): bool
    {
        $rate = $this->findOneForTenant($tenantId, $id);

        return (bool) $rate->update($data);
    }

    public function deleteForTenant(int $tenantId, int $id): bool
    {
        $rate = $this->findOneForTenant($tenantId, $id);

        return (bool) $rate->delete();
    }

    /**
     * @throws ModelNotFoundException when the method is not owned by the tenant.
     */
    protected function ensureMethodOwnedByTenant(int $tenantId, int $methodId): void
    {
        $exists = ShippingMethod::query()
            ->where('tenant_id', $tenantId)
            ->where('id', $methodId)
            ->exists();

        if (! $exists) {
            throw new ModelNotFoundException(__('shipping::app.errors.not-found'));
        }
    }
}
