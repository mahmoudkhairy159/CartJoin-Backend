<?php

declare(strict_types=1);

namespace Modules\Inventory\App\Services;

use App\Contracts\Tenancy\TenantContextInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Modules\BaseModule\App\Services\BaseService;
use Modules\Inventory\App\Contracts\InventoryLocationRepositoryInterface;
use Modules\Inventory\App\Contracts\InventoryLocationServiceInterface;
use Modules\Inventory\App\Exceptions\InventoryLocationRetained;
use Modules\Inventory\App\Models\InventoryLocation;
use Modules\Vendor\App\Contracts\VendorFulfillmentInterface;

class InventoryLocationService extends BaseService implements InventoryLocationServiceInterface
{
    public function __construct(
        private readonly InventoryLocationRepositoryInterface $repository,
        private readonly TenantContextInterface $context,
        private readonly VendorFulfillmentInterface $fulfillment,
    ) {}

    protected function getRepository(): InventoryLocationRepositoryInterface
    {
        return $this->repository;
    }

    public function forOrder(int $tenantId, ?int $vendorId): ?InventoryLocation
    {
        $location = $this->repository->forCheckout($tenantId, null, $vendorId);
        if ($location !== null) {
            return $location;
        }

        // Only an unrestricted seller may trigger default warehouse provisioning.
        if ($vendorId !== null && $this->fulfillment->hasBranchRestrictions($tenantId, $vendorId)) {
            return null;
        }

        return $this->repository->createDefaultWarehouse($tenantId);
    }

    public function createOne(array $data): Model
    {
        return parent::createOne($this->withTranslatedNames($data));
    }

    public function updateOne(array $data, int $id): bool
    {
        $clearArabic = array_key_exists('ar', $data['name'] ?? []) && $data['name']['ar'] === null;
        $attributes = $this->withTranslatedNames($data);
        if (! $clearArabic) {
            return parent::updateOne($attributes, $id);
        }

        // The translation's name column is non-nullable. Clearing the optional
        // Arabic name removes that translation, while omitting it preserves it.
        return DB::transaction(function () use ($attributes, $id): bool {
            $this->repository->clearArabicName($id);

            return parent::updateOne($attributes, $id);
        });
    }

    private function withTranslatedNames(array $data): array
    {
        // The location API accepts name[locale]. Astrotomic expects locale[name].
        $names = $data['name'] ?? [];
        unset($data['name']);
        foreach (['en', 'ar'] as $locale) {
            if (isset($names[$locale])) {
                $data[$locale]['name'] = $names[$locale];
            }
        }

        return $data;
    }

    public function deleteOne(int $id): bool
    {
        return DB::transaction(function () use ($id): bool {
            $location = $this->repository->findForDeletion($id);
            $tenantId = (int) $location->tenant_id;
            $context = $this->context->id();
            abort_if($context !== null && $context !== $tenantId, 404);
            $this->repository->lockTenant($tenantId);
            if ($this->repository->hasHistory($tenantId, $id)) {
                throw new InventoryLocationRetained(__('inventory::transfer.location_retained'));
            }

            return parent::deleteOne($id);
        }, 3);
    }
}
