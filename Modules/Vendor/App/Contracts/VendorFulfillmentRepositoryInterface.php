<?php

declare(strict_types=1);

namespace Modules\Vendor\App\Contracts;

use Illuminate\Database\Query\Builder;
use Modules\Vendor\App\Models\TenantVendor;

interface VendorFulfillmentRepositoryInterface
{
    public function linkId(int $tenantId, int $vendorId): int;

    public function publicSchedule(int $tenantId, int $vendorId): array;

    public function linkForSettings(int $tenantId, int $linkId, bool $forUpdate = false): TenantVendor;

    public function branches(TenantVendor $link): array;

    public function allBranchesActive(int $tenantId, array $ids): bool;

    public function replaceSettings(TenantVendor $link, array $branches, array $schedule): void;

    public function hasBranchRestrictions(int $tenantId, int $vendorId): bool;

    public function scopeLocations(\Illuminate\Database\Eloquent\Builder $locations, int|Builder $vendor, bool $stock = false): \Illuminate\Database\Eloquent\Builder;
}
