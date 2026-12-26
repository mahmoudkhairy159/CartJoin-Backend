<?php

declare(strict_types=1);

namespace Modules\Vendor\App\Contracts;

use Illuminate\Database\Eloquent\Builder;
use Modules\BaseModule\App\Contracts\CrudRepositoryInterface;
use Modules\Vendor\App\Models\VendorAddress;

interface VendorAddressRepositoryInterface extends CrudRepositoryInterface
{
    public function listByVendorId(
        int $vendorId,
        array $filters = [],
        array $with = [],
        array $selected = [],
        ?string $sortBy = null,
        string $sortDirection = 'desc',
        array $withCount = []
    ): Builder;

    public function findOneByVendorId(int $vendorId, int $id, array $with = []): ?VendorAddress;

    public function listByVendorAndTenantId(
        int $vendorId,
        int $tenantId,
        array $filters = [],
        array $with = [],
        array $selected = [],
        ?string $sortBy = null,
        string $sortDirection = 'desc',
        array $withCount = []
    ): Builder;

    public function findOneByVendorAndTenantId(int $vendorId, int $tenantId, int $id, array $with = []): ?VendorAddress;

    public function listByTenantId(
        int $tenantId,
        array $filters = [],
        array $with = [],
        array $selected = [],
        ?string $sortBy = null,
        string $sortDirection = 'desc',
        array $withCount = []
    ): Builder;

    public function findOneByTenantId(int $tenantId, int $id, array $with = []): ?VendorAddress;

    public function listPublicByVendorForTenant(
        int $vendorId,
        int $tenantId,
        array $filters = [],
        array $with = [],
        array $selected = [],
        ?string $sortBy = null,
        string $sortDirection = 'desc',
        array $withCount = []
    ): Builder;

    public function findOnePublicForTenant(int $id, int $tenantId, array $with = []): ?VendorAddress;
}
