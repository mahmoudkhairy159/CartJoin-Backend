<?php

declare(strict_types=1);

namespace Modules\Vendor\App\Contracts;

use Illuminate\Database\Eloquent\Builder;
use Modules\BaseModule\App\Contracts\CrudRepositoryInterface;
use Modules\Vendor\App\Models\VendorPayoutAccount;

interface VendorPayoutAccountRepositoryInterface extends CrudRepositoryInterface
{
    public function lockById(int $id, ?int $tenantId = null, ?int $vendorId = null): VendorPayoutAccount;

    public function hasApprovedRelationship(int $tenantId, int $vendorId): bool;

    public function recordVerification(VendorPayoutAccount $account, string $evidenceReference, int $verifiedById): void;

    public function hasMatchingVerification(VendorPayoutAccount $account): bool;

    public function isVerificationReplay(VendorPayoutAccount $account, string $evidenceReference, int $verifiedById): bool;

    public function listByVendorId(
        int $vendorId,
        array $filters = [],
        array $with = [],
        array $selected = [],
        ?string $sortBy = null,
        string $sortDirection = 'desc',
        array $withCount = []
    ): Builder;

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

    public function findOneByVendorId(int $vendorId, int $id, array $with = []): ?VendorPayoutAccount;

    public function findOneByVendorAndTenantId(int $vendorId, int $tenantId, int $id, array $with = []): ?VendorPayoutAccount;

    public function listByTenantId(
        int $tenantId,
        array $filters = [],
        array $with = [],
        array $selected = [],
        ?string $sortBy = null,
        string $sortDirection = 'desc',
        array $withCount = []
    ): Builder;

    public function findOneByTenantId(int $tenantId, int $id, array $with = []): ?VendorPayoutAccount;

    public function persistAccount(VendorPayoutAccount $account): void;
}
