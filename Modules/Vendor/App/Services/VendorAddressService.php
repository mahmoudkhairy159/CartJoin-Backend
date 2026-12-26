<?php

declare(strict_types=1);

namespace Modules\Vendor\App\Services;

use App\Support\ApiPagination;
use Exception;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\BaseModule\App\Services\BaseService;
use Modules\Vendor\App\Contracts\VendorAddressServiceInterface;
use Modules\Vendor\App\Models\VendorAddress;
use Modules\Vendor\App\Repositories\VendorAddressRepository;

class VendorAddressService extends BaseService implements VendorAddressServiceInterface
{
    public function __construct(
        protected VendorAddressRepository $vendorAddressRepository
    ) {
        $this->model = new VendorAddress;
    }

    protected function getRepository(): CustomBaseRepository
    {
        return $this->vendorAddressRepository;
    }

    public function listByVendorId(
        int $vendorId,
        array $filters = [],
        array $with = [],
        array $selected = [],
        ?string $sortBy = null,
        string $sortDirection = 'desc',
        int $perPage = 15,
        array $withCount = []
    ): LengthAwarePaginator {
        return $this->vendorAddressRepository
            ->listByVendorId($vendorId, $filters, $with, $selected, $sortBy, $sortDirection, $withCount)
            ->paginate(ApiPagination::limit($perPage));
    }

    public function findOneByVendorId(int $vendorId, int $id, array $with = []): VendorAddress
    {
        $address = $this->vendorAddressRepository->findOneByVendorId($vendorId, $id, $with);

        if (! $address) {
            throw new Exception(__('basemodule::app.not-found'));
        }

        return $address;
    }

    public function listByVendorAndTenantId(
        int $vendorId,
        int $tenantId,
        array $filters = [],
        array $with = [],
        array $selected = [],
        ?string $sortBy = null,
        string $sortDirection = 'desc',
        int $perPage = 15,
        array $withCount = []
    ): LengthAwarePaginator {
        return $this->vendorAddressRepository
            ->listByVendorAndTenantId($vendorId, $tenantId, $filters, $with, $selected, $sortBy, $sortDirection, $withCount)
            ->paginate(ApiPagination::limit($perPage));
    }

    public function findOneByVendorAndTenantId(int $vendorId, int $tenantId, int $id, array $with = []): VendorAddress
    {
        $address = $this->vendorAddressRepository->findOneByVendorAndTenantId($vendorId, $tenantId, $id, $with);

        if (! $address) {
            throw new Exception(__('basemodule::app.not-found'));
        }

        return $address;
    }

    public function listByTenantId(
        int $tenantId,
        array $filters = [],
        array $with = [],
        array $selected = [],
        ?string $sortBy = null,
        string $sortDirection = 'desc',
        int $perPage = 15,
        array $withCount = []
    ): LengthAwarePaginator {
        return $this->vendorAddressRepository
            ->listByTenantId($tenantId, $filters, $with, $selected, $sortBy, $sortDirection, $withCount)
            ->paginate(ApiPagination::limit($perPage));
    }

    public function findOneByTenantId(int $tenantId, int $id, array $with = []): VendorAddress
    {
        $address = $this->vendorAddressRepository->findOneByTenantId($tenantId, $id, $with);

        if (! $address) {
            throw new Exception(__('basemodule::app.not-found'));
        }

        return $address;
    }

    public function listPublicByVendorForTenant(
        int $vendorId,
        int $tenantId,
        array $filters = [],
        array $with = [],
        array $selected = [],
        ?string $sortBy = null,
        string $sortDirection = 'desc',
        int $perPage = 15,
        array $withCount = []
    ): LengthAwarePaginator {
        return $this->vendorAddressRepository
            ->listPublicByVendorForTenant($vendorId, $tenantId, $filters, $with, $selected, $sortBy, $sortDirection, $withCount)
            ->paginate(ApiPagination::limit($perPage));
    }

    public function findOnePublicForTenant(int $id, int $tenantId, array $with = []): VendorAddress
    {
        $address = $this->vendorAddressRepository->findOnePublicForTenant($id, $tenantId, $with);

        if (! $address) {
            throw (new ModelNotFoundException)->setModel(VendorAddress::class, [$id]);
        }

        return $address;
    }
}
