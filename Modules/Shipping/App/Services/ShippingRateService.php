<?php

declare(strict_types=1);

namespace Modules\Shipping\App\Services;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\BaseModule\App\Services\BaseService;
use Modules\Shipping\App\Contracts\ShippingRateServiceInterface;
use Modules\Shipping\App\Enums\ShippingMethodType;
use Modules\Shipping\App\Models\ShippingRate;
use Modules\Shipping\App\Repositories\ShippingMethodRepository;
use Modules\Shipping\App\Repositories\ShippingRateRepository;

class ShippingRateService extends BaseService implements ShippingRateServiceInterface
{
    public function __construct(
        private readonly ShippingRateRepository $rateRepository,
        private readonly ShippingMethodRepository $methodRepository,
    ) {}

    protected function getRepository(): CustomBaseRepository
    {
        return $this->rateRepository;
    }

    public function listForTenant(int $tenantId, array $filters = [], int $perPage = 15, ?string $sortBy = null, string $sortDirection = 'desc'): LengthAwarePaginator
    {
        $filters = array_merge($filters, ['tenantId' => $tenantId]);

        return $this->rateRepository
            ->getAll(filters: $filters, with: ['shippingMethod.translations'], sortBy: $sortBy, sortDirection: $sortDirection)
            ->paginate($perPage);
    }

    public function listForMethod(int $tenantId, int $methodId): Collection
    {
        $this->ensureMethodOwnedByTenant($tenantId, $methodId);

        return $this->rateRepository->listForMethod($tenantId, $methodId);
    }

    public function findOneForTenant(int $tenantId, int $id): ShippingRate
    {
        $rate = $this->rateRepository->findOneForTenant($tenantId, $id);

        if (! $rate) {
            throw new ModelNotFoundException(__('shipping::app.errors.not-found'));
        }

        return $rate;
    }

    public function createForMethod(int $tenantId, int $methodId, array $data): ShippingRate
    {
        return DB::transaction(function () use ($tenantId, $methodId, $data): ShippingRate {
            $method = $this->rateRepository->lockMethod($tenantId, $methodId);
            $candidate = new ShippingRate($data);
            $this->assertValidBand($candidate, $method->type, $this->rateRepository->listForMethod($tenantId, $methodId));

            return $this->rateRepository->createOne([...$data, 'tenant_id' => $tenantId, 'shipping_method_id' => $methodId]);
        }, 3);
    }

    public function updateForTenant(int $tenantId, int $id, array $data): bool
    {
        $rate = $this->findOneForTenant($tenantId, $id);

        return DB::transaction(function () use ($tenantId, $id, $rate, $data): bool {
            $method = $this->rateRepository->lockMethod($tenantId, (int) $rate->shipping_method_id);
            $siblings = $this->rateRepository->listForMethod($tenantId, (int) $method->id);
            $current = $siblings->firstWhere('id', $id) ?? throw new ModelNotFoundException;
            $current->fill($data);
            if ($current->isDirty(['min_order_amount', 'max_order_amount', 'min_weight', 'max_weight', 'priority'])) {
                $this->assertValidBand($current, $method->type, $siblings->reject(fn (ShippingRate $other) => $other->id === $current->id));
            }

            return $current->save();
        }, 3);
    }

    public function deleteForTenant(int $tenantId, int $id): bool
    {
        $rate = $this->findOneForTenant($tenantId, $id);

        return DB::transaction(function () use ($tenantId, $id, $rate): bool {
            $this->rateRepository->lockMethod($tenantId, (int) $rate->shipping_method_id);

            return (bool) $this->findOneForTenant($tenantId, $id)->delete();
        }, 3);
    }

    private function assertValidBand(ShippingRate $rate, ShippingMethodType $type, Collection $siblings): void
    {
        $dimensions = ['order_amount' => 2, 'weight' => 3];
        foreach ($dimensions as $dimension => $scale) {
            $min = $rate->{"min_$dimension"};
            $max = $rate->{"max_$dimension"};
            if ($min !== null && $max !== null && bccomp($min, $max, $scale) > 0) {
                throw ValidationException::withMessages(["max_$dimension" => __('shipping::operations.invalid-band')]);
            }
        }

        if ($type !== ShippingMethodType::WEIGHT_BASED) {
            unset($dimensions['weight']);
        }
        foreach ($siblings as $other) {
            if ((int) $rate->priority !== (int) $other->priority) {
                continue;
            }
            foreach ($dimensions as $dimension => $scale) {
                $min = $rate->{"min_$dimension"};
                $max = $rate->{"max_$dimension"};
                $otherMin = $other->{"min_$dimension"};
                $otherMax = $other->{"max_$dimension"};
                if (($max !== null && $otherMin !== null && bccomp($max, $otherMin, $scale) < 0)
                    || ($min !== null && $otherMax !== null && bccomp($min, $otherMax, $scale) > 0)) {
                    continue 2;
                }
            }
            throw ValidationException::withMessages(['priority' => __('shipping::operations.overlapping-band')]);
        }
    }

    /**
     * @throws ModelNotFoundException when the method is not owned by the tenant.
     */
    protected function ensureMethodOwnedByTenant(int $tenantId, int $methodId): void
    {
        if (! $this->methodRepository->existsForTenant($tenantId, $methodId)) {
            throw new ModelNotFoundException(__('shipping::app.errors.not-found'));
        }
    }
}
